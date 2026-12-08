<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Guru;
use App\Models\JadwalKbm;
use App\Models\Kelas;
use App\Models\Ekstrakurikuler;
use App\Models\MataPelajaran;
use App\Models\Siswa;
use App\Models\User;
use App\Models\TahunAjaran;
use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class MasterDataController extends Controller
{
    public function index(Request $request)
    {
        $rolesTableAvailable = Schema::hasTable('roles');
        $roleUserTableAvailable = Schema::hasTable('role_user');
        $roleDataAvailable = $rolesTableAvailable && $roleUserTableAvailable;

        if (! $roleDataAvailable) {
            Log::warning('SIMADIS master-data role data omitted because role tables are unavailable.', [
                'roles_table_available' => $rolesTableAvailable,
                'role_user_table_available' => $roleUserTableAvailable,
            ]);
        }

        $activeYear = TahunAjaran::where('is_active', true)->first();
        $activeSemester = $activeYear
            ? Semester::where('tahun_ajaran_id', $activeYear->id)->where('is_active', true)->first()
            : null;
        $requestedYear = trim((string) $request->query('tahun_pelajaran', ''));
        $requestedSemester = trim((string) $request->query('semester', ''));

        if (($requestedYear === '') !== ($requestedSemester === '')) {
            return response()->json([
                'message' => 'Tahun pelajaran dan semester harus diminta bersama.',
            ], 422);
        }

        $selectedYear = $activeYear;
        $selectedSemester = $activeSemester;
        if ($requestedYear !== '') {
            if (! in_array($requestedSemester, ['1', '2'], true)) {
                return response()->json(['message' => 'Semester harus bernilai 1 atau 2.'], 422);
            }

            $selectedYear = TahunAjaran::where('nama_tahun', $requestedYear)->first();
            if (! $selectedYear) {
                return response()->json(['message' => 'Tahun pelajaran yang diminta tidak ditemukan.'], 422);
            }

            $selectedSemester = Semester::where('tahun_ajaran_id', $selectedYear->id)
                ->get()
                ->first(fn (Semester $semester) => $this->semesterNumber($semester) === $requestedSemester);
            if (! $selectedSemester) {
                return response()->json(['message' => 'Semester yang diminta tidak ditemukan pada tahun pelajaran tersebut.'], 422);
            }
        }

        $teachers = Guru::with('user:id,name,username,email,foto,status_foto,guru_id,is_active')
            ->orderBy('nama')
            ->get();

        $students = Siswa::with([
            'kelas:id,nama_kelas,kode_kelas,wali_kelas_id',
            'user:id,name,username,email,foto,status_foto,siswa_id,is_active',
        ])->where('status_aktif', true)->orderBy('nama')->get();

        $periodAssignments = $selectedYear && $selectedSemester
            ? JadwalKbm::with([
                'kelas:id,nama_kelas,kode_kelas,tingkat_kelas,jurusan',
                'guru.user:id,name,username,email,foto,status_foto,guru_id,is_active',
                'mataPelajaran:id,kode_mapel,nama_mapel,kategori',
            ])
                ->where('tahun_ajaran_id', $selectedYear->id)
                ->where('semester_id', $selectedSemester->id)
                ->orderBy('id')
                ->get()
            : collect();
        $learningAssignments = $periodAssignments
            ->groupBy(fn (JadwalKbm $jadwal) => implode(':', [
                $jadwal->kelas_id,
                $jadwal->mata_pelajaran_id,
                $jadwal->guru_id,
            ]))
            ->map(function ($scheduleRows) use ($roleDataAvailable) {
                /** @var JadwalKbm $jadwal */
                $jadwal = $scheduleRows->first();

                return [
                    'kelas' => $jadwal->kelas ? [
                        'id' => $jadwal->kelas->id,
                        'nama_kelas' => $jadwal->kelas->nama_kelas,
                        'kode_kelas' => $jadwal->kelas->kode_kelas,
                        'tingkat_kelas' => $jadwal->kelas->tingkat_kelas,
                        'jurusan' => $jadwal->kelas->jurusan,
                    ] : null,
                    'guru' => $jadwal->guru ? $this->teacherPayload($jadwal->guru, $roleDataAvailable) : null,
                    'mata_pelajaran' => $jadwal->mataPelajaran ? [
                        'id' => $jadwal->mataPelajaran->id,
                        'kode_mapel' => $jadwal->mataPelajaran->kode_mapel,
                        'nama_mapel' => $jadwal->mataPelajaran->nama_mapel,
                        'kategori' => $jadwal->mataPelajaran->kategori,
                    ] : null,
                    'is_active' => true,
                    'jadwal_kbm_ids' => $scheduleRows->pluck('id')->values(),
                ];
            })
            ->values();
        $scheduledClassIds = $periodAssignments->pluck('kelas_id')->filter()->unique()->values()->all();

        $classes = Kelas::with([
            'waliKelas.user:id,name,username,email,foto,status_foto,guru_id,is_active',
        ])
            ->where(function ($query) use ($scheduledClassIds) {
                $query->whereHas('siswa', fn ($students) => $students->where('status_aktif', true))
                    ->orWhereIn('id', $scheduledClassIds);
            })
            ->orderBy('nama_kelas')
            ->get();

        $usersQuery = User::query();
        if ($roleDataAvailable) {
            $usersQuery->with(['role:id,role_name', 'roles:id,role_name']);
        }
        $users = $usersQuery->orderBy('name')->get();

        $extracurriculars = Ekstrakurikuler::with([
            'guru:id,nama,nip',
            'anggota' => fn ($query) => $query
                ->where('status_pendaftaran', 'diterima')
                ->whereHas('siswa', fn ($students) => $students->where('status_aktif', true))
                ->with('siswa:id,nis,nisn')
                ->orderBy('id'),
        ])
            ->orderBy('nama')
            ->get();

        return response()->json([
            'message' => 'Master data berhasil diambil.',
            'password_included' => false,
            'role_data_available' => $roleDataAvailable,
            'periode_aktif' => $this->periodPayload($activeYear, $activeSemester),
            'periode' => $this->periodPayload($selectedYear, $selectedSemester),
            'mata_pelajaran' => MataPelajaran::orderBy('nama_mapel')->get(),
            'pembelajaran' => $learningAssignments,
            'guru' => $teachers->map(fn (Guru $guru) => $this->teacherPayload($guru, $roleDataAvailable))->values(),
            'siswa' => $students->map(fn (Siswa $siswa) => [
                'id' => $siswa->id,
                'nis' => $siswa->nis,
                'nisn' => $siswa->nisn,
                'nama' => $siswa->nama,
                'jenis_kelamin' => $siswa->jenis_kelamin,
                'email' => $siswa->email,
                'status_aktif' => (bool) $siswa->status_aktif,
                'jabatan_kelas' => $siswa->jabatan_kelas,
                'kelas_id' => $siswa->kelas_id,
                'kelas' => $siswa->kelas ? [
                    'id' => $siswa->kelas->id,
                    'nama_kelas' => $siswa->kelas->nama_kelas,
                    'kode_kelas' => $siswa->kelas->kode_kelas,
                ] : null,
                'user' => $siswa->user ? $this->userPayload($siswa->user, $roleDataAvailable) : null,
            ])->values(),
            'users' => $users->map(fn (User $user) => $this->userPayload($user, $roleDataAvailable))->values(),
            'ekstrakurikuler' => $extracurriculars->map(fn (Ekstrakurikuler $item) => [
                'id' => $item->id,
                'nama' => $item->nama,
                'status' => $item->status,
                'guru' => $item->guru ? [
                    'nama' => $item->guru->nama,
                    'nip' => $item->guru->nip,
                ] : null,
                'anggota' => $item->anggota->map(fn ($member) => [
                    'id' => $member->id,
                    'siswa' => $member->siswa ? [
                        'id' => $member->siswa->id,
                        'nis' => $member->siswa->nis,
                        'nisn' => $member->siswa->nisn,
                    ] : null,
                ])->values(),
            ])->values(),
            'kelas' => $classes->map(fn (Kelas $kelas) => [
                'id' => $kelas->id,
                'nama_kelas' => $kelas->nama_kelas,
                'kode_kelas' => $kelas->kode_kelas,
                'tingkat_kelas' => $kelas->tingkat_kelas,
                'jurusan' => $kelas->jurusan,
                'is_active' => true,
                'wali_kelas_id' => $kelas->wali_kelas_id,
                'wali_kelas' => $kelas->waliKelas ? $this->teacherPayload($kelas->waliKelas, $roleDataAvailable) : null,
                'guru' => $learningAssignments
                    ->filter(fn ($assignment) => (int) data_get($assignment, 'kelas.id') === (int) $kelas->id)
                    ->map(fn ($assignment) => [
                        'id' => data_get($assignment, 'guru.id'),
                        'nama' => data_get($assignment, 'guru.nama'),
                        'nip' => data_get($assignment, 'guru.nip'),
                        'user' => data_get($assignment, 'guru.user'),
                        'mata_pelajaran' => $assignment['mata_pelajaran'],
                        'is_active' => $assignment['is_active'],
                        'jadwal_kbm_ids' => $assignment['jadwal_kbm_ids'],
                    ])
                    ->values(),
            ])->values(),
        ]);
    }

    private function periodPayload(?TahunAjaran $year, ?Semester $semester): ?array
    {
        $semesterNumber = $semester ? $this->semesterNumber($semester) : null;
        if (! $year || ! $semester || $semesterNumber === null) {
            return null;
        }

        return [
            'tahun_pelajaran' => $year->nama_tahun,
            'semester' => $semesterNumber,
            'semester_label' => $semester->nama_semester,
            'tahun_ajaran_id' => (string) $year->id,
            'semester_id' => (string) $semester->id,
        ];
    }

    private function semesterNumber(Semester $semester): ?string
    {
        $name = mb_strtolower($semester->nama_semester);

        return str_contains($name, '1') ? '1' : (str_contains($name, '2') ? '2' : null);
    }

    private function teacherPayload(Guru $guru, bool $roleDataAvailable): array
    {
        $userPayload = $guru->user ? $this->userPayload($guru->user, $roleDataAvailable) : null;
        if ($userPayload !== null) {
            $userPayload['username'] = trim((string) $guru->nip) !== ''
                ? trim((string) $guru->nip)
                : $userPayload['username'];
        }

        return [
            'id' => $guru->id,
            'nama' => $guru->nama,
            'nip' => $guru->nip,
            'email' => $guru->email,
            'telepon' => $guru->telepon,
            'alamat' => $guru->alamat,
            'jenis_kelamin' => $guru->jenis_kelamin,
            'is_active' => (bool) $guru->is_active,
            'foto' => $this->fotoUrl($guru->foto),
            'user' => $userPayload,
        ];
    }

    private function userPayload(User $user, bool $roleDataAvailable): array
    {
        $payload = [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'foto' => $this->fotoUrl($user->foto),
            'password_configured' => ! empty($user->password),
            'guru_id' => $user->guru_id,
            'siswa_id' => $user->siswa_id,
            'is_active' => (bool) $user->is_active,
        ];

        if ($roleDataAvailable) {
            $payload['role'] = $user->role?->role_name;
            $payload['roles'] = $user->roleNames();
        }

        return $payload;
    }

    private function fotoUrl(?string $foto): ?string
    {
        return $foto ? (str_contains($foto, '://') ? $foto : Storage::disk('public')->url($foto)) : null;
    }
}