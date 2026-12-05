@extends('layouts.app')

@section('title','Tambah Semester')

@section('content')
    <h3>Tambah Semester</h3>

    <form method="POST" action="{{ route('setting.semester.store') }}">
        @csrf
        <div class="mb-2">
            <label>Tahun Ajaran</label>
            <input type="text" class="form-control" value="{{ optional($active_tahun)->nama_tahun ?? 'N/A' }}" disabled>
            <input type="hidden" name="tahun_ajaran_id" value="{{ optional($active_tahun)->id }}">
        </div>
        <div class="mb-2">
            <label for="nama_semester">Nama Semester</label>
            <select id="nama_semester" name="nama_semester" class="form-select" required>
                <option value="Semester 1 (Ganjil)" {{ old('nama_semester') == 'Semester 1 (Ganjil)' ? 'selected' : '' }}>Semester 1 (Ganjil)</option>
                <option value="Semester 2 (Genap)" {{ old('nama_semester') == 'Semester 2 (Genap)' ? 'selected' : '' }}>Semester 2 (Genap)</option>
            </select>
            @error('nama_semester')<div class="text-danger">{{ $message }}</div>@enderror
        </div>
        <div class="mb-2">
            <label for="tanggal_mulai">Tanggal Awal Semester</label>
            <input id="tanggal_mulai" type="date" name="tanggal_mulai" class="form-control" value="{{ old('tanggal_mulai') }}">
            @error('tanggal_mulai')<div class="text-danger">{{ $message }}</div>@enderror
        </div>
        <button class="btn btn-primary">Simpan</button>
    </form>
@endsection
