<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengajuan_absensi_guru', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('guru_id')->constrained('guru')->cascadeOnDelete();
            $table->date('tanggal');
            $table->enum('status_absensi', ['izin', 'sakit', 'dinas_luar']);
            $table->string('keterangan', 255);
            $table->string('status_verifikasi', 20)->default('menunggu');
            $table->foreignId('diverifikasi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diverifikasi_pada')->nullable();
            $table->timestamps();

            $table->index(['guru_id', 'tanggal', 'status_verifikasi'], 'pengajuan_absensi_guru_tanggal_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengajuan_absensi_guru');
    }
};
