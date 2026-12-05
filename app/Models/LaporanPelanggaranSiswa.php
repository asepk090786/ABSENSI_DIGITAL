<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LaporanPelanggaranSiswa extends Model
{
    public const STATUS_TERBUKA = 'terbuka';
    public const STATUS_RAHASIA = 'rahasia';

    public const STATUS_OPTIONS = [
        self::STATUS_TERBUKA => 'Terbuka',
        self::STATUS_RAHASIA => 'Rahasia',
    ];

    public const TINDAK_LANJUT_OPTIONS = LaporanGuruTidakHadir::TINDAK_LANJUT_OPTIONS;

    public const JENIS_OPTIONS = [
        'Terlambat',
        'Tidak memakai seragam',
        'Membolos',
        'Tidak mengerjakan tugas',
        'Berkata kasar',
        'Menyontek',
        'Merokok',
        'Perundungan',
        'Berkelahi',
        'Lainnya',
    ];

    protected $table = 'laporan_pelanggaran_siswa';

    protected $fillable = [
        'user_id',
        'siswa_id',
        'kelas_id',
        'siswa_terlapor_id',
        'nama_siswa_terlapor',
        'tanggal',
        'jenis_pelanggaran',
        'keterangan',
        'status',
        'status_tindak_lanjut',
        'dihapus_pelapor_at',
        'bukti_path',
        'bukti_nama',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'dihapus_pelapor_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function siswa()
    {
        return $this->belongsTo(Siswa::class);
    }

    public function kelas()
    {
        return $this->belongsTo(Kelas::class);
    }

    public function siswaTerlapor()
    {
        return $this->belongsTo(Siswa::class, 'siswa_terlapor_id');
    }
}
