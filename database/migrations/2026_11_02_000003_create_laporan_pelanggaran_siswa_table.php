<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laporan_pelanggaran_siswa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('siswa_id')->nullable()->constrained('siswa')->nullOnDelete();
            $table->foreignId('kelas_id')->nullable()->constrained('kelas')->nullOnDelete();
            $table->foreignId('siswa_terlapor_id')->nullable()->constrained('siswa')->nullOnDelete();
            $table->string('nama_siswa_terlapor');
            $table->date('tanggal');
            $table->string('jenis_pelanggaran', 100);
            $table->text('keterangan')->nullable();
            $table->string('status', 20)->default('terbuka');
            $table->string('bukti_path')->nullable();
            $table->string('bukti_nama')->nullable();
            $table->timestamps();

            $table->index(['kelas_id', 'tanggal']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('laporan_pelanggaran_siswa');
    }
};
