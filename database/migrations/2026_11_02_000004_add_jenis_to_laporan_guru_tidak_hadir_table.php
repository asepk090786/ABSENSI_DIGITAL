<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('laporan_guru_tidak_hadir', function (Blueprint $table) {
            $table->string('jenis', 30)->default('guru_tidak_masuk')->after('mata_pelajaran');
            $table->string('jenis_lainnya', 255)->nullable()->after('jenis');
        });
    }

    public function down(): void
    {
        Schema::table('laporan_guru_tidak_hadir', function (Blueprint $table) {
            $table->dropColumn(['jenis', 'jenis_lainnya']);
        });
    }
};
