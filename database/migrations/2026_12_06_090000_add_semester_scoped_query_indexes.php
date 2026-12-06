<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('absensi_kelas', function (Blueprint $table) {
            $table->index(
                ['tahun_ajaran_id', 'semester_id', 'tanggal', 'kelas_id'],
                'absensi_kelas_semester_date_class_index'
            );
        });

        Schema::table('nilai_harian', function (Blueprint $table) {
            $table->index(
                ['tahun_ajaran_id', 'semester_id', 'kelas_id', 'mapel_id', 'tanggal'],
                'nilai_harian_semester_class_subject_date_index'
            );
        });

        Schema::table('jadwal_kbm', function (Blueprint $table) {
            $table->index(
                ['tahun_ajaran_id', 'semester_id', 'kelas_id', 'guru_id'],
                'jadwal_kbm_semester_class_teacher_index'
            );
        });

        Schema::table('pelanggaran_siswa', function (Blueprint $table) {
            $table->index(
                ['tahun_ajaran_id', 'semester_id', 'tanggal', 'kelas_id'],
                'pelanggaran_siswa_semester_date_class_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('absensi_kelas', function (Blueprint $table) {
            $table->dropIndex('absensi_kelas_semester_date_class_index');
        });

        Schema::table('nilai_harian', function (Blueprint $table) {
            $table->dropIndex('nilai_harian_semester_class_subject_date_index');
        });

        Schema::table('jadwal_kbm', function (Blueprint $table) {
            $table->dropIndex('jadwal_kbm_semester_class_teacher_index');
        });

        Schema::table('pelanggaran_siswa', function (Blueprint $table) {
            $table->dropIndex('pelanggaran_siswa_semester_date_class_index');
        });
    }
};
