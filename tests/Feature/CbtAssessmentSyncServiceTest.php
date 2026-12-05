<?php

namespace Tests\Feature;

use App\Models\Semester;
use App\Models\TahunAjaran;
use App\Services\CbtAssessmentSyncService;
use App\Services\IntegrationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CbtAssessmentSyncServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_is_idempotent_and_does_not_overwrite_manual_scores(): void
    {
        [$year, $semester, $teacherId, $classId, $subjectId, $studentId] = $this->createFixture();
        DB::table('nilai_harian')->insert($this->nilaiRow($year, $semester, $teacherId, $classId, $subjectId, $studentId, 72));
        config([
            'services.cbt_assessment_feed.url' => 'https://cbt.example.test/api/assessment_results',
            'services.cbt_assessment_feed.api_key' => 'test-key',
        ]);
        app(IntegrationSettings::class)->save([
            'cbt_assessment_feed_url' => 'https://cbt-dashboard.example.test/api/assessment_results',
            'cbt_assessment_feed_api_key' => 'dashboard-test-key',
        ]);
        Http::fake([
            'https://cbt-dashboard.example.test/api/assessment_results*' => Http::response($this->feed([
                'source_student_id' => '701',
                'nis' => 'NIS-1',
                'nisn' => 'NISN-1',
                'status' => 'completed',
                'score_final' => 88.5,
            ])),
        ]);

        $service = app(CbtAssessmentSyncService::class);
        $service->syncTeacher('12345', $year, $semester);
        $service->syncTeacher('12345', $year, $semester);

        $this->assertDatabaseCount('nilai_harian', 2);
        $this->assertDatabaseHas('nilai_harian', ['id' => 1, 'nilai' => 72]);
        $this->assertDatabaseHas('nilai_harian', [
            'siswa_id' => $studentId,
            'source_system' => 'garudacbt',
            'source_key' => '301:21:701',
            'nilai' => 88.5,
            'source_status' => 'completed',
        ]);
        Http::assertSent(fn (Request $request) => $request->hasHeader('X-API-Key', 'dashboard-test-key')
            && $request->url() === 'https://cbt-dashboard.example.test/api/assessment_results?teacher_nip=12345');
    }

    public function test_ungraded_cbt_score_is_cleared_until_manual_correction_is_final(): void
    {
        [$year, $semester, , , , $studentId] = $this->createFixture();
        config([
            'services.cbt_assessment_feed.url' => 'https://cbt.example.test/api/assessment_results',
            'services.cbt_assessment_feed.api_key' => 'test-key',
        ]);
        Http::fake([
            'https://cbt.example.test/api/assessment_results*' => Http::sequence()
                ->push($this->feed([
                    'source_student_id' => '701',
                    'nis' => 'NIS-1',
                    'nisn' => 'NISN-1',
                    'status' => 'completed',
                    'score_final' => 88.5,
                ]))
                ->push($this->feed([
                    'source_student_id' => '701',
                    'nis' => 'NIS-1',
                    'nisn' => 'NISN-1',
                    'status' => 'awaiting_correction',
                    'score_final' => null,
                ])),
        ]);

        $service = app(CbtAssessmentSyncService::class);
        $service->syncTeacher('12345', $year, $semester);
        $service->syncTeacher('12345', $year, $semester);

        $this->assertDatabaseHas('nilai_harian', [
            'siswa_id' => $studentId,
            'source_system' => 'garudacbt',
            'nilai' => null,
            'source_status' => 'awaiting_correction',
        ]);
    }

    public function test_existing_final_score_is_retained_while_cbt_reports_in_progress(): void
    {
        [$year, $semester, , , , $studentId] = $this->createFixture();
        config([
            'services.cbt_assessment_feed.url' => 'https://cbt.example.test/api/assessment_results',
            'services.cbt_assessment_feed.api_key' => 'test-key',
        ]);
        Http::fake([
            'https://cbt.example.test/api/assessment_results*' => Http::sequence()
                ->push($this->feed([
                    'source_student_id' => '701',
                    'nis' => 'NIS-1',
                    'nisn' => 'NISN-1',
                    'status' => 'completed',
                    'score_final' => 88.5,
                ]))
                ->push($this->feed([
                    'source_student_id' => '701',
                    'nis' => 'NIS-1',
                    'nisn' => 'NISN-1',
                    'status' => 'in_progress',
                    'score_final' => null,
                ])),
        ]);

        $service = app(CbtAssessmentSyncService::class);
        $service->syncTeacher('12345', $year, $semester);
        $summary = $service->syncTeacher('12345', $year, $semester);

        $this->assertSame(0, $summary['scores_pending']);
        $this->assertDatabaseHas('nilai_harian', [
            'siswa_id' => $studentId,
            'source_system' => 'garudacbt',
            'nilai' => 88.5,
            'source_status' => 'in_progress',
        ]);
    }

    private function createFixture(): array
    {
        $now = now();
        $teacherId = DB::table('guru')->insertGetId([
            'nip' => '12345',
            'nama' => 'Guru Uji',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $yearId = DB::table('tahun_ajaran')->insertGetId([
            'nama_tahun' => '2026/2027',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $semesterId = DB::table('semester')->insertGetId([
            'tahun_ajaran_id' => $yearId,
            'nama_semester' => 'Semester 1 (Ganjil)',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $classId = DB::table('kelas')->insertGetId([
            'nama_kelas' => '10.A',
            'kode_kelas' => '10.A',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $subjectId = DB::table('mata_pelajaran')->insertGetId([
            'kode_mapel' => 'MTK',
            'nama_mapel' => 'Matematika',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $jamBelajarId = DB::table('jam_belajar')->insertGetId([
            'hari' => 'Senin',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $studentId = DB::table('siswa')->insertGetId([
            'nis' => 'NIS-1',
            'nisn' => 'NISN-1',
            'nama' => 'Siswa Uji',
            'kelas_id' => $classId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('jadwal_kbm')->insert([
            'kelas_id' => $classId,
            'guru_id' => $teacherId,
            'mata_pelajaran_id' => $subjectId,
            'jam_belajar_id' => $jamBelajarId,
            'hari' => 'Senin',
            'jam_ke' => 1,
            'tahun_ajaran_id' => $yearId,
            'semester_id' => $semesterId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return [
            TahunAjaran::findOrFail($yearId),
            Semester::findOrFail($semesterId),
            $teacherId,
            $classId,
            $subjectId,
            $studentId,
        ];
    }

    private function feed(array $student): array
    {
        return [
            'source' => 'garudacbt',
            'schema_version' => 1,
            'tahun_ajaran' => '2026/2027',
            'semester' => 'I (satu)',
            'assessments' => [[
                'source_exam_id' => '301',
                'source_class_id' => '21',
                'jenis_kode' => 'PAS',
                'jenis_nama' => 'Penilaian Akhir Semester',
                'judul' => 'PAS Matematika',
                'tanggal_mulai' => '2026-11-20 08:00:00',
                'guru' => ['nip' => '12345'],
                'mata_pelajaran' => ['kode' => 'MTK', 'nama' => 'Matematika'],
                'kelas' => ['kode' => '10.A', 'nama' => '10.A'],
                'students' => [$student],
            ]],
        ];
    }

    private function nilaiRow(
        TahunAjaran $year,
        Semester $semester,
        int $teacherId,
        int $classId,
        int $subjectId,
        int $studentId,
        int $score
    ): array {
        $now = now();
        return [
            'siswa_id' => $studentId,
            'guru_id' => $teacherId,
            'kelas_id' => $classId,
            'mapel_id' => $subjectId,
            'tanggal' => '2026-11-20',
            'nilai' => $score,
            'tahun_ajaran_id' => $year->id,
            'semester_id' => $semester->id,
            'kategori_asesmen' => 'sumatif',
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}
