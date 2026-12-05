@extends('layouts.app')

@section('title', 'Lapor Pelanggaran Siswa')

@section('content')
@php
    $editing = isset($laporan);
    $v = fn ($key, $default = null) => old($key, $editing ? $laporan->{$key} : $default);
@endphp
<div class="container-fluid">
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h3 class="card-title fw-semibold m-0">{{ $editing ? 'Edit Laporan Pelanggaran Siswa' : 'Lapor Pelanggaran Siswa' }}</h3>
            <a href="{{ $editing && auth()->user()->hasRole('Admin') ? route('pelaporan.pelanggaran.index') : route('siswa.laporan_pelanggaran.index') }}" class="btn btn-outline-secondary btn-sm">Riwayat Laporan</a>
        </div>
        <div class="card-body">
            <p class="text-muted">Laporan ini akan diteruskan kepada Guru BK, Kepala Sekolah, dan Admin.</p>

            <form method="POST" action="{{ $editing ? route('siswa.laporan_pelanggaran.update', $laporan) : route('siswa.laporan_pelanggaran.store') }}" enctype="multipart/form-data">
                @csrf
                @if($editing) @method('PUT') @endif
                <div class="mb-3">
                    <label class="form-label" for="siswa_terlapor_id">Siswa yang Dilaporkan <span class="text-danger">*</span></label>
                    <select name="siswa_terlapor_id" id="siswa_terlapor_id" class="form-select @error('siswa_terlapor_id') is-invalid @enderror" required>
                        <option value="">-- Pilih Siswa --</option>
                        @foreach($siswaOptions->groupBy(fn ($siswa) => $siswa->kelas->nama_kelas ?? 'Tanpa Kelas') as $namaKelas => $siswaKelas)
                            <optgroup label="{{ $namaKelas }}">
                                @foreach($siswaKelas as $siswa)
                                    <option value="{{ $siswa->id }}" {{ $v('siswa_terlapor_id') == $siswa->id ? 'selected' : '' }}>{{ $siswa->nama }}@if($siswa->nis) ({{ $siswa->nis }})@endif</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    @error('siswa_terlapor_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label" for="jenis_pelanggaran">Jenis Pelanggaran <span class="text-danger">*</span></label>
                    <select name="jenis_pelanggaran" id="jenis_pelanggaran" class="form-select @error('jenis_pelanggaran') is-invalid @enderror" required>
                        <option value="">-- Pilih Jenis Pelanggaran --</option>
                        @foreach($jenisOptions as $jenis)
                            <option value="{{ $jenis }}" {{ $v('jenis_pelanggaran') === $jenis ? 'selected' : '' }}>{{ $jenis }}</option>
                        @endforeach
                    </select>
                    @error('jenis_pelanggaran')<div class="invalid-feedback">{{ $message }}</div>@enderror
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
                    <a href="{{ $editing && auth()->user()->hasRole('Admin') ? route('pelaporan.pelanggaran.index') : route('siswa.laporan_pelanggaran.index') }}" class="btn btn-outline-secondary">Batal</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
