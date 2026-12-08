<?php

namespace Tests\Feature;

use App\Models\AbsensiKelas;
use App\Models\ApiKey;
use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AttendanceRecapApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_requires_the_server_api_key(): void
    {
        $this->getJson('/api/erapor/attendance-recap?kelas_id=1&tahun_pelajaran=2026%2F2027&semester=1')
            ->assertUnauthorized();
    }

    public function test_it_returns_the_active_class_recap_and_rejects_a_past_semester(): void
    {
        $apiKey = $this->createApiKey();
        $year = TahunAjaran::create([
            'nama_tahun' => '2026/2027',
            'is_active' => true,
        ]);
        $semester = Semester::create([
            'tahun_ajaran_id' => $year->id,
            'nama_semester' => 'Ganjil',
            'is_active' => true,
        ]);
        $pastYear = TahunAjaran::create([
            'nama_tahun' => '2025/2026',
            'is_active' => false,
        ]);
        $pastSemester = Semester::create([
            'tahun_ajaran_id' => $pastYear->id,
            'nama_semester' => 'Genap',
            'is_active' => false,
        ]);

        $guru = Guru::create(['nama' => 'Wali API', 'nip' => 'WALI-API']);
        $kelas = Kelas::create([
            'nama_kelas' => 'X-API-REKAP',
            'wali_kelas_id' => $guru->id,
        ]);
        $student = Siswa::create([
            'nama' => 'Siswa Rekap API',
            'nis' => '1001',
            'nisn' => '9001',
            'kelas_id' => $kelas->id,
            'status_aktif' => true,
        ]);
        $studentWithoutAttendance = Siswa::create([
            'nama' => 'Siswa Tanpa Absensi',
            'nis' => '1002',
            'nisn' => '9002',
            'kelas_id' => $kelas->id,
            'status_aktif' => true,
        ]);
        Siswa::create([
            'nama' => 'Siswa Nonaktif',
            'nis' => '1003',
            'nisn' => '9003',
            'kelas_id' => $kelas->id,
            'status_aktif' => false,
        ]);

        $insertStatus = function (string $date, string $status) use ($guru, $kelas, $student, $year, $semester): void {
            $attendance = AbsensiKelas::create([
                'kelas_id' => $kelas->id,
                'guru_id' => $guru->id,
                'tanggal' => $date,
                'tahun_ajaran_id' => $year->id,
                'semester_id' => $semester->id,
            ]);

            DB::table('absensi_siswa')->insert([
                'absensi_kelas_id' => $attendance->id,
                'siswa_id' => $student->id,
                'status' => $status,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        };

        $insertStatus('2026-09-01', 'sakit');
        $insertStatus('2026-09-01', 'sakit');
        $insertStatus('2026-09-02', 'izin');
        $insertStatus('2026-09-03', 'alpa');
        $insertStatus('2026-09-04', 'bolos');
        $insertStatus('2026-09-05', 'tanpa keterangan');
        $insertStatus('2026-09-06', 'alpha');
        $insertStatus('2026-09-06', 'hadir');

        $response = $this->getJson(
            '/api/erapor/attendance-recap?kelas_id='.$kelas->id.'&tahun_pelajaran=2026%2F2027&semester=1',
            ['X-API-Key' => $apiKey]
        );

        $response->assertOk()
            ->assertJsonPath('kelas_id', $kelas->id)
            ->assertJsonPath('periode.tahun_pelajaran', '2026/2027')
            ->assertJsonPath('periode.semester', '1')
            ->assertJsonCount(2, 'data');

        $rows = collect($response->json('data'))->keyBy('nis');
        $this->assertSame([
            'nis' => '1001',
            'nisn' => '9001',
            'nama' => 'Siswa Rekap API',
            'sakit' => 1,
            'izin' => 1,
            'tk' => 3,
        ], $rows->get('1001'));
        $this->assertSame([
            'nis' => '1002',
            'nisn' => '9002',
            'nama' => 'Siswa Tanpa Absensi',
            'sakit' => 0,
            'izin' => 0,
            'tk' => 0,
        ], $rows->get('1002'));

        $this->getJson(
            '/api/erapor/attendance-recap?kelas_id='.$kelas->id.'&tahun_pelajaran=2025%2F2026&semester=2',
            ['X-API-Key' => $apiKey]
        )->assertUnprocessable();
    }

    private function createApiKey(): string
    {
        $apiKey = Str::random(48);
        ApiKey::create([
            'name' => 'E-Rapor attendance recap test',
            'key_prefix' => substr($apiKey, 0, 12),
            'key_hash' => hash('sha256', $apiKey),
        ]);

        return $apiKey;
    }
}
