<div class="card border-0 shadow-sm mb-3">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="small text-muted">Konteks data Supervisi</div>
            <strong>
                @if($selectedSemester)
                    {{ $selectedSemester->tahunAjaran->nama_tahun ?? 'Tahun ajaran' }} — {{ $selectedSemester->nama_semester }}
                @else
                    Belum ada semester aktif
                @endif
            </strong>
            @if($selectedSemester && !$canWrite)
                <div class="small text-warning">Mode riwayat — hanya dapat dilihat</div>
            @endif
        </div>
        @if(auth()->user()?->hasRole('Admin'))
            <form method="POST" action="{{ route('supervisi.semester.select') }}" class="d-flex flex-wrap gap-2 align-items-center">
                @csrf
                <select name="semester_id" class="form-select form-select-sm" aria-label="Pilih semester Supervisi">
                    <option value="">Gunakan semester aktif</option>
                    @foreach($semesterOptions as $semesterOption)
                        <option value="{{ $semesterOption->id }}" @selected($selectedSemester?->id === $semesterOption->id)>
                            {{ $semesterOption->tahunAjaran->nama_tahun ?? 'Tahun ajaran' }} — {{ $semesterOption->nama_semester }}
                        </option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-outline-primary btn-sm">Terapkan</button>
            </form>
        @endif
    </div>
</div>
