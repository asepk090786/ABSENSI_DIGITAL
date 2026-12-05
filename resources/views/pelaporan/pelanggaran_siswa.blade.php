@extends('layouts.app')

@section('title', 'Laporan Pelanggaran Siswa')

@section('content')
<div class="container-fluid">
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h3 class="card-title fw-semibold m-0">Laporan Pelanggaran Siswa</h3>
            <a href="{{ route('pelaporan.guru.index') }}" class="btn btn-outline-primary btn-sm">Laporan Guru Tidak Masuk</a>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Pelapor</th>
                            <th>Kelas</th>
                            <th>Siswa Dilaporkan</th>
                            <th>Jenis Pelanggaran</th>
                            <th>Keterangan</th>
                            <th>Status</th>
                            <th>Tindak Lanjut</th>
                            <th>Bukti</th>
                            @if(auth()->user()->hasRole('Admin'))<th class="text-end">Aksi</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($laporan as $item)
                            <tr>
                                <td>{{ $item->tanggal->format('d-m-Y') }}</td>
                                <td>
                                    @if($isAdmin || $item->status !== \App\Models\LaporanPelanggaranSiswa::STATUS_RAHASIA)
                                        {{ $item->siswa->nama ?? $item->user->name ?? '-' }}
                                    @else
                                        <span class="text-muted fst-italic">Dirahasiakan</span>
                                    @endif
                                </td>
                                <td>{{ $item->kelas->nama_kelas ?? '-' }}</td>
                                <td>{{ $item->nama_siswa_terlapor }}</td>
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
                                    @if($bisaAturStatus)
                                        <form method="POST" action="{{ route('pelaporan.pelanggaran.status', $item) }}" class="d-flex gap-1">
                                            @csrf
                                            @method('PATCH')
                                            <select name="status_tindak_lanjut" class="form-select form-select-sm">
                                                @foreach($tindakLanjutOptions as $value => $label)
                                                    <option value="{{ $value }}" @selected($item->status_tindak_lanjut === $value)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                            <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                                        </form>
                                    @else
                                        {{ $tindakLanjutOptions[$item->status_tindak_lanjut] ?? '-' }}
                                    @endif
                                </td>
                                <td>
                                    @if($item->bukti_path)
                                        <a href="{{ route('pelaporan.pelanggaran.bukti', $item) }}" class="btn btn-sm btn-outline-primary">Lihat bukti</a>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                @if(auth()->user()->hasRole('Admin'))
                                <td class="text-end text-nowrap">
                                    @if($item->dihapus_pelapor_at)
                                        <span class="badge bg-secondary mb-1">Dihapus pelapor {{ $item->dihapus_pelapor_at->format('d/m/Y H:i') }}</span><br>
                                    @endif
                                    <a href="{{ route('siswa.laporan_pelanggaran.edit', $item) }}" class="btn btn-sm btn-outline-primary">Edit</a>
                                    <form method="POST" action="{{ route('siswa.laporan_pelanggaran.destroy', $item) }}" class="d-inline" onsubmit="return confirm('Hapus laporan ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                                    </form>
                                </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center text-muted">Belum ada laporan.</td>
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
