@extends('layouts.app')

@section('title', 'Laporan Guru Tidak Masuk')

@section('content')
<div class="container-fluid">
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h3 class="card-title fw-semibold m-0">Laporan Guru Tidak Masuk</h3>
            <div class="d-flex gap-2">
                <a href="{{ route('pelaporan.guru.statistik') }}" class="btn btn-outline-primary btn-sm">Statistik</a>
                <a href="{{ route('pelaporan.pelanggaran.index') }}" class="btn btn-outline-primary btn-sm">Laporan Pelanggaran Siswa</a>
            </div>
        </div>
        <div class="card-body">
            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif
            @if($guruFilter)
                <div class="alert alert-info d-flex justify-content-between align-items-center">
                    <span>Menampilkan laporan guru: {{ $laporan->first()?->nama_guru ?? 'Guru terpilih' }}</span>
                    <a href="{{ route('pelaporan.guru.index') }}" class="btn btn-sm btn-outline-secondary">Hapus filter</a>
                </div>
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
            <p class="text-muted">Aktifkan toggle Diterima dan isi keterangan, lalu simpan. Laporan yang diterima tidak dapat diedit atau dihapus oleh pelapor; matikan toggle untuk membukanya kembali.</p>
            @if($bisaAturStatus)
                <form method="POST" action="{{ route('pelaporan.guru.bulk-verifikasi') }}" id="bulkVerifikasiForm" class="row g-2 align-items-end mb-3">
                    @csrf
                    @method('PATCH')
                    <div class="col-md-6">
                        <label for="bulkKeterangan" class="form-label">Keterangan verifikasi untuk laporan terpilih</label>
                        <input type="text" name="keterangan_tindak_lanjut" id="bulkKeterangan" class="form-control" maxlength="1000" required placeholder="Masukkan keterangan keputusan">
                    </div>
                    <div class="col-md-auto">
                        <button type="submit" class="btn btn-primary" data-bulk-verifikasi-submit>Verifikasi Terpilih</button>
                    </div>
                    <div class="col-12">
                        <small class="text-muted">Pilih laporan yang belum diterima pada halaman ini.</small>
                    </div>
                </form>
            @endif
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead>
                        <tr>
                            @if($bisaAturStatus)
                                <th><input type="checkbox" class="form-check-input" data-select-all aria-label="Pilih semua laporan yang belum diterima di halaman ini"></th>
                            @endif
                            <th>Waktu &amp; Kelas</th>
                            <th>Guru &amp; Mapel</th>
                            <th>Pelapor</th>
                            <th style="min-width: 220px">Keterangan</th>
                            <th>Status</th>
                            <th style="min-width: 230px">Diterima</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($laporan as $item)
                            @php
                                $diterima = $item->status_tindak_lanjut === \App\Models\LaporanGuruTidakHadir::TINDAK_LANJUT_DITERIMA;
                                $jamLabel = collect($item->jam_ke ?? [])->map(fn ($jam) => 'Jam ke-' . $jam)->join(', ');
                            @endphp
                            <tr>
                                @if($bisaAturStatus)
                                    <td>
                                        @unless($diterima)
                                            <input type="checkbox" class="form-check-input" name="laporan_ids[]" value="{{ $item->id }}" form="bulkVerifikasiForm" data-bulk-verifikasi-item aria-label="Pilih laporan {{ $item->nama_guru }}">
                                        @endunless
                                    </td>
                                @endif
                                <td class="text-nowrap">
                                    <div class="fw-semibold">{{ $item->tanggal->format('d-m-Y') }}</div>
                                    <div class="text-muted small">{{ $item->kelas->nama_kelas ?? '-' }}</div>
                                    <div class="text-muted small">{{ $jamLabel ?: '-' }}</div>
                                </td>
                                <td>
                                    <div class="fw-semibold">{{ $item->nama_guru }}</div>
                                    <div class="text-muted small">{{ $item->mata_pelajaran ?: '-' }}</div>
                                    <span class="badge bg-primary text-white mt-1">{{ $item->jenis_label }}</span>
                                </td>
                                <td>
                                    @if($isAdmin || $item->status !== \App\Models\LaporanGuruTidakHadir::STATUS_RAHASIA)
                                        {{ $item->siswa->nama ?? '-' }}
                                    @else
                                        <span class="text-muted fst-italic">Dirahasiakan</span>
                                    @endif
                                    <div class="mt-1">
                                        @if($item->status === \App\Models\LaporanGuruTidakHadir::STATUS_RAHASIA)
                                            <span class="badge bg-dark">Rahasia</span>
                                        @else
                                            <span class="badge bg-success text-white">Terbuka</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div>{{ $item->keterangan ?: '-' }}</div>
                                    @if($item->keterangan_tindak_lanjut)
                                        <div class="small text-muted mt-1"><strong>Keterangan Tindak Lanjut:</strong> {{ $item->keterangan_tindak_lanjut }}</div>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $diterima ? 'bg-success' : 'bg-secondary' }}">{{ $tindakLanjutOptions[$item->status_tindak_lanjut] ?? '-' }}</span>
                                    @if($diterima)
                                        <div class="small text-muted mt-1">Terkunci untuk pelapor</div>
                                    @endif
                                    @if($item->tindak_lanjut_aksi)
                                        <div class="mt-1"><span class="badge bg-warning text-dark">{{ $item->aksi_label }}</span></div>
                                        @if($item->keterangan_aksi)
                                            <div class="small text-muted">{{ $item->keterangan_aksi }}</div>
                                        @endif
                                        <div class="small text-muted">Agenda jam ini dikunci (Admin)</div>
                                    @endif
                                </td>
                                <td>
                                    @if($bisaAturStatus)
                                        <form method="POST" action="{{ route('pelaporan.guru.status', $item) }}" data-terima-form>
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status_tindak_lanjut" value="{{ $item->status_tindak_lanjut }}">
                                            <label class="form-check form-switch m-0">
                                                <input class="form-check-input" type="checkbox" data-terima-switch @checked($diterima)>
                                                <span class="form-check-label">{{ $diterima ? 'Diterima' : 'Belum diterima' }}</span>
                                            </label>
                                            <div class="mt-2 {{ $diterima ? '' : 'd-none' }}" data-terima-note>
                                                <textarea name="keterangan_tindak_lanjut" class="form-control form-control-sm" rows="2" maxlength="1000" placeholder="Keterangan keputusan" @required($diterima)>{{ old('keterangan_tindak_lanjut', $item->keterangan_tindak_lanjut) }}</textarea>
                                                <button type="submit" class="btn btn-sm btn-primary mt-1">Simpan</button>
                                            </div>
                                        </form>
                                    @else
                                        <span class="text-muted">{{ $diterima ? 'Diterima' : 'Belum diterima' }}</span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    @if($item->dihapus_pelapor_at)
                                        <span class="badge bg-secondary mb-1">Dihapus pelapor {{ $item->dihapus_pelapor_at->format('d/m/Y H:i') }}</span><br>
                                    @endif
                                    @if($item->bukti_path)
                                        <a href="{{ route('pelaporan.guru.bukti', $item) }}" class="btn btn-sm btn-outline-secondary">Bukti</a>
                                    @endif
                                    @if($bisaAturStatus)
                                        <button type="button" class="btn btn-sm btn-warning" data-aksi-open
                                            data-action="{{ route('pelaporan.guru.aksi', $item) }}"
                                            data-current="{{ $item->tindak_lanjut_aksi }}"
                                            data-keterangan="{{ $item->keterangan_aksi }}">Tindak Lanjut</button>
                                    @endif
                                    @if($isAdmin)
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
                                <td colspan="{{ $bisaAturStatus ? 8 : 7 }}" class="text-center text-muted">Belum ada laporan.</td>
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
@if($bisaAturStatus)
<dialog id="aksiDialog" style="border:0;border-radius:8px;padding:0;max-width:340px;width:90%;box-shadow:0 10px 40px rgba(0,0,0,.25)">
    <form method="POST" id="aksiForm" class="d-grid gap-2 p-3">
        @csrf
        @method('PATCH')
        <h4 class="m-0">Tindak Lanjut Guru</h4>
        <p class="text-muted small m-0">Agenda guru pada jam yang dilaporkan akan dikunci dan hanya dapat diisi Admin.</p>
        <div>
            <label class="form-label small mb-1" for="aksiKeterangan">Keterangan Lainnya (diisi admin)</label>
            <textarea name="keterangan_aksi" id="aksiKeterangan" class="form-control form-control-sm" rows="3" maxlength="1000" placeholder="Wajib untuk pilihan Diterima dan Keterangan Lainnya"></textarea>
        </div>
        @foreach(\App\Models\LaporanGuruTidakHadir::AKSI_OPTIONS as $aksiValue => $aksiLabel)
            <button type="submit" name="tindak_lanjut_aksi" value="{{ $aksiValue }}" data-aksi-option="{{ $aksiValue }}" data-butuh-keterangan="{{ in_array($aksiValue, \App\Models\LaporanGuruTidakHadir::AKSI_BUTUH_KETERANGAN, true) ? 1 : 0 }}" class="btn btn-outline-primary">{{ $aksiLabel }}</button>
        @endforeach
        <button type="submit" name="tindak_lanjut_aksi" value="" id="aksiReset" class="btn btn-outline-secondary">Batalkan &amp; buka kunci agenda</button>
        <button type="button" class="btn btn-link text-muted" data-aksi-close>Tutup</button>
    </form>
</dialog>
@endif
@push('js')
<script>
    const aksiDialog = document.getElementById('aksiDialog');
    if (aksiDialog) {
        const aksiForm = document.getElementById('aksiForm');
        document.querySelectorAll('[data-aksi-open]').forEach((button) => {
            button.addEventListener('click', () => {
                aksiForm.action = button.dataset.action;
                aksiForm.querySelectorAll('[data-aksi-option]').forEach((option) => {
                    const aktif = option.dataset.aksiOption === button.dataset.current;
                    option.classList.toggle('btn-primary', aktif);
                    option.classList.toggle('btn-outline-primary', !aktif);
                });
                document.getElementById('aksiKeterangan').value = button.dataset.keterangan || '';
                document.getElementById('aksiReset').classList.toggle('d-none', !button.dataset.current);
                aksiDialog.showModal();
            });
        });
        aksiForm.addEventListener('submit', (event) => {
            const pemicu = event.submitter;
            const keterangan = document.getElementById('aksiKeterangan');
            if (pemicu && pemicu.dataset.butuhKeterangan === '1' && !keterangan.value.trim()) {
                event.preventDefault();
                keterangan.focus();
                keterangan.classList.add('is-invalid');
            }
        });
        aksiDialog.querySelector('[data-aksi-close]').addEventListener('click', () => aksiDialog.close());
        aksiDialog.addEventListener('click', (event) => {
            if (event.target === aksiDialog) aksiDialog.close();
        });
    }

    document.querySelectorAll('[data-terima-form]').forEach((form) => {
        const toggle = form.querySelector('[data-terima-switch]');
        const status = form.querySelector('[name="status_tindak_lanjut"]');
        const noteBox = form.querySelector('[data-terima-note]');
        const note = form.querySelector('textarea');

        toggle.addEventListener('change', () => {
            if (toggle.checked) {
                status.value = @json(\App\Models\LaporanGuruTidakHadir::TINDAK_LANJUT_DITERIMA);
                noteBox.classList.remove('d-none');
                note.required = true;
                note.focus();
                return;
            }

            status.value = @json(\App\Models\LaporanGuruTidakHadir::TINDAK_LANJUT_MENUNGGU);
            note.required = false;
            form.submit();
        });
    });

    const bulkVerifikasiForm = document.getElementById('bulkVerifikasiForm');
    if (bulkVerifikasiForm) {
        const pilihanLaporan = [...document.querySelectorAll('[data-bulk-verifikasi-item]')];
        const pilihSemua = document.querySelector('[data-select-all]');

        pilihSemua.addEventListener('change', () => {
            pilihanLaporan.forEach((checkbox) => {
                checkbox.checked = pilihSemua.checked;
            });
        });
        pilihanLaporan.forEach((checkbox) => {
            checkbox.addEventListener('change', () => {
                pilihSemua.checked = pilihanLaporan.length > 0 && pilihanLaporan.every((item) => item.checked);
            });
        });
        bulkVerifikasiForm.addEventListener('submit', (event) => {
            if (!pilihanLaporan.some((checkbox) => checkbox.checked)) {
                event.preventDefault();
                alert('Pilih minimal satu laporan yang belum diterima.');
            }
        });
    }
</script>
@endpush
@endsection
