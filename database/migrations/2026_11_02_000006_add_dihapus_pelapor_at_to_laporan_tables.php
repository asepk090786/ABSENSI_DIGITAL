<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('laporan_guru_tidak_hadir', function (Blueprint $table) {
            $table->timestamp('dihapus_pelapor_at')->nullable()->after('status_tindak_lanjut');
        });

        Schema::table('laporan_pelanggaran_siswa', function (Blueprint $table) {
            $table->timestamp('dihapus_pelapor_at')->nullable()->after('status_tindak_lanjut');
        });
    }

    public function down(): void
    {
        Schema::table('laporan_guru_tidak_hadir', function (Blueprint $table) {
            $table->dropColumn('dihapus_pelapor_at');
        });

        Schema::table('laporan_pelanggaran_siswa', function (Blueprint $table) {
            $table->dropColumn('dihapus_pelapor_at');
        });
    }
};
