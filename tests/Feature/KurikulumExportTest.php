<?php

namespace Tests\Feature;

use App\Exports\KurikulumExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KurikulumExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_includes_curriculum_entries_across_levels_and_majors(): void
    {
        $firstMapelId = DB::table('mata_pelajaran')->insertGetId([
            'kode_mapel' => 'MTK',
            'nama_mapel' => 'Matematika',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $secondMapelId = DB::table('mata_pelajaran')->insertGetId([
            'kode_mapel' => 'BIN',
            'nama_mapel' => 'Bahasa Indonesia',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('kurikulum_mapel')->insert([
            [
                'tingkat' => 'X',
                'jurusan' => 'IPA',
                'mata_pelajaran_id' => $firstMapelId,
                'jp' => 4,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tingkat' => 'XI',
                'jurusan' => 'IPS',
                'mata_pelajaran_id' => $secondMapelId,
                'jp' => 3,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $rows = (new KurikulumExport())->collection();

        $this->assertCount(2, $rows);
        $this->assertSame('X', $rows[0]['tingkat']);
        $this->assertSame('IPA', $rows[0]['jurusan']);
        $this->assertSame('XI', $rows[1]['tingkat']);
        $this->assertSame('IPS', $rows[1]['jurusan']);
    }
}
