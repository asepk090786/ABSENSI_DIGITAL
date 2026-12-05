<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nilai_harian', function (Blueprint $table) {
            $table->string('source_system', 32)->nullable();
            $table->string('source_key', 128)->nullable();
            $table->string('source_status', 32)->nullable();
            $table->unique(['source_system', 'source_key'], 'nilai_harian_source_unique');
        });
    }

    public function down(): void
    {
        Schema::table('nilai_harian', function (Blueprint $table) {
            $table->dropUnique('nilai_harian_source_unique');
            $table->dropColumn(['source_system', 'source_key', 'source_status']);
        });
    }
};
