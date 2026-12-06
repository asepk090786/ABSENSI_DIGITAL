<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\EkskulAnggota;
use App\Models\Ekstrakurikuler;
use App\Models\Guru;
use App\Models\JadwalKbm;
use App\Models\JamBelajar;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\TugasGuru;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class SimadisMasterDataApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_master_data_when_role_tables_are_missing(): void
    {
        $apiKey = Str::random(48);
        ApiKey::create([
            'name' => 'Master data test',
            'key_prefix' => substr($apiKey, 0, 12),
            'key_hash' => hash('sha256', $apiKey),
        ]);
        $user = User::factory()->create();

        Schema::shouldReceive('hasTable')->with('roles')->once()->andReturnFalse();
        Schema::shouldReceive('hasTable')->with('role_user')->once()->andReturnFalse();
        Log::shouldReceive('warning')->once()->with(
            'SIMADIS master-data role data omitted because role tables are unavailable.',
            [
                'roles_table_available' => false,
                'role_user_table_available' => false,
            ]
        );

        $this->getJson('/api/master-data', ['X-API-Key' => $apiKey])
            ->assertOk()
            ->assertJsonPath('role_data_available', false)
            ->assertJsonPath('users.0.id', $user->id)
            ->assertJsonMissingPath('users.0.role')
            ->assertJsonMissingPath('users.0.roles');
    }

    public function test_it_exports_period_specific_schedule_assignments_for_the_target_teacher(): void
    {
        $apiKey = Str::random(48);
        ApiKey::create([
            'name' => 'Schedule integration test',
            'key_prefix' => substr($apiKey, 0, 12),
            'key_hash' => hash('sha256', $apiKey),
        ]);

        $year = TahunAjaran::create(['nama_tahun' => '2026/2027', 'is_active' => true]);
        $semesterOne = Semester::create([
            'tahun_ajaran_id' => $year->id,
            'nama_semester' => 'Semester 1 (Ganjil)',
            'is_active' => true,
        ]);
        $semesterTwo = Semester::create([
            'tahun_ajaran_id' => $year->id,
            'nama_semester' => 'Semester 2 (Genap)',
            'is_active' => false,
        ]);
        $teacher = Guru::create([
            'nama' => 'Guru Regresi Jadwal',
            'nip' => '196906102023212005',
            'is_active' => true,
        ]);
        $subject = MataPelajaran::create([
            'kode_mapel' => 'PPKn',
            'nama_mapel' => 'Pendidikan Pancasila dan Kewarganegaraan',
            'kategori' => 'Mata Pelajaran Umum',
        ]);
        $gradeTwelveClass = Kelas::create([
            'nama_kelas' => '12.B1',
            'kode_kelas' => '12B1',
            'tingkat_kelas' => 'XII',
        ]);
        $gradeTenClass = Kelas::create([
            'nama_kelas' => '10.J',
            'kode_kelas' => '10J',
            'tingkat_kelas' => 'X',
        ]);
        Siswa::create([
            'nama' => 'Siswa Aktif Kelas XII',
            'kelas_id' => $gradeTwelveClass->id,
            'status_aktif' => true,
        ]);
        $periodTwoSlot = JamBelajar::create(['hari' => 'Senin']);
        $periodOneSlot = JamBelajar::create(['hari' => 'Selasa']);

        TugasGuru::create([
            'guru_id' => $teacher->id,
            'mata_pelajaran_id' => $subject->id,
            'tingkat_kelas' => 'XII',
            'kelas_id' => null,
            'is_active' => true,
        ]);
        TugasGuru::create([
            'guru_id' => $teacher->id,
            'mata_pelajaran_id' => $subject->id,
            'tingkat_kelas' => 'X',
            'kelas_id' => $gradeTenClass->id,
            'is_active' => true,
        ]);

        $this->createSchedule($gradeTwelveClass, $teacher, $subject, $periodOneSlot, $semesterOne, 'Senin', 1);
        $this->createSchedule($gradeTwelveClass, $teacher, $subject, $periodOneSlot, $semesterOne, 'Rabu', 2);
        $this->createSchedule($gradeTenClass, $teacher, $subject, $periodOneSlot, $semesterOne, 'Selasa', 3);
        $secondSemesterSchedule = $this->createSchedule(
            $gradeTwelveClass,
            $teacher,
            $subject,
            $periodTwoSlot,
            $semesterTwo,
            'Kamis',
            4
        );

        $response = $this->getJson(
            '/api/master-data?tahun_pelajaran=2026%2F2027&semester=1',
            ['X-API-Key' => $apiKey]
        )->assertOk()
            ->assertJsonPath('periode.tahun_pelajaran', '2026/2027')
            ->assertJsonPath('periode.semester', '1');

        $assignments = collect($response->json('pembelajaran'));
        $gradeTwelveAssignments = $assignments->filter(
            fn (array $assignment) => data_get($assignment, 'guru.nip') === '196906102023212005'
                && data_get($assignment, 'kelas.tingkat_kelas') === 'XII'
        );
        $this->assertCount(1, $gradeTwelveAssignments);
        $gradeTwelveAssignment = $gradeTwelveAssignments->first();
        $this->assertSame($gradeTwelveClass->id, $gradeTwelveAssignment['kelas']['id']);
        $this->assertSame($teacher->id, $gradeTwelveAssignment['guru']['id']);
        $this->assertSame($subject->id, $gradeTwelveAssignment['mata_pelajaran']['id']);
        $this->assertCount(2, $gradeTwelveAssignment['jadwal_kbm_ids']);
        $this->assertContains('10.J', array_column($response->json('kelas'), 'nama_kelas'));

        $secondSemesterResponse = $this->getJson(
            '/api/master-data?tahun_pelajaran=2026%2F2027&semester=2',
            ['X-API-Key' => $apiKey]
        )->assertOk();
        $this->assertSame(
            [$secondSemesterSchedule->id],
            $secondSemesterResponse->json('pembelajaran.0.jadwal_kbm_ids')
        );
    }

    public function test_it_exports_only_accepted_members_with_active_student_identities(): void
    {
        $apiKey = Str::random(48);
        ApiKey::create([
            'name' => 'Extracurricular members test',
            'key_prefix' => substr($apiKey, 0, 12),
            'key_hash' => hash('sha256', $apiKey),
        ]);
        $kelas = Kelas::create(['nama_kelas' => 'X API']);
        $acceptedStudent = Siswa::create([
            'nama' => 'Siswa Aktif',
            'nis' => '1001',
            'nisn' => '9001',
            'kelas_id' => $kelas->id,
            'status_aktif' => true,
        ]);
        $pendingStudent = Siswa::create([
            'nama' => 'Siswa Pending',
            'nis' => '1002',
            'nisn' => '9002',
            'kelas_id' => $kelas->id,
            'status_aktif' => true,
        ]);
        $inactiveStudent = Siswa::create([
            'nama' => 'Siswa Nonaktif',
            'nis' => '1003',
            'nisn' => '9003',
            'kelas_id' => $kelas->id,
            'status_aktif' => false,
        ]);
        $extracurricular = Ekstrakurikuler::create([
            'nama' => 'Pramuka API',
            'status' => 'aktif',
        ]);

        foreach ([
            [$acceptedStudent, 'diterima'],
            [$pendingStudent, 'pending'],
            [$inactiveStudent, 'diterima'],
        ] as [$student, $status]) {
            EkskulAnggota::create([
                'ekstrakurikuler_id' => $extracurricular->id,
                'siswa_id' => $student->id,
                'status_pendaftaran' => $status,
                'tanggal_daftar' => '2026-12-01',
            ]);
        }

        $this->getJson('/api/master-data', ['X-API-Key' => $apiKey])
            ->assertOk()
            ->assertJsonCount(1, 'ekstrakurikuler.0.anggota')
            ->assertJsonPath('ekstrakurikuler.0.anggota.0.siswa.id', $acceptedStudent->id)
            ->assertJsonPath('ekstrakurikuler.0.anggota.0.siswa.nis', '1001')
            ->assertJsonPath('ekstrakurikuler.0.anggota.0.siswa.nisn', '9001');
    }

    private function createSchedule(
        Kelas $kelas,
        Guru $guru,
        MataPelajaran $subject,
        JamBelajar $jamBelajar,
        Semester $semester,
        string $day,
        int $period
    ): JadwalKbm {
        return JadwalKbm::create([
            'kelas_id' => $kelas->id,
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $subject->id,
            'jam_belajar_id' => $jamBelajar->id,
            'hari' => $day,
            'jam_ke' => $period,
            'tahun_ajaran_id' => $semester->tahun_ajaran_id,
            'semester_id' => $semester->id,
        ]);
    }
}
