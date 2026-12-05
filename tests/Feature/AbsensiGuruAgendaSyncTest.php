<?php

namespace Tests\Feature;

use App\Models\AbsensiGuru;
use App\Models\AgendaKelas;
use App\Models\Guru;
use App\Models\JadwalKbm;
use App\Models\JamBelajar;
use App\Models\MataPelajaran;
use App\Models\Kelas;
use App\Models\Role;
use App\Models\Semester;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Http\Middleware\VerifyCsrfToken;
use Tests\TestCase;

class AbsensiGuruAgendaSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
    }

    private function createUserWithRole(string $roleName): User
    {
        $role = Role::firstOrCreate(['role_name' => $roleName]);

        return User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
    }

    public function test_sakit_fills_locked_agenda_and_reverting_status_removes_it(): void
    {
        $admin = $this->createUserWithRole('Admin');
        $guru = Guru::create(['nama' => 'Guru Agenda']);
        $tanggal = '2026-10-26'; // Senin
        $kelas = Kelas::create(['nama_kelas' => 'X A', 'kode_kelas' => '10A', 'tingkat_kelas' => 'X']);
        $jam = JamBelajar::create(['hari' => 'Senin', 'urutan' => 1, 'jam_mulai' => '07:00', 'jam_selesai' => '08:00']);
        $tahun = TahunAjaran::create(['nama_tahun' => '2026/2027', 'is_active' => true]);
        $semester = Semester::create(['tahun_ajaran_id' => $tahun->id, 'nama_semester' => 'Ganjil', 'is_active' => true]);
        $mapel = MataPelajaran::create(['kode_mapel' => 'MTK', 'nama_mapel' => 'Matematika', 'kategori' => 'Umum']);
        JadwalKbm::create([
            'guru_id' => $guru->id,
            'kelas_id' => $kelas->id,
            'mata_pelajaran_id' => $mapel->id,
            'jam_belajar_id' => $jam->id,
            'jam_ke' => 1,
            'hari' => 'Senin',
            'tahun_ajaran_id' => $tahun->id,
            'semester_id' => $semester->id,
        ]);

        $this->actingAs($admin)->post(route('admin.absensi_guru.store'), [
            'tanggal' => $tanggal,
            'guru_id' => $guru->id,
            'status' => 'sakit',
            'keterangan' => 'Demam',
            'bukti' => null,
        ]);

        $this->assertDatabaseHas('agenda_kelas', [
            'guru_id' => $guru->id,
            'kelas_id' => $kelas->id,
            'jam_belajar_id' => $jam->id,
            'dikunci_absensi_guru' => true,
            'kegiatan' => 'Demam',
        ]);

        $agenda = AgendaKelas::where('guru_id', $guru->id)->firstOrFail();
        $teacher = User::factory()->create(['guru_id' => $guru->id, 'is_active' => true]);
        $this->actingAs($teacher)
            ->delete(route('agenda_kelas.destroy', $agenda->id))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('agenda_kelas', ['id' => $agenda->id]);

        $this->actingAs($admin)->post(route('admin.absensi_guru.store'), [
            'tanggal' => $tanggal,
            'guru_id' => $guru->id,
            'status' => 'hadir',
        ]);

        $this->assertDatabaseMissing('agenda_kelas', ['id' => $agenda->id]);
    }

    public function test_locked_slot_cannot_be_filled_by_teacher_with_other_agenda_type(): void
    {
        $guru = Guru::create(['nama' => 'Guru Terkunci Jenis Lain']);
        $teacher = User::factory()->create(['guru_id' => $guru->id, 'is_active' => true]);
        $tanggal = '2026-10-26';
        $kelas = Kelas::create(['nama_kelas' => 'X B', 'kode_kelas' => '10B', 'tingkat_kelas' => 'X']);
        $jam = JamBelajar::create(['hari' => 'Senin', 'urutan' => 1, 'jam_mulai' => '07:00', 'jam_selesai' => '08:00']);
        $tahun = TahunAjaran::create(['nama_tahun' => '2026/2027', 'is_active' => true]);
        $semester = Semester::create(['tahun_ajaran_id' => $tahun->id, 'nama_semester' => 'Ganjil', 'is_active' => true]);
        AgendaKelas::create([
            'kelas_id' => $kelas->id,
            'guru_id' => $guru->id,
            'jam_belajar_id' => $jam->id,
            'tanggal' => $tanggal,
            'tahun_ajaran_id' => $tahun->id,
            'semester_id' => $semester->id,
            'jenis_kegiatan' => 'kbm',
            'kegiatan' => 'Demam',
            'dikunci_absensi_guru' => true,
        ]);

        $this->actingAs($teacher)->post(route('agenda_kelas.store'), [
            'jenis_kegiatan' => 'pengembangan_diri',
            'kelas_id' => $kelas->id,
            'guru_id' => $guru->id,
            'jam_belajar_id' => $jam->id,
            'tanggal' => $tanggal,
            'kegiatan' => 'Kegiatan lain',
        ])->assertSessionHasErrors();

        $this->assertSame(1, AgendaKelas::where('guru_id', $guru->id)->count());
        $this->assertDatabaseMissing('agenda_kelas', ['kegiatan' => 'Kegiatan lain']);
    }

    public function test_agenda_form_is_locked_and_filled_when_teacher_is_sick_today(): void
    {
        $guru = Guru::create(['nama' => 'Guru Sakit Form']);
        $teacher = User::factory()->create(['guru_id' => $guru->id, 'is_active' => true]);
        $tanggal = '2026-10-26';
        $kelas = Kelas::create(['nama_kelas' => 'X C', 'kode_kelas' => '10C', 'tingkat_kelas' => 'X']);
        $mapel = MataPelajaran::create(['kode_mapel' => 'IPA', 'nama_mapel' => 'IPA', 'kategori' => 'Umum']);
        $jam = JamBelajar::create(['hari' => 'Senin', 'urutan' => 1, 'jam_mulai' => '07:00', 'jam_selesai' => '08:00']);
        $tahun = TahunAjaran::create(['nama_tahun' => '2026/2027', 'is_active' => true]);
        $semester = Semester::create(['tahun_ajaran_id' => $tahun->id, 'nama_semester' => 'Ganjil', 'is_active' => true]);
        JadwalKbm::create([
            'guru_id' => $guru->id,
            'kelas_id' => $kelas->id,
            'mata_pelajaran_id' => $mapel->id,
            'jam_belajar_id' => $jam->id,
            'jam_ke' => 1,
            'hari' => 'Senin',
            'tahun_ajaran_id' => $tahun->id,
            'semester_id' => $semester->id,
        ]);
        AbsensiGuru::create([
            'guru_id' => $guru->id,
            'tanggal' => $tanggal,
            'status' => 'sakit',
            'keterangan' => 'Sakit demam',
            'tahun_ajaran_id' => $tahun->id,
            'semester_id' => $semester->id,
        ]);

        $this->assertDatabaseMissing('agenda_kelas', ['guru_id' => $guru->id]);

        $this->actingAs($teacher)
            ->get(route('agenda_kelas.create', ['tanggal' => $tanggal, 'guru_id' => $guru->id]))
            ->assertOk()
            ->assertSee('Sakit')
            ->assertSee('isTeacherAgendaLocked = false || true', false);

        $this->assertDatabaseHas('agenda_kelas', [
            'guru_id' => $guru->id,
            'kelas_id' => $kelas->id,
            'kegiatan' => 'Sakit demam',
            'dikunci_absensi_guru' => true,
        ]);
    }
}
