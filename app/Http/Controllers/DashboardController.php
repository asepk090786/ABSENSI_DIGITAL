<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $isAdmin = $user->hasRole('Admin');
        $isGuruPanel = $user->hasAnyRole(['Guru', 'Guru Mapel', 'Guru Kelas', 'Wali Kelas', 'Guru BK', 'Guru Piket']);
        $isSiswa = $user->hasRole('Siswa');
        $roleNames = collect($user->roleNames())->map(fn ($name) => mb_strtolower(trim($name)));
        $isKepalaSekolah = $roleNames->contains('kepala sekolah');
        $isPengawas = $roleNames->contains('pengawas pembina');

        if ($user->hasOnlyTenagaPendidikanRole()) {
            $tenagaPendidikan = $user->tenagaPendidikan;
            $tugasTambahan = $tenagaPendidikan
                ? $tenagaPendidikan->tugasTambahan()->latest()->get()
                : collect();

            return view('tenaga_pendidikan.dashboard', compact('tenagaPendidikan', 'tugasTambahan'));
        }

        // Data umum untuk dashboard
        $guru = \Illuminate\Support\Facades\Schema::hasTable('guru') ? DB::table('guru')->count() : 0;
        $siswa = \Illuminate\Support\Facades\Schema::hasTable('siswa') ? DB::table('siswa')->count() : 0;
        $kelas = \Illuminate\Support\Facades\Schema::hasTable('kelas') ? DB::table('kelas')->count() : 0;
        $tahun = DB::table('tahun_ajaran')->where('is_active',1)->first();
        $semester = $tahun ? DB::table('semester')->where('tahun_ajaran_id', $tahun->id)->where('is_active',1)->first() : null;
        $tahunAjaran = $tahun ? $tahun->nama_tahun : null;
        $semestrName = $semester ? $semester->nama_semester : null;
        $absensi = 0;
        if (\Illuminate\Support\Facades\Schema::hasTable('absensi_kelas')) {
            if ($tahun && $semester) {
                $absensi = DB::table('absensi_kelas')
                    ->where('tahun_ajaran_id', $tahun->id)
                    ->where('semester_id', $semester->id)
                    ->count();
            } else {
                $absensi = 0;
            }
        }

        // Routing dashboard sesuai role
        if ($isAdmin) {
            $rekapNilaiKelasMapel = collect();
            $rekapKehadiranSiswaPerKelas = collect();
            $rekapKehadiranGuruHarian = collect();
            $tanggalHariIni = now()->toDateString();

            $filterTanggal = request('filter_tanggal');
            $filterHari = request('filter_hari');
            $filterMinggu = request('filter_minggu');
            $filterBulan = request('filter_bulan');

            $hariOptions = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
            $tanggalMulai = null;
            $tanggalSelesai = null;
            $labelPeriode = 'Hari Ini';
            $periodeTanggal = $tanggalHariIni;

            if ($filterTanggal) {
                $tanggalMulai = $tanggalSelesai = $filterTanggal;
                $periodeTanggal = $filterTanggal;
                $labelPeriode = \Carbon\Carbon::parse($filterTanggal)->format('d M Y');
            } elseif ($filterHari) {
                $tanggalMulai = $tanggalSelesai = \Carbon\Carbon::now()->startOfWeek(\Carbon\Carbon::MONDAY);

                $weekdayIndex = array_search($filterHari, $hariOptions, true);
                if ($weekdayIndex !== false) {
                    $tanggalMulai = $tanggalMulai->copy()->addDays($weekdayIndex);
                    $tanggalSelesai = $tanggalMulai;
                }

                $periodeTanggal = $tanggalMulai->toDateString();
                $labelPeriode = "Hari $filterHari, " . $tanggalMulai->format('d M Y');
            } elseif ($filterMinggu) {
                [$year, $week] = explode('-W', $filterMinggu);
                $tanggalMulai = \Carbon\Carbon::now()->setISODate($year, (int) $week)->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString();
                $tanggalSelesai = \Carbon\Carbon::now()->setISODate($year, (int) $week)->endOfWeek(\Carbon\Carbon::MONDAY)->toDateString();
                $periodeTanggal = $tanggalMulai;
                $labelPeriode = "Minggu ke-$week, $year";
            } elseif ($filterBulan) {
                [$year, $month] = explode('-', $filterBulan);
                $tanggalMulai = "$year-$month-01";
                $tanggalSelesai = \Carbon\Carbon::create($year, $month)->endOfMonth()->toDateString();
                $periodeTanggal = $tanggalMulai;
                $labelPeriode = \Carbon\Carbon::create($year, $month)->format('M Y');
            }

            $kelasLaporanOptions = collect();

            $statistikKehadiranSiswaHarian = (object) [
                'tanggal' => $periodeTanggal,
                'total_entri' => 0,
                'hadir' => 0,
                'terlambat' => 0,
                'izin' => 0,
                'sakit' => 0,
                'alpa' => 0, // per-siswa-per-day alpa count
                'bolos' => 0, // per-siswa-per-day bolos count
                'persentase_hadir' => 0,
            ];

            $statistikKehadiranGuruHarian = (object) [
                'tanggal' => $periodeTanggal,
                'total_entri' => 0,
                'hadir' => 0,
                'izin' => 0,
                'sakit' => 0,
                'tidak_hadir' => 0,
                'persentase_hadir' => 0,
            ];

            if (
                \Illuminate\Support\Facades\Schema::hasTable('nilai_harian') &&
                \Illuminate\Support\Facades\Schema::hasTable('kelas') &&
                \Illuminate\Support\Facades\Schema::hasTable('mata_pelajaran')
            ) {
                $rekapNilaiQuery = DB::table('nilai_harian as nh')
                    ->leftJoin('kelas as k', 'nh.kelas_id', '=', 'k.id')
                    ->leftJoin('mata_pelajaran as mp', 'nh.mapel_id', '=', 'mp.id')
                    ->whereNotNull('nh.nilai')
                    ->whereNotNull('nh.kelas_id')
                    ->whereNotNull('nh.mapel_id')
                    ->select(
                        'nh.kelas_id',
                        'nh.mapel_id',
                        DB::raw("COALESCE(k.nama_kelas, '-') as nama_kelas"),
                        DB::raw("COALESCE(mp.nama_mapel, '-') as nama_mapel"),
                        DB::raw('COUNT(nh.id) as total_input_nilai'),
                        DB::raw('COUNT(DISTINCT nh.siswa_id) as total_siswa_terinput'),
                        DB::raw('COUNT(DISTINCT nh.guru_id) as total_guru_penginput'),
                        DB::raw('AVG(nh.nilai) as rata_rata_nilai'),
                        DB::raw('MAX(nh.updated_at) as update_terakhir')
                    )
                    ->groupBy('nh.kelas_id', 'nh.mapel_id', 'k.nama_kelas', 'mp.nama_mapel')
                    ->orderBy('k.nama_kelas')
                    ->orderBy('mp.nama_mapel');

                if ($tahun) {
                    $rekapNilaiQuery->where('nh.tahun_ajaran_id', $tahun->id);
                }

                if ($semester) {
                    $rekapNilaiQuery->where('nh.semester_id', $semester->id);
                }

                $rekapNilaiKelasMapel = $rekapNilaiQuery->get();
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('kelas')) {
                $kelasLaporanOptions = DB::table('kelas')
                    ->select('id', 'nama_kelas')
                    ->orderBy('nama_kelas')
                    ->get();
            }

            if (
                \Illuminate\Support\Facades\Schema::hasTable('absensi_siswa') &&
                \Illuminate\Support\Facades\Schema::hasTable('absensi_kelas') &&
                \Illuminate\Support\Facades\Schema::hasTable('kelas')
            ) {
                $dailySiswaSubQuery = DB::table('absensi_siswa as abs_s')
                    ->join('absensi_kelas as abs_k', 'abs_s.absensi_kelas_id', '=', 'abs_k.id')
                    ->select(
                        'abs_k.kelas_id',
                        'abs_s.siswa_id',
                        DB::raw('DATE(abs_k.tanggal) as tanggal'),
                        DB::raw("MAX(CASE
                            WHEN LOWER(abs_s.status) = 'bolos' THEN 6
                            WHEN LOWER(abs_s.status) = 'hadir' THEN 5
                            WHEN LOWER(abs_s.status) IN ('terlambat','telat') THEN 4
                            WHEN LOWER(abs_s.status) IN ('izin','ijin') THEN 3
                            WHEN LOWER(abs_s.status) = 'sakit' THEN 2
                            WHEN LOWER(abs_s.status) IN ('alpha','alpa','alfa','absen','tidak_hadir') THEN 1
                            ELSE 0
                        END) as status_rank")
                    )
                    ->groupBy('abs_k.kelas_id', 'abs_s.siswa_id', DB::raw('DATE(abs_k.tanggal)'));

                if ($tahun) {
                    $dailySiswaSubQuery->where('abs_k.tahun_ajaran_id', $tahun->id);
                }

                if ($semester) {
                    $dailySiswaSubQuery->where('abs_k.semester_id', $semester->id);
                }

                $statSiswaQuery = DB::query()
                    ->fromSub($dailySiswaSubQuery, 'daily_siswa')
                    ->when($tanggalMulai && $tanggalSelesai, function ($q) use ($tanggalMulai, $tanggalSelesai) {
                        $q->whereBetween('daily_siswa.tanggal', [$tanggalMulai, $tanggalSelesai]);
                    }, function ($q) use ($tanggalHariIni) {
                        $q->whereDate('daily_siswa.tanggal', $tanggalHariIni);
                    })
                    ->select(
                        DB::raw('COUNT(*) as total_entri'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 5 THEN 1 ELSE 0 END) as hadir'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 4 THEN 1 ELSE 0 END) as terlambat'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 3 THEN 1 ELSE 0 END) as izin'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 2 THEN 1 ELSE 0 END) as sakit'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 1 THEN 1 ELSE 0 END) as alpa'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 6 THEN 1 ELSE 0 END) as bolos')
                    );

                $rekapSiswaPerKelasQuery = DB::query()
                    ->fromSub($dailySiswaSubQuery, 'daily_siswa')
                    ->join('kelas as k', 'daily_siswa.kelas_id', '=', 'k.id')
                    ->when($tanggalMulai && $tanggalSelesai, function ($q) use ($tanggalMulai, $tanggalSelesai) {
                        $q->whereBetween('daily_siswa.tanggal', [$tanggalMulai, $tanggalSelesai]);
                    }, function ($q) use ($tanggalHariIni) {
                        $q->whereDate('daily_siswa.tanggal', $tanggalHariIni);
                    })
                    ->select(
                        'k.id as kelas_id',
                        'k.nama_kelas',
                        DB::raw('COUNT(*) as total_entri'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 5 THEN 1 ELSE 0 END) as hadir'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 4 THEN 1 ELSE 0 END) as terlambat'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 3 THEN 1 ELSE 0 END) as izin'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 2 THEN 1 ELSE 0 END) as sakit'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 1 THEN 1 ELSE 0 END) as alpa'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 6 THEN 1 ELSE 0 END) as bolos'),
                        DB::raw('MAX(daily_siswa.tanggal) as tanggal_terakhir')
                    )
                    ->groupBy('k.id', 'k.nama_kelas')
                    ->orderBy('k.nama_kelas');

                $statSiswaRaw = $statSiswaQuery->first();
                if ($statSiswaRaw) {
                    $totalSiswaEnt = (int) ($statSiswaRaw->total_entri ?? 0);
                    $hadirSiswa = (int) ($statSiswaRaw->hadir ?? 0);
                    $statistikKehadiranSiswaHarian = (object) [
                        'tanggal' => $periodeTanggal,
                        'total_entri' => $totalSiswaEnt,
                        'hadir' => $hadirSiswa,
                        'terlambat' => (int) ($statSiswaRaw->terlambat ?? 0),
                        'izin' => (int) ($statSiswaRaw->izin ?? 0),
                        'sakit' => (int) ($statSiswaRaw->sakit ?? 0),
                        'alpa' => (int) ($statSiswaRaw->alpa ?? 0),
                        'bolos' => (int) ($statSiswaRaw->bolos ?? 0),
                        // keep legacy key for compatibility
                        'alpha' => (int) ($statSiswaRaw->alpa ?? 0),
                        'persentase_hadir' => $totalSiswaEnt > 0 ? round(($hadirSiswa / $totalSiswaEnt) * 100, 2) : 0,
                    ];
                }

                $rekapKehadiranSiswaPerKelas = $rekapSiswaPerKelasQuery->get();
            }

            if (
                \Illuminate\Support\Facades\Schema::hasTable('absensi_guru') &&
                \Illuminate\Support\Facades\Schema::hasTable('guru')
            ) {
                $statGuruQuery = DB::table('absensi_guru as ag')
                    ->when($tanggalMulai && $tanggalSelesai, function ($q) use ($tanggalMulai, $tanggalSelesai) {
                        $q->whereBetween('ag.tanggal', [$tanggalMulai, $tanggalSelesai]);
                    }, function ($q) use ($tanggalHariIni) {
                        $q->whereDate('ag.tanggal', $tanggalHariIni);
                    })
                    ->select(
                        DB::raw('COUNT(ag.id) as total_entri'),
                        DB::raw("SUM(CASE WHEN ag.status = 'hadir' THEN 1 ELSE 0 END) as hadir"),
                        DB::raw("SUM(CASE WHEN ag.status = 'izin' THEN 1 ELSE 0 END) as izin"),
                        DB::raw("SUM(CASE WHEN ag.status = 'sakit' THEN 1 ELSE 0 END) as sakit"),
                        DB::raw("SUM(CASE WHEN ag.status = 'tidak_hadir' THEN 1 ELSE 0 END) as tidak_hadir")
                    );

                $rekapGuruHarianQuery = DB::table('absensi_guru as ag')
                    ->when($tanggalMulai && $tanggalSelesai, function ($q) use ($tanggalMulai, $tanggalSelesai) {
                        $q->whereBetween('ag.tanggal', [$tanggalMulai, $tanggalSelesai]);
                    })
                    ->select(
                        'ag.tanggal',
                        DB::raw('COUNT(ag.id) as total_entri'),
                        DB::raw("SUM(CASE WHEN ag.status = 'hadir' THEN 1 ELSE 0 END) as hadir"),
                        DB::raw("SUM(CASE WHEN ag.status = 'izin' THEN 1 ELSE 0 END) as izin"),
                        DB::raw("SUM(CASE WHEN ag.status = 'sakit' THEN 1 ELSE 0 END) as sakit"),
                        DB::raw("SUM(CASE WHEN ag.status = 'tidak_hadir' THEN 1 ELSE 0 END) as tidak_hadir")
                    )
                    ->groupBy('ag.tanggal')
                    ->orderByDesc('ag.tanggal')
                    ->limit(14);

                if ($tahun) {
                    $statGuruQuery->where(function ($q) use ($tahun) {
                        $q->where('ag.tahun_ajaran_id', $tahun->id)
                            ->orWhereNull('ag.tahun_ajaran_id');
                    });
                    $rekapGuruHarianQuery->where(function ($q) use ($tahun) {
                        $q->where('ag.tahun_ajaran_id', $tahun->id)
                            ->orWhereNull('ag.tahun_ajaran_id');
                    });
                }

                if ($semester) {
                    $statGuruQuery->where(function ($q) use ($semester) {
                        $q->where('ag.semester_id', $semester->id)
                            ->orWhereNull('ag.semester_id');
                    });
                    $rekapGuruHarianQuery->where(function ($q) use ($semester) {
                        $q->where('ag.semester_id', $semester->id)
                            ->orWhereNull('ag.semester_id');
                    });
                }

                $statGuruRaw = $statGuruQuery->first();
                if ($statGuruRaw) {
                    $totalGuruEnt = (int) ($statGuruRaw->total_entri ?? 0);
                    $hadirGuru = (int) ($statGuruRaw->hadir ?? 0);
                    $statistikKehadiranGuruHarian = (object) [
                        'tanggal' => $periodeTanggal,
                        'total_entri' => $totalGuruEnt,
                        'hadir' => $hadirGuru,
                        'izin' => (int) ($statGuruRaw->izin ?? 0),
                        'sakit' => (int) ($statGuruRaw->sakit ?? 0),
                        'tidak_hadir' => (int) ($statGuruRaw->tidak_hadir ?? 0),
                        'persentase_hadir' => $totalGuruEnt > 0 ? round(($hadirGuru / $totalGuruEnt) * 100, 2) : 0,
                    ];
                }

                $rekapKehadiranGuruHarian = $rekapGuruHarianQuery->get();
            }

            return view('dashboard.admin', compact(
                'guru',
                'siswa',
                'kelas',
                'absensi',
                'tahunAjaran',
                'semestrName',
                'rekapNilaiKelasMapel',
                'rekapKehadiranSiswaPerKelas',
                'rekapKehadiranGuruHarian',
                'statistikKehadiranSiswaHarian',
                'statistikKehadiranGuruHarian',
                'kelasLaporanOptions',
                'labelPeriode',
                'filterTanggal',
                'filterHari',
                'filterMinggu',
                'filterBulan',
                'hariOptions'
            ));
        } elseif ($isGuruPanel) {
            // Data khusus untuk dashboard guru
            $guruData = null;
            if ($user->guru_id) {
                $guruData = DB::table('guru')->where('id', $user->guru_id)->first();
            }
            
            // Statistik Jadwal Mengajar
            $totalJadwal = 0;
            $jadwalHariIni = 0;
            if ($guruData && \Illuminate\Support\Facades\Schema::hasTable('jadwal_kbm')) {
                $totalJadwal = DB::table('jadwal_kbm')
                    ->where('guru_id', $guruData->id)
                    ->count();
                
                $hariIni = date('l');
                $hariIndonesia = [
                    'Monday' => 'Senin',
                    'Tuesday' => 'Selasa',
                    'Wednesday' => 'Rabu',
                    'Thursday' => 'Kamis',
                    'Friday' => 'Jumat',
                    'Saturday' => 'Sabtu',
                    'Sunday' => 'Minggu'
                ];
                $jadwalHariIni = DB::table('jadwal_kbm')
                    ->where('guru_id', $guruData->id)
                    ->where('hari', $hariIndonesia[$hariIni] ?? $hariIni)
                    ->count();
            }
            
            // Statistik Absensi
            $totalAbsensiGuru = 0;
            $absensiHariIni = 0;
            if ($guruData && \Illuminate\Support\Facades\Schema::hasTable('absensi_kelas')) {
                $totalAbsensiGuru = DB::table('absensi_kelas')
                    ->where('guru_id', $guruData->id)
                    ->count();
                    
                $absensiHariIni = DB::table('absensi_kelas')
                    ->where('guru_id', $guruData->id)
                    ->whereDate('tanggal', date('Y-m-d'))
                    ->count();
            }
            
            // Statistik Agenda Pembelajaran
            $totalAgendaGuru = 0;
            $agendaGuruMingguIni = 0;
            if ($guruData && \Illuminate\Support\Facades\Schema::hasTable('agenda_guru')) {
                $totalAgendaGuru = DB::table('agenda_guru')
                    ->where('guru_id', $guruData->id)
                    ->count();

                $startOfWeek = date('Y-m-d', strtotime('monday this week'));
                $endOfWeek = date('Y-m-d', strtotime('sunday this week'));
                $agendaGuruMingguIni = DB::table('agenda_guru')
                    ->where('guru_id', $guruData->id)
                    ->whereBetween('tanggal', [$startOfWeek, $endOfWeek])
                    ->count();
            }

            $totalAgendaKelas = 0;
            $agendaKelasMingguIni = 0;
            if ($guruData && \Illuminate\Support\Facades\Schema::hasTable('agenda_kelas')) {
                $totalAgendaKelas = DB::table('agenda_kelas')
                    ->where('guru_id', $guruData->id)
                    ->count();

                $startOfWeek = $startOfWeek ?? date('Y-m-d', strtotime('monday this week'));
                $endOfWeek = $endOfWeek ?? date('Y-m-d', strtotime('sunday this week'));
                $agendaKelasMingguIni = DB::table('agenda_kelas')
                    ->where('guru_id', $guruData->id)
                    ->whereBetween('tanggal', [$startOfWeek, $endOfWeek])
                    ->count();
            }
            
            // Statistik Nilai
            $totalNilai = 0;
            $kelasYangDiajar = 0;
            if ($guruData && \Illuminate\Support\Facades\Schema::hasTable('nilai_harian')) {
                $totalNilai = DB::table('nilai_harian')
                    ->where('guru_id', $guruData->id)
                    ->count();
                    
                $kelasYangDiajar = DB::table('jadwal_kbm')
                    ->where('guru_id', $guruData->id)
                    ->distinct('kelas_id')
                    ->count('kelas_id');
            }

            $rekapAbsensiBulanan = collect();
            if (
                $guruData &&
                \Illuminate\Support\Facades\Schema::hasTable('absensi_kelas') &&
                \Illuminate\Support\Facades\Schema::hasTable('absensi_siswa') &&
                \Illuminate\Support\Facades\Schema::hasTable('kelas')
            ) {
                $dailyRekap = DB::table('absensi_kelas as ak')
                    ->join('absensi_siswa as ass', 'ass.absensi_kelas_id', '=', 'ak.id')
                    ->join('siswa as s', 's.id', '=', 'ass.siswa_id')
                    ->where('ak.guru_id', $guruData->id)
                    ->where('s.status_aktif', 1)
                    ->select(
                        'ak.kelas_id',
                        'ass.siswa_id',
                        DB::raw('DATE(ak.tanggal) as tanggal'),
                        DB::raw("MAX(CASE
                            WHEN LOWER(ass.status) = 'hadir' THEN 5
                            WHEN LOWER(ass.status) IN ('terlambat','telat') THEN 4
                            WHEN LOWER(ass.status) IN ('izin','ijin') THEN 3
                            WHEN LOWER(ass.status) = 'sakit' THEN 2
                            WHEN LOWER(ass.status) IN ('alpha','alpa','alfa','absen','tidak_hadir') THEN 1
                            ELSE 0
                        END) as status_rank")
                    )
                    ->groupBy('ak.kelas_id', 'ass.siswa_id', DB::raw('DATE(ak.tanggal)'));

                $rekapAbsensiBulanan = DB::query()
                    ->fromSub($dailyRekap, 'daily_rekap')
                    ->join('kelas as k', 'k.id', '=', 'daily_rekap.kelas_id')
                    ->select(
                        'k.id as kelas_id',
                        'k.nama_kelas',
                        DB::raw('YEAR(daily_rekap.tanggal) as tahun'),
                        DB::raw('MONTH(daily_rekap.tanggal) as bulan'),
                        DB::raw('COUNT(DISTINCT daily_rekap.tanggal) as total_pertemuan'),
                        DB::raw('COUNT(DISTINCT CASE WHEN daily_rekap.status_rank = 5 THEN daily_rekap.tanggal END) as hadir'),
                        DB::raw('COUNT(DISTINCT CASE WHEN daily_rekap.status_rank = 3 THEN daily_rekap.tanggal END) as izin'),
                        DB::raw('COUNT(DISTINCT CASE WHEN daily_rekap.status_rank = 2 THEN daily_rekap.tanggal END) as sakit'),
                        DB::raw('COUNT(DISTINCT CASE WHEN daily_rekap.status_rank = 1 THEN daily_rekap.tanggal END) as alpha')
                    )
                    ->groupBy('k.id', 'k.nama_kelas', DB::raw('YEAR(daily_rekap.tanggal)'), DB::raw('MONTH(daily_rekap.tanggal)'))
                    ->orderBy(DB::raw('YEAR(daily_rekap.tanggal)'), 'desc')
                    ->orderBy(DB::raw('MONTH(daily_rekap.tanggal)'), 'desc')
                    ->orderBy('k.nama_kelas', 'asc')
                    ->get();
            }

            $isGuruBk = $user->hasRole('Guru BK');
            $kelasBinaanBk = collect();
            if (
                $isGuruBk &&
                $guruData &&
                \Illuminate\Support\Facades\Schema::hasTable('kelas') &&
                \Illuminate\Support\Facades\Schema::hasColumn('kelas', 'guru_bk_id')
            ) {
                $kelasBinaanBk = DB::table('kelas')
                    ->leftJoin('siswa', 'siswa.kelas_id', '=', 'kelas.id')
                    ->where('kelas.guru_bk_id', $guruData->id)
                    ->select(
                        'kelas.id',
                        'kelas.nama_kelas',
                        'kelas.tingkat_kelas',
                        DB::raw('COUNT(siswa.id) as total_siswa')
                    )
                    ->groupBy('kelas.id', 'kelas.nama_kelas', 'kelas.tingkat_kelas')
                    ->orderBy('kelas.nama_kelas')
                    ->get();
            }
            
            return view('dashboard.guru', compact(
                'guru','siswa','kelas','absensi','tahunAjaran','semestrName',
                'totalJadwal','jadwalHariIni','totalAbsensiGuru','absensiHariIni',
                'totalAgendaGuru','agendaGuruMingguIni','totalAgendaKelas','agendaKelasMingguIni','totalNilai','kelasYangDiajar',
                'isGuruBk','kelasBinaanBk','rekapAbsensiBulanan'
            ));
        } elseif ($isSiswa) {
            $classPosition = $user->getClassPosition();
            $positionLabels = [
                'ketua' => 'Ketua Kelas',
                'wakil' => 'Wakil Ketua Kelas',
                'sekretaris' => 'Sekretaris Kelas',
            ];
            $classPositionLabel = $positionLabels[$classPosition] ?? null;
            $isSiswaOfficer = ! is_null($classPosition);

            $attendanceSummary = [
                'hadir' => 0,
                'terlambat' => 0,
                'izin' => 0,
                'sakit' => 0,
                'alpa' => 0,
                'total' => 0,
                'present_percent' => 0,
            ];

            if (
                \Illuminate\Support\Facades\Schema::hasTable('absensi_siswa') &&
                ! empty($user->siswa_id) &&
                $user->siswa
            ) {
                $dailyStatusQuery = DB::table('absensi_siswa as abs_s')
                    ->join('absensi_kelas as abs_k', 'abs_k.id', '=', 'abs_s.absensi_kelas_id')
                    ->where('abs_s.siswa_id', $user->siswa_id)
                    ->when($tahun, function ($query) use ($tahun) {
                        $query->where('abs_k.tahun_ajaran_id', $tahun->id);
                    })
                    ->when($semester, function ($query) use ($semester) {
                        $query->where('abs_k.semester_id', $semester->id);
                    })
                    ->select(
                        DB::raw('DATE(abs_k.tanggal) as tanggal'),
                        DB::raw("MAX(CASE
                            WHEN LOWER(abs_s.status) IN ('alpha','alpa','alfa','absen','tidak_hadir') THEN 5
                            WHEN LOWER(abs_s.status) = 'sakit' THEN 4
                            WHEN LOWER(abs_s.status) IN ('izin','ijin') THEN 3
                            WHEN LOWER(abs_s.status) IN ('terlambat','telat') THEN 2
                            WHEN LOWER(abs_s.status) = 'hadir' THEN 1
                            ELSE 0
                        END) as status_rank")
                    )
                    ->groupBy(DB::raw('DATE(abs_k.tanggal)'));

                $dailyAttendance = DB::query()
                    ->fromSub($dailyStatusQuery, 'daily_absensi')
                    ->select(
                        DB::raw('COUNT(*) as total'),
                        DB::raw('SUM(CASE WHEN status_rank = 1 THEN 1 ELSE 0 END) as hadir'),
                        DB::raw('SUM(CASE WHEN status_rank = 2 THEN 1 ELSE 0 END) as terlambat'),
                        DB::raw('SUM(CASE WHEN status_rank = 3 THEN 1 ELSE 0 END) as izin'),
                        DB::raw('SUM(CASE WHEN status_rank = 4 THEN 1 ELSE 0 END) as sakit'),
                        DB::raw('SUM(CASE WHEN status_rank = 5 THEN 1 ELSE 0 END) as alpa')
                    )
                    ->first();

                if ($dailyAttendance) {
                    $attendanceSummary['hadir'] = (int) ($dailyAttendance->hadir ?? 0);
                    $attendanceSummary['terlambat'] = (int) ($dailyAttendance->terlambat ?? 0);
                    $attendanceSummary['izin'] = (int) ($dailyAttendance->izin ?? 0);
                    $attendanceSummary['sakit'] = (int) ($dailyAttendance->sakit ?? 0);
                    $attendanceSummary['alpa'] = (int) ($dailyAttendance->alpa ?? 0);
                    $attendanceSummary['total'] = (int) ($dailyAttendance->total ?? 0);
                    $attendanceSummary['present_percent'] = $attendanceSummary['total'] > 0
                        ? round(($attendanceSummary['hadir'] / $attendanceSummary['total']) * 100, 2)
                        : 0;
                }
            }

            // check if there is active verification code for student's kelas today
            $activeVerification = null;
            $activeManualVerification = null;
            $studentAlreadyVerifiedToday = false;
            $verificationExpiresAt = null;
            $verificationExpiresAtTimestamp = null;
            $verificationMode = null; // 'code', 'manual', or null
            try {
                if ($user->siswa && ! empty($user->siswa->kelas_id) && \Illuminate\Support\Facades\Schema::hasTable('attendance_verification_codes')) {
                    $today = \Carbon\Carbon::now('Asia/Jakarta')->toDateString();
                    
                    // Check for manual verification first
                    if (\Illuminate\Support\Facades\Schema::hasTable('absensi_kelas')) {
                        $activeManualVerification = \App\Models\AbsensiKelas::where('kelas_id', $user->siswa->kelas_id)
                            ->where('tanggal', $today)
                            ->where('verifikasi_manual_aktif', true)
                            ->first();

                        if ($activeManualVerification) {
                            $currentTime = \Carbon\Carbon::now('Asia/Jakarta')->format('H:i');
                            $isValid = true;
                            if (! empty($activeManualVerification->verifikasi_manual_valid_from)) {
                                $from = \Carbon\Carbon::parse($activeManualVerification->verifikasi_manual_valid_from)->format('H:i');
                                if ($currentTime < $from) {
                                    $isValid = false;
                                }
                            }
                            if (! empty($activeManualVerification->verifikasi_manual_valid_to)) {
                                $to = \Carbon\Carbon::parse($activeManualVerification->verifikasi_manual_valid_to)->format('H:i');
                                if ($currentTime > $to) {
                                    $isValid = false;
                                }
                            }

                            if ($isValid) {
                                $verificationMode = 'manual';
                            } else {
                                $activeManualVerification = null;
                            }
                        }
                    }
                    
                    // If no manual verification, check for code verification
                    if (!$activeManualVerification) {
                        $activeVerification = \App\Models\AttendanceVerificationCode::where('kelas_id', $user->siswa->kelas_id)
                            ->where('tanggal', $today)
                            ->where(function($q){ $q->whereNull('expires_at')->orWhere('expires_at', '>=', \Carbon\Carbon::now('UTC')); })
                            ->orderByDesc('id')
                            ->first();

                        if ($activeVerification) {
                            $verificationMode = 'code';
                            $rawExpiresAt = $activeVerification->getRawOriginal('expires_at');
                            $verificationExpiresAt = $rawExpiresAt
                                ? \Carbon\Carbon::parse($rawExpiresAt, 'UTC')->setTimezone('Asia/Jakarta')->format('Y-m-d H:i:s')
                                : null;
                            $verificationExpiresAtTimestamp = $rawExpiresAt
                                ? \Carbon\Carbon::parse($rawExpiresAt, 'UTC')->timestamp * 1000
                                : null;
                        }
                    }

                    if (($activeVerification || $activeManualVerification) && \Illuminate\Support\Facades\Schema::hasTable('absensi_siswa') && \Illuminate\Support\Facades\Schema::hasTable('absensi_kelas')) {
                        $studentAlreadyVerifiedToday = \App\Models\AbsensiSiswa::where('siswa_id', $user->siswa->id)
                            ->where('status', 'hadir')
                            ->whereHas('absensiKelas', function ($q) use ($activeVerification, $activeManualVerification) {
                                $q->whereDate('tanggal', \Carbon\Carbon::now('Asia/Jakarta')->toDateString());
                                $verif = $activeManualVerification ?: $activeVerification;
                                if ($verif && ! empty($verif->jam_belajar_id)) {
                                    $q->where('jam_belajar_id', $verif->jam_belajar_id);
                                }
                            })
                            ->exists();
                    }
                }
            } catch (\Throwable $e) {
                $activeVerification = null;
                $activeManualVerification = null;
                $studentAlreadyVerifiedToday = false;
                $verificationMode = null;
            }

            return view('dashboard.siswa', compact(
                'guru',
                'siswa',
                'kelas',
                'absensi',
                'tahunAjaran',
                'semestrName',
                'classPositionLabel',
                'isSiswaOfficer',
                'attendanceSummary'
            ))->with('activeVerification', $activeVerification)
            ->with('activeManualVerification', $activeManualVerification)
            ->with('verificationMode', $verificationMode)
            ->with('studentAlreadyVerifiedToday', $studentAlreadyVerifiedToday)
            ->with('verificationExpiresAt', $verificationExpiresAt ?? null)
            ->with('verificationExpiresAtTimestamp', $verificationExpiresAtTimestamp ?? null);
            
        } elseif ($isKepalaSekolah || $isPengawas) {
            $kelasLaporanOptions = collect();
            if (Schema::hasTable('kelas')) {
                $kelasLaporanOptions = DB::table('kelas')
                    ->select('id', 'nama_kelas')
                    ->orderBy('nama_kelas')
                    ->get();
            }

            $totalRencanaPembelajaran = Schema::hasTable('rencana_pembelajarans') ? DB::table('rencana_pembelajarans')->count() : 0;
            $totalJadwalKbm = Schema::hasTable('jadwal_kbm') ? DB::table('jadwal_kbm')->count() : 0;
            $totalAbsensiGuru = Schema::hasTable('absensi_guru') ? DB::table('absensi_guru')->count() : 0;
            $totalNilaiHarian = Schema::hasTable('nilai_harian') ? DB::table('nilai_harian')->whereNotNull('nilai')->count() : 0;
            $totalKomponenPenilaian = Schema::hasTable('komponen_nilai') ? DB::table('komponen_nilai')->count() : 0;
            $totalCapaianPembelajaran = Schema::hasTable('capaian_pembelajarans') ? DB::table('capaian_pembelajarans')->count() : 0;
            $totalLayananBk = Schema::hasTable('layanan_bk') ? DB::table('layanan_bk')->count() : 0;
            $totalPembinaanBk = Schema::hasTable('pembinaan_bk') ? DB::table('pembinaan_bk')->count() : 0;
            $totalTindakLanjutBk = Schema::hasTable('tindak_lanjut_bk') ? DB::table('tindak_lanjut_bk')->count() : 0;

            $labelPeriode = 'Hari Ini';
            $periodeTanggal = now()->toDateString();

            $statistikKehadiranSiswaHarian = (object) [
                'tanggal' => $periodeTanggal,
                'total_entri' => 0,
                'hadir' => 0,
                'terlambat' => 0,
                'izin' => 0,
                'sakit' => 0,
                'alpa' => 0,
                'bolos' => 0,
                'persentase_hadir' => 0,
            ];
            $rekapKehadiranSiswaPerKelas = collect();
            if (Schema::hasTable('absensi_siswa') && Schema::hasTable('absensi_kelas') && Schema::hasTable('kelas')) {
                $dailySiswaSubQuery = DB::table('absensi_siswa as abs_s')
                    ->join('absensi_kelas as abs_k', 'abs_s.absensi_kelas_id', '=', 'abs_k.id')
                    ->select(
                        'abs_k.kelas_id',
                        'abs_s.siswa_id',
                        DB::raw('DATE(abs_k.tanggal) as tanggal'),
                        DB::raw("MAX(CASE
                            WHEN LOWER(abs_s.status) = 'bolos' THEN 6
                            WHEN LOWER(abs_s.status) IN ('alpha','alpa','alfa','absen','tidak_hadir') THEN 5
                            WHEN LOWER(abs_s.status) = 'sakit' THEN 4
                            WHEN LOWER(abs_s.status) IN ('izin','ijin') THEN 3
                            WHEN LOWER(abs_s.status) IN ('terlambat','telat') THEN 2
                            WHEN LOWER(abs_s.status) = 'hadir' THEN 1
                            ELSE 0
                        END) as status_rank")
                    )
                    ->groupBy('abs_k.kelas_id', 'abs_s.siswa_id', DB::raw('DATE(abs_k.tanggal)'));

                $statSiswaQuery = DB::query()
                    ->fromSub($dailySiswaSubQuery, 'daily_siswa')
                    ->whereDate('daily_siswa.tanggal', $periodeTanggal)
                    ->select(
                        DB::raw('COUNT(*) as total_entri'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 1 THEN 1 ELSE 0 END) as hadir'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 2 THEN 1 ELSE 0 END) as terlambat'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 3 THEN 1 ELSE 0 END) as izin'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 4 THEN 1 ELSE 0 END) as sakit'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 5 THEN 1 ELSE 0 END) as alpa'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 6 THEN 1 ELSE 0 END) as bolos')
                    )
                    ->first();

                if ($statSiswaQuery) {
                    $statistikKehadiranSiswaHarian = (object) [
                        'tanggal' => $periodeTanggal,
                        'total_entri' => (int) ($statSiswaQuery->total_entri ?? 0),
                        'hadir' => (int) ($statSiswaQuery->hadir ?? 0),
                        'terlambat' => (int) ($statSiswaQuery->terlambat ?? 0),
                        'izin' => (int) ($statSiswaQuery->izin ?? 0),
                        'sakit' => (int) ($statSiswaQuery->sakit ?? 0),
                        'alpa' => (int) ($statSiswaQuery->alpa ?? 0),
                        'bolos' => (int) ($statSiswaQuery->bolos ?? 0),
                        'persentase_hadir' => ($statSiswaQuery->total_entri ?? 0) > 0 ? round((($statSiswaQuery->hadir ?? 0) / $statSiswaQuery->total_entri) * 100, 2) : 0,
                    ];
                }

                $rekapKehadiranSiswaPerKelas = DB::query()
                    ->fromSub($dailySiswaSubQuery, 'daily_siswa')
                    ->join('kelas as k', 'daily_siswa.kelas_id', '=', 'k.id')
                    ->whereDate('daily_siswa.tanggal', $periodeTanggal)
                    ->select(
                        'k.id as kelas_id',
                        'k.nama_kelas',
                        DB::raw('COUNT(*) as total_entri'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 1 THEN 1 ELSE 0 END) as hadir'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 2 THEN 1 ELSE 0 END) as terlambat'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 3 THEN 1 ELSE 0 END) as izin'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 4 THEN 1 ELSE 0 END) as sakit'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 5 THEN 1 ELSE 0 END) as alpa'),
                        DB::raw('SUM(CASE WHEN daily_siswa.status_rank = 6 THEN 1 ELSE 0 END) as bolos')
                    )
                    ->groupBy('k.id', 'k.nama_kelas')
                    ->orderBy('k.nama_kelas')
                    ->get();
            }

            $statistikKehadiranGuruHarian = (object) [
                'tanggal' => $periodeTanggal,
                'total_entri' => 0,
                'hadir' => 0,
                'izin' => 0,
                'sakit' => 0,
                'tidak_hadir' => 0,
                'persentase_hadir' => 0,
            ];
            if (Schema::hasTable('absensi_guru') && Schema::hasTable('guru')) {
                $statGuruQuery = DB::table('absensi_guru as ag')
                    ->whereDate('ag.tanggal', $periodeTanggal)
                    ->select(
                        DB::raw('COUNT(ag.id) as total_entri'),
                        DB::raw("SUM(CASE WHEN LOWER(ag.status) = 'hadir' THEN 1 ELSE 0 END) as hadir"),
                        DB::raw("SUM(CASE WHEN LOWER(ag.status) = 'izin' THEN 1 ELSE 0 END) as izin"),
                        DB::raw("SUM(CASE WHEN LOWER(ag.status) = 'sakit' THEN 1 ELSE 0 END) as sakit"),
                        DB::raw("SUM(CASE WHEN LOWER(ag.status) IN ('alpha','alpa','alfa','absen','tidak_hadir') THEN 1 ELSE 0 END) as tidak_hadir")
                    )
                    ->first();

                if ($statGuruQuery) {
                    $statistikKehadiranGuruHarian = (object) [
                        'tanggal' => $periodeTanggal,
                        'total_entri' => (int) ($statGuruQuery->total_entri ?? 0),
                        'hadir' => (int) ($statGuruQuery->hadir ?? 0),
                        'izin' => (int) ($statGuruQuery->izin ?? 0),
                        'sakit' => (int) ($statGuruQuery->sakit ?? 0),
                        'tidak_hadir' => (int) ($statGuruQuery->tidak_hadir ?? 0),
                        'persentase_hadir' => ($statGuruQuery->total_entri ?? 0) > 0 ? round((($statGuruQuery->hadir ?? 0) / $statGuruQuery->total_entri) * 100, 2) : 0,
                    ];
                }
            }

            $dashboardView = $isPengawas ? 'dashboard.pengawas' : 'dashboard.kepala';

            return view($dashboardView, compact(
                'guru',
                'siswa',
                'kelas',
                'absensi',
                'totalJadwalKbm',
                'totalAbsensiGuru',
                'tahunAjaran',
                'semestrName',
                'kelasLaporanOptions',
                'totalRencanaPembelajaran',
                'totalNilaiHarian',
                'totalKomponenPenilaian',
                'totalCapaianPembelajaran',
                'totalLayananBk',
                'totalPembinaanBk',
                'totalTindakLanjutBk',
                'statistikKehadiranSiswaHarian',
                'statistikKehadiranGuruHarian',
                'rekapKehadiranSiswaPerKelas'
            ))->with('pageTitle', $isPengawas ? 'Dashboard Pengawas Pembina' : 'Dashboard Kepala Sekolah');
        } else {
            return view('dashboard.user');
        }
    }
}
