@php
    $account = $item->user;
    $canReviewPhoto = $canReviewAllPhotos
        || ($photoReviewWaliGuruId && $item->kelas && $item->kelas->wali_kelas_id == $photoReviewWaliGuruId);
    $reviewPhoto = $account?->getRawOriginal('foto');
@endphp
@if($account && $reviewPhoto)
    <div class="mt-2">
        <span class="badge text-wrap bg-{{ $account->status_foto === 'layak' ? 'success' : ($account->status_foto === 'tidak_layak' ? 'danger' : 'secondary') }}">
            Foto: {{ $account->status_foto === 'layak' ? 'Layak' : ($account->status_foto === 'tidak_layak' ? 'Tidak memenuhi ketentuan kriteria foto profil di SIMADIS' : 'Menunggu penilaian') }}
        </span>
        @if($canReviewPhoto)
            @if($account->status_foto === 'tidak_layak')
                <a href="{{ asset('storage/' . $reviewPhoto) }}" target="_blank" rel="noopener" class="d-block small">Lihat foto yang ditolak</a>
            @endif
            <form action="{{ route('siswa.status-foto', $item) }}" method="POST" class="mt-1">
                @csrf
                @method('PATCH')
                <input type="hidden" name="foto" value="{{ $reviewPhoto }}">
                <input type="hidden" name="status_sebelumnya" value="{{ $account->status_foto ?? 'menunggu' }}">
                <button type="submit" name="status_foto" value="layak" class="btn btn-sm btn-outline-success" {{ $account->status_foto === 'layak' ? 'disabled' : '' }}>Layak</button>
                <button type="submit" name="status_foto" value="tidak_layak" class="btn btn-sm btn-outline-danger" {{ $account->status_foto === 'tidak_layak' ? 'disabled' : '' }}>Tidak memenuhi ketentuan kriteria foto profil di SIMADIS</button>
            </form>
        @endif
    </div>
@else
    <span class="text-muted small">Belum ada foto</span>
@endif
