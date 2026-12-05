<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PengajuanAbsensiGuru extends Model
{
    public const STATUS_MENUNGGU = 'menunggu';

    public const STATUS_DISETUJUI = 'disetujui';

    public const STATUS_DITOLAK = 'ditolak';

    public const STATUS_ABSENSI_OPTIONS = [
        'izin' => 'Izin',
        'sakit' => 'Sakit',
        'dinas_luar' => 'Dinas Luar',
    ];

    protected $table = 'pengajuan_absensi_guru';

    protected $fillable = [
        'user_id',
        'guru_id',
        'tanggal',
        'status_absensi',
        'keterangan',
        'bukti_path',
        'bukti_nama',
        'status_verifikasi',
        'diverifikasi_oleh',
        'diverifikasi_pada',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'diverifikasi_pada' => 'datetime',
    ];

    public function guru()
    {
        return $this->belongsTo(Guru::class);
    }

    public function pemohon()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function verifikator()
    {
        return $this->belongsTo(User::class, 'diverifikasi_oleh');
    }
}
