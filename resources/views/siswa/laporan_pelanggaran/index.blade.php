@extends('layouts.app')

@section('title', 'Riwayat Laporan Pelanggaran Siswa')

@section('content')
<div class="container-fluid">
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h3 class="card-title fw-semibold m-0">Riwayat Laporan Pelanggaran Siswa</h3>
            <a href="{{ route('siswa.laporan_pelanggaran.create') }}" class="btn btn-primary btn-sm">
                <i class="ti ti-plus me-1"></i>Buat Laporan
            </a>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Siswa Dilaporkan</th>
                            <th>Kelas</th>
                            <th>Jenis Pelanggaran</th>
                            <th>Keterangan</th>
                            <th>Status</th>
                            <th>Bukti</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($laporan as $item)
                            <tr>
                                <td>{{ $item->tanggal->format('d-m-Y') }}</td>
                                <td>{{ $item->nama_siswa_terlapor }}</td>
                                <td>{{ $item->kelas->nama_kelas ?? '-' }}</td>
                                <td>{{ $item->jenis_pelanggaran }}</td>
                                <td>{{ $item->keterangan ?: '-' }}</td>
                                <td>
                                    @if($item->status === \App\Models\LaporanPelanggaranSiswa::STATUS_RAHASIA)
                                        <span class="badge bg-dark">Rahasia</span>
                                    @else
                                        <span class="badge bg-success">Terbuka</span>
                                    @endif
                                </td>
                                <td>
                                    @if($item->bukti_path)
                                        <a href="{{ route('siswa.laporan_pelanggaran.bukti', $item) }}" class="btn btn-sm btn-outline-primary">Lihat bukti</a>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('siswa.laporan_pelanggaran.edit', $item) }}" class="btn btn-sm btn-outline-primary">Edit</a>
                                    <form method="POST" action="{{ route('siswa.laporan_pelanggaran.destroy', $item) }}" class="d-inline" onsubmit="return confirm('Hapus laporan ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted">Belum ada laporan.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3">
                {{ $laporan->links() }}
            </div>
        </div>
    </div>
</div>
@endsection
