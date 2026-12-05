<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('absensi_guru_logs', function (Blueprint $table) {
            $table->string('actor_role')->nullable()->after('actor_name');
            $table->text('old_keterangan')->nullable()->after('new_status');
            $table->text('new_keterangan')->nullable()->after('old_keterangan');
            $table->string('ip_address', 45)->nullable()->after('new_keterangan');
        });
    }

    public function down(): void
    {
        Schema::table('absensi_guru_logs', function (Blueprint $table) {
            $table->dropColumn(['actor_role', 'old_keterangan', 'new_keterangan', 'ip_address']);
        });
    }
};
