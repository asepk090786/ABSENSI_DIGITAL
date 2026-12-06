<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\RencanaPembelajaran;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FormativeAssessmentTitleUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_updating_formative_title_saves_it_to_assessment_and_related_plan_only(): void
    {
        $role = Role::create(['role_name' => 'Admin']);
        $admin = User::factory()->create(['role_id' => $role->id]);
        $guru = Guru::create(['nama' => 'Guru Uji']);
        $kelas = Kelas::create(['nama_kelas' => 'Kelas Uji']);
        $mapel = MataPelajaran::create(['nama_mapel' => 'Mapel Uji']);
        $siswa = Siswa::create(['nama' => 'Siswa Uji', 'kelas_id' => $kelas->id]);
        $tahunAjaran = TahunAjaran::create(['nama_tahun' => '2026/2027', 'is_active' => true]);
        $semester = Semester::create([
            'tahun_ajaran_id' => $tahunAjaran->id,
            'nama_semester' => 'Ganjil',
            'is_active' => true,
        ]);
        $rencana = RencanaPembelajaran::create([
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'kelas_id' => $kelas->id,
            'judul' => 'Judul Modul Lama',
        ]);

        $assessmentUuid = 'b6c6846f-4ca9-4fb1-a379-b2a9712da9fe';
        DB::table('nilai_harian')->insert([
            [
                'siswa_id' => $siswa->id,
                'guru_id' => $guru->id,
                'kelas_id' => $kelas->id,
                'mapel_id' => $mapel->id,
                'rencana_pembelajaran_id' => $rencana->id,
                'materi_pelajaran' => 'Judul Penilaian Lama',
                'tanggal' => '2026-09-01',
                'nilai' => 80,
                'kategori_asesmen' => 'formatif',
                'assessment_uuid' => $assessmentUuid,
                'tahun_ajaran_id' => $tahunAjaran->id,
                'semester_id' => $semester->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'siswa_id' => $siswa->id,
                'guru_id' => $guru->id,
                'kelas_id' => $kelas->id,
                'mapel_id' => $mapel->id,
                'rencana_pembelajaran_id' => $rencana->id,
                'materi_pelajaran' => 'Judul Penilaian Lain',
                'tanggal' => '2026-09-01',
                'nilai' => 70,
                'kategori_asesmen' => 'formatif',
                'assessment_uuid' => '321ae845-f15d-47bc-bd08-f2f1e75fc088',
                'tahun_ajaran_id' => $tahunAjaran->id,
                'semester_id' => $semester->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $page = $this->actingAs($admin)->get(route('nilai.asesmen.formatif'));
        $page->assertOk();
        $page->assertSee('Judul Penilaian Lama');
        $page->assertSee('name="judul"', false);

        $csrfToken = str_repeat('a', 40);
        $response = $this->actingAs($admin)
            ->withSession(['_token' => $csrfToken])
            ->withHeader('X-CSRF-TOKEN', $csrfToken)
            ->patch(route('nilai.asesmen.formatif.judul.update'), [
            'assessment_uuid' => $assessmentUuid,
            'tanggal' => '2026-09-01',
            'kelas_id' => $kelas->id,
            'mapel_id' => $mapel->id,
            'rencana_pembelajaran_id' => $rencana->id,
            'materi_pelajaran_asal' => 'Judul Penilaian Lama',
            'judul' => 'Judul Baru',
        ]);

        $response->assertRedirect(route('nilai.asesmen.formatif', [
            'kelas_id' => $kelas->id,
            'mapel_id' => $mapel->id,
        ]));
        $response->assertSessionHas('success', 'Judul penilaian dan rencana/modul ajar berhasil diperbarui.');
        $this->assertSame('Judul Baru', DB::table('nilai_harian')->where('assessment_uuid', $assessmentUuid)->value('materi_pelajaran'));
        $this->assertSame('Judul Penilaian Lain', DB::table('nilai_harian')->where('assessment_uuid', '321ae845-f15d-47bc-bd08-f2f1e75fc088')->value('materi_pelajaran'));
        $this->assertSame('Judul Baru', $rencana->fresh()->judul);
    }
}
