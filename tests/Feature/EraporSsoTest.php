<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\IntegrationSettings;
use App\Services\SettingsManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EraporSsoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(SettingsManager::class, new FakeEraporSsoSettingsManager());
        config([
            'services.erapor.sso_url' => 'https://erapor.example.test/sso/simadis',
            'services.erapor.sso_secret' => 'test-shared-secret',
        ]);
    }

    public function test_guru_bk_receives_a_guru_sso_identity_using_their_nip(): void
    {
        $guruBk = $this->createUserWithRole('Guru BK', [
            'nip' => '198706152010011001',
        ]);

        $response = $this->actingAs($guruBk)->get(route('integrations.erapor.sso'));

        $response->assertRedirect();
        $response->assertHeader('Cache-Control', 'no-store, private');
        $response->assertHeader('Referrer-Policy', 'no-referrer');

        $payload = $this->payloadFromResponse($response->headers->get('Location'));
        $this->assertSame('guru', $payload['role']);
        $this->assertSame('198706152010011001', $payload['nip']);
        $this->assertSame('erapor', $payload['aud']);
    }

    public function test_erapor_sso_uses_dashboard_url_and_secret_over_environment_values(): void
    {
        app(IntegrationSettings::class)->save([
            'erapor_sso_url' => 'https://erapor-new.example.test/sso/login',
            'simadis_sso_secret' => 'dashboard-shared-secret',
        ]);
        $guru = $this->createUserWithRole('Guru', ['nip' => '198706152010011001']);

        $response = $this->actingAs($guru)->get(route('integrations.erapor.sso'));

        $response->assertRedirect();
        $this->assertStringStartsWith(
            'https://erapor-new.example.test/sso/login?token=',
            $response->headers->get('Location')
        );
        $payload = $this->payloadFromResponse($response->headers->get('Location'), 'dashboard-shared-secret');
        $this->assertSame('198706152010011001', $payload['nip']);
    }

    public function test_admin_receives_an_admin_sso_identity_without_a_teacher_nip(): void
    {
        $admin = $this->createUserWithRole('Admin', [
            'username' => 'simadis-admin',
            'nip' => null,
            'jenis_kelamin' => 'L',
        ]);

        $response = $this->actingAs($admin)->get(route('integrations.erapor.sso'));

        $response->assertRedirect();
        $payload = $this->payloadFromResponse($response->headers->get('Location'));
        $this->assertSame('admin', $payload['role']);
        $this->assertSame('simadis-admin', $payload['username']);
        $this->assertSame($admin->id, $payload['simadis_user_id']);
        $this->assertSame($admin->name, $payload['name']);
        $this->assertSame('L', $payload['jenis_kelamin']);
    }

    public function test_admin_can_see_erapor_login_in_the_sidebar(): void
    {
        $admin = $this->createUserWithRole('Admin');

        $this->actingAs($admin)
            ->view('layouts.app')
            ->assertSee('Login e-Rapor');

        $this->actingAs($admin)
            ->view('layouts.navbars.sidebar', [
                'menuVisibility' => ['guru' => [], 'siswa' => []],
            ])
            ->assertSee('Login e-Rapor');
    }

    public function test_pembina_receives_a_guru_sso_identity_using_their_nip(): void
    {
        $pembina = $this->createUserWithRole('Pembina', [
            'nip' => '198706152010011002',
        ]);

        $response = $this->actingAs($pembina)->get(route('integrations.erapor.sso'));

        $response->assertRedirect();
        $payload = $this->payloadFromResponse($response->headers->get('Location'));
        $this->assertSame('guru', $payload['role']);
        $this->assertSame('198706152010011002', $payload['nip']);
    }

    private function createUserWithRole(string $roleName, array $attributes = []): User
    {
        $role = Role::firstOrCreate(['role_name' => $roleName]);

        return User::factory()->create(array_merge([
            'role_id' => $role->id,
            'is_active' => true,
        ], $attributes));
    }

    private function payloadFromResponse(string $location, string $secret = 'test-shared-secret'): array
    {
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $parts = explode('.', $query['token'] ?? '', 2);
        $this->assertCount(2, $parts);

        $expectedSignature = hash_hmac('sha256', $parts[0], $secret);
        $this->assertSame($expectedSignature, $parts[1]);

        $encodedPayload = strtr($parts[0], '-_', '+/');
        $encodedPayload .= str_repeat('=', (4 - strlen($encodedPayload) % 4) % 4);
        $payload = json_decode(base64_decode($encodedPayload), true);
        $this->assertIsArray($payload);

        return $payload;
    }
}

class FakeEraporSsoSettingsManager extends SettingsManager
{
    public function get($key, $default = null)
    {
        return data_get([], $key, $default);
    }
}
