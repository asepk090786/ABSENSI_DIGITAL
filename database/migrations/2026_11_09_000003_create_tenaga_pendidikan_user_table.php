<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('tenaga_pendidikan_user')) {
            Schema::create('tenaga_pendidikan_user', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('tenaga_pendidikan_id')->constrained('tenaga_pendidikan')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['user_id', 'tenaga_pendidikan_id']);
            });
        }

        DB::table('users')
            ->whereNotNull('tenaga_pendidikan_id')
            ->orderBy('id')
            ->chunkById(500, function ($users) {
                $now = now();
                $assignments = $users->map(fn ($user) => [
                    'user_id' => $user->id,
                    'tenaga_pendidikan_id' => $user->tenaga_pendidikan_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();

                DB::table('tenaga_pendidikan_user')->insertOrIgnore($assignments);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenaga_pendidikan_user');
    }
};
