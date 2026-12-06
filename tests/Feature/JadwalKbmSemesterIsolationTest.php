<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\JadwalKbm;
use App\Models\Kelas;
use App\Models\JamBelajar;
use App\Models\MataPelajaran;
use App\Models\Role;
use App\Models\Semester;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JadwalKbmSemesterIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_schedule_ajax_returns_only_active_semester_and_fails_closed_without_one(): void
    {
        [$activeYear, $activeSemester] = $this->createSemester('2026/2027', 'Ganjil', true);
        [$oldYear, $oldSemester] = $this->createSemester('2025/2026', 'Genap', false);
        [$kelas, $activeSchedule] = $this->createSchedule($activeYear, $activeSemester);
        $oldSchedule = $this->createSchedule($oldYear, $oldSemester, $kelas)[1];

        $this->actingAs($this->createAdmin())
            ->getJson(route('jadwal-kbm.get-by-kelas', $kelas->id))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $activeSchedule->id)
            ->assertJsonMissing(['id' => $oldSchedule->id]);

        $activeYear->update(['is_active' => false]);
        $activeSemester->update(['is_active' => false]);

        $this->getJson(route('jadwal-kbm.get-by-kelas', $kelas->id))
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_schedule_store_rejects_missing_active_semester(): void
    {
        $kelas = $this->createKelas();
        $guru = $this->createGuru('Guru Tanpa Semester');
        $mataPelajaran = $this->createMataPelajaran('MAPEL-TANPA-SEMESTER');
        $jamBelajar = $this->createJamBelajar();

        $this->actingAs($this->createAdmin())
            ->from(route('jadwal-kbm.index'))
            ->post(route('jadwal-kbm.store'), [
                'kelas_id' => $kelas->id,
                'jadwal' => [[
                    'guru_id' => $guru->id,
                    'mata_pelajaran_id' => $mataPelajaran->id,
                    'jam_belajar_id' => $jamBelajar->id,
                    'hari' => 'Senin',
                    'jam_ke' => 1,
                ]],
            ])
            ->assertRedirect(route('jadwal-kbm.index'))
            ->assertSessionHas('error', 'Tahun ajaran dan semester aktif harus tersedia sebelum jadwal disimpan.');

        $this->assertDatabaseCount('jadwal_kbm', 0);
    }

    public function test_delete_all_removes_only_active_semester_schedules(): void
    {
        [$activeYear, $activeSemester] = $this->createSemester('2026/2027', 'Ganjil', true);
        [$oldYear, $oldSemester] = $this->createSemester('2025/2026', 'Genap', false);
        [, $activeSchedule] = $this->createSchedule($activeYear, $activeSemester);
        [, $oldSchedule] = $this->createSchedule($oldYear, $oldSemester);

        $this->actingAs($this->createAdmin())
            ->delete(route('jadwal-kbm.destroy-all'))
            ->assertRedirect(route('jadwal-kbm.index'));

        $this->assertDatabaseMissing('jadwal_kbm', ['id' => $activeSchedule->id]);
        $this->assertDatabaseHas('jadwal_kbm', ['id' => $oldSchedule->id]);
    }

    public function test_historical_schedule_cannot_be_updated_or_deleted_through_direct_routes(): void
    {
        [$activeYear, $activeSemester] = $this->createSemester('2026/2027', 'Ganjil', true);
        [$oldYear, $oldSemester] = $this->createSemester('2025/2026', 'Genap', false);
        $this->createSemesterSchedule($activeYear, $activeSemester);
        [, $historicalSchedule] = $this->createSchedule($oldYear, $oldSemester);
        $guru = $this->createGuru('Guru Update');
        $mataPelajaran = $this->createMataPelajaran('MAPEL-UPDATE');
        $jamBelajar = $this->createJamBelajar();

        $this->actingAs($this->createAdmin())
            ->putJson(route('jadwal-kbm.update', $historicalSchedule->id), [
                'guru_id' => $guru->id,
                'mata_pelajaran_id' => $mataPelajaran->id,
                'jam_belajar_id' => $jamBelajar->id,
            ])
            ->assertNotFound();

        $this->deleteJson(route('jadwal-kbm.destroy', $historicalSchedule->id))
            ->assertNotFound();

        $this->assertDatabaseHas('jadwal_kbm', ['id' => $historicalSchedule->id]);
    }

    public function test_agenda_class_quick_access_uses_only_the_active_semester(): void
    {
        [$activeYear, $activeSemester] = $this->createSemester('2026/2027', 'Ganjil', true);
        [$oldYear, $oldSemester] = $this->createSemester('2025/2026', 'Genap', false);
        $activeGuru = $this->createGuru('Guru Aktif Agenda');
        $oldGuru = $this->createGuru('Guru Riwayat Agenda');
        $this->createScheduleForGuru($activeYear, $activeSemester, $activeGuru);
        $this->createScheduleForGuru($oldYear, $oldSemester, $oldGuru);

        $this->actingAs($this->createAdmin())
            ->get(route('agenda_kelas.index'))
            ->assertOk()
            ->assertViewHas('guruQuickAccess', function ($guruQuickAccess) use ($activeGuru, $oldGuru) {
                $guruIds = $guruQuickAccess->pluck('id')->all();

                return in_array($activeGuru->id, $guruIds, true)
                    && ! in_array($oldGuru->id, $guruIds, true);
            });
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

    private function createSchedule(TahunAjaran $year, Semester $semester, ?Kelas $kelas = null): array
    {
        $kelas ??= $this->createKelas();

        return [$kelas, $this->createSemesterSchedule($year, $semester, $kelas)];
    }

    private function createSemesterSchedule(TahunAjaran $year, Semester $semester, ?Kelas $kelas = null): JadwalKbm
    {
        $kelas ??= $this->createKelas();

        return JadwalKbm::create([
            'kelas_id' => $kelas->id,
            'guru_id' => $this->createGuru('Guru Jadwal')->id,
            'mata_pelajaran_id' => $this->createMataPelajaran('MAPEL-' . uniqid())->id,
            'jam_belajar_id' => $this->createJamBelajar()->id,
            'hari' => 'Senin',
            'jam_ke' => 1,
            'tahun_ajaran_id' => $year->id,
            'semester_id' => $semester->id,
        ]);
    }

    private function createScheduleForGuru(TahunAjaran $year, Semester $semester, Guru $guru): JadwalKbm
    {
        return JadwalKbm::create([
            'kelas_id' => $this->createKelas()->id,
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $this->createMataPelajaran('MAPEL-' . uniqid())->id,
            'jam_belajar_id' => $this->createJamBelajar()->id,
            'hari' => 'Senin',
            'jam_ke' => 1,
            'tahun_ajaran_id' => $year->id,
            'semester_id' => $semester->id,
        ]);
    }

    private function createKelas(): Kelas
    {
        return Kelas::create([
            'nama_kelas' => 'Kelas ' . uniqid(),
            'kode_kelas' => strtoupper(substr(md5(uniqid()), 0, 6)),
            'tingkat_kelas' => 12,
        ]);
    }

    private function createGuru(string $name): Guru
    {
        return Guru::create([
            'nama' => $name,
            'nip' => str_replace(' ', '', $name) . uniqid(),
        ]);
    }

    private function createMataPelajaran(string $code): MataPelajaran
    {
        return MataPelajaran::create([
            'kode_mapel' => $code,
            'nama_mapel' => 'Mapel ' . $code,
        ]);
    }

    private function createJamBelajar(): JamBelajar
    {
        return JamBelajar::create([
            'hari' => 'Senin',
            'urutan' => 1,
            'jam_mulai' => '07:00:00',
            'jam_selesai' => '07:45:00',
            'jenis' => 'KBM',
        ]);
    }

    private function createAdmin(): User
    {
        $role = Role::create(['role_name' => 'Admin']);

        return User::factory()->create(['role_id' => $role->id]);
    }
}
