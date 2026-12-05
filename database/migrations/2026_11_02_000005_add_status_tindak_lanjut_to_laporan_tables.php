<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('laporan_guru_tidak_hadir', function (Blueprint $table) {
            $table->string('status_tindak_lanjut', 20)->default('diterima')->after('status');
        });

        Schema::table('laporan_pelanggaran_siswa', function (Blueprint $table) {
            $table->string('status_tindak_lanjut', 20)->default('diterima')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('laporan_guru_tidak_hadir', function (Blueprint $table) {
            $table->dropColumn('status_tindak_lanjut');
        });

        Schema::table('laporan_pelanggaran_siswa', function (Blueprint $table) {
            $table->dropColumn('status_tindak_lanjut');
        });
    }
};
