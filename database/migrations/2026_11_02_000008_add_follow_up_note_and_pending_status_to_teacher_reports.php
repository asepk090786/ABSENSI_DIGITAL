<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('laporan_guru_tidak_hadir', function (Blueprint $table) {
            $table->string('status_tindak_lanjut', 20)->default('menunggu')->change();
            $table->text('keterangan_tindak_lanjut')->nullable()->after('status_tindak_lanjut');
        });
    }

    public function down(): void
    {
        Schema::table('laporan_guru_tidak_hadir', function (Blueprint $table) {
            $table->dropColumn('keterangan_tindak_lanjut');
            $table->string('status_tindak_lanjut', 20)->default('diterima')->change();
        });
    }
};
