@extends('layouts.app')

@section('title', 'Riwayat Laporan Guru Tidak Masuk')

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
            <h3 class="card-title fw-semibold m-0">Riwayat Laporan Guru Tidak Masuk</h3>
            <a href="{{ route('siswa.laporan_guru.create') }}" class="btn btn-primary btn-sm">
                <i class="ti ti-plus me-1"></i>Buat Laporan
            </a>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Guru</th>
                            <th>Jenis</th>
                            <th>Kelas</th>
                            <th>Jam KBM</th>
                            <th>Mata Pelajaran</th>
                            <th>Keterangan</th>
                            <th>Status</th>
                            <th>Tindak Lanjut</th>
                            <th>Keterangan Tindak Lanjut</th>
                            <th>Bukti</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($laporan as $item)
                            <tr>
                                <td>{{ $item->tanggal->format('d-m-Y') }}</td>
                                <td>{{ $item->nama_guru }}</td>
                                <td>{{ $item->jenis_label }}</td>
                                <td>{{ $item->kelas->nama_kelas ?? '-' }}</td>
                                <td>{{ collect($item->jam_ke ?? [])->map(fn ($jam) => 'Jam ke-' . $jam)->join(', ') ?: '-' }}</td>
                                <td>{{ $item->mata_pelajaran ?: '-' }}</td>
                                <td>{{ $item->keterangan ?: '-' }}</td>
                                <td>
                                    @if($item->status === \App\Models\LaporanGuruTidakHadir::STATUS_RAHASIA)
                                        <span class="badge bg-dark">Rahasia</span>
                                    @else
                                        <span class="badge bg-success">Terbuka</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $item->status_tindak_lanjut === \App\Models\LaporanGuruTidakHadir::TINDAK_LANJUT_DITERIMA ? 'bg-success' : 'bg-secondary' }}">
                                        {{ \App\Models\LaporanGuruTidakHadir::TINDAK_LANJUT_OPTIONS[$item->status_tindak_lanjut] ?? '-' }}
                                    </span>
                                </td>
                                <td>{{ $item->keterangan_tindak_lanjut ?: '-' }}</td>
                                <td>
                                    @if($item->bukti_path)
                                        <a href="{{ route('siswa.laporan_guru.bukti', $item) }}" class="btn btn-sm btn-outline-primary">Lihat bukti</a>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    @if($item->status_tindak_lanjut === \App\Models\LaporanGuruTidakHadir::TINDAK_LANJUT_DITERIMA)
                                        <span class="badge bg-secondary">Terkunci</span>
                                    @else
                                        <a href="{{ route('siswa.laporan_guru.edit', $item) }}" class="btn btn-sm btn-outline-primary">Edit</a>
                                        <form method="POST" action="{{ route('siswa.laporan_guru.destroy', $item) }}" class="d-inline" onsubmit="return confirm('Hapus laporan ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="12" class="text-center text-muted">Belum ada laporan.</td>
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
