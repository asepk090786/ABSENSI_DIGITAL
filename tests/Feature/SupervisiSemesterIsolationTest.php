<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\JadwalKbm;
use App\Models\Kelas;
use App\Models\JamBelajar;
use App\Models\MataPelajaran;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Supervisi;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupervisiSemesterIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_supervisi_dashboard_only_shows_active_semester_and_excludes_unmapped_legacy_rows(): void
    {
        [$activeYear, $activeSemester] = $this->createSemester('2026/2027', 'Ganjil', true);
        [$oldYear, $oldSemester] = $this->createSemester('2025/2026', 'Genap', false);

        $this->createSupervisi($activeYear, $activeSemester, 'Guru Aktif');
        $this->createSupervisi($oldYear, $oldSemester, 'Guru Riwayat');
        $this->createSupervisi($activeYear, null, 'Data Belum Terpetakan');

        $admin = $this->createUserWithRole('Admin');

        $this->actingAs($admin)
            ->get(route('supervisi.dashboard'))
            ->assertOk()
            ->assertSee('Guru Aktif')
            ->assertDontSee('Guru Riwayat')
            ->assertSee('Data Belum Terpetakan')
            ->assertSee('belum terpetakan ke semester');

        $this->get(route('supervisi.laporan'))
            ->assertOk()
            ->assertSee('Guru Aktif')
            ->assertDontSee('Guru Riwayat')
            ->assertDontSee('Data Belum Terpetakan');
    }

    public function test_admin_can_select_historical_semester_for_read_only_supervisi_access(): void
    {
        [$activeYear] = $this->createSemester('2026/2027', 'Ganjil', true);
        [$oldYear, $oldSemester] = $this->createSemester('2025/2026', 'Genap', false);
        $historicalRecord = $this->createSupervisi($oldYear, $oldSemester, 'Guru Riwayat');
        $admin = $this->createUserWithRole('Admin');

        $this->actingAs($admin)
            ->from(route('supervisi.dashboard'))
            ->post(route('supervisi.semester.select'), ['semester_id' => $oldSemester->id])
            ->assertRedirect(route('supervisi.dashboard'));

        $this->get(route('supervisi.dashboard'))
            ->assertOk()
            ->assertSee('Guru Riwayat');

        $this->get(route('akademik.supervisi.show', $historicalRecord))
            ->assertOk();

        $this->put(route('akademik.supervisi.update', $historicalRecord), [])
            ->assertForbidden();
    }

    public function test_non_admin_cannot_select_a_historical_supervisi_semester(): void
    {
        $this->createSemester('2026/2027', 'Ganjil', true);
        [, $oldSemester] = $this->createSemester('2025/2026', 'Genap', false);
        $user = $this->createUserWithRole('Pengawas Pembina');

        $this->actingAs($user)
            ->post(route('supervisi.semester.select'), ['semester_id' => $oldSemester->id])
            ->assertForbidden();

        $this->assertFalse(session()->has('supervisi_selected_semester_id'));
    }

    public function test_new_supervisi_is_stamped_with_active_year_and_semester(): void
    {
        [$year, $semester] = $this->createSemester('2026/2027', 'Ganjil', true);
        $guru = Guru::create(['nama' => 'Guru Baru', 'nip' => 'GURU-BARU']);
        $kelas = Kelas::create([
            'nama_kelas' => 'XII A',
            'kode_kelas' => 'XIIA',
            'tingkat_kelas' => 12,
        ]);
        $mataPelajaran = MataPelajaran::create([
            'kode_mapel' => 'BIO',
            'nama_mapel' => 'Biologi',
        ]);
        $jamBelajar = JamBelajar::create([
            'hari' => 'Selasa',
            'urutan' => 1,
            'jam_mulai' => '07:00:00',
            'jam_selesai' => '07:45:00',
            'jenis' => 'KBM',
        ]);
        $jadwal = JadwalKbm::create([
            'kelas_id' => $kelas->id,
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mataPelajaran->id,
            'jam_belajar_id' => $jamBelajar->id,
            'hari' => 'Selasa',
            'jam_ke' => 1,
            'tahun_ajaran_id' => $year->id,
            'semester_id' => $semester->id,
        ]);

        $this->actingAs($this->createUserWithRole('Admin'))
            ->post(route('akademik.supervisi.store'), [
                'guru_id' => $guru->id,
                'tanggal' => '2026-09-01',
                'jadwal_kbm_id' => $jadwal->id,
            ])
            ->assertRedirect(route('akademik.supervisi'));

        $this->assertDatabaseHas('supervisi', [
            'guru_id' => $guru->id,
            'tahun_ajaran_id' => $year->id,
            'semester_id' => $semester->id,
            'jadwal_kbm_id' => $jadwal->id,
        ]);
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
            'is_active' => $active,
        ]);

        return [$year, $semester];
    }

    private function createSupervisi(TahunAjaran $year, ?Semester $semester, string $teacherName): Supervisi
    {
        $guru = Guru::create([
            'nama' => $teacherName,
            'nip' => str_replace(' ', '', $teacherName),
        ]);
        $kelas = Kelas::create([
            'nama_kelas' => 'Kelas '.$teacherName,
            'kode_kelas' => strtoupper(substr(md5($teacherName), 0, 6)),
            'tingkat_kelas' => 12,
        ]);
        $mataPelajaran = MataPelajaran::create([
            'kode_mapel' => strtoupper(substr(md5($teacherName), 0, 6)),
            'nama_mapel' => 'Mapel '.$teacherName,
        ]);

        if (! $semester) {
            return Supervisi::create([
                'guru_id' => $guru->id,
                'mata_pelajaran_id' => $mataPelajaran->id,
                'kelas_id' => $kelas->id,
                'tanggal' => '2026-09-01',
                'jam_ke' => 1,
                'keterangan' => null,
            ]);
        }

        return Supervisi::create([
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mataPelajaran->id,
            'kelas_id' => $kelas->id,
            'tahun_ajaran_id' => $year->id,
            'semester_id' => $semester->id,
            'tanggal' => '2026-09-01',
            'jam_ke' => 1,
            'keterangan' => null,
        ]);
    }

    private function createUserWithRole(string $roleName): User
    {
        $role = Role::create(['role_name' => $roleName]);

        return User::factory()->create(['role_id' => $role->id]);
    }
}
