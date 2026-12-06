<?php

namespace Tests\Feature;

use App\Models\AgendaGuru;
use App\Models\AgendaKelas;
use App\Models\Guru;
use App\Models\Kelas;
use App\Models\JamBelajar;
use App\Models\Role;
use App\Models\Semester;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgendaDirectSemesterIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_historical_agenda_kelas_cannot_be_read_or_mutated_by_direct_routes(): void
    {
        $this->createSemester('2026/2027', 'Ganjil', true);
        [$oldYear, $oldSemester] = $this->createSemester('2025/2026', 'Genap', false);
        $guru = Guru::create(['nama' => 'Guru Agenda Lama', 'nip' => 'GURU-AGENDA-LAMA']);
        $kelas = Kelas::create([
            'nama_kelas' => 'X Lama',
            'kode_kelas' => 'XLAMA',
            'tingkat_kelas' => 10,
        ]);
        $jamBelajar = $this->createJamBelajar();
        $agenda = AgendaKelas::create([
            'kelas_id' => $kelas->id,
            'guru_id' => $guru->id,
            'jam_belajar_id' => $jamBelajar->id,
            'tanggal' => '2025-03-10',
            'kegiatan' => 'Agenda historis',
            'jenis_kegiatan' => 'kbm',
            'tahun_ajaran_id' => $oldYear->id,
            'semester_id' => $oldSemester->id,
        ]);

        $this->actingAs($this->createAdmin())
            ->get(route('agenda_kelas.show', $agenda->id))
            ->assertNotFound();

        $this->get(route('agenda_kelas.edit', $agenda->id))->assertNotFound();
        $this->post(route('agenda_kelas.store'), ['agenda_id' => $agenda->id])->assertNotFound();
        $this->put(route('agenda_kelas.update', $agenda->id), [])->assertNotFound();
        $this->delete(route('agenda_kelas.destroy', $agenda->id))->assertNotFound();
        $this->post(route('agenda_kelas.pembelajaran-daring.update', $agenda->id), [])->assertNotFound();

        $this->assertDatabaseHas('agenda_kelas', [
            'id' => $agenda->id,
            'kegiatan' => 'Agenda historis',
            'tahun_ajaran_id' => $oldYear->id,
            'semester_id' => $oldSemester->id,
        ]);
    }

    public function test_historical_agenda_guru_cannot_be_edited_or_deleted_by_direct_routes(): void
    {
        $this->createSemester('2026/2027', 'Ganjil', true);
        [$oldYear, $oldSemester] = $this->createSemester('2025/2026', 'Genap', false);
        $guru = Guru::create(['nama' => 'Guru Agenda Guru Lama', 'nip' => 'GURU-AGENDA-GURU-LAMA']);
        $jamBelajar = $this->createJamBelajar();
        $user = User::factory()->create([
            'guru_id' => $guru->id,
            'is_active' => true,
        ]);
        $agenda = AgendaGuru::create([
            'guru_id' => $guru->id,
            'jam_belajar_id' => $jamBelajar->id,
            'tanggal' => '2025-03-10',
            'kegiatan' => 'Agenda guru historis',
            'tahun_ajaran_id' => $oldYear->id,
            'semester_id' => $oldSemester->id,
        ]);

        $this->actingAs($user)
            ->get(route('agenda_guru.edit', $agenda->id))
            ->assertNotFound();

        $this->put(route('agenda_guru.update', $agenda->id), [])->assertNotFound();
        $this->delete(route('agenda_guru.destroy', $agenda->id))->assertNotFound();

        $this->assertDatabaseHas('agenda_guru', [
            'id' => $agenda->id,
            'kegiatan' => 'Agenda guru historis',
            'tahun_ajaran_id' => $oldYear->id,
            'semester_id' => $oldSemester->id,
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
