@extends('layouts.app')

@section('title', 'Inbox Laporan')

@section('content')
@php
    $badgeTindakLanjut = [
        'menunggu' => 'bg-secondary',
        'diterima' => 'bg-info',
        'diproses' => 'bg-warning',
        'ditolak' => 'bg-danger',
    ];
@endphp
<div class="container-fluid">
    <div class="card mb-3">
        <div class="card-header">
            <h3 class="card-title fw-semibold m-0">Inbox Laporan Saya</h3>
        </div>
        <div class="card-body">
            <p class="text-muted mb-0">Status tindak lanjut laporan yang Anda kirim: <strong>Menunggu</strong>, <strong>Diterima</strong>, <strong>Diproses</strong>, atau <strong>Ditolak</strong>.</p>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">
            <h4 class="card-title m-0">Laporan Guru Tidak Masuk</h4>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Jenis</th>
                        <th>Jam KBM</th>
                        <th>Guru</th>
                        <th>Mata Pelajaran</th>
                        <th>Status Tindak Lanjut</th>
                        <th>Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($laporanGuru as $item)
                        <tr>
                            <td>{{ $item->tanggal->format('d-m-Y') }}</td>
                            <td>{{ $item->jenis_label }}</td>
                            <td>{{ collect($item->jam_ke ?? [])->map(fn ($jam) => 'Jam ke-' . $jam)->join(', ') ?: '-' }}</td>
                            <td>{{ $item->nama_guru }}</td>
                            <td>{{ $item->mata_pelajaran ?: '-' }}</td>
                            <td><span class="badge {{ $badgeTindakLanjut[$item->status_tindak_lanjut] ?? 'bg-secondary' }}">{{ \App\Models\LaporanGuruTidakHadir::TINDAK_LANJUT_OPTIONS[$item->status_tindak_lanjut] ?? '-' }}</span></td>
                            <td>{{ $item->keterangan_tindak_lanjut ?: '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted">Belum ada laporan guru tidak masuk.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h4 class="card-title m-0">Laporan Pelanggaran Siswa</h4>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Siswa Dilaporkan</th>
                        <th>Jenis Pelanggaran</th>
                        <th>Status Tindak Lanjut</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($laporanPelanggaran as $item)
                        <tr>
                            <td>{{ $item->tanggal->format('d-m-Y') }}</td>
                            <td>{{ $item->nama_siswa_terlapor }}</td>
                            <td>{{ $item->jenis_pelanggaran }}</td>
                            <td><span class="badge {{ $badgeTindakLanjut[$item->status_tindak_lanjut] ?? 'bg-secondary' }}">{{ \App\Models\LaporanPelanggaranSiswa::TINDAK_LANJUT_OPTIONS[$item->status_tindak_lanjut] ?? '-' }}</span></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="text-center text-muted">Belum ada laporan pelanggaran siswa.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
