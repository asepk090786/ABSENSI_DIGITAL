<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LaporanGuruTidakHadir extends Model
{
    public const STATUS_TERBUKA = 'terbuka';
    public const STATUS_RAHASIA = 'rahasia';

    public const STATUS_OPTIONS = [
        self::STATUS_TERBUKA => 'Terbuka',
        self::STATUS_RAHASIA => 'Rahasia',
    ];

    public const TINDAK_LANJUT_DITERIMA = 'diterima';
    public const TINDAK_LANJUT_DIPROSES = 'diproses';
    public const TINDAK_LANJUT_DITOLAK = 'ditolak';
    public const TINDAK_LANJUT_MENUNGGU = 'menunggu';

    public const TINDAK_LANJUT_OPTIONS = [
        self::TINDAK_LANJUT_MENUNGGU => 'Menunggu',
        self::TINDAK_LANJUT_DITERIMA => 'Diterima',
        self::TINDAK_LANJUT_DIPROSES => 'Diproses',
        self::TINDAK_LANJUT_DITOLAK => 'Ditolak',
    ];

    public const AKSI_PROSES = 'proses';
    public const AKSI_DINAS_LUAR = 'dinas_luar';
    public const AKSI_SAKIT = 'sakit';
    public const AKSI_DITERIMA = 'diterima_agenda';
    public const AKSI_LAINNYA = 'lainnya';

    // Pilihan yang wajib disertai keterangan dari admin.
    public const AKSI_BUTUH_KETERANGAN = [self::AKSI_DITERIMA, self::AKSI_LAINNYA];

    public const AKSI_OPTIONS = [
        self::AKSI_PROSES => 'Sedang proses tindak lanjut',
        self::AKSI_DINAS_LUAR => 'Sedang Dinas Luar',
        self::AKSI_SAKIT => 'Sakit',
        self::AKSI_DITERIMA => 'Diterima (agenda ditulis sesuai keterangan admin)',
        self::AKSI_LAINNYA => 'Keterangan Lainnya',
    ];

    public const JENIS_GURU_TIDAK_MASUK = 'guru_tidak_masuk';
    public const JENIS_DISIPLIN_GURU = 'disiplin_guru';
    public const JENIS_LAINNYA = 'lainnya';

    public const JENIS_OPTIONS = [
        self::JENIS_GURU_TIDAK_MASUK => 'Guru tidak masuk kelas',
        self::JENIS_DISIPLIN_GURU => 'Disiplin guru',
        self::JENIS_LAINNYA => 'Lainnya',
    ];

    protected $table = 'laporan_guru_tidak_hadir';

    protected $fillable = [
        'user_id',
        'siswa_id',
        'kelas_id',
        'guru_id',
        'mata_pelajaran_id',
        'jam_ke',
        'nama_guru',
        'tanggal',
        'mata_pelajaran',
        'jenis',
        'jenis_lainnya',
        'keterangan',
        'status',
        'status_tindak_lanjut',
        'keterangan_tindak_lanjut',
        'tindak_lanjut_aksi',
        'keterangan_aksi',
        'dihapus_pelapor_at',
        'bukti_path',
        'bukti_nama',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'jam_ke' => 'array',
        'dihapus_pelapor_at' => 'datetime',
    ];

    public function getJenisLabelAttribute(): string
    {
        if ($this->jenis === self::JENIS_LAINNYA) {
            return 'Lainnya: ' . ($this->jenis_lainnya ?: '-');
        }

        return self::JENIS_OPTIONS[$this->jenis] ?? '-';
    }

    public function getAksiLabelAttribute(): ?string
    {
        return self::AKSI_OPTIONS[$this->tindak_lanjut_aksi] ?? null;
    }

    /**
     * True bila guru pada kelas, tanggal, dan jam belajar tersebut dikunci oleh
     * tindak lanjut laporan sehingga agendanya hanya boleh diisi Admin.
     */
    public static function agendaTerkunci(int $guruId, int $kelasId, $tanggal, int $jamBelajarId): bool
    {
        try {
            if (! \Illuminate\Support\Facades\Schema::hasColumn('laporan_guru_tidak_hadir', 'tindak_lanjut_aksi')) {
                return false;
            }

            return self::cekAgendaTerkunci($guruId, $kelasId, $tanggal, $jamBelajarId);
        } catch (\Throwable $e) {
            // Pengecekan kunci tidak boleh menggagalkan penyimpanan agenda.
            report($e);

            return false;
        }
    }

    private static function cekAgendaTerkunci(int $guruId, int $kelasId, $tanggal, int $jamBelajarId): bool
    {
        $tanggal = \Carbon\Carbon::parse($tanggal);

        $laporanList = self::query()
            ->where('guru_id', $guruId)
            ->where('kelas_id', $kelasId)
            ->whereDate('tanggal', $tanggal->toDateString())
            ->whereNotNull('tindak_lanjut_aksi')
            ->get(['id', 'jam_ke']);

        $jamKe = $laporanList->flatMap(fn ($laporan) => $laporan->jam_ke ?? [])->unique()->values()->all();

        if (empty($jamKe)) {
            return false;
        }

        return JadwalKbm::query()
            ->where('guru_id', $guruId)
            ->where('kelas_id', $kelasId)
            ->where('jam_belajar_id', $jamBelajarId)
            ->whereIn('jam_ke', $jamKe)
            ->exists();
    }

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

    public function guru()
    {
        return $this->belongsTo(Guru::class);
    }

    public function mataPelajaran()
    {
        return $this->belongsTo(MataPelajaran::class);
    }
}
