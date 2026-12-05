<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PublicPerencanaanPembelajaranTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_page_shows_only_published_plans_for_selected_class_and_subject(): void
    {
        $kelasId = DB::table('kelas')->insertGetId([
            'nama_kelas' => 'X IPA 1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherKelasId = DB::table('kelas')->insertGetId([
            'nama_kelas' => 'X IPA 2',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $mapelId = DB::table('mata_pelajaran')->insertGetId([
            'nama_mapel' => 'Biologi',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $guruId = DB::table('guru')->insertGetId([
            'nama' => 'Guru Uji',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $cpId = DB::table('capaian_pembelajarans')->insertGetId([
            'nama_capaian_pembelajaran' => 'CP Biologi',
            'deskripsi' => '<p><strong>Deskripsi capaian</strong></p><script>alert(1)</script>',
            'tujuan_pembelajaran' => 'Tujuan dari CP',
            'alur_tujuan_pembelajaran' => 'ATOP Biologi',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('rencana_pembelajarans')->insert([
            [
                'guru_id' => $guruId,
                'mata_pelajaran_id' => $mapelId,
                'kelas_id' => $kelasId,
                'capaian_pembelajaran_id' => $cpId,
                'judul' => 'Modul Biologi Terbit',
                'tujuan' => '<p class="Normal1" style="text-align: left;"><strong>Rencana tujuan pembelajaran</strong></p>',
                'metode' => 'Diskusi',
                'capaian_pembelajaran' => null,
                'media' => null,
                'sumber' => null,
                'penilaian' => null,
                'alokasi_waktu' => null,
                'dimensi_lulusan' => null,
                'praktik_pedagogis' => null,
                'lingkungan_pembelajaran' => null,
                'pemanfaatan_digital' => null,
                'pengalaman_pembelajaran' => null,
                'refleksi_pembelajaran' => null,
                'tanggal_mulai' => null,
                'tanggal_selesai' => null,
                'html_content' => null,
                'original_docx_path' => null,
                'status' => 'published',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'guru_id' => $guruId,
                'mata_pelajaran_id' => $mapelId,
                'kelas_id' => $kelasId,
                'capaian_pembelajaran_id' => null,
                'judul' => 'Modul Biologi Draft',
                'tujuan' => null,
                'metode' => null,
                'capaian_pembelajaran' => null,
                'media' => null,
                'sumber' => null,
                'penilaian' => null,
                'alokasi_waktu' => null,
                'dimensi_lulusan' => null,
                'praktik_pedagogis' => null,
                'lingkungan_pembelajaran' => null,
                'pemanfaatan_digital' => null,
                'pengalaman_pembelajaran' => null,
                'refleksi_pembelajaran' => null,
                'tanggal_mulai' => null,
                'tanggal_selesai' => null,
                'html_content' => null,
                'original_docx_path' => null,
                'status' => 'draft',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'guru_id' => $guruId,
                'mata_pelajaran_id' => $mapelId,
                'kelas_id' => $otherKelasId,
                'capaian_pembelajaran_id' => null,
                'judul' => 'Modul Kelas Lain',
                'tujuan' => null,
                'metode' => null,
                'capaian_pembelajaran' => null,
                'media' => null,
                'sumber' => null,
                'penilaian' => null,
                'alokasi_waktu' => null,
                'dimensi_lulusan' => null,
                'praktik_pedagogis' => null,
                'lingkungan_pembelajaran' => null,
                'pemanfaatan_digital' => null,
                'pengalaman_pembelajaran' => null,
                'refleksi_pembelajaran' => null,
                'tanggal_mulai' => null,
                'tanggal_selesai' => null,
                'html_content' => null,
                'original_docx_path' => null,
                'status' => 'published',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->get(route('public.perencanaan-pembelajaran', [
            'kelas_id' => $kelasId,
            'mata_pelajaran_id' => $mapelId,
        ]))
            ->assertOk()
            ->assertSee('Modul Biologi Terbit')
            ->assertSee('Deskripsi capaian')
            ->assertSee('<p><strong>Deskripsi capaian</strong></p>', false)
            ->assertSee('ATOP Biologi')
            ->assertSee('Rencana tujuan pembelajaran')
            ->assertSee('<strong>Rencana tujuan pembelajaran</strong>', false)
            ->assertDontSee('alert(1)', false)
            ->assertSee('Diskusi')
            ->assertDontSee('Modul Biologi Draft')
            ->assertDontSee('Modul Kelas Lain');

        $this->get(route('public.perencanaan-pembelajaran'))
            ->assertOk()
            ->assertSee('Daftar Link Preview Publik')
            ->assertSee('<th>No</th><th>Kelas</th><th>Mata Pelajaran</th><th>Link Public Preview</th>', false)
            ->assertSee('Buka Preview Publik');
    }
}
