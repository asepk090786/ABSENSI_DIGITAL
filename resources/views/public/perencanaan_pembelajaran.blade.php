<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CP, ATOP, dan Perencanaan Pembelajaran</title>
    <link href="https://cdn.jsdelivr.net/npm/@tabler/core@1.4.0/dist/css/tabler.min.css" rel="stylesheet">
    <style>
        body { color: #172033; }
        .text-muted { color: #475569 !important; }
        .content-value { white-space: pre-line; overflow-wrap: anywhere; }
    </style>
</head>
<body class="bg-light">
<main class="container py-4">
    <div class="mb-4">
        <h1 class="h2 mb-1">CP, ATOP, dan Perencanaan Pembelajaran</h1>
        <p class="text-muted mb-0">Pilih kelas dan mata pelajaran untuk melihat dokumen yang telah dipublikasikan.</p>
    </div>

    <form class="card card-body mb-4" method="get" action="{{ route('public.perencanaan-pembelajaran') }}">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-md-5">
                <label class="form-label" for="kelas_id">Kelas</label>
                <select class="form-select" id="kelas_id" name="kelas_id" required>
                    <option value="">Pilih kelas</option>
                    @foreach($kelas as $item)
                        <option value="{{ $item->id }}" @selected((string) request('kelas_id') === (string) $item->id)>{{ $item->nama_kelas }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-5">
                <label class="form-label" for="mata_pelajaran_id">Mata Pelajaran</label>
                <select class="form-select" id="mata_pelajaran_id" name="mata_pelajaran_id" required>
                    <option value="">Pilih mata pelajaran</option>
                    @foreach($mataPelajaran as $item)
                        <option value="{{ $item->id }}" @selected((string) request('mata_pelajaran_id') === (string) $item->id)>{{ $item->nama_mapel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-2 d-grid">
                <button class="btn btn-primary" type="submit">Tampilkan</button>
            </div>
        </div>
    </form>

    @if(!$selectedKelas || !$selectedMataPelajaran)
        <section class="card">
            <div class="card-header"><h2 class="h3 mb-0">Daftar Link Preview Publik</h2></div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead><tr><th>No</th><th>Kelas</th><th>Mata Pelajaran</th><th>Link Public Preview</th></tr></thead>
                    <tbody>
                    @forelse($publishedPairs as $pair)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>{{ $pair->nama_kelas }}</td>
                            <td>{{ $pair->nama_mapel }}</td>
                            <td><a class="btn btn-sm btn-outline-primary" href="{{ route('public.perencanaan-pembelajaran', ['kelas_id' => $pair->kelas_id, 'mata_pelajaran_id' => $pair->mata_pelajaran_id]) }}">Buka Preview Publik</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted">Belum ada modul ajar yang dipublikasikan.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if($selectedKelas && $selectedMataPelajaran)
        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
            <h2 class="h3 mb-0">{{ $selectedKelas->nama_kelas }} · {{ $selectedMataPelajaran->nama_mapel }}</h2>
            <div class="input-group" style="max-width: 560px;">
                <input class="form-control" id="public-share-url" value="{{ route('public.perencanaan-pembelajaran', ['kelas_id' => $selectedKelas->id, 'mata_pelajaran_id' => $selectedMataPelajaran->id]) }}" readonly aria-label="Link publik">
                <button class="btn btn-outline-primary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('public-share-url').value)">Salin Link</button>
            </div>
        </div>

        @forelse($modules as $module)
            <article class="card mb-3">
                <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
                    <div>
                        <h3 class="h4 mb-1">{{ $module->judul }}</h3>
                        <div class="text-muted small">
                            {{ $module->guru->nama ?? '' }}
                            @if($module->tanggal_mulai) · {{ \Illuminate\Support\Carbon::parse($module->tanggal_mulai)->format('d/m/Y') }} @endif
                            @if($module->tanggal_selesai) - {{ \Illuminate\Support\Carbon::parse($module->tanggal_selesai)->format('d/m/Y') }} @endif
                        </div>
                    </div>
                    @if($module->document || $module->original_docx_path)
                        <a class="btn btn-outline-primary" href="{{ route('public.perencanaan-pembelajaran.download', $module->id) }}">Unduh Modul Ajar</a>
                    @endif
                </div>
                <div class="card-body">
                    @php
                        $cp = $module->capaianPembelajaran;
                        $content = $publicContent[$module->id];
                    @endphp

                    @if($cp)
                        <div class="mb-3"><strong>{{ $cp->nama_capaian_pembelajaran }}</strong>@if($cp->fase) <span class="badge bg-blue-lt">Fase {{ $cp->fase }}</span> @endif</div>
                    @endif
                    @foreach($content['sections'] as $heading => $value)
                        @if(filled($value))
                            <section class="mb-3">
                                <h4 class="h5 mb-1">{{ $heading }}</h4>
                                <div class="content-value">{!! $value !!}</div>
                            </section>
                        @endif
                    @endforeach

                    <h4 class="h5 mt-4">Perencanaan Pembelajaran</h4>
                    <div class="row g-3">
                        @foreach($content['planning'] as $label => $value)
                            @if(filled($value))
                                <div class="col-12 col-md-6">
                                    <div class="fw-semibold">{{ $label }}</div>
                                    <div class="content-value">{!! $value !!}</div>
                                </div>
                            @endif
                        @endforeach
                    </div>
                </div>
            </article>
        @empty
            <div class="alert alert-info">Belum ada CP, ATOP, atau perencanaan pembelajaran yang dipublikasikan untuk kelas dan mata pelajaran ini.</div>
        @endforelse
    @endif
</main>
<script>
    document.querySelectorAll('#kelas_id, #mata_pelajaran_id').forEach((select) => {
        select.addEventListener('change', () => {
            const form = select.form;
            if (form.elements.namedItem('kelas_id').value && form.elements.namedItem('mata_pelajaran_id').value) {
                form.requestSubmit();
            }
        });
    });
</script>
</body>
</html>
