<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TenagaPendidikan;
use App\Models\User;
use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementTenagaPendidikanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
    }

    public function test_user_can_be_linked_to_multiple_tenaga_pendidikan_records_on_create_and_edit(): void
    {
        $admin = User::factory()->create([
            'role_id' => Role::firstOrCreate(['role_name' => 'Admin'])->id,
            'is_active' => true,
        ]);
        $role = Role::firstOrCreate(['role_name' => 'Tenaga Pendidikan']);
        $staff = collect(['Staf Satu', 'Staf Dua', 'Staf Tiga'])->map(fn ($name) => TenagaPendidikan::create([
            'nama' => $name,
            'email' => str_replace(' ', '.', strtolower($name)) . '@example.test',
            'jenis_kelamin' => 'L',
        ]));

        $this->actingAs($admin)
            ->post(route('users.store'), [
                'name' => 'Akun Staf',
                'username' => 'akun-staf',
                'email' => 'akun-staf@example.test',
                'password' => 'password123',
                'jenis_kelamin' => 'L',
                'role_id' => $role->id,
                'tenaga_pendidikan_ids' => [$staff[0]->id, $staff[1]->id],
            ])
            ->assertRedirect(route('users.index'));

        $user = User::where('username', 'akun-staf')->firstOrFail();
        $this->assertSame([$staff[0]->id, $staff[1]->id], $user->tenagaPendidikans()->orderBy('tenaga_pendidikan.id')->pluck('tenaga_pendidikan.id')->all());
        $this->assertSame($staff[0]->id, $user->tenaga_pendidikan_id);

        $this->get(route('users.edit', $user))
            ->assertOk()
            ->assertSee('name="tenaga_pendidikan_ids[]" multiple', false)
            ->assertSee('value="' . $staff[0]->id . '" selected', false)
            ->assertSee('value="' . $staff[1]->id . '" selected', false);

        $this->put(route('users.update', $user), [
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'role_id' => $role->id,
            'is_active' => 1,
            'tenaga_pendidikan_ids' => [$staff[1]->id, $staff[2]->id],
        ])->assertRedirect(route('users.index'));

        $user->refresh();
        $this->assertSame([$staff[1]->id, $staff[2]->id], $user->tenagaPendidikans()->orderBy('tenaga_pendidikan.id')->pluck('tenaga_pendidikan.id')->all());
        $this->assertSame($staff[1]->id, $user->tenaga_pendidikan_id);
    }
}
