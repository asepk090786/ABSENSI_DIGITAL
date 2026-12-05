<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class FinalAssessmentApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_requires_the_server_api_key(): void
    {
        $this->getJson('/api/nilai/rekap/akhir-asesmen?kelas_id=1')
            ->assertUnauthorized();
    }

    public function test_it_returns_the_active_class_final_scores_for_each_subject(): void
    {
        $apiKey = $this->createApiKey();
        $tahunAjaran = TahunAjaran::create([
            'nama_tahun' => '2026/2027',
            'is_active' => true,
        ]);
        $semester = Semester::create([
            'tahun_ajaran_id' => $tahunAjaran->id,
            'nama_semester' => 'Semester 1',
            'is_active' => true,
        ]);
        $kelas = Kelas::create([
            'nama_kelas' => 'X API',
            'kode_kelas' => 'X-API',
            'tingkat_kelas' => '10',
        ]);
        $mapel = MataPelajaran::create([
            'kode_mapel' => 'BINDO',
            'nama_mapel' => 'Bahasa Indonesia',
        ]);
        $siswaLengkap = Siswa::create([
            'nis' => '1001',
            'nisn' => '9001',
            'nama' => 'Siswa Satu',
            'kelas_id' => $kelas->id,
            'status_aktif' => true,
        ]);
        $siswaBelumLengkap = Siswa::create([
            'nis' => '1002',
            'nisn' => '9002',
            'nama' => 'Siswa Dua',
            'kelas_id' => $kelas->id,
            'status_aktif' => true,
        ]);

        foreach ([
            [$siswaLengkap->id, 'formatif', 'formatif-1', 80],
            [$siswaLengkap->id, 'sumatif', 'sumatif-1', 90],
            [$siswaBelumLengkap->id, 'formatif', 'formatif-1', 70],
        ] as [$studentId, $category, $assessmentUuid, $score]) {
            DB::table('nilai_harian')->insert([
                'siswa_id' => $studentId,
                'kelas_id' => $kelas->id,
                'mapel_id' => $mapel->id,
                'tanggal' => '2026-09-01',
                'nilai' => $score,
                'tahun_ajaran_id' => $tahunAjaran->id,
                'semester_id' => $semester->id,
                'kategori_asesmen' => $category,
                'assessment_uuid' => $assessmentUuid,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $response = $this->getJson(
            '/api/nilai/rekap/akhir-asesmen?kelas_id=' . $kelas->id,
            ['X-API-Key' => $apiKey]
        );

        $response->assertOk()->assertJsonCount(2, 'data');
        $actual = collect($response->json('data'))
            ->sortBy('nis')
            ->values()
            ->all();

        $this->assertSame([
                ['nis' => '1001', 'nisn' => '9001', 'kode_mapel' => 'BINDO', 'nilai_akhir' => 85],
                ['nis' => '1002', 'nisn' => '9002', 'kode_mapel' => 'BINDO', 'nilai_akhir' => null],
            ], $actual);
    }

    private function createApiKey(): string
    {
        $apiKey = Str::random(48);
        ApiKey::create([
            'name' => 'Final assessment test',
            'key_prefix' => substr($apiKey, 0, 12),
            'key_hash' => hash('sha256', $apiKey),
        ]);

        return $apiKey;
    }
}
