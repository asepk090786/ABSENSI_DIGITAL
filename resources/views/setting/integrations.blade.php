@extends('layouts.app', ['pageSlug' => 'setting-integrations'])

@section('title', 'Pengaturan Integrasi')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="mb-0">Pengaturan Integrasi &amp; API</h3>
    </div>

    @if (session('success'))
        <div class="alert alert-success" role="status">{{ session('success') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <div class="fw-semibold mb-1">Pengaturan belum disimpan.</div>
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="alert alert-warning">
        Nilai rahasia disimpan terenkripsi dan tidak ditampilkan kembali. Kosongkan kolom rahasia untuk mempertahankan nilai saat ini. Perubahan JWT secret dapat membatalkan token yang masih aktif.
    </div>

    <form action="{{ route('setting.integrations.update') }}" method="POST">
        @csrf
        @method('PUT')

        <div class="card mb-4">
            <div class="card-header">
                <h3 class="card-title">SSO e-Rapor</h3>
            </div>
            <div class="card-body">
                <label class="form-label" for="erapor_sso_url">URL SSO e-Rapor</label>
                <input
                    type="url"
                    class="form-control @error('erapor_sso_url') is-invalid @enderror"
                    id="erapor_sso_url"
                    name="erapor_sso_url"
                    value="{{ old('erapor_sso_url', $settings['erapor_sso_url']) }}"
                    required
                >
                @error('erapor_sso_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header">
                <h3 class="card-title">SSO dan Feed CBT</h3>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label" for="cbt_sso_start_url">URL mulai SSO CBT</label>
                    <input
                        type="url"
                        class="form-control @error('cbt_sso_start_url') is-invalid @enderror"
                        id="cbt_sso_start_url"
                        name="cbt_sso_start_url"
                        value="{{ old('cbt_sso_start_url', $settings['cbt_sso_start_url']) }}"
                        required
                    >
                    @error('cbt_sso_start_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="mb-3">
                    <label class="form-label" for="cbt_sso_callback_url">URL callback SSO CBT</label>
                    <input
                        type="url"
                        class="form-control @error('cbt_sso_callback_url') is-invalid @enderror"
                        id="cbt_sso_callback_url"
                        name="cbt_sso_callback_url"
                        value="{{ old('cbt_sso_callback_url', $settings['cbt_sso_callback_url']) }}"
                        required
                    >
                    @error('cbt_sso_callback_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div>
                    <label class="form-label" for="cbt_assessment_feed_url">URL feed hasil asesmen</label>
                    <input
                        type="url"
                        class="form-control @error('cbt_assessment_feed_url') is-invalid @enderror"
                        id="cbt_assessment_feed_url"
                        name="cbt_assessment_feed_url"
                        value="{{ old('cbt_assessment_feed_url', $settings['cbt_assessment_feed_url']) }}"
                        required
                    >
                    @error('cbt_assessment_feed_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header">
                <h3 class="card-title">Secret dan API key</h3>
            </div>
            <div class="card-body">
                @php
                    $secretFields = [
                        'jwt_secret' => ['label' => 'JWT secret', 'help' => 'Minimal 32 karakter. Mengganti secret dapat membatalkan token yang masih aktif.'],
                        'simadis_sso_secret' => ['label' => 'Secret SSO SIMADIS', 'help' => 'Gunakan nilai unik, berbeda dari API key CBT.'],
                        'cbt_assessment_feed_api_key' => ['label' => 'API key feed asesmen CBT', 'help' => 'Gunakan nilai unik, berbeda dari secret SSO SIMADIS.'],
                    ];
                @endphp

                @foreach ($secretFields as $key => $field)
                    <div class="mb-3">
                        <label class="form-label" for="{{ $key }}">{{ $field['label'] }}</label>
                        <input
                            type="password"
                            class="form-control @error($key) is-invalid @enderror"
                            id="{{ $key }}"
                            name="{{ $key }}"
                            value=""
                            minlength="32"
                            maxlength="4096"
                            autocomplete="new-password"
                            placeholder="Kosongkan untuk mempertahankan nilai"
                        >
                        @error($key)<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">
                            {{ $field['help'] }}
                            @if ($settingStatus[$key]['configured'])
                                <span class="badge bg-success ms-1">Sudah diatur ({{ $settingStatus[$key]['source'] === 'dashboard' ? 'dashboard' : 'environment' }})</span>
                            @else
                                <span class="badge bg-secondary ms-1">Belum diatur</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <button type="submit" class="btn btn-primary">Simpan Pengaturan</button>
        <a href="{{ route('home') }}" class="btn btn-outline-secondary ms-2">Kembali</a>
    </form>
@endsection
