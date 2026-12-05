<?php

namespace App\Services;

use App\Models\JadwalKbm;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\Semester;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class CbtAssessmentSyncService
{
    private const SOURCE_SYSTEM = 'garudacbt';
    private const SUMATIF_TYPES = ['PTS', 'PAS', 'PAT', 'ASAS'];

    public function __construct(private IntegrationSettings $integrationSettings)
    {
    }

    public function syncTeacher(string $teacherNip, TahunAjaran $year, Semester $semester): array
    {
        $teacherId = $this->teacherIdByNip($teacherNip);
        $feed = $this->fetchFeed($teacherNip, $year, $semester);
        $assignments = JadwalKbm::query()
            ->with(['kelas', 'mataPelajaran'])
            ->where('guru_id', $teacherId)
            ->where('tahun_ajaran_id', $year->id)
            ->where('semester_id', $semester->id)
            ->get();

        $classes = $assignments->pluck('kelas')->filter()->unique('id')->values();
        $subjects = $assignments->pluck('mataPelajaran')->filter()->unique('id')->values();
        $studentsByClass = $this->indexStudents($classes->pluck('id')->all());
        $preparedRows = [];
        $skipReasons = [];
        $summary = [
            'assessments' => 0,
            'students_synced' => 0,
            'scores_pending' => 0,
            'students_skipped' => 0,
        ];

        foreach ($feed['assessments'] as $assessment) {
            $type = strtoupper(trim((string) ($assessment['jenis_kode'] ?? '')));
            if (!in_array($type, self::SUMATIF_TYPES, true)) {
                $this->countSkip($skipReasons, 'jenis_ujian_tidak_diizinkan');
                continue;
            }

            if (trim((string) ($assessment['guru']['nip'] ?? '')) !== $teacherNip) {
                $this->countSkip($skipReasons, 'guru_tidak_cocok');
                continue;
            }

            $class = $this->matchClass($classes, $assessment['kelas'] ?? []);
            $subject = $this->matchSubject($subjects, $assessment['mata_pelajaran'] ?? []);
            if (!$class || !$subject) {
                $this->countSkip($skipReasons, !$class ? 'kelas_tidak_cocok' : 'mapel_tidak_cocok');
                continue;
            }

            $assignment = $assignments->first(
                fn (JadwalKbm $item) => (int) $item->kelas_id === (int) $class->id
                    && (int) $item->mata_pelajaran_id === (int) $subject->id
            );
            if (!$assignment) {
                $this->countSkip($skipReasons, 'guru_bukan_pengampu_kelas_mapel');
                continue;
            }

            $tanggal = $this->dateOnly($assessment['tanggal_mulai'] ?? null);
            if (!$tanggal) {
                $this->countSkip($skipReasons, 'tanggal_ujian_tidak_valid');
                continue;
            }

            $summary['assessments']++;
            $students = is_array($assessment['students'] ?? null) ? $assessment['students'] : [];
            $assessmentUuid = $this->assessmentUuid(
                (string) ($assessment['source_exam_id'] ?? ''),
                (string) ($assessment['source_class_id'] ?? '')
            );

            foreach ($students as $sourceStudent) {
                $student = $this->matchStudent(
                    $studentsByClass[(string) $class->id] ?? [],
                    $sourceStudent
                );
                if (!$student) {
                    $summary['students_skipped']++;
                    $this->countSkip($skipReasons, 'siswa_tidak_cocok_atau_ambigu');
                    continue;
                }

                $sourceExamId = trim((string) ($assessment['source_exam_id'] ?? ''));
                $sourceClassId = trim((string) ($assessment['source_class_id'] ?? ''));
                $sourceStudentId = trim((string) ($sourceStudent['source_student_id'] ?? ''));
                if (
                    !ctype_digit($sourceExamId)
                    || !ctype_digit($sourceClassId)
                    || !ctype_digit($sourceStudentId)
                ) {
                    $summary['students_skipped']++;
                    $this->countSkip($skipReasons, 'identitas_sumber_tidak_lengkap');
                    continue;
                }

                $status = (string) ($sourceStudent['status'] ?? 'scheduled');
                $score = $sourceStudent['score_final'] ?? null;
                if (!in_array($status, ['scheduled', 'in_progress', 'awaiting_correction', 'completed'], true)) {
                    $summary['students_skipped']++;
                    $this->countSkip($skipReasons, 'status_ujian_tidak_valid');
                    continue;
                }
                if ($score !== null && (!is_numeric($score) || (float) $score < 0 || (float) $score > 100)) {
                    $summary['students_skipped']++;
                    $this->countSkip($skipReasons, 'nilai_di_luar_rentang');
                    continue;
                }

                $sourceKey = implode(':', [$sourceExamId, $sourceClassId, $sourceStudentId]);
                $preparedRows[$sourceKey] = [
                    'siswa_id' => $student->id,
                    'guru_id' => $assignment->guru_id,
                    'kelas_id' => $class->id,
                    'mapel_id' => $subject->id,
                    'komponen_id' => null,
                    'tanggal' => $tanggal,
                    'nilai' => $score !== null && $status === 'completed' ? round((float) $score, 2) : null,
                    'tahun_ajaran_id' => $year->id,
                    'semester_id' => $semester->id,
                    'assessment_uuid' => $assessmentUuid,
                    'kategori_asesmen' => 'sumatif',
                    'jenis_penilaian' => trim($type . ' - ' . (string) ($assessment['jenis_nama'] ?? 'Asesmen CBT')),
                    'materi_pelajaran' => trim((string) ($assessment['judul'] ?? 'Asesmen ' . $type)),
                    'source_system' => self::SOURCE_SYSTEM,
                    'source_key' => $sourceKey,
                    'source_status' => $status,
                ];

            }
        }

        if ($preparedRows === []) {
            return $summary + ['skip_reasons' => $skipReasons];
        }

        $existingScores = DB::table('nilai_harian')
            ->where('source_system', self::SOURCE_SYSTEM)
            ->whereIn('source_key', array_keys($preparedRows))
            ->get(['source_key', 'nilai'])
            ->keyBy('source_key');

        $now = now();
        $rows = [];
        foreach ($preparedRows as $sourceKey => $row) {
            $existing = $existingScores->get($sourceKey);
            if ($existing) {
                if ($row['source_status'] === 'awaiting_correction') {
                    $row['nilai'] = null;
                } elseif ($row['nilai'] === null) {
                    $row['nilai'] = $existing->nilai;
                }
            }
            if ($row['nilai'] === null) {
                $summary['scores_pending']++;
            }

            $row['created_at'] = $now;
            $row['updated_at'] = $now;
            $rows[] = $row;
        }

        DB::transaction(function () use ($rows): void {
            DB::table('nilai_harian')->upsert(
                $rows,
                ['source_system', 'source_key'],
                [
                    'siswa_id',
                    'guru_id',
                    'kelas_id',
                    'mapel_id',
                    'komponen_id',
                    'tanggal',
                    'nilai',
                    'tahun_ajaran_id',
                    'semester_id',
                    'assessment_uuid',
                    'kategori_asesmen',
                    'jenis_penilaian',
                    'materi_pelajaran',
                    'source_status',
                    'updated_at',
                ]
            );
        });

        $summary['students_synced'] = count($rows);

        return $summary + ['skip_reasons' => $skipReasons];
    }

    private function fetchFeed(string $teacherNip, TahunAjaran $year, Semester $semester): array
    {
        $url = trim((string) $this->integrationSettings->get('cbt_assessment_feed_url'));
        $apiKey = trim((string) $this->integrationSettings->get('cbt_assessment_feed_api_key'));
        $parts = $url !== '' ? parse_url($url) : false;
        if (
            !is_array($parts)
            || ($parts['scheme'] ?? '') !== 'https'
            || empty($parts['host'])
            || !empty($parts['user'])
            || !empty($parts['pass'])
            || !empty($parts['query'])
            || !empty($parts['fragment'])
            || $apiKey === ''
        ) {
            throw new CbtAssessmentSyncException('URL HTTPS dan API key CBT belum dikonfigurasi.');
        }

        try {
            $payload = Http::acceptJson()
                ->withHeaders(['X-API-Key' => $apiKey])
                ->timeout(20)
                ->get($url, ['teacher_nip' => $teacherNip])
                ->throw()
                ->json();
        } catch (ConnectionException|RequestException $exception) {
            throw new CbtAssessmentSyncException('Tidak dapat mengambil data dari API Garuda CBT.', 0, $exception);
        }

        if (
            !is_array($payload)
            || ($payload['source'] ?? null) !== 'garudacbt'
            || ($payload['schema_version'] ?? null) !== 1
            || !is_array($payload['assessments'] ?? null)
        ) {
            throw new CbtAssessmentSyncException('Respons API Garuda CBT tidak sesuai kontrak.');
        }

        if (
            trim((string) ($payload['tahun_ajaran'] ?? '')) !== trim((string) $year->nama_tahun)
            || !$this->semesterLabelsMatch(
                (string) ($payload['semester'] ?? ''),
                (string) $semester->nama_semester
            )
        ) {
            throw new CbtAssessmentSyncException('Periode aktif Simadis dan Garuda CBT tidak cocok.');
        }

        return $payload;
    }

    private function teacherIdByNip(string $nip): int
    {
        $teachers = \App\Models\Guru::query()->where('nip', $nip)->get(['id']);
        if ($teachers->count() !== 1) {
            throw new CbtAssessmentSyncException('Profil guru Simadis dengan NIP tersebut tidak ditemukan secara unik.');
        }
        return (int) $teachers->first()->id;
    }

    private function indexStudents(array $classIds): array
    {
        $indexed = [];
        foreach (Siswa::query()
            ->whereIn('kelas_id', $classIds)
            ->get(['id', 'kelas_id', 'nis', 'nisn']) as $student) {
            $classId = (string) $student->kelas_id;
            foreach (['nisn', 'nis'] as $field) {
                $identity = $this->identityKey($student->{$field});
                if ($identity !== null) {
                    $indexed[$classId][$field][$identity][] = $student;
                }
            }
        }
        return $indexed;
    }

    private function matchStudent(array $students, array $source): ?Siswa
    {
        $nisn = $this->identityKey($source['nisn'] ?? null);
        if ($nisn !== null) {
            $matches = $students['nisn'][$nisn] ?? [];
        } else {
            $nis = $this->identityKey($source['nis'] ?? null);
            $matches = $nis !== null ? ($students['nis'][$nis] ?? []) : [];
        }

        return count($matches) === 1 ? $matches[0] : null;
    }

    private function matchClass($classes, array $source)
    {
        return $this->matchByCodeOrName(
            $classes,
            $source['kode'] ?? null,
            $source['nama'] ?? null,
            'kode_kelas',
            'nama_kelas'
        );
    }

    private function matchSubject($subjects, array $source)
    {
        return $this->matchByCodeOrName(
            $subjects,
            $source['kode'] ?? null,
            $source['nama'] ?? null,
            'kode_mapel',
            'nama_mapel'
        );
    }

    private function matchByCodeOrName($items, $sourceCode, $sourceName, string $codeField, string $nameField)
    {
        $sourceCode = $this->identityKey($sourceCode);
        if ($sourceCode !== null) {
            $matches = $items->filter(
                fn ($item) => $this->identityKey($item->{$codeField} ?? null) === $sourceCode
            );
        } else {
            $sourceName = $this->identityKey($sourceName);
            $matches = $sourceName === null
                ? collect()
                : $items->filter(
                    fn ($item) => $this->identityKey($item->{$nameField} ?? null) === $sourceName
                );
        }

        return $matches->count() === 1 ? $matches->first() : null;
    }

    private function assessmentUuid(string $examId, string $classId): string
    {
        $hex = md5(self::SOURCE_SYSTEM . ':' . $examId . ':' . $classId);
        $hex[12] = '5';
        $hex[16] = dechex((hexdec($hex[16]) & 0x03) | 0x08);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }

    private function dateOnly($value): ?string
    {
        if (!is_string($value) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})/', trim($value), $matches)) {
            return null;
        }

        return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])
            ? Carbon::createFromFormat('Y-m-d', implode('-', array_slice($matches, 1, 3)))->toDateString()
            : null;
    }

    private function identityKey($value): ?string
    {
        if (!is_string($value) && !is_numeric($value)) {
            return null;
        }

        $normalized = mb_strtoupper(trim((string) $value));
        return $normalized !== '' ? $normalized : null;
    }

    private function semesterLabelsMatch(string $left, string $right): bool
    {
        if (trim($left) === trim($right)) {
            return true;
        }

        $semesterKey = function (string $label): ?string {
            $normalized = mb_strtolower(trim($label));
            $normalized = preg_replace('/[^a-z0-9]+/u', ' ', $normalized);
            $hasFirst = preg_match('/(?:^| )(?:1|i|satu)(?: |$)/', $normalized) === 1;
            $hasSecond = preg_match('/(?:^| )(?:2|ii|dua)(?: |$)/', $normalized) === 1;
            $hasOdd = strpos($normalized, 'ganjil') !== false;
            $hasEven = strpos($normalized, 'genap') !== false;

            if (($hasFirst && $hasSecond) || ($hasOdd && $hasEven)) {
                return null;
            }
            if ($hasOdd || ($hasFirst && !$hasEven)) {
                return '1';
            }
            if ($hasEven || ($hasSecond && !$hasOdd)) {
                return '2';
            }
            return null;
        };

        $leftKey = $semesterKey($left);
        return $leftKey !== null && $leftKey === $semesterKey($right);
    }

    private function countSkip(array &$reasons, string $reason): void
    {
        $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
    }
}
