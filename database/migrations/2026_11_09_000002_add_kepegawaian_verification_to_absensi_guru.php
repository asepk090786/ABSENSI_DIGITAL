<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('absensi_guru', 'kepegawaian_verified_at')) {
            Schema::table('absensi_guru', function (Blueprint $table) {
                $table->timestamp('kepegawaian_verified_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('absensi_guru', 'kepegawaian_verified_at')) {
            Schema::table('absensi_guru', function (Blueprint $table) {
                $table->dropColumn('kepegawaian_verified_at');
            });
        }
    }
};
