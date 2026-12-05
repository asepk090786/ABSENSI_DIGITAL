@extends('layouts.app')

@section('title','Dashboard Tenaga Pendidikan')

@section('content')
<div class="welcome-banner">
    <h3><i class="ti ti-users-group me-2"></i>Dashboard Tenaga Pendidikan</h3>
    <p>Selamat datang, {{ $tenagaPendidikan->nama ?? auth()->user()->name }}.</p>
</div>

<div class="row g-3">
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-body">
                <h3 class="card-title">Data Kepegawaian</h3>
                @if($tenagaPendidikan)
                    <p class="mb-1"><strong>{{ $tenagaPendidikan->nama }}</strong></p>
                    <p class="text-muted mb-1">{{ $tenagaPendidikan->jabatan ?? 'Jabatan belum diisi' }}</p>
                    <p class="text-muted mb-3">NIP: {{ $tenagaPendidikan->nip ?? '-' }}</p>
                @else
                    <p class="text-muted">Data tenaga pendidikan belum terhubung ke akun ini.</p>
                @endif
                <a href="{{ route('tenaga_pendidikan.my_data') }}" class="btn btn-primary">Lihat Data Saya</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-body">
                <h3 class="card-title">Tugas Tambahan</h3>
                <p class="text-muted">{{ $tugasTambahan->count() }} tugas tercatat untuk Anda.</p>
                @if($tugasTambahan->isNotEmpty())
                    <ul class="mb-3">
                        @foreach($tugasTambahan->take(5) as $tugas)
                            <li>{{ $tugas->tugas }}</li>
                        @endforeach
                    </ul>
                @endif
                <a href="{{ route('tugas_tambahan.index') }}" class="btn btn-primary">Lihat Tugas</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-body">
                <h3 class="card-title">Layanan Kepegawaian</h3>
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('administrasi_ptk.index') }}" class="btn btn-outline-primary">Administrasi PTK</a>
                    <a href="{{ route('dokumen_kepegawaian.index') }}" class="btn btn-outline-primary">Dokumen</a>
                    <a href="{{ route('pengajuan.index') }}" class="btn btn-outline-primary">Pengajuan</a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
