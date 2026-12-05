@extends('layouts.app')

@section('title','Edit Akun Pengguna')

@section('content')
<div class="row">
    <div class="col-12 col-md-8 offset-md-2">
        <div class="card">
            <div class="card-header border-0 pt-3 pb-2">
                <h4 class="card-title fw-semibold m-0">Edit Akun Pengguna</h4>
            </div>
            <div class="card-body">
                <form action="{{ route('users.update', $user->id) }}" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="mb-2">
                        <label for="name" class="form-label">Nama</label>
                        <input type="text" name="name" id="name" class="form-control" value="{{ old('name', $user->name) }}" required>
                    </div>
                    <div class="mb-2">
                        <label for="username" class="form-label">Username</label>
                        <input type="text" name="username" id="username" class="form-control" value="{{ old('username', $user->username) }}" required>
                    </div>
                    <div class="mb-2">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" name="email" id="email" class="form-control" value="{{ old('email', $user->email) }}">
                    </div>
                    <div class="mb-2">
                        <label for="role_id" class="form-label">Peran</label>
                        <select name="role_id" id="role_id" class="form-select" required>
                            @foreach($roles as $role)
                                <option value="{{ $role->id }}" {{ old('role_id', $user->role_id) == $role->id ? 'selected' : '' }}>{{ $role->role_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Guru (untuk Admin / Kepala Sekolah / Guru BK / Guru / Pengawas Pembina)</label>
                        <select name="guru_id" class="form-select @error('guru_id') is-invalid @enderror">
                            <option value="">-- Pilih Guru --</option>
                            @foreach($guru as $g)
                                <option value="{{ $g->id }}" {{ old('guru_id', $user->guru_id) == $g->id ? 'selected' : '' }}>{{ $g->nama }}</option>
                            @endforeach
                        </select>
                        @error('guru_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Kepala Sekolah (untuk peran Kepala Sekolah)</label>
                        <select name="kepala_sekolah_id" class="form-select @error('kepala_sekolah_id') is-invalid @enderror">
                            <option value="">-- Pilih Kepala Sekolah --</option>
                            @foreach($kepala as $k)
                                <option value="{{ $k->id }}" {{ old('kepala_sekolah_id', $user->kepala_sekolah_id) == $k->id ? 'selected' : '' }}>
                                    {{ $k->nama }} @if($k->guru) - {{ $k->guru->nama }} @endif
                                </option>
                            @endforeach
                        </select>
                        @error('kepala_sekolah_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Siswa (untuk akun siswa)</label>
                        <select name="siswa_id" class="form-select @error('siswa_id') is-invalid @enderror">
                            <option value="">-- Pilih Siswa --</option>
                            @foreach($siswa as $s)
                                <option value="{{ $s->id }}" {{ old('siswa_id', $user->siswa_id) == $s->id ? 'selected' : '' }}>{{ $s->nama }}</option>
                            @endforeach
                        </select>
                        @error('siswa_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Tenaga Pendidikan (untuk Tenaga Pendidikan / Kepala Tata Usaha)</label>
                        @php
                            $defaultTenagaPendidikanIds = $user->tenagaPendidikans->pluck('id')->all();
                            if (empty($defaultTenagaPendidikanIds) && $user->tenaga_pendidikan_id) {
                                $defaultTenagaPendidikanIds = [$user->tenaga_pendidikan_id];
                            }
                            $selectedTenagaPendidikanIds = old('tenaga_pendidikan_ids', $defaultTenagaPendidikanIds);
                            $selectedTenagaPendidikanIds = (array) $selectedTenagaPendidikanIds;
                        @endphp
                        <select name="tenaga_pendidikan_ids[]" multiple size="5" class="form-select @error('tenaga_pendidikan_ids') is-invalid @enderror @if($errors->has('tenaga_pendidikan_ids.*')) is-invalid @endif">
                            @foreach($tenagaPendidikan as $tp)
                                <option value="{{ $tp->id }}" {{ in_array($tp->id, $selectedTenagaPendidikanIds) ? 'selected' : '' }}>
                                    {{ $tp->nama }}{{ $tp->jabatan ? ' - ' . $tp->jabatan : '' }}
                                </option>
                            @endforeach
                        </select>
                        <div class="form-text">Gunakan Ctrl (Windows/Linux) atau Command (Mac) untuk memilih lebih dari satu.</div>
                        @error('tenaga_pendidikan_ids')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        @foreach($errors->get('tenaga_pendidikan_ids.*') as $messages)
                            @foreach($messages as $message)
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @endforeach
                        @endforeach
                    </div>
                    <div class="mb-2">
                        <label for="is_active" class="form-label">Status</label>
                        <select name="is_active" id="is_active" class="form-select">
                            <option value="1" {{ old('is_active', $user->is_active) ? 'selected' : '' }}>Aktif</option>
                            <option value="0" {{ !old('is_active', $user->is_active) ? 'selected' : '' }}>Nonaktif</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label for="password" class="form-label">Password (kosongkan jika tidak diubah)</label>
                        <input type="password" name="password" id="password" class="form-control">
                    </div>
                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                    <a href="{{ route('users.index') }}" class="btn btn-secondary">Batal</a>
                </form>
            </div>
        </div>
    </div>
</div>

@push('js')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const roleSelect = document.querySelector('select[name="role_id"]');
        const guruField = document.querySelector('select[name="guru_id"]').closest('.mb-2');
        const kepalaField = document.querySelector('select[name="kepala_sekolah_id"]').closest('.mb-2');
        const siswaField = document.querySelector('select[name="siswa_id"]').closest('.mb-2');
        const tenagaPendidikanField = document.querySelector('select[name="tenaga_pendidikan_ids[]"]').closest('.mb-2');

        function updateUserRoleFields() {
            const roleText = roleSelect.options[roleSelect.selectedIndex]?.text || '';
            const isGuruRole = /Guru|Admin|Wakil Kepala Sekolah|Pengawas Pembina/i.test(roleText);
            const isKepalaRole = /Kepala Sekolah/i.test(roleText);
            const isSiswaRole = /Siswa/i.test(roleText);
            const isTenagaPendidikanRole = /^(Tenaga Pendidikan|Kepala Tata Usaha)$/i.test(roleText.trim());

            if (guruField) {
                guruField.style.display = isGuruRole || isKepalaRole ? '' : 'none';
            }
            if (kepalaField) {
                kepalaField.style.display = isKepalaRole ? '' : 'none';
                const kepalaSelectElement = kepalaField.querySelector('select[name="kepala_sekolah_id"]');
                if (kepalaSelectElement) {
                    kepalaSelectElement.required = isKepalaRole;
                }
            }
            if (siswaField) {
                siswaField.style.display = isSiswaRole ? '' : 'none';
                const siswaSelectElement = siswaField.querySelector('select[name="siswa_id"]');
                if (siswaSelectElement) {
                    siswaSelectElement.required = isSiswaRole;
                }
            }
            if (tenagaPendidikanField) {
                tenagaPendidikanField.style.display = isTenagaPendidikanRole ? '' : 'none';
                const tenagaPendidikanSelect = tenagaPendidikanField.querySelector('select[name="tenaga_pendidikan_ids[]"]');
                if (tenagaPendidikanSelect) {
                    tenagaPendidikanSelect.required = isTenagaPendidikanRole;
                }
            }
        }

        if (roleSelect) {
            roleSelect.addEventListener('change', updateUserRoleFields);
            updateUserRoleFields();
        }
    });
</script>
@endpush
@endsection
