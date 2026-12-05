<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('laporan_guru_tidak_hadir', function (Blueprint $table) {
            $table->string('tindak_lanjut_aksi', 30)->nullable()->after('keterangan_tindak_lanjut');
        });
    }

    public function down(): void
    {
        Schema::table('laporan_guru_tidak_hadir', function (Blueprint $table) {
            $table->dropColumn('tindak_lanjut_aksi');
        });
    }
};
