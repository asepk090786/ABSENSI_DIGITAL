<?php

namespace App\Http\Controllers;

use App\Services\IntegrationSettings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class IntegrationSettingsController extends Controller
{
    public function edit(IntegrationSettings $settings)
    {
        return view('setting.integrations', $settings->formData());
    }

    public function update(Request $request, IntegrationSettings $settings)
    {
        $validated = $request->validate([
            'erapor_sso_url' => ['required', 'url', 'max:2048', $this->httpsUrl()],
            'cbt_sso_start_url' => ['required', 'url', 'max:2048', $this->httpsUrl()],
            'cbt_sso_callback_url' => ['required', 'url', 'max:2048', $this->httpsUrl()],
            'cbt_assessment_feed_url' => ['required', 'url', 'max:2048', $this->httpsUrl()],
            'jwt_secret' => ['nullable', 'string', 'min:32', 'max:4096'],
            'simadis_sso_secret' => ['nullable', 'string', 'min:32', 'max:4096'],
            'cbt_assessment_feed_api_key' => ['nullable', 'string', 'min:32', 'max:4096'],
        ]);

        $ssoSecretSubmitted = filled($validated['simadis_sso_secret'] ?? null);
        $feedKeySubmitted = filled($validated['cbt_assessment_feed_api_key'] ?? null);

        if ($ssoSecretSubmitted || $feedKeySubmitted) {
            $ssoSecret = $ssoSecretSubmitted
                ? trim($validated['simadis_sso_secret'])
                : $settings->get('simadis_sso_secret');
            $feedKey = $feedKeySubmitted
                ? trim($validated['cbt_assessment_feed_api_key'])
                : $settings->get('cbt_assessment_feed_api_key');

            if ($ssoSecret !== null && $feedKey !== null && hash_equals($ssoSecret, $feedKey)) {
                throw ValidationException::withMessages([
                    'cbt_assessment_feed_api_key' => 'Secret SSO dan API key CBT harus menggunakan nilai yang berbeda.',
                ]);
            }
        }

        $settings->save($validated);

        return redirect()
            ->route('setting.integrations')
            ->with('success', 'Pengaturan integrasi berhasil disimpan.');
    }

    private function httpsUrl(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $parts = parse_url((string) $value);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $port = $parts['port'] ?? null;

            if (
                $scheme !== 'https'
                || empty($parts['host'])
                || isset($parts['user'])
                || isset($parts['pass'])
                || ($port !== null && $port !== 443)
            ) {
                $fail('URL harus menggunakan HTTPS, tanpa username/password, dan tanpa port selain 443.');
            }
        };
    }
}
