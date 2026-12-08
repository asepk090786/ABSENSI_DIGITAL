<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SemesterAttendanceRecapService
{
    public function forClass(int $classId, int $academicYearId, int $semesterId): Collection
    {
        $dailySemester = DB::table('absensi_siswa as ass')
            ->join('absensi_kelas as ak', 'ak.id', '=', 'ass.absensi_kelas_id')
            ->where('ak.kelas_id', $classId)
            ->where('ak.tahun_ajaran_id', $academicYearId)
            ->where('ak.semester_id', $semesterId)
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
            ->where('s.kelas_id', $classId)
            ->where('s.status_aktif', 1)
            ->select(
                's.id as siswa_id',
                's.nis',
                's.nisn',
                DB::raw("COALESCE(NULLIF(s.nama, ''), u.name, s.nama) as nama_siswa"),
                DB::raw('COUNT(DISTINCT daily_rekap.tanggal) as total_hari'),
                DB::raw('SUM(CASE WHEN daily_rekap.status_rank = 5 THEN 1 ELSE 0 END) as hadir'),
                DB::raw('SUM(CASE WHEN daily_rekap.status_rank = 4 THEN 1 ELSE 0 END) as terlambat'),
                DB::raw('SUM(CASE WHEN daily_rekap.status_rank = 3 THEN 1 ELSE 0 END) as izin'),
                DB::raw('SUM(CASE WHEN daily_rekap.status_rank = 2 THEN 1 ELSE 0 END) as sakit'),
                DB::raw('SUM(CASE WHEN daily_rekap.status_rank = 1 THEN 1 ELSE 0 END) as alpa')
            )
            ->groupBy('s.id', 's.nama', 's.nis', 's.nisn', 'u.name')
            ->orderBy('nama_siswa')
            ->get();
    }
}
