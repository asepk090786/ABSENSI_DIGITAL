@extends('layouts.app')

@section('title', 'Lapor Guru Tidak Masuk')

@section('content')
@php
    $editing = isset($laporan);
    $v = fn ($key, $default = null) => old($key, $editing ? $laporan->{$key} : $default);
@endphp
<div class="container-fluid">
    <div class="card">
        <div class="card-header">
            <h3 class="card-title fw-semibold m-0">{{ $editing ? 'Edit Laporan Guru Tidak Masuk' : 'Lapor Guru Tidak Masuk Kelas' }}</h3>
        </div>
        <div class="card-body">
            @if($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ $editing ? route('siswa.laporan_guru.update', $laporan) : route('siswa.laporan_guru.store') }}" enctype="multipart/form-data">
                @csrf
                @if($editing) @method('PUT') @endif
                <div class="mb-3">
                    <label class="form-label" for="jenis">Jenis Laporan <span class="text-danger">*</span></label>
                    <select name="jenis" id="jenis" class="form-select @error('jenis') is-invalid @enderror" required>
                        @foreach($jenisOptions as $value => $label)
                            <option value="{{ $value }}" {{ $v('jenis', 'guru_tidak_masuk') === $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('jenis')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3 d-none" id="jenis_lainnya_wrapper">
                    <label class="form-label" for="jenis_lainnya">Sebutkan Jenis Laporan <span class="text-danger">*</span></label>
                    <input type="text" name="jenis_lainnya" id="jenis_lainnya" class="form-control @error('jenis_lainnya') is-invalid @enderror" value="{{ $v('jenis_lainnya') }}" maxlength="255">
                    @error('jenis_lainnya')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label" for="guru_id">Guru <span class="text-danger">*</span></label>
                    <select name="guru_id" id="guru_id" class="form-select @error('guru_id') is-invalid @enderror" required>
                        <option value="">-- Pilih Guru --</option>
                        @foreach($guruOptions as $guru)
                            <option value="{{ $guru['id'] }}" {{ $v('guru_id') == $guru['id'] ? 'selected' : '' }}>{{ $guru['nama'] }}</option>
                        @endforeach
                    </select>
                    @error('guru_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label" for="mata_pelajaran_id">Mata Pelajaran <span class="text-danger">*</span></label>
                    <select name="mata_pelajaran_id" id="mata_pelajaran_id" class="form-select @error('mata_pelajaran_id') is-invalid @enderror" required disabled>
                        <option value="">-- Pilih guru terlebih dahulu --</option>
                    </select>
                    @error('mata_pelajaran_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label">Jam KBM yang dilaporkan <span class="text-muted">(pilih satu atau lebih)</span></label>
                    <div id="jam_kbm_options" class="d-flex flex-wrap gap-3">
                        <span class="text-muted">Pilih guru, mata pelajaran, dan tanggal terlebih dahulu.</span>
                    </div>
                    <div class="form-text">Pilihan mengikuti jadwal KBM aktif untuk kelas Anda pada hari tersebut.</div>
                    @error('jam_ke')<div class="text-danger small">{{ $message }}</div>@enderror
                    @error('jam_ke.*')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label" for="tanggal">Tanggal <span class="text-danger">*</span></label>
                    <input type="date" name="tanggal" id="tanggal" class="form-control @error('tanggal') is-invalid @enderror" value="{{ old('tanggal', $editing ? $laporan->tanggal->format('Y-m-d') : date('Y-m-d')) }}" max="{{ date('Y-m-d') }}" required>
                    @error('tanggal')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label" for="status">Status Laporan <span class="text-danger">*</span></label>
                    <select name="status" id="status" class="form-select @error('status') is-invalid @enderror" required>
                        @foreach($statusOptions as $value => $label)
                            <option value="{{ $value }}" {{ $v('status', 'terbuka') === $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Identitas pelapor dirahasiakan.</div>
                    @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label" for="bukti">Upload Bukti <span class="text-muted">(opsional)</span></label>
                    <input type="file" name="bukti" id="bukti" class="form-control @error('bukti') is-invalid @enderror" accept=".jpg,.jpeg,.png,.pdf">
                    <div class="form-text">Format JPG, PNG, atau PDF. Maksimal 5 MB.@if($editing && $laporan->bukti_nama) Bukti saat ini: {{ $laporan->bukti_nama }}. Kosongkan jika tidak ingin mengganti.@endif</div>
                    @error('bukti')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label" for="keterangan">Keterangan</label>
                    <textarea name="keterangan" id="keterangan" rows="3" class="form-control @error('keterangan') is-invalid @enderror" maxlength="1000">{{ $v('keterangan') }}</textarea>
                    @error('keterangan')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">{{ $editing ? 'Simpan Perubahan' : 'Kirim Laporan' }}</button>
                    <a href="{{ $editing && auth()->user()->hasRole('Admin') ? route('pelaporan.guru.index') : route('siswa.laporan_guru.index') }}" class="btn btn-outline-secondary">{{ $editing ? 'Batal' : 'Riwayat Laporan' }}</a>
                </div>
            </form>
        </div>
    </div>
</div>

@push('js')
<script>
    (function () {
        const guruOptions = @json($guruOptions);
        const guruSelect = document.getElementById('guru_id');
        const mapelSelect = document.getElementById('mata_pelajaran_id');
        const tanggalInput = document.getElementById('tanggal');
        const jamKbmOptions = document.getElementById('jam_kbm_options');
        const oldMapel = @json($v('mata_pelajaran_id'));
        const selectedJam = @json(old('jam_ke', $editing ? ($laporan->jam_ke ?? []) : []));

        function renderMapel(guruId, selectedId) {
            const guru = guruOptions.find(g => String(g.id) === String(guruId));
            mapelSelect.innerHTML = '';

            if (!guru) {
                mapelSelect.disabled = true;
                mapelSelect.add(new Option('-- Pilih guru terlebih dahulu --', ''));
                return;
            }

            mapelSelect.add(new Option('-- Pilih Mata Pelajaran --', ''));
            guru.mapel.forEach(m => {
                const option = new Option(m.nama, m.id, false, String(m.id) === String(selectedId));
                mapelSelect.add(option);
            });
            mapelSelect.disabled = false;
        }

        async function renderJamKbm(selected = []) {
            const guruId = guruSelect.value;
            const mataPelajaranId = mapelSelect.value;
            const tanggal = tanggalInput.value;
            jamKbmOptions.replaceChildren();

            if (!guruId || !mataPelajaranId || !tanggal) {
                jamKbmOptions.textContent = 'Pilih guru, mata pelajaran, dan tanggal terlebih dahulu.';
                return;
            }

            jamKbmOptions.textContent = 'Memuat jadwal KBM...';
            const query = new URLSearchParams({
                guru_id: guruId,
                mata_pelajaran_id: mataPelajaranId,
                tanggal,
            });

            try {
                const response = await fetch(@json(route('siswa.laporan_guru.jam-kbm')) + '?' + query.toString(), {
                    headers: { 'Accept': 'application/json' },
                });
                if (!response.ok) {
                    throw new Error('Jadwal KBM tidak dapat dimuat.');
                }

                const data = await response.json();
                jamKbmOptions.replaceChildren();
                if (!data.jam.length) {
                    jamKbmOptions.textContent = 'Tidak ada jadwal KBM guru tersebut untuk kelas dan tanggal ini.';
                    return;
                }

                data.jam.forEach((jam) => {
                    const wrapper = document.createElement('label');
                    wrapper.className = 'form-check form-check-inline';
                    const checkbox = document.createElement('input');
                    checkbox.type = 'checkbox';
                    checkbox.name = 'jam_ke[]';
                    checkbox.value = jam.jam_ke;
                    checkbox.className = 'form-check-input';
                    checkbox.checked = selected.map(String).includes(String(jam.jam_ke));
                    const label = document.createElement('span');
                    label.className = 'form-check-label';
                    const times = jam.jam_mulai && jam.jam_selesai
                        ? ` (${jam.jam_mulai.slice(0, 5)}-${jam.jam_selesai.slice(0, 5)})`
                        : '';
                    label.textContent = `Jam ke-${jam.jam_ke}${times}`;
                    wrapper.append(checkbox, label);
                    jamKbmOptions.append(wrapper);
                });
            } catch (error) {
                jamKbmOptions.textContent = error.message;
            }
        }

        const jenisSelect = document.getElementById('jenis');
        const jenisLainnyaWrapper = document.getElementById('jenis_lainnya_wrapper');
        const jenisLainnyaInput = document.getElementById('jenis_lainnya');

        function toggleJenisLainnya() {
            const isLainnya = jenisSelect.value === 'lainnya';
            jenisLainnyaWrapper.classList.toggle('d-none', !isLainnya);
            jenisLainnyaInput.required = isLainnya;
        }

        jenisSelect.addEventListener('change', toggleJenisLainnya);
        toggleJenisLainnya();

        guruSelect.addEventListener('change', () => {
            renderMapel(guruSelect.value, null);
            renderJamKbm();
        });
        mapelSelect.addEventListener('change', () => renderJamKbm());
        tanggalInput.addEventListener('change', () => renderJamKbm());

        if (guruSelect.value) {
            renderMapel(guruSelect.value, oldMapel);
            renderJamKbm(selectedJam);
        }
    })();
</script>
@endpush
@endsection
