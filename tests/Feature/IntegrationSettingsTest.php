<?php

namespace Tests\Feature;

use App\Models\IntegrationSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\IntegrationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class IntegrationSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
    }

    public function test_only_admin_can_open_integration_settings(): void
    {
        foreach (['Guru', 'Kepala Sekolah'] as $roleName) {
            $user = $this->userWithRole($roleName);

            $this->actingAs($user)
                ->get(route('setting.integrations'))
                ->assertForbidden();
        }
    }

    public function test_admin_can_open_settings_before_values_are_saved_to_database(): void
    {
        $jwtSecret = str_repeat('j', 64);
        $ssoSecret = str_repeat('s', 64);
        $feedApiKey = str_repeat('c', 64);

        config([
            'services.integrations.jwt_secret' => $jwtSecret,
            'services.erapor.sso_url' => 'https://erapor.sman1pontang.sch.id/sso/simadis',
            'services.erapor.sso_secret' => $ssoSecret,
            'services.cbt_sso.start_url' => 'https://cbt.sman1pontang.sch.id/sso/start',
            'services.cbt_sso.callback_url' => 'https://cbt.sman1pontang.sch.id/sso/consume',
            'services.cbt_assessment_feed.url' => 'https://cbt.sman1pontang.sch.id/api/assessment_results',
            'services.cbt_assessment_feed.api_key' => $feedApiKey,
        ]);

        $this->actingAs($this->userWithRole('Admin'))
            ->get(route('setting.integrations'))
            ->assertOk()
            ->assertSee('https://erapor.sman1pontang.sch.id/sso/simadis')
            ->assertSee('Sudah diatur (environment)')
            ->assertDontSee($jwtSecret)
            ->assertDontSee($ssoSecret)
            ->assertDontSee($feedApiKey);
    }

    public function test_admin_can_save_integration_urls_with_different_hosts(): void
    {
        $admin = $this->userWithRole('Admin');
        $urls = [
            'erapor_sso_url' => 'https://erapor-baru.example.org/sso/simadis',
            'cbt_sso_start_url' => 'https://cbt-baru.example.net/sso/start',
            'cbt_sso_callback_url' => 'https://cbt-baru.example.net/sso/consume',
            'cbt_assessment_feed_url' => 'https://cbt-baru.example.net/api/assessment_results',
        ];

        $this->actingAs($admin)
            ->put(route('setting.integrations.update'), $urls)
            ->assertRedirect(route('setting.integrations'))
            ->assertSessionHasNoErrors();

        foreach ($urls as $key => $url) {
            $this->assertDatabaseHas('integration_settings', [
                'key' => $key,
                'value' => $url,
            ]);
        }
    }

    public function test_admin_can_save_encrypted_secrets_without_rendering_them(): void
    {
        $admin = $this->userWithRole('Admin');
        $jwtSecret = str_repeat('j', 64);
        $ssoSecret = str_repeat('s', 64);
        $feedApiKey = str_repeat('c', 64);

        $this->actingAs($admin)
            ->put(route('setting.integrations.update'), [
                'erapor_sso_url' => 'https://erapor.sman1pontang.sch.id/sso/simadis',
                'cbt_sso_start_url' => 'https://cbt.sman1pontang.sch.id/sso/start',
                'cbt_sso_callback_url' => 'https://cbt.sman1pontang.sch.id/sso/consume',
                'cbt_assessment_feed_url' => 'https://cbt.sman1pontang.sch.id/api/assessment_results',
                'jwt_secret' => $jwtSecret,
                'simadis_sso_secret' => $ssoSecret,
                'cbt_assessment_feed_api_key' => $feedApiKey,
            ])
            ->assertRedirect(route('setting.integrations'))
            ->assertSessionHasNoErrors();

        $encryptedJwtSecret = IntegrationSetting::query()->where('key', 'jwt_secret')->value('value');

        $this->assertNotSame($jwtSecret, $encryptedJwtSecret);
        $this->assertSame($jwtSecret, Crypt::decryptString($encryptedJwtSecret));
        $this->assertSame($jwtSecret, app(IntegrationSettings::class)->get('jwt_secret'));

        $this->actingAs($admin)
            ->get(route('setting.integrations'))
            ->assertOk()
            ->assertDontSee($jwtSecret)
            ->assertDontSee($ssoSecret)
            ->assertDontSee($feedApiKey);

        $this->actingAs($admin)
            ->put(route('setting.integrations.update'), [
                'erapor_sso_url' => 'https://erapor.sman1pontang.sch.id/sso/simadis',
                'cbt_sso_start_url' => 'https://cbt.sman1pontang.sch.id/sso/start',
                'cbt_sso_callback_url' => 'https://cbt.sman1pontang.sch.id/sso/consume',
                'cbt_assessment_feed_url' => 'https://cbt.sman1pontang.sch.id/api/assessment_results',
            ])
            ->assertRedirect(route('setting.integrations'))
            ->assertSessionHasNoErrors();

        $this->assertSame(
            $encryptedJwtSecret,
            IntegrationSetting::query()->where('key', 'jwt_secret')->value('value')
        );
    }

    public function test_validation_does_not_flash_submitted_secrets(): void
    {
        $admin = $this->userWithRole('Admin');

        $this->from(route('setting.integrations'))
            ->actingAs($admin)
            ->put(route('setting.integrations.update'), [
                'erapor_sso_url' => 'http://example.invalid/sso',
                'cbt_sso_start_url' => 'https://cbt.sman1pontang.sch.id/sso/start',
                'cbt_sso_callback_url' => 'https://cbt.sman1pontang.sch.id/sso/consume',
                'cbt_assessment_feed_url' => 'https://cbt.sman1pontang.sch.id/api/assessment_results',
                'jwt_secret' => str_repeat('j', 64),
                'simadis_sso_secret' => str_repeat('s', 64),
                'cbt_assessment_feed_api_key' => str_repeat('c', 64),
            ])
            ->assertRedirect(route('setting.integrations'))
            ->assertSessionHasErrors('erapor_sso_url');

        $oldInput = session('_old_input', []);
        $this->assertArrayNotHasKey('jwt_secret', $oldInput);
        $this->assertArrayNotHasKey('simadis_sso_secret', $oldInput);
        $this->assertArrayNotHasKey('cbt_assessment_feed_api_key', $oldInput);
    }

    public function test_sso_secret_and_feed_api_key_must_be_different(): void
    {
        $admin = $this->userWithRole('Admin');
        $sharedSecret = str_repeat('x', 64);

        $this->from(route('setting.integrations'))
            ->actingAs($admin)
            ->put(route('setting.integrations.update'), [
                'erapor_sso_url' => 'https://erapor.sman1pontang.sch.id/sso/simadis',
                'cbt_sso_start_url' => 'https://cbt.sman1pontang.sch.id/sso/start',
                'cbt_sso_callback_url' => 'https://cbt.sman1pontang.sch.id/sso/consume',
                'cbt_assessment_feed_url' => 'https://cbt.sman1pontang.sch.id/api/assessment_results',
                'simadis_sso_secret' => $sharedSecret,
                'cbt_assessment_feed_api_key' => $sharedSecret,
            ])
            ->assertRedirect(route('setting.integrations'))
            ->assertSessionHasErrors('cbt_assessment_feed_api_key');

        $this->assertDatabaseMissing('integration_settings', ['key' => 'simadis_sso_secret']);
    }

    private function userWithRole(string $roleName): User
    {
        $role = Role::query()->create(['role_name' => $roleName]);

        return User::factory()->create(['role_id' => $role->id]);
    }
}
