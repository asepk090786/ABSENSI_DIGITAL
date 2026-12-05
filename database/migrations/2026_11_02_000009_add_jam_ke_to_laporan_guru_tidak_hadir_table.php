<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('laporan_guru_tidak_hadir', function (Blueprint $table) {
            $table->json('jam_ke')->nullable()->after('mata_pelajaran_id');
        });
    }

    public function down(): void
    {
        Schema::table('laporan_guru_tidak_hadir', function (Blueprint $table) {
            $table->dropColumn('jam_ke');
        });
    }
};
