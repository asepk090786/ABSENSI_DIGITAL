<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const ROLE_NAME = 'Kepala Tata Usaha';

    public function up(): void
    {
        DB::table('roles')->updateOrInsert(['role_name' => self::ROLE_NAME]);
    }

    public function down(): void
    {
        $roleId = DB::table('roles')->where('role_name', self::ROLE_NAME)->value('id');

        if (! $roleId) {
            return;
        }

        $hasUsers = DB::table('users')->where('role_id', $roleId)->exists();
        $hasAdditionalRoles = Schema::hasTable('role_user')
            && DB::table('role_user')->where('role_id', $roleId)->exists();

        if (! $hasUsers && ! $hasAdditionalRoles) {
            DB::table('roles')->where('id', $roleId)->delete();
        }
    }
};
