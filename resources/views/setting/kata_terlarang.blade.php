@extends('layouts.app', ['pageSlug' => 'setting'])

@section('title','Kata Terlarang')

@section('content')
<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header">
                <h4 class="card-title fw-semibold m-0">Kata Terlarang Laporan</h4>
                <p class="text-muted small mb-0 mt-1">Kata yang tidak diperkenankan pada kolom keterangan dan jenis lainnya di laporan guru tidak masuk dan laporan pelanggaran siswa. Pencarian tidak membedakan huruf besar/kecil dan hanya mencocokkan kata utuh.</p>
            </div>
            <div class="card-body">
                @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

                <form method="POST" action="{{ route('setting.kata_terlarang.store') }}" class="mb-3">
                    @csrf
                    <label for="kata" class="form-label">Tambah kata terlarang</label>
                    <textarea id="kata" name="kata" rows="5" class="form-control @error('kata') is-invalid @enderror" placeholder="Satu kata per baris, atau pisahkan dengan koma&#10;contoh:&#10;bodoh&#10;tolol, goblok">{{ old('kata') }}</textarea>
                    @error('kata')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    <div class="form-text">Bisa satu kata atau banyak sekaligus. Huruf besar/kecil tidak dibedakan dan kata yang sudah ada akan dilewati.</div>
                    <button type="submit" class="btn btn-primary mt-2">Simpan</button>
                </form>

                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr><th>Kata</th><th class="text-end">Aksi</th></tr>
                        </thead>
                        <tbody>
                        @forelse($daftar as $item)
                            <tr>
                                <td>{{ $item->kata }}</td>
                                <td class="text-end">
                                    <form method="POST" action="{{ route('setting.kata_terlarang.destroy', $item) }}" class="d-inline" onsubmit="return confirm('Hapus kata ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="text-center text-muted">Belum ada kata terlarang.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
