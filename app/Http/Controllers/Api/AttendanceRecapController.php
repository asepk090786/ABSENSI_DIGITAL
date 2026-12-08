<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
use App\Models\Semester;
use App\Models\TahunAjaran;
use App\Services\SemesterAttendanceRecapService;
use Illuminate\Http\Request;

class AttendanceRecapController extends Controller
{
    public function __invoke(Request $request, SemesterAttendanceRecapService $recapService)
    {
        $validated = $request->validate([
            'kelas_id' => ['required', 'integer', 'min:1'],
            'tahun_pelajaran' => ['required', 'string', 'max:20'],
            'semester' => ['required', 'in:1,2'],
        ]);

        $activeYear = TahunAjaran::query()->where('is_active', true)->first();
        $activeSemester = $activeYear
            ? Semester::query()
                ->where('tahun_ajaran_id', $activeYear->id)
                ->where('is_active', true)
                ->first()
            : null;
        $activeSemesterNumber = $activeSemester ? $this->semesterNumber($activeSemester) : null;

        if (
            ! $activeYear
            || ! $activeSemester
            || (string) $activeYear->nama_tahun !== $validated['tahun_pelajaran']
            || $activeSemesterNumber !== $validated['semester']
        ) {
            return response()->json([
                'message' => 'Rekap kehadiran hanya tersedia untuk semester aktif SIMADIS.',
            ], 422);
        }

        $kelas = Kelas::query()->find($validated['kelas_id']);
        if (! $kelas) {
            return response()->json(['message' => 'Kelas tidak ditemukan.'], 404);
        }

        $rows = $recapService->forClass(
            (int) $kelas->id,
            (int) $activeYear->id,
            (int) $activeSemester->id,
        );

        return response()->json([
            'kelas_id' => (int) $kelas->id,
            'periode' => [
                'tahun_pelajaran' => (string) $activeYear->nama_tahun,
                'semester' => $activeSemesterNumber,
            ],
            'data' => $rows->map(fn ($row) => [
                'nis' => $row->nis,
                'nisn' => $row->nisn,
                'nama' => $row->nama_siswa,
                'sakit' => (int) $row->sakit,
                'izin' => (int) $row->izin,
                'tk' => (int) $row->alpa,
            ])->values(),
        ]);
    }

    private function semesterNumber(Semester $semester): ?string
    {
        $name = mb_strtolower(trim((string) $semester->nama_semester));

        if (str_contains($name, '1') || str_contains($name, 'ganjil')) {
            return '1';
        }
        if (str_contains($name, '2') || str_contains($name, 'genap')) {
            return '2';
        }

        return null;
    }
}
