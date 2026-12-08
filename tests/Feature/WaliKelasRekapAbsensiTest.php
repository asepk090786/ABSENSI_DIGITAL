<?php

namespace Tests\Feature;

use App\Models\AbsensiKelas;
use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WaliKelasRekapAbsensiTest extends TestCase
{
    use RefreshDatabase;

    public function test_rekap_absensi_wali_only_uses_active_semester_records(): void
    {
        [$activeYear, $activeSemester] = $this->createSemester('2026/2027', 'Ganjil', true);
        [$oldYear, $oldSemester] = $this->createSemester('2025/2026', 'Genap', false);

        $guru = Guru::create(['nama' => 'Wali Rekap', 'nip' => 'WALI-REKAP']);
        $kelas = Kelas::create([
            'nama_kelas' => 'X-IPA-1',
            'wali_kelas_id' => $guru->id,
        ]);
        $activeStudent = Siswa::create([
            'nama' => 'Siswa Aktif',
            'nis' => 'A-001',
            'kelas_id' => $kelas->id,
            'status_aktif' => 1,
        ]);
        $oldStudent = Siswa::create([
            'nama' => 'Siswa Lama',
            'nis' => 'A-002',
            'kelas_id' => $kelas->id,
            'status_aktif' => 1,
        ]);

        $activeAttendance = AbsensiKelas::create([
            'kelas_id' => $kelas->id,
            'guru_id' => $guru->id,
            'tanggal' => '2026-09-10',
            'tahun_ajaran_id' => $activeYear->id,
            'semester_id' => $activeSemester->id,
        ]);
        $oldAttendance = AbsensiKelas::create([
            'kelas_id' => $kelas->id,
            'guru_id' => $guru->id,
            'tanggal' => '2025-09-10',
            'tahun_ajaran_id' => $oldYear->id,
            'semester_id' => $oldSemester->id,
        ]);

        DB::table('absensi_siswa')->insert([
            'absensi_kelas_id' => $activeAttendance->id,
            'siswa_id' => $activeStudent->id,
            'status' => 'hadir',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('absensi_siswa')->insert([
            'absensi_kelas_id' => $oldAttendance->id,
            'siswa_id' => $oldStudent->id,
            'status' => 'alpa',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $role = Role::firstOrCreate(['role_name' => 'Wali Kelas']);
        $user = User::factory()->create([
            'guru_id' => $guru->id,
            'role_id' => $role->id,
        ]);

        $this->actingAs($user)
            ->get(route('wali_kelas.rekap_absensi', ['bulan' => 9, 'tahun' => 2026]))
            ->assertOk()
            ->assertSee('2026/2027')
            ->assertSee('Ganjil')
            ->assertSee('Siswa Aktif');
    }

    public function test_rekap_absensi_wali_fails_closed_without_matching_active_context(): void
    {
        $guru = Guru::create(['nama' => 'Wali Tanpa Konteks', 'nip' => 'WALI-NOKONTEX']);
        Kelas::create([
            'nama_kelas' => 'X-IPA-2',
            'wali_kelas_id' => $guru->id,
        ]);
        $role = Role::firstOrCreate(['role_name' => 'Wali Kelas']);
        $user = User::factory()->create([
            'guru_id' => $guru->id,
            'role_id' => $role->id,
        ]);

        $this->actingAs($user)
            ->get(route('wali_kelas.rekap_absensi'))
            ->assertStatus(422);
    }

    private function createSemester(string $yearName, string $semesterName, bool $active): array
    {
        $year = TahunAjaran::create([
            'nama_tahun' => $yearName,
            'is_active' => $active,
        ]);
        $semester = Semester::create([
            'tahun_ajaran_id' => $year->id,
            'nama_semester' => $semesterName,
            'tanggal_mulai' => $active ? '2026-07-13' : null,
            'is_active' => $active,
        ]);

        return [$year, $semester];
    }
}
