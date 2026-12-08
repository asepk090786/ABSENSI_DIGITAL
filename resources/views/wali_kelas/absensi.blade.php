@extends('layouts.app', ['pageSlug' => 'wali-kelas'])

@section('title', 'Absensi Kelas - Wali Kelas')

@section('content')
<div class="container-fluid wali-kelas-absensi">
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <div>
                        <h4 class="card-title fw-semibold mb-1">
                            <i class="ti ti-calendar-check me-2"></i>Absensi Kelas
                        </h4>
                        <p class="text-muted mb-0">Kelas: <strong>{{ $kelasBinaan->nama_kelas ?? '-' }}</strong></p>
                    </div>
                    <div class="d-flex gap-2">
                        <a href="{{ route('absensi.create', ['kelas_id' => $kelasBinaan->id, 'tanggal' => $selectedTanggal ?? now()->format('Y-m-d'), 'back' => route('wali_kelas.absensi')]) }}" class="btn btn-primary">
                            <i class="ti ti-pencil me-1"></i>Input Absensi
                        </a>
                        <a href="{{ route('absensi.rekap-kelas', ['kelas_id' => $kelasBinaan->id, 'tanggal' => $selectedTanggal ?? now()->format('Y-m-d')]) }}" class="btn btn-outline-info">
                            <i class="ti ti-table me-1"></i>Rekap Per Jam
                        </a>
                        <a href="{{ route('wali_kelas.index') }}" class="btn btn-secondary">
                            <i class="ti ti-arrow-left me-1"></i>Kembali
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <h5 class="mb-2">Filter Absensi</h5>
                            <form method="GET" action="{{ route('wali_kelas.absensi') }}" class="d-flex gap-2">
                                <input type="date" class="form-control" name="tanggal" value="{{ old('tanggal', $selectedTanggal ?? now()->format('Y-m-d')) }}">
                                <button type="submit" class="btn btn-primary">Tampilkan</button>
                            </form>
                        </div>
                        <div class="col-md-6 text-md-end align-self-end">
                            <div class="text-muted">Tanggal terpilih: {{ 
                                
                                (
                                    $selectedTanggal ? 
                                        \Carbon\Carbon::parse($selectedTanggal)->format('d/m/Y') : 
                                        now()->format('d/m/Y') 
                                )
                            }}</div>
                        </div>
                    </div>

                    <div class="mb-4">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                            <div>
                                <h5 class="mb-1">Rekap Kehadiran Semester</h5>
                                @if($selectedSemester)
                                    <p class="text-muted small mb-0">{{ $selectedSemester->nama_semester }} · Tahun Ajaran {{ $selectedSemester->nama_tahun }}</p>
                                @endif
                            </div>
                        </div>
                        @if($semesters->isEmpty())
                            <div class="alert alert-light border mb-0">Belum ada data semester untuk direkap.</div>
                        @else
                            <form method="GET" action="{{ route('wali_kelas.absensi') }}" class="row g-2 align-items-end mb-3">
                                <input type="hidden" name="tanggal" value="{{ $selectedTanggal }}">
                                <input type="hidden" name="bulan" value="{{ $selectedBulan }}">
                                <input type="hidden" name="tahun" value="{{ $selectedTahun }}">
                                <div class="col-sm-8 col-md-5">
                                    <label for="rekap-semester" class="form-label">Pilih semester</label>
                                    <select id="rekap-semester" name="semester_id" class="form-select">
                                        @foreach($semesters as $semesterOption)
                                            <option value="{{ $semesterOption->id }}" {{ (int) $selectedSemester->id === (int) $semesterOption->id ? 'selected' : '' }}>
                                                {{ $semesterOption->nama_semester }} — {{ $semesterOption->nama_tahun }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-auto">
                                    <button type="submit" class="btn btn-primary"><i class="ti ti-eye me-1"></i>Tampilkan Rekap</button>
                                </div>
                            </form>
                            @if($rekapSemester->isEmpty())
                                <div class="alert alert-light border mb-0">Belum ada data siswa aktif atau kehadiran pada semester ini.</div>
                            @else
                                <div class="table-responsive">
                                    <table class="table table-sm table-bordered table-hover mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th>No</th>
                                                <th>Siswa</th>
                                                <th class="text-center">Hari</th>
                                                <th class="text-center">Hadir</th>
                                                <th class="text-center">Terlambat</th>
                                                <th class="text-center">Izin</th>
                                                <th class="text-center">Sakit</th>
                                                <th class="text-center">Alpa</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($rekapSemester as $index => $row)
                                                <tr>
                                                    <td>{{ $index + 1 }}</td>
                                                    <td>{{ $row->nama_siswa ?: '-' }} <small class="text-muted d-block">NIS: {{ $row->nis ?: '-' }}</small></td>
                                                    <td class="text-center">{{ (int) $row->total_hari }}</td>
                                                    <td class="text-center text-success">{{ (int) $row->hadir }}</td>
                                                    <td class="text-center text-warning">{{ (int) $row->terlambat }}</td>
                                                    <td class="text-center text-info">{{ (int) $row->izin }}</td>
                                                    <td class="text-center text-primary">{{ (int) $row->sakit }}</td>
                                                    <td class="text-center text-danger">{{ (int) $row->alpa }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        @endif
                    </div>

                    <div class="mb-4">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                            <div>
                                <h5 class="mb-1">Rekap Ketidakhadiran Semester</h5>
                                <p class="text-muted small mb-0">Rekap per hari. TK mencakup alpa, bolos, dan tanpa keterangan.</p>
                            </div>
                            @if($selectedSemester)
                                <a class="btn btn-sm btn-outline-success" href="{{ route('wali_kelas.absensi.rekap_semester.export', ['semester_id' => $selectedSemester->id]) }}">
                                    <i class="ti ti-file-spreadsheet me-1"></i>Export Excel
                                </a>
                            @endif
                        </div>
                        @if(!$selectedSemester || $rekapSemester->isEmpty())
                            <div class="alert alert-light border mb-0">Belum ada data siswa aktif untuk direkap.</div>
                        @else
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered table-hover mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>siswa_id</th>
                                            <th>nis</th>
                                            <th>nama</th>
                                            <th class="text-center">sakit</th>
                                            <th class="text-center">izin</th>
                                            <th class="text-center">tk</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($rekapSemester as $row)
                                            <tr>
                                                <td>{{ $row->siswa_id }}</td>
                                                <td>{{ $row->nis ?: '-' }}</td>
                                                <td>{{ $row->nama_siswa ?: '-' }}</td>
                                                <td class="text-center">{{ (int) $row->sakit }}</td>
                                                <td class="text-center">{{ (int) $row->izin }}</td>
                                                <td class="text-center">{{ (int) $row->alpa }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>

                    <div class="mb-4">
                        @php
                            $bulanLabels = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
                            $rekapParams = ['kelas_id' => $kelasBinaan->id, 'bulan' => $selectedBulan, 'tahun' => $selectedTahun];
                        @endphp
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                            <h5 class="mb-0">Rekap Kehadiran Siswa</h5>
                            <div class="d-flex gap-2">
                                <a class="btn btn-sm btn-outline-success" href="{{ route('absensi.rekap-bulanan.export', $rekapParams) }}">
                                    <i class="ti ti-file-spreadsheet me-1"></i>Download Excel
                                </a>
                                <a class="btn btn-sm btn-outline-danger" href="{{ route('absensi.rekap-bulanan.print', $rekapParams) }}" target="_blank" rel="noopener">
                                    <i class="ti ti-file-type-pdf me-1"></i>Download PDF
                                </a>
                            </div>
                        </div>
                        <form method="GET" action="{{ route('wali_kelas.rekap_absensi') }}" class="row g-2 align-items-end mb-3">
                            <div class="col-sm-4 col-md-3">
                                <label for="rekap-bulan" class="form-label">Bulan rekap</label>
                                <select id="rekap-bulan" name="bulan" class="form-select">
                                    @foreach($bulanLabels as $nomor => $label)
                                        <option value="{{ $nomor }}" {{ (int) $selectedBulan === $nomor ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-sm-4 col-md-3">
                                <label for="rekap-tahun" class="form-label">Tahun</label>
                                <input id="rekap-tahun" type="number" name="tahun" class="form-control" min="2000" max="2100" value="{{ $selectedTahun }}">
                            </div>
                            <div class="col-auto">
                                <button type="submit" class="btn btn-primary"><i class="ti ti-eye me-1"></i>Tampilkan Rekap</button>
                            </div>
                        </form>
                        @if($rekapBulanan->isEmpty())
                            <div class="alert alert-light border mb-0">Belum ada data kehadiran untuk {{ $bulanLabels[$selectedBulan] }} {{ $selectedTahun }}.</div>
                        @else
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered table-hover mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>No</th>
                                            <th>Siswa</th>
                                            <th class="text-center">Hari</th>
                                            <th class="text-center">Hadir</th>
                                            <th class="text-center">Terlambat</th>
                                            <th class="text-center">Izin</th>
                                            <th class="text-center">Sakit</th>
                                            <th class="text-center">Alpa</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($rekapBulanan as $index => $row)
                                            <tr>
                                                <td>{{ $index + 1 }}</td>
                                                <td>{{ $row->nama_siswa ?: '-' }} <small class="text-muted d-block">NIS: {{ $row->nis ?: '-' }}</small></td>
                                                <td class="text-center">{{ (int) $row->total_hari }}</td>
                                                <td class="text-center text-success">{{ (int) $row->hadir }}</td>
                                                <td class="text-center text-warning">{{ (int) $row->terlambat }}</td>
                                                <td class="text-center text-info">{{ (int) $row->izin }}</td>
                                                <td class="text-center text-primary">{{ (int) $row->sakit }}</td>
                                                <td class="text-center text-danger">{{ (int) $row->alpa }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>

                    <div class="mb-4">
                        <h5 class="mb-2">Ringkasan Kehadiran</h5>
                        <div class="d-flex flex-wrap gap-2 mb-3">
                            <span class="badge bg-danger">Total Tidak Masuk: {{ $absensiSummary['tidak_masuk'] ?? 0 }}</span>
                            <span class="badge" style="background:#f59e0b;color:#fff;">Total Terlambat: {{ $absensiSummary['terlambat'] ?? 0 }}</span>
                        </div>
                        <h5 class="mb-2">Akumulasi Terlambat Bulan Ini</h5>
                        @if(($akumulasiTerlambatBulanan ?? collect())->isEmpty())
                            <div class="alert alert-light border mb-0">Belum ada data keterlambatan bulan ini.</div>
                        @else
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered">
                                    <thead class="table-light">
                                        <tr>
                                            <th>No</th>
                                            <th>Siswa</th>
                                            <th>Total Terlambat</th>
                                            <th>Total Menit</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($akumulasiTerlambatBulanan as $index => $row)
                                            <tr>
                                                <td>{{ $index + 1 }}</td>
                                                <td>{{ $row->nama_siswa }} <small class="text-muted d-block">NIS: {{ $row->nis_siswa ?: '-' }}</small></td>
                                                <td><span class="badge" style="background:#f59e0b;color:#fff;">{{ $row->total_terlambat }}x</span></td>
                                                <td><span class="badge bg-danger">{{ $row->total_menit_terlambat ?? 0 }} menit</span></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>

                    @if(isset($siswa) && $siswa->isEmpty())
                        <div class="alert alert-info">
                            <i class="ti ti-info-circle me-2"></i>Tidak ada siswa di kelas ini.
                        </div>
                    @else
                        <div class="row">
                            @foreach($siswa as $st)
                                @php
                                    $statusRow = $dailyStatusMap->has($st->id) ? $dailyStatusMap->get($st->id) : null;
                                    $status = $statusRow->status ?? null;
                                @endphp
                                <div class="student-card mb-3">
                                    <div class="card h-100 shadow-sm">
                                        <div class="card-body d-flex flex-column">
                                            <div class="text-center mb-2">
                                                @if(!empty($st->foto) && \Storage::disk('public')->exists($st->foto))
                                                    <img src="{{ asset('storage/' . $st->foto) }}" alt="Foto {{ $st->nama }}" class="student-photo img-fluid rounded mx-auto d-block">
                                                @elseif($st->status_foto === 'tidak_layak')
                                                    <img src="{{ asset('images/default-avatar-' . ($st->jenis_kelamin === 'P' ? 'female' : 'male') . '.svg') }}" alt="Foto default" class="student-photo img-fluid rounded mx-auto d-block">
                                                @else
                                                    <div class="student-photo-placeholder bg-light d-flex align-items-center justify-content-center mx-auto">
                                                        <i class="ti ti-user" style="font-size:32px; color:#ccd6df"></i>
                                                    </div>
                                                @endif
                                            </div>
                                            <h6 class="text-center mb-2">{{ $st->nama }}</h6>
                                            <div class="d-flex flex-wrap gap-2 justify-content-center mb-2">
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="checkbox" disabled {{ strtolower($status) === 'hadir' ? 'checked' : '' }}>
                                                    <label class="form-check-label">Hadir</label>
                                                </div>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="checkbox" disabled {{ in_array(strtolower($status ?? ''), ['alpa','alpha','alfa','absen','tidak_hadir']) ? 'checked' : '' }}>
                                                    <label class="form-check-label">Alpa</label>
                                                </div>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="checkbox" disabled {{ in_array(strtolower($status ?? ''), ['izin','ijin']) ? 'checked' : '' }}>
                                                    <label class="form-check-label">Izin</label>
                                                </div>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="checkbox" disabled {{ strtolower($status) === 'sakit' ? 'checked' : '' }}>
                                                    <label class="form-check-label">Sakit</label>
                                                </div>
                                            </div>
                                            <div class="mt-auto text-center">
                                                @php
                                                    $badgeClass = 'btn-secondary';
                                                    if($status) {
                                                        $s = strtolower($status);
                                                        if(in_array($s, ['alpa','alpha','alfa','absen','tidak_hadir'])) $badgeClass = 'btn-danger';
                                                        elseif(in_array($s, ['terlambat','telat'])) $badgeClass = 'btn-warning';
                                                        elseif($s === 'hadir') $badgeClass = 'btn-success';
                                                        elseif(in_array($s, ['izin','ijin'])) $badgeClass = 'btn-info';
                                                        elseif($s === 'sakit') $badgeClass = 'btn-warning';
                                                    }
                                                @endphp
                                                <button class="btn {{ $badgeClass }} btn-sm">{{ $status ? ucfirst($status) : 'Belum ada' }}</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
<style>
.wali-kelas-absensi .badge { color: #fff !important; }
</style>

<style>
/* Student photo 3:4 aspect ratio, modest size */
.wali-kelas-absensi .student-photo {
    width: 150px;
    height: 200px;
    object-fit: cover;
}
.wali-kelas-absensi .student-photo-placeholder {
    width: 150px;
    height: 200px;
    border-radius: 6px;
}
@media (max-width: 576px) {
    .wali-kelas-absensi .student-photo,
    .wali-kelas-absensi .student-photo-placeholder {
        width: 120px;
        height: 160px;
    }
}
</style>

<style>
/* Grid: responsive number of columns for student cards
   - xs: 2 columns
   - sm (>=576px): 3 columns
   - md (>=768px): 4 columns
   - lg (>=992px): 5 columns
*/
.wali-kelas-absensi .row { display: flex; flex-wrap: wrap; margin-left: -8px; margin-right: -8px; }
.wali-kelas-absensi .student-card { flex: 0 0 50%; max-width: 50%; padding: 0 8px; box-sizing: border-box; }
.wali-kelas-absensi .student-card .card { height: 100%; }

@media (min-width: 576px) {
    .wali-kelas-absensi .student-card { flex: 0 0 33.3333%; max-width: 33.3333%; }
}
@media (min-width: 768px) {
    .wali-kelas-absensi .student-card { flex: 0 0 25%; max-width: 25%; }
}
@media (min-width: 992px) {
    .wali-kelas-absensi .student-card { flex: 0 0 20%; max-width: 20%; }
}
</style>
@endsection
