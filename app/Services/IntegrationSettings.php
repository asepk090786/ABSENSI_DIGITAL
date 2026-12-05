<?php

namespace App\Services;

use App\Models\IntegrationSetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class IntegrationSettings
{
    private const CONFIG_PATHS = [
        'jwt_secret' => 'services.integrations.jwt_secret',
        'erapor_sso_url' => 'services.erapor.sso_url',
        'simadis_sso_secret' => 'services.erapor.sso_secret',
        'cbt_sso_start_url' => 'services.cbt_sso.start_url',
        'cbt_sso_callback_url' => 'services.cbt_sso.callback_url',
        'cbt_assessment_feed_url' => 'services.cbt_assessment_feed.url',
        'cbt_assessment_feed_api_key' => 'services.cbt_assessment_feed.api_key',
    ];

    private const SECRET_KEYS = [
        'jwt_secret',
        'simadis_sso_secret',
        'cbt_assessment_feed_api_key',
    ];

    public function get(string $key): ?string
    {
        $configPath = self::CONFIG_PATHS[$key] ?? null;
        if ($configPath === null) {
            throw new InvalidArgumentException('Unknown integration setting.');
        }

        $storedValue = IntegrationSetting::query()
            ->where('key', $key)
            ->value('value');

        if ($storedValue !== null) {
            return in_array($key, self::SECRET_KEYS, true)
                ? Crypt::decryptString($storedValue)
                : $storedValue;
        }

        $fallback = config($configPath);

        return is_string($fallback) && $fallback !== '' ? $fallback : null;
    }

    public function formData(): array
    {
        $storedValues = IntegrationSetting::query()->pluck('value', 'key');
        $settings = [];
        $status = [];

        foreach (self::CONFIG_PATHS as $key => $configPath) {
            $isSecret = in_array($key, self::SECRET_KEYS, true);
            $hasStoredValue = $storedValues->has($key);
            $value = $hasStoredValue
                ? ($isSecret ? Crypt::decryptString($storedValues->get($key)) : $storedValues->get($key))
                : config($configPath);
            $configured = is_string($value) && trim($value) !== '';

            if (! $isSecret) {
                $settings[$key] = is_string($value) ? $value : '';
            }

            $status[$key] = [
                'configured' => $configured,
                'source' => $hasStoredValue ? 'dashboard' : ($configured ? 'env' : 'none'),
            ];
        }

        return [
            'settings' => $settings,
            'settingStatus' => $status,
        ];
    }

    public function save(array $values): void
    {
        DB::transaction(function () use ($values): void {
            foreach (self::CONFIG_PATHS as $key => $configPath) {
                if (! array_key_exists($key, $values)) {
                    continue;
                }

                $value = $values[$key];
                $isSecret = in_array($key, self::SECRET_KEYS, true);

                if ($isSecret && (! is_string($value) || trim($value) === '')) {
                    continue;
                }

                if (! is_string($value)) {
                    throw new InvalidArgumentException('Integration settings must be strings.');
                }

                $value = trim($value);
                $storedValue = $isSecret ? Crypt::encryptString($value) : $value;

                IntegrationSetting::query()->updateOrCreate(
                    ['key' => $key],
                    ['value' => $storedValue]
                );
            }
        });
    }
}
