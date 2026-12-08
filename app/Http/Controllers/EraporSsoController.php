<?php

namespace App\Http\Controllers;

use App\Services\SettingsManager;
use App\Services\IntegrationSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

class EraporSsoController extends Controller
{
    public function redirect(SettingsManager $settings, IntegrationSettings $integrationSettings): RedirectResponse
    {
        $user = auth()->user();
        $isAdmin = $user->hasRole('Admin');
        $isStudent = $user->hasRole('Siswa');
        abort_unless($isAdmin || $user->hasAnyRole([
            'Guru',
            'Guru Mapel',
            'Guru Kelas',
            'Wali Kelas',
            'Guru BK',
            'Guru Piket',
            'Pembina',
            'Kepala Sekolah',
            'Wakil Kepala Sekolah',
            'Siswa',
        ]), 403);
        abort_unless($user->is_active, 403, 'Akun SIMADIS tidak aktif.');

        $menuVisibility = $settings->get('menu_visibility', ['guru' => [], 'siswa' => []]);

        $guruEnabledMenus = $menuVisibility['guru'] ?? [];
        $siswaEnabledMenus = $menuVisibility['siswa'] ?? [];

        if ($isAdmin) {
            $identity = trim((string) $user->username);
        } elseif ($isStudent) {
            abort_unless(empty($siswaEnabledMenus) || in_array('integrations_erapor_sso', $siswaEnabledMenus, true), 403, 'Menu e-Rapor dinonaktifkan oleh admin.');
            $identity = trim((string) ($user->guru?->nip ?? ''));
            if ($identity === '' && $user->siswa) {
                $identity = trim((string) ($user->siswa->nisn ?? $user->siswa->nis ?? ''));
            }
        } else {
            abort_unless(empty($guruEnabledMenus) || in_array('integrations_erapor_sso', $guruEnabledMenus, true), 403, 'Menu e-Rapor dinonaktifkan oleh admin.');
            $identity = trim((string) ($user->nip ?: $user->guru?->nip));
        }

        $secret = (string) $integrationSettings->get('simadis_sso_secret');
        $target = trim((string) $integrationSettings->get('erapor_sso_url'));
        abort_unless($identity !== '' && $secret !== '' && filter_var($target, FILTER_VALIDATE_URL), 503, 'Akses cepat e-Rapor belum dikonfigurasi.');

        $payload = [
            'aud' => 'erapor',
            'jti' => (string) Str::uuid(),
            'iat' => now()->timestamp,
            'exp' => now()->addSeconds(60)->timestamp,
        ];
        if ($isAdmin) {
            $gender = strtoupper(trim((string) $user->jenis_kelamin));
            abort_unless(in_array($gender, ['L', 'P'], true), 422, 'Lengkapi jenis kelamin akun Admin SIMADIS sebelum login ke e-Rapor.');
            $payload['role'] = 'admin';
            $payload['simadis_user_id'] = (int) $user->id;
            $payload['username'] = $identity;
            $payload['name'] = trim((string) $user->name);
            $payload['email'] = $user->email;
            $payload['nip'] = $user->nip;
            $payload['jenis_kelamin'] = $gender;
        } elseif (! $isStudent) {
            $payload['role'] = 'guru';
            $payload['nip'] = $identity;
        } else {
            $payload['nip'] = $identity;
        }

        $encoded = rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');
        $token = $encoded . '.' . hash_hmac('sha256', $encoded, $secret);

        return redirect()->away(rtrim($target, '/') . '?token=' . urlencode($token))
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    }
}