<?php

namespace App\Services;

use App\Models\AbsensiGuru;
use App\Models\AbsensiSiswa;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Illuminate\Support\Str;

class AttendanceChangeLog
{
    private const PATH = 'private/logs/attendance-changes.txt';

    public function recordModelChange(
        AbsensiGuru|AbsensiSiswa $model,
        string $action,
        array $before,
        array $after
    ): void {
        $isGuru = $model instanceof AbsensiGuru;
        $fields = $isGuru
            ? ['guru_id', 'tanggal', 'status', 'keterangan', 'pencatat_guru_id', 'bukti_path']
            : ['absensi_kelas_id', 'siswa_id', 'status', 'keterangan', 'updated_by'];

        $before = array_intersect_key($before, array_flip($fields));
        $after = array_intersect_key($after, array_flip($fields));
        $changes = [];

        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $field) {
            $oldValue = $before[$field] ?? null;
            $newValue = $after[$field] ?? null;
            if ($oldValue !== $newValue) {
                $changes[$field] = ['before' => $oldValue, 'after' => $newValue];
            }
        }

        if ($action === 'edit' && $changes === []) {
            return;
        }

        $user = Auth::user();
        $subject = $isGuru
            ? $this->teacherSubject($model)
            : $this->studentSubject($model);

        $entry = [
            'event_id' => (string) Str::uuid(),
            'timestamp' => now()->toIso8601String(),
            'entity' => $isGuru ? 'guru' : 'siswa',
            'action' => $action,
            'actor' => [
                'id' => $user?->id,
                'name' => $user?->guru?->nama ?: ($user?->name ?? 'Sistem'),
                'roles' => $user ? collect($user->roleNames())->values()->all() : ['Sistem'],
            ],
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
            'subject' => $subject,
            'changes' => $changes,
        ];

        $write = fn () => $this->append($entry);
        if (DB::transactionLevel() > 0) {
            DB::afterCommit($write);
        } else {
            $write();
        }
    }

    public function latest(int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        $disk = Storage::disk('local');
        $path = $disk->path(self::PATH);
        if (! is_file($path)) {
            return [];
        }

        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('File log absensi tidak dapat dibaca.');
        }

        try {
            if (! flock($stream, LOCK_SH)) {
                throw new RuntimeException('File log absensi tidak dapat dikunci untuk dibaca.');
            }

            fseek($stream, 0, SEEK_END);
            $position = ftell($stream);
            $buffer = '';
            while ($position > 0 && substr_count($buffer, "\n") <= $limit) {
                $length = min(4096, $position);
                $position -= $length;
                fseek($stream, $position);
                $buffer = fread($stream, $length).$buffer;
            }
        } finally {
            flock($stream, LOCK_UN);
            fclose($stream);
        }

        $lines = array_slice(array_filter(explode("\n", trim($buffer))), -$limit);

        return array_map(
            static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            $lines
        );
    }

    private function append(array $entry): void
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory(dirname(self::PATH));

        $line = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
        $written = file_put_contents($disk->path(self::PATH), $line, FILE_APPEND | LOCK_EX);
        if ($written === false) {
            Log::error('Gagal menulis file log perubahan absensi.', ['path' => self::PATH]);
            throw new RuntimeException('Gagal menyimpan log perubahan absensi.');
        }
    }

    private function teacherSubject(AbsensiGuru $model): array
    {
        return [
            'record_id' => $model->getKey(),
            'name' => $model->guru?->nama ?? 'Guru #'.$model->guru_id,
            'date' => $model->tanggal?->toDateString() ?? $model->tanggal,
        ];
    }

    private function studentSubject(AbsensiSiswa $model): array
    {
        $attendanceClass = $model->absensiKelas;

        return [
            'record_id' => $model->getKey(),
            'name' => $model->siswa?->nama ?? 'Siswa #'.$model->siswa_id,
            'date' => $attendanceClass?->tanggal?->toDateString() ?? $attendanceClass?->tanggal,
            'class' => $attendanceClass?->kelas?->nama_kelas,
        ];
    }
}
