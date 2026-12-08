<?php

namespace App\Http\Controllers;

use App\Exports\WaliKelasRekapKetidakhadiranExport;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class WaliKelasController extends Controller
{
    /**
     * Halaman dashboard wali kelas
     */
    public function index()
    {
        $user = Auth::user();
        $guru = $user->guru;
        
        if (!$guru) {
            return redirect()->route('home')->with('error', 'Anda tidak terdaftar sebagai guru.');
        }
        
        // Get kelas binaan
        $kelasBinaan = DB::table('kelas')
            ->where('wali_kelas_id', $guru->id)
            ->first();
        
        if (!$kelasBinaan) {
            return redirect()->route('home')->with('error', 'Anda tidak ditugaskan sebagai wali kelas.');
        }
        
        // Get jumlah siswa di kelas binaan
        $jumlahSiswa = DB::table('siswa')
            ->where('kelas_id', $kelasBinaan->id)
            ->count();
        
        // Get tahun ajaran dan semester aktif
        $tahunAjaran = DB::table('tahun_ajaran')->where('is_active', 1)->first();
        $semester = DB::table('semester')->where('is_active', 1)->first();
        
        return view('wali_kelas.index', compact('kelasBinaan', 'jumlahSiswa', 'tahunAjaran', 'semester', 'guru'));
    }
    
    /**
     * Halaman data siswa kelas binaan
     */
    public function siswa()
    {
        $user = Auth::user();
        $guru = $user->guru;
        
        if (!$guru) {
            return redirect()->route('home')->with('error', 'Anda tidak terdaftar sebagai guru.');
        }
        
        // Get kelas binaan
        $kelasBinaan = DB::table('kelas')
            ->where('wali_kelas_id', $guru->id)
            ->first();
        
        if (!$kelasBinaan) {
            return redirect()->route('home')->with('error', 'Anda tidak ditugaskan sebagai wali kelas.');
        }
        
        // Get siswa di kelas binaan
        $siswa = DB::table('siswa as s')
            ->leftJoin('users as u', 'u.siswa_id', '=', 's.id')
            ->where('s.kelas_id', $kelasBinaan->id)
            ->orderBy('s.nama')
            ->select('s.*', DB::raw('COALESCE(NULLIF(s.nama, \'\'), u.name, s.nama) as nama'))
            ->get();
        
        return view('wali_kelas.siswa', compact('kelasBinaan', 'siswa', 'guru'));
    }

    /**
     * Update jabatan_kelas for a siswa in the kelas binaan
     */
    public function updateJabatan(Request $request, $siswaId)
    {
        $user = Auth::user();
        $guru = $user->guru;

        if (! $guru) {
            return redirect()->route('home')->with('error', 'Anda tidak terdaftar sebagai guru.');
        }

        $kelasBinaan = DB::table('kelas')
            ->where('wali_kelas_id', $guru->id)
            ->first();

        if (! $kelasBinaan) {
            return redirect()->route('home')->with('error', 'Anda tidak ditugaskan sebagai wali kelas.');
        }

        $validated = $request->validate([
            'jabatan_kelas' => 'nullable|in:ketua,wakil,sekretaris'
        ]);

        $siswa = DB::table('siswa')
            ->where('id', $siswaId)
            ->where('kelas_id', $kelasBinaan->id)
            ->first();

        if (! $siswa) {
            return redirect()->back()->with('error', 'Siswa tidak ditemukan di kelas binaan Anda.');
        }

        DB::table('siswa')->where('id', $siswaId)->update([
            'jabatan_kelas' => $validated['jabatan_kelas'] ?? null,
            'updated_at' => now()
        ]);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Jabatan kelas siswa berhasil diperbarui.',
                'jabatan' => $validated['jabatan_kelas'] ?? null,
            ]);
        }

        return redirect()->route('wali_kelas.siswa')->with('success', 'Jabatan kelas siswa berhasil diperbarui.');
    }
    
    /**
     * Halaman absensi kelas binaan
     */
    public function absensi(Request $request)
    {
        $user = Auth::user();
        $guru = $user->guru;
        
        if (!$guru) {
            return redirect()->route('home')->with('error', 'Anda tidak terdaftar sebagai guru.');
        }
        
        // Get kelas binaan
        $kelasBinaan = DB::table('kelas')
            ->where('wali_kelas_id', $guru->id)
            ->first();
        
        if (!$kelasBinaan) {
            return redirect()->route('home')->with('error', 'Anda tidak ditugaskan sebagai wali kelas.');
        }
        
        // Get tahun ajaran dan semester aktif
        $tahunAjaran = DB::table('tahun_ajaran')->where('is_active', 1)->first();
        $semester = DB::table('semester')->where('is_active', 1)->first();

        if ($request->filled('semester_id')) {
            $request->validate([
                'semester_id' => ['required', 'integer', 'exists:semester,id'],
            ]);
        }

        $semesters = DB::table('semester as sm')
            ->join('tahun_ajaran as ta', 'ta.id', '=', 'sm.tahun_ajaran_id')
            ->select('sm.id', 'sm.tahun_ajaran_id', 'sm.nama_semester', 'sm.is_active', 'ta.nama_tahun')
            ->orderByDesc('sm.id')
            ->get();
        $requestedSemesterId = $request->filled('semester_id') ? (int) $request->input('semester_id') : null;
        $selectedSemester = $requestedSemesterId
            ? $semesters->firstWhere('id', $requestedSemesterId)
            : ($semesters->firstWhere('id', $semester->id ?? null) ?? $semesters->first());

        $rekapSemester = $selectedSemester
            ? $this->semesterAttendanceRecap((int) $kelasBinaan->id, $selectedSemester)
            : collect();

        $selectedTanggal = $request->get('tanggal', now()->format('Y-m-d'));
        $selectedBulan = max(1, min(12, $request->integer('bulan', now()->month)));
        $selectedTahun = max(2000, $request->integer('tahun', now()->year));
        $hariIndonesia = [
            'Monday' => 'Senin',
            'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu',
            'Thursday' => 'Kamis',
            'Friday' => 'Jumat',
            'Saturday' => 'Sabtu',
            'Sunday' => 'Minggu'
        ];
        $hariQuery = $hariIndonesia[Carbon::parse($selectedTanggal)->format('l')] ?? Carbon::parse($selectedTanggal)->format('l');
        
        // Get data absensi untuk kelas binaan pada tanggal terpilih
        $absensi = DB::table('absensi_kelas as ak')
            ->leftJoin('guru as g', 'ak.guru_id', '=', 'g.id')
            ->leftJoin('jam_belajar as jb', 'ak.jam_belajar_id', '=', 'jb.id')
            ->where('ak.kelas_id', $kelasBinaan->id)
            ->whereDate('ak.tanggal', $selectedTanggal)
            ->when($tahunAjaran, function ($query) use ($tahunAjaran) {
                $query->where('ak.tahun_ajaran_id', $tahunAjaran->id);
            })
            ->when($semester, function ($query) use ($semester) {
                $query->where('ak.semester_id', $semester->id);
            })
            ->select(
                'ak.*',
                'g.nama as guru_nama',
                'jb.jam_mulai',
                'jb.jam_selesai',
                'jb.urutan as jam_urutan'
            )
            ->orderBy('jb.urutan')
            ->get();

        $jadwalMap = collect();
        if ($tahunAjaran && $semester) {
            $jadwalMap = DB::table('jadwal_kbm as jk')
                ->leftJoin('mata_pelajaran as mp', 'jk.mata_pelajaran_id', '=', 'mp.id')
                ->leftJoin('guru as g2', 'jk.guru_id', '=', 'g2.id')
                ->where('jk.kelas_id', $kelasBinaan->id)
                ->where('jk.hari', $hariQuery)
                ->where('jk.tahun_ajaran_id', $tahunAjaran->id)
                ->where('jk.semester_id', $semester->id)
                ->select(
                    'jk.jam_belajar_id',
                    DB::raw('COALESCE(mp.nama_mapel, \'-\') as mapel_nama'),
                    DB::raw('COALESCE(g2.nama, \'-\') as mapel_guru'),
                    'jk.jam_ke'
                )
                ->get()
                ->keyBy('jam_belajar_id');
        }

        $absensi = $absensi->map(function ($row) use ($jadwalMap) {
            if ($jadwalMap->has($row->jam_belajar_id)) {
                $schedule = $jadwalMap->get($row->jam_belajar_id);
                $row->mapel_nama = $schedule->mapel_nama;
                $row->mapel_guru = $schedule->mapel_guru;
                $row->jam_ke = $schedule->jam_ke;
            } else {
                $row->mapel_nama = '-';
                $row->mapel_guru = '-';
                $row->jam_ke = null;
            }
            return $row;
        });

        $startMonth = now()->startOfMonth()->toDateString();
        $endMonth = now()->endOfMonth()->toDateString();

        $akumulasiTerlambatBulanan = DB::table('pelanggaran_siswa as ps')
            ->join('siswa as s', 's.id', '=', 'ps.siswa_id')
            ->where('ps.kelas_id', $kelasBinaan->id)
            ->whereDate('ps.tanggal', '>=', $startMonth)
            ->whereDate('ps.tanggal', '<=', $endMonth)
            ->whereIn(DB::raw('LOWER(ps.status_absensi)'), ['terlambat', 'telat'])
            ->select(
                'ps.siswa_id',
                's.nama as nama_siswa',
                's.nis as nis_siswa',
                DB::raw('COUNT(ps.id) as total_terlambat'),
                DB::raw('SUM(ps.terlambat_menit) as total_menit_terlambat')
            )
            ->groupBy('ps.siswa_id', 's.nama', 's.nis')
            ->orderByDesc('total_terlambat')
            ->orderByDesc('total_menit_terlambat')
            ->get();

        $rekapCounts = collect();
        if ($absensi->isNotEmpty()) {
            $rekapCounts = DB::table('absensi_siswa')
                ->select(
                    'absensi_kelas_id',
                    DB::raw("SUM(CASE WHEN LOWER(status) = 'hadir' THEN 1 ELSE 0 END) as hadir"),
                    DB::raw("SUM(CASE WHEN LOWER(status) = 'sakit' THEN 1 ELSE 0 END) as sakit"),
                    DB::raw("SUM(CASE WHEN LOWER(status) IN ('izin', 'ijin') THEN 1 ELSE 0 END) as izin"),
                    DB::raw("SUM(CASE WHEN LOWER(status) IN ('alpha','alpa','alfa','absen','tidak_hadir') THEN 1 ELSE 0 END) as alpa")
                )
                ->whereIn('absensi_kelas_id', $absensi->pluck('id'))
                ->groupBy('absensi_kelas_id')
                ->get()
                ->keyBy('absensi_kelas_id');
        }

        $absensiSummary = [
            'terlambat' => 0,
            'tidak_masuk' => 0,
        ];
        if ($absensi->isNotEmpty()) {
            $absensiSiswa = DB::table('absensi_siswa')
                ->whereIn('absensi_kelas_id', $absensi->pluck('id'))
                ->select('siswa_id', DB::raw('LOWER(status) as status'))
                ->get();

            $absensiSummary['terlambat'] = $absensiSiswa
                ->filter(fn ($row) => in_array($row->status, ['terlambat', 'telat'], true))
                ->unique('siswa_id')
                ->count();

            $absensiSummary['tidak_masuk'] = $absensiSiswa
                ->filter(fn ($row) => in_array($row->status, ['alpa', 'alpha', 'alfa', 'absen'], true))
                ->unique('siswa_id')
                ->count();
        }
        // Load siswa list for kelas binaan and map daily status (one status per siswa for the selected date)
        $siswa = DB::table('siswa as s')
            ->leftJoin('users as u', 'u.siswa_id', '=', 's.id')
            ->where('s.kelas_id', $kelasBinaan->id)
            ->orderBy('s.nama')
            ->select('s.id', DB::raw('COALESCE(NULLIF(s.nama, \'\'), u.name, s.nama) as nama'), 's.nis', 's.jenis_kelamin', 'u.status_foto', DB::raw("CASE WHEN u.status_foto = 'tidak_layak' THEN NULL ELSE u.foto END as foto"))
            ->get();

        $dailyStatusRows = DB::table('absensi_siswa as asw')
            ->join('absensi_kelas as ak', 'ak.id', '=', 'asw.absensi_kelas_id')
            ->where('ak.kelas_id', $kelasBinaan->id)
            ->whereDate('ak.tanggal', $selectedTanggal)
            ->select('asw.*')
            ->get();

        $dailyStatusMap = $dailyStatusRows->groupBy('siswa_id')->map(function ($rows) {
            return $rows->last();
        });

        $dailyRekap = DB::table('absensi_siswa as ass')
            ->join('absensi_kelas as ak', 'ak.id', '=', 'ass.absensi_kelas_id')
            ->where('ak.kelas_id', $kelasBinaan->id)
            ->whereYear('ak.tanggal', $selectedTahun)
            ->whereMonth('ak.tanggal', $selectedBulan)
            ->when($tahunAjaran, function ($query) use ($tahunAjaran) {
                $query->where('ak.tahun_ajaran_id', $tahunAjaran->id);
            })
            ->when($semester, function ($query) use ($semester) {
                $query->where('ak.semester_id', $semester->id);
            })
            ->select(
                'ass.siswa_id',
                DB::raw('DATE(ak.tanggal) as tanggal'),
                DB::raw("MAX(CASE
                    WHEN LOWER(ass.status) = 'hadir' THEN 5
                    WHEN LOWER(ass.status) IN ('terlambat', 'telat') THEN 4
                    WHEN LOWER(ass.status) IN ('izin', 'ijin') THEN 3
                    WHEN LOWER(ass.status) = 'sakit' THEN 2
                    WHEN LOWER(ass.status) IN ('alpha', 'alpa', 'alfa', 'absen', 'tidak_hadir') THEN 1
                    ELSE 0
                END) as status_rank")
            )
            ->groupBy('ass.siswa_id', DB::raw('DATE(ak.tanggal)'));

        $rekapBulanan = DB::query()
            ->fromSub($dailyRekap, 'daily_rekap')
            ->join('siswa as s', 's.id', '=', 'daily_rekap.siswa_id')
            ->leftJoin('users as u', 'u.siswa_id', '=', 's.id')
            ->where('s.status_aktif', 1)
            ->select(
                's.id as siswa_id',
                DB::raw("COALESCE(NULLIF(s.nama, ''), u.name, s.nama) as nama_siswa"),
                's.nis',
                DB::raw('COUNT(DISTINCT daily_rekap.tanggal) as total_hari'),
                DB::raw('SUM(CASE WHEN daily_rekap.status_rank = 5 THEN 1 ELSE 0 END) as hadir'),
                DB::raw('SUM(CASE WHEN daily_rekap.status_rank = 4 THEN 1 ELSE 0 END) as terlambat'),
                DB::raw('SUM(CASE WHEN daily_rekap.status_rank = 2 THEN 1 ELSE 0 END) as sakit'),
                DB::raw('SUM(CASE WHEN daily_rekap.status_rank = 3 THEN 1 ELSE 0 END) as izin'),
                DB::raw('SUM(CASE WHEN daily_rekap.status_rank = 1 THEN 1 ELSE 0 END) as alpa')
            )
            ->groupBy('s.id', 's.nama', 's.nis', 'u.name')
            ->orderBy('nama_siswa')
            ->get();

        return view('wali_kelas.absensi', compact('kelasBinaan', 'absensi', 'rekapCounts', 'guru', 'tahunAjaran', 'semester', 'akumulasiTerlambatBulanan', 'selectedTanggal', 'absensiSummary', 'siswa', 'dailyStatusMap', 'rekapBulanan', 'selectedBulan', 'selectedTahun', 'semesters', 'selectedSemester', 'rekapSemester'));
    }

    public function exportRekapKetidakhadiranSemester(Request $request)
    {
        $user = Auth::user();
        $guru = $user->guru;

        if (! $guru) {
            return redirect()->route('home')->with('error', 'Anda tidak terdaftar sebagai guru.');
        }

        $kelasBinaan = DB::table('kelas')
            ->where('wali_kelas_id', $guru->id)
            ->first();

        if (! $kelasBinaan) {
            return redirect()->route('home')->with('error', 'Anda tidak ditugaskan sebagai wali kelas.');
        }

        $validated = $request->validate([
            'semester_id' => ['required', 'integer', 'exists:semester,id'],
        ]);

        $selectedSemester = DB::table('semester as sm')
            ->join('tahun_ajaran as ta', 'ta.id', '=', 'sm.tahun_ajaran_id')
            ->select('sm.id', 'sm.tahun_ajaran_id', 'sm.nama_semester', 'ta.nama_tahun')
            ->where('sm.id', $validated['semester_id'])
            ->first();

        abort_unless($selectedSemester, 404);

        $rows = $this->semesterAttendanceRecap((int) $kelasBinaan->id, $selectedSemester);
        $filename = "rekap_ketidakhadiran_semester_{$selectedSemester->id}.xlsx";

        return Excel::download(new WaliKelasRekapKetidakhadiranExport($rows), $filename);
    }

    private function semesterAttendanceRecap(int $kelasId, object $selectedSemester): Collection
    {
        $dailySemester = DB::table('absensi_siswa as ass')
            ->join('absensi_kelas as ak', 'ak.id', '=', 'ass.absensi_kelas_id')
            ->where('ak.kelas_id', $kelasId)
            ->where('ak.tahun_ajaran_id', $selectedSemester->tahun_ajaran_id)
            ->where('ak.semester_id', $selectedSemester->id)
            ->select(
                'ass.siswa_id',
                DB::raw('DATE(ak.tanggal) as tanggal'),
                DB::raw("MAX(CASE
                    WHEN LOWER(TRIM(ass.status)) = 'hadir' THEN 5
                    WHEN LOWER(TRIM(ass.status)) IN ('terlambat', 'telat') THEN 4
                    WHEN LOWER(TRIM(ass.status)) IN ('izin', 'ijin') THEN 3
                    WHEN LOWER(TRIM(ass.status)) = 'sakit' THEN 2
                    WHEN LOWER(TRIM(ass.status)) IN ('alpha', 'alpa', 'alfa', 'absen', 'tidak_hadir', 'bolos', 'tanpa_keterangan', 'tanpa keterangan', 'tk') THEN 1
                    ELSE 0
                END) as status_rank")
            )
            ->groupBy('ass.siswa_id', DB::raw('DATE(ak.tanggal)'));

        return DB::table('siswa as s')
            ->leftJoin('users as u', 'u.siswa_id', '=', 's.id')
            ->leftJoinSub($dailySemester, 'daily_rekap', function ($join) {
                $join->on('daily_rekap.siswa_id', '=', 's.id');
            })
            ->where('s.kelas_id', $kelasId)
            ->where('s.status_aktif', 1)
            ->select(
                's.id as siswa_id',
                's.nis',
                DB::raw("COALESCE(NULLIF(s.nama, ''), u.name, s.nama) as nama_siswa"),
                DB::raw('COUNT(DISTINCT daily_rekap.tanggal) as total_hari'),
                DB::raw('SUM(CASE WHEN daily_rekap.status_rank = 5 THEN 1 ELSE 0 END) as hadir'),
                DB::raw('SUM(CASE WHEN daily_rekap.status_rank = 4 THEN 1 ELSE 0 END) as terlambat'),
                DB::raw('SUM(CASE WHEN daily_rekap.status_rank = 3 THEN 1 ELSE 0 END) as izin'),
                DB::raw('SUM(CASE WHEN daily_rekap.status_rank = 2 THEN 1 ELSE 0 END) as sakit'),
                DB::raw('SUM(CASE WHEN daily_rekap.status_rank = 1 THEN 1 ELSE 0 END) as alpa')
            )
            ->groupBy('s.id', 's.nama', 's.nis', 'u.name')
            ->orderBy('nama_siswa')
            ->get();
    }

    public function rekapAbsensi(Request $request)
    {
        $user = Auth::user();
        $guru = $user->guru;

        if (! $guru) {
            return redirect()->route('home')->with('error', 'Anda tidak terdaftar sebagai guru.');
        }

        $kelasBinaan = DB::table('kelas')->where('wali_kelas_id', $guru->id)->first();
        if (! $kelasBinaan) {
            return redirect()->route('home')->with('error', 'Anda tidak ditugaskan sebagai wali kelas.');
        }

        $tahunAjaran = DB::table('tahun_ajaran')->where('is_active', 1)->first();
        $semester = $tahunAjaran
            ? DB::table('semester')
                ->where('tahun_ajaran_id', $tahunAjaran->id)
                ->where('is_active', 1)
                ->first()
            : null;

        if (! $tahunAjaran || ! $semester) {
            abort(422, 'Tahun ajaran dan semester aktif harus tersedia untuk melihat rekap absensi.');
        }

        $bulan = max(1, min(12, $request->integer('bulan', now()->month)));
        $tahun = max(2000, $request->integer('tahun', now()->year));
        $tanggalKolom = collect(range(1, Carbon::create($tahun, $bulan, 1)->daysInMonth))
            ->map(fn ($hari) => Carbon::create($tahun, $bulan, $hari)->toDateString());

        $jamBelajar = collect();
        if ($tahunAjaran && $semester) {
            $jamBelajar = DB::table('jadwal_kbm as jk')
                ->join('jam_belajar as jb', 'jb.id', '=', 'jk.jam_belajar_id')
                ->where('jk.kelas_id', $kelasBinaan->id)
                ->where('jk.tahun_ajaran_id', $tahunAjaran->id)
                ->where('jk.semester_id', $semester->id)
                ->select('jb.id', 'jb.urutan', 'jb.jam_mulai', 'jb.jam_selesai')
                ->distinct()
                ->orderBy('jb.urutan')
                ->get();
        }

        $siswa = DB::table('siswa as s')
            ->leftJoin('users as u', 'u.siswa_id', '=', 's.id')
            ->where('s.kelas_id', $kelasBinaan->id)
            ->where('s.status_aktif', 1)
            ->select('s.id', DB::raw("COALESCE(NULLIF(s.nama, ''), u.name, s.nama) as nama"), 's.nis')
            ->orderBy('nama')
            ->get();

        $countsBySiswa = [];
        foreach ($siswa as $student) {
            $countsBySiswa[$student->id] = [];
            foreach ($tanggalKolom as $tanggal) {
                $countsBySiswa[$student->id][$tanggal] = ['H' => 0, 'S' => 0, 'I' => 0, 'A' => 0];
            }
        }

        if ($tahunAjaran && $semester) {
            $attendanceRows = DB::table('absensi_kelas as ak')
                ->join('absensi_siswa as ass', 'ass.absensi_kelas_id', '=', 'ak.id')
                ->where('ak.kelas_id', $kelasBinaan->id)
                ->whereYear('ak.tanggal', $tahun)
                ->whereMonth('ak.tanggal', $bulan)
                ->where('ak.tahun_ajaran_id', $tahunAjaran->id)
                ->where('ak.semester_id', $semester->id)
                ->select(
                    'ass.siswa_id',
                    'ak.tanggal',
                    DB::raw("MAX(CASE
                        WHEN LOWER(ass.status) = 'hadir' THEN 5
                        WHEN LOWER(ass.status) IN ('terlambat','telat') THEN 4
                        WHEN LOWER(ass.status) IN ('izin','ijin') THEN 3
                        WHEN LOWER(ass.status) = 'sakit' THEN 2
                        WHEN LOWER(ass.status) IN ('alpha','alpa','alfa','absen','tidak_hadir') THEN 1
                        ELSE 0
                    END) as status_rank")
                )
                ->groupBy('ass.siswa_id', 'ak.tanggal')
                ->get();

            foreach ($attendanceRows as $row) {
                if (! isset($countsBySiswa[$row->siswa_id][$row->tanggal])) {
                    continue;
                }

                $statusKey = match ((int) $row->status_rank) {
                    5, 4 => 'H',
                    3 => 'I',
                    2 => 'S',
                    1 => 'A',
                    default => null,
                };

                if ($statusKey) {
                    $countsBySiswa[$row->siswa_id][$row->tanggal][$statusKey]++;
                }
            }
        }

        $rows = $siswa->map(function ($student) use ($countsBySiswa) {
            $counts = $countsBySiswa[$student->id] ?? [];
            $jumlah = ['H' => 0, 'S' => 0, 'I' => 0, 'A' => 0];
            foreach ($counts as $jamCounts) {
                foreach ($jumlah as $status => $value) {
                    $jumlah[$status] += $jamCounts[$status];
                }
            }
            $totalStatus = array_sum($jumlah);

            return (object) [
                'id' => $student->id,
                'nama' => $student->nama,
                'nis' => $student->nis,
                'counts' => $counts,
                'jumlah' => $jumlah,
                'persentase' => $totalStatus > 0 ? round(($jumlah['H'] / $totalStatus) * 100) : 0,
            ];
        });
        $totalSiswa = $rows->count();
        $persentase = $totalSiswa > 0 ? round($rows->avg('persentase')) : 0;
        $watchStudents = $rows->filter(fn ($row) => $row->persentase < 90)->count();

        $bulanLabels = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        return view('wali_kelas.rekap_absensi', compact(
            'kelasBinaan', 'tanggalKolom', 'rows', 'persentase', 'watchStudents',
            'totalSiswa', 'bulan', 'tahun', 'bulanLabels', 'tahunAjaran', 'semester'
        ));
    }

    public function laporanGuru()
    {
        $user = Auth::user();
        $guru = $user->guru;

        if (!$guru) {
            return redirect()->route('home')->with('error', 'Anda tidak terdaftar sebagai guru.');
        }

        $kelasBinaan = DB::table('kelas')
            ->where('wali_kelas_id', $guru->id)
            ->first();

        if (!$kelasBinaan) {
            return redirect()->route('home')->with('error', 'Anda tidak ditugaskan sebagai wali kelas.');
        }

        $siswaList = DB::table('siswa')
            ->where('kelas_id', $kelasBinaan->id)
            ->leftJoin('users as u', 'u.siswa_id', '=', 'siswa.id')
            ->orderBy('siswa.nama')
            ->select('siswa.id', DB::raw('COALESCE(NULLIF(siswa.nama, \'\'), u.name, siswa.nama) as nama'), 'siswa.nis')
            ->get();

        $laporanGuru = DB::table('laporan_siswa_guru as lsg')
            ->leftJoin('siswa as s', 's.id', '=', 'lsg.siswa_id')
            ->leftJoin('guru as gp', 'gp.id', '=', 'lsg.guru_pelapor_id')
            ->where('lsg.kelas_id', $kelasBinaan->id)
            ->select(
                'lsg.*',
                's.nama as nama_siswa',
                's.nis as nis_siswa',
                'gp.nama as nama_guru_pelapor',
                DB::raw('CASE WHEN lsg.absensi_kelas_id IS NULL THEN 1 ELSE 0 END as is_laporan_wali')
            )
            ->orderBy('lsg.created_at', 'desc')
            ->get();

        return view('wali_kelas.laporan_guru', compact('kelasBinaan', 'laporanGuru', 'guru', 'siswaList'));
    }

    public function storeLaporanGuru(Request $request)
    {
        $user = Auth::user();
        $guru = $user->guru;

        if (!$guru) {
            return redirect()->route('home')->with('error', 'Anda tidak terdaftar sebagai guru.');
        }

        $kelasBinaan = DB::table('kelas')
            ->where('wali_kelas_id', $guru->id)
            ->first();

        if (!$kelasBinaan) {
            return redirect()->route('home')->with('error', 'Anda tidak ditugaskan sebagai wali kelas.');
        }

        $validated = $request->validate([
            'siswa_id' => 'required|exists:siswa,id',
            'deskripsi_permasalahan' => 'required|string|min:5',
        ]);

        $siswa = DB::table('siswa')
            ->where('id', $validated['siswa_id'])
            ->where('kelas_id', $kelasBinaan->id)
            ->first();

        if (!$siswa) {
            return redirect()->back()->withErrors(['siswa_id' => 'Siswa tidak berada di kelas binaan Anda.'])->withInput();
        }

        DB::table('laporan_siswa_guru')->insert([
            'absensi_kelas_id' => null,
            'kelas_id' => $kelasBinaan->id,
            'siswa_id' => $validated['siswa_id'],
            'guru_pelapor_id' => $guru->id,
            'wali_kelas_id' => $kelasBinaan->wali_kelas_id,
            'guru_bk_id' => $kelasBinaan->guru_bk_id,
            'deskripsi_permasalahan' => $validated['deskripsi_permasalahan'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('wali_kelas.laporan_guru')
            ->with('success', 'Laporan wali kelas berhasil dikirim ke pembinaan Guru BK.');
    }
    
    /**
     * Halaman nilai siswa kelas binaan
     */
    public function nilai()
    {
        $user = Auth::user();
        $guru = $user->guru;
        
        if (!$guru) {
            return redirect()->route('home')->with('error', 'Anda tidak terdaftar sebagai guru.');
        }
        
        // Get kelas binaan
        $kelasBinaan = DB::table('kelas')
            ->where('wali_kelas_id', $guru->id)
            ->first();
        
        if (!$kelasBinaan) {
            return redirect()->route('home')->with('error', 'Anda tidak ditugaskan sebagai wali kelas.');
        }
        
        // Get tahun ajaran dan semester aktif
        $tahunAjaran = DB::table('tahun_ajaran')->where('is_active', 1)->first();
        $semester = DB::table('semester')->where('is_active', 1)->first();
        
        // Get siswa di kelas binaan
        $siswa = DB::table('siswa')
            ->where('kelas_id', $kelasBinaan->id)
            ->orderBy('nama')
            ->get();
        
        return view('wali_kelas.nilai', compact('kelasBinaan', 'siswa', 'guru', 'tahunAjaran', 'semester'));
    }

    /**
     * Halaman detail nilai siswa (kelas binaan)
     */
    public function nilaiSiswa($siswaId)
    {
        $user = Auth::user();
        $guru = $user->guru;

        if (!$guru) {
            return redirect()->route('home')->with('error', 'Anda tidak terdaftar sebagai guru.');
        }

        $kelasBinaan = DB::table('kelas')
            ->where('wali_kelas_id', $guru->id)
            ->first();

        if (!$kelasBinaan) {
            return redirect()->route('home')->with('error', 'Anda tidak ditugaskan sebagai wali kelas.');
        }

        $siswa = DB::table('siswa')
            ->where('id', $siswaId)
            ->where('kelas_id', $kelasBinaan->id)
            ->first();

        if (!$siswa) {
            return redirect()->route('wali_kelas.nilai')->with('error', 'Siswa tidak ditemukan di kelas binaan.');
        }

        $tahunAjaran = DB::table('tahun_ajaran')->where('is_active', 1)->first();
        $semester = DB::table('semester')->where('is_active', 1)->first();

        $nilai = DB::table('nilai_harian as nh')
            ->leftJoin('mata_pelajaran as mp', 'nh.mapel_id', '=', 'mp.id')
            ->leftJoin('komponen_nilai as kn', 'nh.komponen_id', '=', 'kn.id')
            ->where('nh.siswa_id', $siswaId)
            ->where('nh.kelas_id', $kelasBinaan->id)
            ->when($tahunAjaran, function ($query) use ($tahunAjaran) {
                $query->where('nh.tahun_ajaran_id', $tahunAjaran->id);
            })
            ->when($semester, function ($query) use ($semester) {
                $query->where('nh.semester_id', $semester->id);
            })
            ->select(
                'nh.tanggal',
                'nh.nilai',
                'mp.nama_mapel',
                'kn.nama_komponen'
            )
            ->orderBy('nh.tanggal', 'desc')
            ->get();

        return view('wali_kelas.nilai_detail', compact('kelasBinaan', 'siswa', 'nilai', 'tahunAjaran', 'semester', 'guru'));
    }
}
