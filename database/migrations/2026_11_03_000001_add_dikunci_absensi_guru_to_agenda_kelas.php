<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agenda_kelas', function (Blueprint $table) {
            $table->boolean('dikunci_absensi_guru')->default(false)->after('jenis_kegiatan');
        });
    }

    public function down(): void
    {
        Schema::table('agenda_kelas', function (Blueprint $table) {
            $table->dropColumn('dikunci_absensi_guru');
        });
    }
};
