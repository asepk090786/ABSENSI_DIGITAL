<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Services\SettingsManager;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PiketPelanggaranSemesterIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_rejects_dates_outside_the_active_semester(): void
    {
        [$year, $semester] = $this->createActiveSemester();
        $semesterStart = Carbon::parse($semester->tanggal_mulai);
        Semester::create([
            'tahun_ajaran_id' => $year->id,
            'nama_semester' => 'Semester berikutnya',
            'tanggal_mulai' => $semesterStart->copy()->addMonth()->toDateString(),
            'is_active' => false,
        ]);
        $user = $this->createPiketUser();

        $this->actingAs($user)
            ->get(route('piket.pelanggaran.index', [
                'tanggal' => $semesterStart->copy()->subDay()->toDateString(),
            ]))
            ->assertStatus(422);

        $this->get(route('piket.pelanggaran.index', [
            'tanggal' => $semesterStart->copy()->addMonth()->toDateString(),
        ]))->assertStatus(422);
    }

    public function test_store_rejects_a_date_before_the_active_semester(): void
    {
        [, $semester] = $this->createActiveSemester();
        $user = $this->createPiketUser();
        $kelas = Kelas::create(['nama_kelas' => 'Kelas Piket Batas Periode']);
        $siswa = Siswa::create(['nama' => 'Siswa Piket Batas Periode', 'kelas_id' => $kelas->id]);

        $this->actingAs($user)
            ->post(route('piket.pelanggaran.store'), [
                'kelas_id' => $kelas->id,
                'tanggal' => Carbon::parse($semester->tanggal_mulai)->subDay()->toDateString(),
                'status' => [$siswa->id => 'hadir'],
            ])
            ->assertStatus(422);

        $this->assertDatabaseCount('pelanggaran_siswa', 0);
        $this->assertDatabaseCount('absensi_kelas', 0);
    }

    public function test_past_date_setting_blocks_a_date_inside_the_active_semester(): void
    {
        $this->createActiveSemester();
        $user = $this->createPiketUser();
        app(SettingsManager::class)->set('attendance.block_past_dates_for_guru_piket', true);

        $this->actingAs($user)
            ->get(route('piket.pelanggaran.index', [
                'tanggal' => Carbon::today()->subDay()->toDateString(),
            ]))
            ->assertForbidden();
    }

    public function test_index_validates_the_requested_date_before_using_it(): void
    {
        $this->createActiveSemester();
        $user = $this->createPiketUser();

        $this->actingAs($user)
            ->from(route('piket.pelanggaran.index'))
            ->get(route('piket.pelanggaran.index', ['tanggal' => 'not-a-date']))
            ->assertRedirect(route('piket.pelanggaran.index'))
            ->assertSessionHasErrors('tanggal');
    }

    public function test_index_fails_closed_when_active_semester_start_is_not_configured(): void
    {
        $year = TahunAjaran::create([
            'nama_tahun' => now()->year . '/' . (now()->year + 1),
            'is_active' => true,
        ]);
        Semester::create([
            'tahun_ajaran_id' => $year->id,
            'nama_semester' => 'Semester tanpa tanggal mulai',
            'is_active' => true,
        ]);

        $this->actingAs($this->createPiketUser())
            ->get(route('piket.pelanggaran.index'))
            ->assertStatus(422);
    }

    private function createActiveSemester(): array
    {
        $year = TahunAjaran::create([
            'nama_tahun' => now()->year . '/' . (now()->year + 1),
            'is_active' => true,
        ]);
        $semester = Semester::create([
            'tahun_ajaran_id' => $year->id,
            'nama_semester' => 'Semester 1 (Ganjil)',
            'tanggal_mulai' => Carbon::today()->subMonths(3)->toDateString(),
            'is_active' => true,
        ]);

        return [$year, $semester];
    }

    private function createPiketUser(): User
    {
        $guru = Guru::create([
            'nama' => 'Guru Piket Uji Periode',
            'nip' => 'GURU-PIKET-PERIODE-' . uniqid(),
            'hari_piket' => [now()->locale('id')->translatedFormat('l')],
        ]);

        return User::factory()->create(['guru_id' => $guru->id]);
    }
}
