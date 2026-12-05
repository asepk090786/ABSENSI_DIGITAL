@extends('layouts.app')

@section('title', 'Statistik Laporan Guru')

@section('content')
<div class="container-fluid">
    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h3 class="card-title fw-semibold m-0">Statistik Laporan Guru Tidak Masuk</h3>
            <a href="{{ route('pelaporan.guru.index') }}" class="btn btn-outline-primary btn-sm">Lihat Semua Laporan</a>
        </div>
        <div class="card-body">
            <div style="height: 360px">
                <canvas id="laporanGuruChart" aria-label="Grafik jumlah laporan per guru" role="img"></canvas>
            </div>
            @if($statistik->count() > 10)
                <p class="text-muted small mb-0">Grafik menampilkan 10 guru dengan laporan terbanyak. Tabel di bawah menampilkan seluruh guru yang dilaporkan.</p>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h4 class="card-title m-0">Rekap Laporan per Guru</h4>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Nama</th>
                        <th>NIP</th>
                        <th>Laporan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($statistik as $index => $item)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>{{ $item->nama }}</td>
                            <td>{{ $item->nip ?: '-' }}</td>
                            <td><span class="badge bg-primary">{{ $item->jumlah_laporan }}</span></td>
                            <td>
                                <a href="{{ route('pelaporan.guru.index', ['guru_id' => $item->id]) }}" class="btn btn-sm btn-outline-primary">
                                    Lihat laporan
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted">Belum ada laporan guru.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mt-3 mb-3">
        <div class="card-header">
            <h4 class="card-title m-0">Statistik Kelas Pelapor</h4>
        </div>
        <div class="card-body">
            <div style="height: 360px">
                <canvas id="laporanKelasChart" aria-label="Grafik jumlah laporan per kelas pelapor" role="img"></canvas>
            </div>
            @if($statistikKelas->count() > 10)
                <p class="text-muted small mb-0">Grafik menampilkan 10 kelas dengan laporan terbanyak. Tabel di bawah menampilkan seluruh kelas pelapor.</p>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h4 class="card-title m-0">Rekap Laporan per Kelas Pelapor</h4>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Kelas Pelapor</th>
                        <th>Laporan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($statistikKelas as $index => $item)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>{{ $item->nama_kelas }}</td>
                            <td><span class="badge bg-primary">{{ $item->jumlah_laporan }}</span></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="text-center text-muted">Belum ada laporan per kelas.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@if($chartStatistik->isNotEmpty() || $chartStatistikKelas->isNotEmpty())
    @push('js')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
    @if($chartStatistik->isNotEmpty())
    <script>
        new Chart(document.getElementById('laporanGuruChart'), {
            type: 'bar',
            data: {
                labels: @json($chartStatistik->pluck('nama')->values()),
                datasets: [{
                    label: 'Jumlah Laporan',
                    data: @json($chartStatistik->pluck('jumlah_laporan')->map(fn ($jumlah) => (int) $jumlah)->values()),
                    backgroundColor: 'rgba(32, 107, 196, 0.75)',
                    borderColor: '#206bc4',
                    borderWidth: 1,
                    borderRadius: 4
                }]
            },
            options: {
                indexAxis: 'y',
                maintainAspectRatio: false,
                responsive: true,
                scales: {
                    x: { beginAtZero: true, ticks: { precision: 0 } }
                },
                plugins: {
                    legend: { display: false }
                }
            }
        });
    </script>
    @endif
    @endpush
@endif
@if($chartStatistikKelas->isNotEmpty())
    @push('js')
    <script>
        new Chart(document.getElementById('laporanKelasChart'), {
            type: 'bar',
            data: {
                labels: @json($chartStatistikKelas->pluck('nama_kelas')->values()),
                datasets: [{
                    label: 'Jumlah Laporan',
                    data: @json($chartStatistikKelas->pluck('jumlah_laporan')->map(fn ($jumlah) => (int) $jumlah)->values()),
                    backgroundColor: 'rgba(32, 107, 196, 0.75)',
                    borderColor: '#206bc4',
                    borderWidth: 1,
                    borderRadius: 4
                }]
            },
            options: {
                indexAxis: 'y',
                maintainAspectRatio: false,
                responsive: true,
                scales: {
                    x: { beginAtZero: true, ticks: { precision: 0 } }
                },
                plugins: {
                    legend: { display: false }
                }
            }
        });
    </script>
    @endpush
@endif
@endsection
