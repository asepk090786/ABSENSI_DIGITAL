<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supervisi', function (Blueprint $table) {
            $table->foreignId('tahun_ajaran_id')->nullable()->constrained('tahun_ajaran')->nullOnDelete();
            $table->foreignId('semester_id')->nullable()->constrained('semester')->nullOnDelete();
        });

        $lastId = 0;

        do {
            $rows = DB::table('supervisi as s')
                ->join('jadwal_kbm as j', 'j.id', '=', 's.jadwal_kbm_id')
                ->join('semester as sem', function ($join) {
                    $join->on('sem.id', '=', 'j.semester_id')
                        ->on('sem.tahun_ajaran_id', '=', 'j.tahun_ajaran_id');
                })
                ->where('s.id', '>', $lastId)
                ->whereNull('s.tahun_ajaran_id')
                ->whereNull('s.semester_id')
                ->whereNotNull('j.tahun_ajaran_id')
                ->whereNotNull('j.semester_id')
                ->orderBy('s.id')
                ->limit(500)
                ->get([
                    's.id',
                    'j.tahun_ajaran_id',
                    'j.semester_id',
                ]);

            foreach ($rows as $row) {
                DB::table('supervisi')
                    ->where('id', $row->id)
                    ->update([
                        'tahun_ajaran_id' => $row->tahun_ajaran_id,
                        'semester_id' => $row->semester_id,
                    ]);
            }

            if ($rows->isNotEmpty()) {
                $lastId = $rows->last()->id;
            }
        } while ($rows->isNotEmpty());
    }

    public function down(): void
    {
        Schema::table('supervisi', function (Blueprint $table) {
            $table->dropForeign(['tahun_ajaran_id']);
            $table->dropForeign(['semester_id']);
            $table->dropColumn(['tahun_ajaran_id', 'semester_id']);
        });
    }
};
