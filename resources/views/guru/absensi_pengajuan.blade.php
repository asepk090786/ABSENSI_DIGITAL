@extends('layouts.app')

@section('title', 'Pengajuan Absensi Saya')

@section('content')
<div class="container-fluid">
    <div class="page-header d-print-none mb-4">
        <h2 class="page-title">Pengajuan Absensi Saya</h2>
        <div class="text-muted">Ajukan Izin, Sakit, atau Dinas Luar untuk diverifikasi Admin.</div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card mb-3">
        <div class="card-header"><h3 class="card-title">Buat Pengajuan</h3></div>
        <div class="card-body">
            <form method="POST" action="{{ route('guru.absensi_guru.pengajuan.store') }}" class="row g-3" enctype="multipart/form-data">
                @csrf
                <div class="col-md-3">
                    <label class="form-label" for="tanggalPengajuan">Tanggal</label>
                    <input id="tanggalPengajuan" type="date" name="tanggal" class="form-control" value="{{ old('tanggal', now()->toDateString()) }}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="statusPengajuan">Jenis Pengajuan</label>
                    <select id="statusPengajuan" name="status_absensi" class="form-select" required>
                        <option value="">Pilih status</option>
                        @foreach($statusOptions as $value => $label)
                            <option value="{{ $value }}" @selected(old('status_absensi') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="keteranganPengajuan">Keterangan</label>
                    <input id="keteranganPengajuan" type="text" name="keterangan" class="form-control" maxlength="255" value="{{ old('keterangan') }}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="buktiPengajuan">Bukti Dukung (opsional)</label>
                    <input id="buktiPengajuan" type="file" name="bukti" class="form-control" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
                    <div class="form-hint">PDF, JPG, JPEG, atau PNG; maksimal 5 MB.</div>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Kirim Pengajuan</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3 class="card-title">Riwayat Pengajuan</h3></div>
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Pengajuan</th>
                        <th>Keterangan</th>
                        <th>Bukti Dukung</th>
                        <th>Status Verifikasi</th>
                        <th>Waktu Verifikasi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($pengajuan as $item)
                        <tr>
                            <td>{{ $item->tanggal->format('d/m/Y') }}</td>
                            <td>{{ $statusOptions[$item->status_absensi] }}</td>
                            <td>{{ $item->keterangan }}</td>
                            <td>
                                @if($item->bukti_path)
                                    <a href="{{ route('guru.absensi_guru.pengajuan.bukti', $item) }}" class="btn btn-sm btn-outline-primary">Lihat Bukti</a>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                            <td>
                                @php
                                    $badge = [
                                        \App\Models\PengajuanAbsensiGuru::STATUS_MENUNGGU => 'bg-warning text-dark',
                                        \App\Models\PengajuanAbsensiGuru::STATUS_DISETUJUI => 'bg-success',
                                        \App\Models\PengajuanAbsensiGuru::STATUS_DITOLAK => 'bg-danger',
                                    ][$item->status_verifikasi] ?? 'bg-secondary';
                                @endphp
                                <span class="badge {{ $badge }}">{{ ucfirst($item->status_verifikasi) }}</span>
                            </td>
                            <td>{{ $item->diverifikasi_pada?->format('d/m/Y H:i') ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted">Belum ada pengajuan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer">{{ $pengajuan->links() }}</div>
    </div>
</div>
@endsection
