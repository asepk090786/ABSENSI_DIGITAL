@extends('layouts.app', ['pageSlug' => 'siswa'])

@section('title','Siswa')

@section('content')
<div class="page-header d-print-none">
    <div class="container-fluid">
        <div class="row g-2 align-items-center">
            <div class="col">
                <h2 class="page-title">
                    <i class="ti ti-users me-2"></i>Siswa
                </h2>
                <div class="text-muted mt-1">Kelola data siswa sekolah</div>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="d-flex align-items-center gap-2">
                    <div class="btn-group btn-group-sm" role="group" aria-label="View toggle">
                        <button type="button" id="siswaListViewBtn" class="btn btn-outline-secondary active">List</button>
                        <button type="button" id="siswaGridViewBtn" class="btn btn-outline-secondary">Grid</button>
                    </div>
                    <button type="button" id="deleteSelectedBtn" class="btn btn-outline-danger d-none d-sm-inline-block me-2" style="display:none;">
                        <i class="ti ti-trash me-1"></i>Hapus Terpilih (<span id="selectedCount">0</span>)
                    </button>
                    <button type="button" class="btn btn-outline-primary d-none d-sm-inline-block" data-bs-toggle="modal" data-bs-target="#modalImport">
                        <i class="ti ti-file-import me-1"></i>Import Excel
                    </button>
                    <a href="{{ route('siswa.export') }}" class="btn btn-outline-primary d-none d-sm-inline-block">
                        <i class="ti ti-download me-1"></i>Export Excel
                    </a>
                    <a href="{{ route('siswa.create') }}" class="btn btn-primary d-none d-sm-inline-block">
                        <i class="ti ti-plus me-1"></i>Tambah Siswa
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-fluid">
        @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="ti ti-check me-2"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        @endif
        @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="ti ti-alert-circle me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        @endif
        @if(session('warning'))
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            <i class="ti ti-alert-triangle me-2"></i>{{ session('warning') }}
            @if(session('import_errors'))
                <ul class="mb-0 mt-2">
                    @foreach(session('import_errors') as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            @endif
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        @endif

        <div class="card mb-2">
            <div class="card-body">
                <div class="input-group">
                    <span class="input-group-text"><i class="ti ti-search"></i></span>
                    <input type="search" class="form-control" id="searchInput" placeholder="Cari nama, NIS, NISN, kelas...">
                </div>
                <div class="row g-2 mt-2">
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label for="sortSiswa" class="form-label">Urutkan</label>
                        <select id="sortSiswa" class="form-select">
                            <option value="nama">Nama (A–Z)</option>
                            <option value="kelas">Kelas, lalu nama (A–Z)</option>
                        </select>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label for="filterKelas" class="form-label">Kelas</label>
                        <select id="filterKelas" class="form-select">
                            <option value="">Semua kelas</option>
                            @foreach($items->pluck('kelas')->filter()->unique('id')->sortBy('nama_kelas', SORT_NATURAL | SORT_FLAG_CASE) as $kelas)
                                <option value="{{ $kelas->id }}">{{ $kelas->nama_kelas }}</option>
                            @endforeach
                            <option value="tanpa_kelas">Tanpa kelas</option>
                        </select>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label for="filterFoto" class="form-label">Foto profil</label>
                        <select id="filterFoto" class="form-select">
                            <option value="">Semua foto</option>
                            <option value="sudah">Sudah upload foto</option>
                            <option value="belum">Belum upload foto</option>
                        </select>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label for="filterGender" class="form-label">Jenis kelamin</label>
                        <select id="filterGender" class="form-select">
                            <option value="">Semua jenis kelamin</option>
                            <option value="L">Laki-laki</option>
                            <option value="P">Perempuan</option>
                        </select>
                    </div>
                </div>
                <div id="siswaFilterCount" class="text-muted small mt-2" aria-live="polite"></div>
                @if($canReviewAllPhotos || $photoReviewWaliGuruId)
                    <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                        <label class="form-check mb-0">
                            <input type="checkbox" id="selectVisibleCheckbox" class="form-check-input">
                            <span class="form-check-label">Pilih siswa yang dapat dinilai</span>
                        </label>
                        <span id="bulkPhotoCount" class="text-muted">0 siswa terpilih</span>
                        <button type="button" class="btn btn-sm btn-outline-success bulk-photo-btn" data-status="layak" disabled>Foto Layak</button>
                        <button type="button" class="btn btn-sm btn-outline-danger bulk-photo-btn" data-status="tidak_layak" disabled>Tidak memenuhi ketentuan kriteria foto profil di SIMADIS</button>
                    </div>
                    <div class="text-muted small mt-1">Siswa tanpa foto tidak dapat dinilai dan tetap menggunakan foto default.</div>
                    <div id="hiddenSelectionWarning" class="text-warning small mt-1" hidden>Pilihan juga mencakup siswa yang tersembunyi oleh pencarian atau filter.</div>
                @endif
            </div>
        </div>

        <div class="card">
            <div id="siswaListViewContainer" class="table-responsive">
                <table class="table table-vcenter table-hover" id="dataTable">
                    <thead>
                        <tr>
                            <th style="width:40px"><input type="checkbox" id="selectAllCheckbox" class="form-check-input" aria-label="Pilih siswa yang ditampilkan"></th>
                            <th style="width:40px">#</th>
                            <th style="width:80px">Foto</th>
                            <th>Nama</th>
                            <th>NIS</th>
                            <th>NISN</th>
                            <th>Kelas</th>
                            <th>Jabatan</th>
                            <th>Status Akun</th>
                            <th class="w-1"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @php $no = 1; @endphp
                        @forelse($items as $item)
                            @php $bolehNilaiFoto = $canReviewAllPhotos || ($photoReviewWaliGuruId && $item->kelas && $item->kelas->wali_kelas_id == $photoReviewWaliGuruId); @endphp
                            <tr class="siswa-row" data-nama="{{ $item->nama }}" data-kelas="{{ $item->kelas->nama_kelas ?? '' }}"
                                data-kelas-id="{{ $item->kelas_id ?? 'tanpa_kelas' }}" data-gender="{{ $item->jenis_kelamin }}"
                                data-has-photo="{{ trim($item->user?->getRawOriginal('foto') ?? '') !== '' ? '1' : '0' }}">
                                <td>
                                    <input type="checkbox" class="form-check-input siswa-checkbox"
                                        aria-label="Pilih {{ $item->nama }}" data-siswa-id="{{ $item->id }}"
                                        data-foto="{{ $bolehNilaiFoto ? ($item->user?->getRawOriginal('foto') ?? '') : '' }}"
                                        data-status-foto="{{ $item->user->status_foto ?? 'menunggu' }}"
                                        data-can-review="{{ $bolehNilaiFoto ? '1' : '0' }}">
                                </td>
                                <td>{{ $no++ }}</td>
                                <td>
                                    @php $fotoPath = $item->user->foto ?? null; @endphp
                                    @if($fotoPath)
                                        <span class="position-relative d-inline-block overflow-hidden rounded" style="width: 50px; height: 50px;">
                                            <img src="{{ asset('storage/' . $fotoPath) }}" alt="Foto {{ $item->nama }}" style="width: 100%; height: 100%; object-fit: cover;">
                                            @if(($item->user->status_foto ?? 'menunggu') === 'menunggu')
                                                <span data-photo-verification-watermark class="position-absolute start-0 w-100 text-center text-white" style="top: 50%; transform: translateY(-50%); background: rgba(0,0,0,.7); font-size: 7px; line-height: 1.1; padding: 2px 0;">Dalam proses verifikasi</span>
                                            @endif
                                        </span>
                                    @else
                                        <img src="{{ asset('images/default-avatar-' . ($item->jenis_kelamin === 'P' ? 'female' : 'male') . '.svg') }}" alt="Foto default" class="rounded" style="width: 50px; height: 50px; object-fit: cover;">
                                    @endif
                                    @include('siswa._status_foto')
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div>
                                            <div class="fw-medium">{{ $item->nama }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td><code class="text-primary">{{ $item->nis }}</code></td>
                                <td>{{ $item->nisn ?: '-' }}</td>
                                <td>{{ $item->kelas->nama_kelas ?? '-' }}</td>
                                <td>
                                    @if($item->jabatan_kelas === 'ketua')
                                        <span class="badge bg-primary me-1">Ketua</span>
                                    @elseif($item->jabatan_kelas === 'wakil')
                                            <span class="badge bg-info me-1">Wakil Ketua Kelas</span>
                                    @elseif($item->jabatan_kelas === 'sekretaris')
                                        <span class="badge bg-warning me-1">Sekretaris</span>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td>
                                    @if($item->user)
                                        @if($item->user->is_active)
                                            <span class="badge bg-success">Aktif</span>
                                        @else
                                            <span class="badge bg-secondary">Nonaktif</span>
                                        @endif
                                    @else
                                        <span class="badge bg-warning">Tanpa Akun</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <div >
                                        <a href="{{ route('siswa.edit', $item->id) }}" class="btn btn-outline-primary btn-sm">
                                            <i class="ti ti-edit"></i>
                                        </a>
                                        <button class="btn btn-outline-danger btn-sm" onclick="confirmDelete('{{ $item->id }}')">
                                            <i class="ti ti-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted py-6">
                                    <i class="ti ti-inbox d-block mb-2" style="font-size: 2.5rem; opacity: 0.4;"></i>
                                    Belum ada data siswa.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div id="siswaGridViewContainer" class="row row-cols-1 row-cols-sm-2 row-cols-xl-3 g-3 d-none">
                @forelse($items as $item)
                    @php $fotoPath = $item->user->foto ?? null; @endphp
                    <div class="col siswa-grid-item">
                        <div class="card h-100 shadow-sm" data-search="{{ strtolower($item->nama . ' ' . $item->nis . ' ' . $item->nisn . ' ' . ($item->kelas->nama_kelas ?? '')) }}">
                            <div class="card-body d-flex flex-column">
                                <label class="form-check mb-2">
                                    <input type="checkbox" class="form-check-input siswa-grid-checkbox" data-siswa-id="{{ $item->id }}">
                                    <span class="form-check-label">Pilih {{ $item->nama }}</span>
                                </label>
                                <div class="position-relative overflow-hidden rounded mb-3" style="width:100%; aspect-ratio:4/6;">
                                    @if($fotoPath)
                                        <img src="{{ asset('storage/' . $fotoPath) }}" alt="Foto {{ $item->nama }}" class="w-100 h-100" style="object-fit: cover;">
                                        @if(($item->user->status_foto ?? 'menunggu') === 'menunggu')
                                            <span data-photo-verification-watermark class="position-absolute start-0 w-100 text-center text-white py-2" style="top: 50%; transform: translateY(-50%); background: rgba(0,0,0,.7);">Dalam proses verifikasi</span>
                                        @endif
                                    @else
                                        <img src="{{ asset('images/default-avatar-' . ($item->jenis_kelamin === 'P' ? 'female' : 'male') . '.svg') }}" alt="Foto default" class="w-100 h-100" style="object-fit: contain;">
                                    @endif
                                </div>
                                <h5 class="mb-1">{{ $item->nama }}</h5>
                                @include('siswa._status_foto')
                                <div class="text-muted mb-2">NIS: {{ $item->nis }}</div>
                                <div class="text-muted mb-2">NISN: {{ $item->nisn ?: '-' }}</div>
                                <div class="text-muted mb-2">Kelas: {{ $item->kelas->nama_kelas ?? '-' }}</div>
                                <div class="mb-3">
                                    @if($item->jabatan_kelas === 'ketua')
                                        <span class="badge bg-primary me-1">Ketua</span>
                                    @elseif($item->jabatan_kelas === 'wakil')
                                        <span class="badge bg-info me-1">Wakil Ketua Kelas</span>
                                    @elseif($item->jabatan_kelas === 'sekretaris')
                                        <span class="badge bg-warning me-1">Sekretaris</span>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </div>
                                <div class="mt-auto d-flex justify-content-between align-items-center">
                                    <span class="badge bg-{{ ($item->user && $item->user->is_active) ? 'success' : ($item->user ? 'secondary' : 'warning') }}">
                                        @if($item->user)
                                            {{ $item->user->is_active ? 'Aktif' : 'Nonaktif' }}
                                        @else
                                            Tanpa Akun
                                        @endif
                                    </span>
                                    <div class="btn-group" role="group">
                                        <a href="{{ route('siswa.edit', $item->id) }}" class="btn btn-sm btn-outline-primary">
                                            <i class="ti ti-edit"></i>
                                        </a>
                                        <button class="btn btn-sm btn-outline-danger" onclick="confirmDelete('{{ $item->id }}')">
                                            <i class="ti ti-trash"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="col-12 text-center text-muted py-6" data-search="">
                        <i class="ti ti-inbox d-block mb-2" style="font-size: 2.5rem; opacity: 0.4;"></i>
                        Belum ada data siswa.
                    </div>
                @endforelse
            </div>
            @if(isset($items) && method_exists($items, 'hasPages') && $items->hasPages())
            <div class="card-footer d-flex align-items-center justify-content-between">
                <div class="text-muted small">Menampilkan {{ $items->firstItem() }} - {{ $items->lastItem() }} dari {{ $items->total() }} data</div>
                <div>{{ $items->links('pagination::tabler') }}</div>
            </div>
            @endif
        </div>
    </div>
</div>

<div class="modal fade" id="modalImport" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Import Data Siswa dari Excel</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="{{ route('siswa.import') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="modal-body">
                    <div class="alert alert-info">
                        <i class="ti ti-info-circle me-2"></i>Petunjuk: Download template, isi data sesuai format, dan upload.
                    </div>
                    <div class="mb-2">
                        <a href="{{ route('siswa.template') }}" class="btn btn-outline-primary btn-sm">
                            <i class="ti ti-download me-1"></i>Download Template Excel
                        </a>
                    </div>
                    <hr>
                    <div class="mb-2">
                        <label class="form-label">File Excel <span class="text-danger">*</span></label>
                        <input type="file" name="file" class="form-control" accept=".xlsx,.xls" required>
                        <small class="form-hint">Format .xlsx atau .xls, maksimal 2MB</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Upload & Import</button>
                </div>
            </form>
        </div>
    </div>
</div>

<form id="deleteForm" method="POST" style="display:none;">@csrf @method('DELETE')</form>
@endsection

@push('js')
<script>
function confirmDelete(id) {
    if (confirm('Apakah Anda yakin ingin menghapus data siswa ini? Akun terkait juga akan dihapus.')) {
        const f = document.getElementById('deleteForm');
        f.action = '/siswa/' + id;
        f.submit();
    }
}
document.addEventListener('DOMContentLoaded', function() {
    const s = document.getElementById('searchInput');
    if (!s) return;
    const sortSiswa = document.getElementById('sortSiswa');
    const filterKelas = document.getElementById('filterKelas');
    const filterFoto = document.getElementById('filterFoto');
    const filterGender = document.getElementById('filterGender');
    const filterCount = document.getElementById('siswaFilterCount');
    const selAll = document.getElementById('selectAllCheckbox');
    const selectVisible = document.getElementById('selectVisibleCheckbox');
    const boxes = Array.from(document.querySelectorAll('.siswa-checkbox'));
    const gridBoxes = Array.from(document.querySelectorAll('.siswa-grid-checkbox'));
    const listById = new Map(boxes.map(box => [box.dataset.siswaId, box]));
    const gridById = new Map(gridBoxes.map(box => [box.dataset.siswaId, box]));
    const delBtn = document.getElementById('deleteSelectedBtn');
    const cntSpan = document.getElementById('selectedCount');
    const bulkCount = document.getElementById('bulkPhotoCount');
    const hiddenWarning = document.getElementById('hiddenSelectionWarning');
    const bulkButtons = Array.from(document.querySelectorAll('.bulk-photo-btn'));
    let bulkBusy = false;

    const collator = new Intl.Collator('id', {sensitivity: 'base', numeric: true});
    const records = boxes.map(box => {
        const row = box.closest('tr');
        const gridBox = gridById.get(box.dataset.siswaId);
        return {row, grid: gridBox.closest('.siswa-grid-item'), search: row.textContent.toLowerCase()};
    });

    function sortRecords() {
        const byClass = sortSiswa.value === 'kelas';
        records.sort((a, b) => {
            const classOrder = byClass
                ? (!a.row.dataset.kelas - !b.row.dataset.kelas || collator.compare(a.row.dataset.kelas, b.row.dataset.kelas))
                : 0;
            return classOrder || collator.compare(a.row.dataset.nama, b.row.dataset.nama)
                || Number(a.row.querySelector('.siswa-checkbox').dataset.siswaId) - Number(b.row.querySelector('.siswa-checkbox').dataset.siswaId);
        });
        const tableBody = document.querySelector('#dataTable tbody');
        const gridContainer = document.getElementById('siswaGridViewContainer');
        records.forEach(record => {
            tableBody.appendChild(record.row);
            gridContainer.appendChild(record.grid);
        });
        filterRecords();
    }

    function filterRecords() {
        const q = s.value.toLowerCase().trim();
        let visible = 0;
        records.forEach(record => {
            const row = record.row;
            const show = record.search.includes(q)
                && (!filterKelas.value || row.dataset.kelasId === filterKelas.value)
                && (!filterFoto.value || (row.dataset.hasPhoto === '1') === (filterFoto.value === 'sudah'))
                && (!filterGender.value || row.dataset.gender === filterGender.value);
            row.style.display = show ? '' : 'none';
            record.grid.style.display = show ? '' : 'none';
            if (show) row.cells[1].textContent = ++visible;
        });
        filterCount.textContent = 'Menampilkan ' + visible + ' dari ' + records.length + ' siswa.';
        updateCount();
    }

    s.addEventListener('input', filterRecords);
    [filterKelas, filterFoto, filterGender].forEach(filter => filter.addEventListener('change', filterRecords));
    sortSiswa.addEventListener('change', sortRecords);

    function visibleBoxes() {
        const gridVisible = !document.getElementById('siswaGridViewContainer').classList.contains('d-none');
        return (gridVisible ? gridBoxes : boxes).filter(box =>
            box.closest(gridVisible ? '.col' : 'tr').style.display !== 'none'
        );
    }

    function syncSelection(box) {
        const other = box.classList.contains('siswa-checkbox') ? gridById.get(box.dataset.siswaId) : listById.get(box.dataset.siswaId);
        if (other) other.checked = box.checked;
    }

    function reviewable(box) {
        const listBox = listById.get(box.dataset.siswaId);
        return listBox && listBox.dataset.canReview === '1' && !!listBox.dataset.foto;
    }

    function updateCount() {
        const n = boxes.filter(box => box.checked).length;
        const visible = visibleBoxes();
        const visibleSelected = visible.filter(box => box.checked).length;
        if (cntSpan) cntSpan.textContent = n;
        if (delBtn) delBtn.style.display = n > 0 ? 'inline-block' : 'none';
        if (bulkCount) bulkCount.textContent = n + ' siswa terpilih';
        if (hiddenWarning) hiddenWarning.hidden = n === visibleSelected;
        bulkButtons.forEach(button => button.disabled = n === 0 || bulkBusy);
        if (selAll) {
            selAll.checked = visible.length > 0 && visibleSelected === visible.length;
            selAll.indeterminate = visibleSelected > 0 && visibleSelected < visible.length;
        }
        if (selectVisible) {
            const reviewableVisible = visible.filter(reviewable);
            const reviewableSelected = reviewableVisible.filter(box => box.checked).length;
            selectVisible.disabled = reviewableVisible.length === 0;
            selectVisible.checked = reviewableVisible.length > 0 && reviewableSelected === reviewableVisible.length;
            selectVisible.indeterminate = reviewableSelected > 0 && reviewableSelected < reviewableVisible.length;
        }
    }
    [selAll, selectVisible].filter(Boolean).forEach(checkbox => checkbox.addEventListener('change', function() {
        const visible = visibleBoxes();
        (this === selectVisible ? visible.filter(reviewable) : visible).forEach(box => {
            box.checked = this.checked;
            syncSelection(box);
        });
        updateCount();
    }));
    boxes.concat(gridBoxes).forEach(box => box.addEventListener('change', function() {
        syncSelection(this);
        updateCount();
    }));
    bulkButtons.forEach(button => button.addEventListener('click', async function() {
        const selected = boxes.filter(box => box.checked);
        if (!selected.length) return;
        if (selected.some(box => box.dataset.canReview !== '1')) {
            alert('Pilihan mencakup siswa di luar kelas binaan Anda. Tidak ada perubahan yang disimpan.');
            return;
        }
        const withPhoto = selected.filter(box => box.dataset.foto);
        const skipped = selected.length - withPhoto.length;
        if (!withPhoto.length) {
            alert('Siswa yang dipilih belum memiliki foto profil. Tidak ada perubahan yang disimpan.');
            return;
        }
        const status = this.dataset.status;
        const label = status === 'layak' ? 'layak' : 'tidak memenuhi ketentuan kriteria foto profil di SIMADIS';
        const skippedMessage = skipped ? ' ' + skipped + ' siswa tanpa foto akan dilewati dan tetap menggunakan foto default.' : '';
        if (!confirm('Tandai foto ' + withPhoto.length + ' siswa sebagai ' + label + '?' + skippedMessage)) return;

        bulkBusy = true;
        updateCount();
        try {
            const response = await fetch(@json(route('siswa.status-foto.bulk')), {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    status_foto: status,
                    siswa: withPhoto.map(box => ({
                        id: box.dataset.siswaId,
                        foto: box.dataset.foto,
                        status_sebelumnya: box.dataset.statusFoto
                    }))
                })
            });
            if (!response.headers.get('content-type')?.includes('application/json')) {
                throw new Error('Respons server tidak valid. Muat ulang halaman dan coba lagi.');
            }
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Penilaian foto gagal disimpan.');
            alert(data.message + skippedMessage);
            location.reload();
        } catch (error) {
            alert(error.message || 'Penilaian foto gagal disimpan.');
        } finally {
            bulkBusy = false;
            updateCount();
        }
    }));
    if (delBtn) delBtn.addEventListener('click', function() {
        const ids = Array.from(document.querySelectorAll('.siswa-checkbox:checked')).map(c => c.getAttribute('data-siswa-id'));
        if (!ids.length) { alert('Pilih minimal satu siswa untuk dihapus!'); return; }
        if (!confirm('Apakah Anda yakin ingin menghapus ' + ids.length + ' data siswa ini? Akun terkait juga akan dihapus.')) return;
        const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        fetch('/siswa/bulk-delete', {
            method: 'POST', headers: {'Content-Type':'application/json','X-CSRF-TOKEN':token,'X-Requested-With':'XMLHttpRequest'},
            body: JSON.stringify({siswa_ids: ids})
        }).then(async r => { const d = await r.json(); if (!r.ok) throw new Error(d?.message || 'Gagal'); if (d.success) { alert(d.message); location.reload(); } else { alert('Error: ' + d.message); } })
        .catch(e => { console.error(e); alert('Terjadi kesalahan saat menghapus data siswa.'); });
    });

    function setSiswaView(mode) {
        const listView = document.getElementById('siswaListViewContainer');
        const gridView = document.getElementById('siswaGridViewContainer');
        const listBtn = document.getElementById('siswaListViewBtn');
        const gridBtn = document.getElementById('siswaGridViewBtn');
        if (!listView || !gridView || !listBtn || !gridBtn) return;
        if (mode === 'grid') {
            listView.classList.add('d-none');
            gridView.classList.remove('d-none');
            gridBtn.classList.remove('btn-outline-secondary');
            gridBtn.classList.add('btn-primary');
            listBtn.classList.remove('btn-primary');
            listBtn.classList.add('btn-outline-secondary');
        } else {
            gridView.classList.add('d-none');
            listView.classList.remove('d-none');
            listBtn.classList.remove('btn-outline-secondary');
            listBtn.classList.add('btn-primary');
            gridBtn.classList.remove('btn-primary');
            gridBtn.classList.add('btn-outline-secondary');
        }
        updateCount();
    }

    const listViewBtn = document.getElementById('siswaListViewBtn');
    const gridViewBtn = document.getElementById('siswaGridViewBtn');
    if (listViewBtn) listViewBtn.addEventListener('click', function() { setSiswaView('list'); });
    if (gridViewBtn) gridViewBtn.addEventListener('click', function() { setSiswaView('grid'); });
    setSiswaView('list');
    sortRecords();
});
</script>
@endpush
