@extends('layouts.app')

@section('title', 'Data Kepegawaian Saya')

@section('content')
<div class="container-fluid">
    <div class="page-header d-print-none">
        <h2 class="page-title">Data Kepegawaian Saya</h2>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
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

    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('tenaga_pendidikan.my_data.update') }}">
                @csrf
                @method('PUT')

                <div class="mb-3">
                    <label class="form-label">Nama</label>
                    <input class="form-control" name="nama" value="{{ old('nama', $tenagaPendidikan->nama) }}" required>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">NIP</label>
                        <input class="form-control" name="nip" value="{{ old('nip', $tenagaPendidikan->nip) }}">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Jabatan</label>
                        <input class="form-control" name="jabatan" value="{{ old('jabatan', $tenagaPendidikan->jabatan) }}">
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" class="form-control" name="email" value="{{ old('email', $tenagaPendidikan->email) }}">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Telepon</label>
                        <input class="form-control" name="telepon" value="{{ old('telepon', $tenagaPendidikan->telepon) }}">
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Jenis Kelamin</label>
                        <select class="form-select" name="jenis_kelamin" required>
                            <option value="L" @selected(old('jenis_kelamin', $tenagaPendidikan->jenis_kelamin) === 'L')>Laki-laki</option>
                            <option value="P" @selected(old('jenis_kelamin', $tenagaPendidikan->jenis_kelamin) === 'P')>Perempuan</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Tanggal Lahir</label>
                        <input type="date" class="form-control" name="tanggal_lahir" value="{{ old('tanggal_lahir', $tenagaPendidikan->tanggal_lahir) }}">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Alamat</label>
                    <textarea class="form-control" name="alamat" rows="3">{{ old('alamat', $tenagaPendidikan->alamat) }}</textarea>
                </div>

                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                <a href="{{ route('home') }}" class="btn btn-outline-secondary">Kembali ke Dashboard</a>
            </form>
        </div>
    </div>
</div>
@endsection
