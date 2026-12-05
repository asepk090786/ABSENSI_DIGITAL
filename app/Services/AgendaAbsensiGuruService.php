<?php

namespace App\Services;

use App\Models\AbsensiGuru;
use App\Models\AgendaKelas;
use App\Models\JadwalKbm;
use Carbon\Carbon;

class AgendaAbsensiGuruService
{
    public const STATUS_AGENDA_LABEL = [
        'sakit' => 'Sakit',
        'izin' => 'Izin',
        'dinas_luar' => 'Dinas Luar',
    ];

    public function __construct(private AgendaKelasStorageService $storageService)
    {
    }

    /**
     * Mengisi agenda kelas pada jadwal guru (sesuai hari tanggal absensi) dengan
     * keterangan absensi dan menguncinya. Status selain sakit/izin/dinas luar
     * menghapus agenda yang dikunci otomatis oleh absensi.
     */
    public function sinkron(AbsensiGuru $absensi): void
    {
        $tanggal = Carbon::parse($absensi->tanggal)->toDateString();
        $label = self::STATUS_AGENDA_LABEL[$absensi->status] ?? null;

        if ($label === null) {
            $this->hapusTerkunci((int) $absensi->guru_id, $tanggal);

            return;
        }

        $hariMap = [
            'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu',
            'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu',
            'Sunday' => 'Minggu',
        ];
        $hari = $hariMap[Carbon::parse($tanggal)->format('l')] ?? null;
        $kegiatan = trim((string) ($absensi->keterangan ?: $label));

        $jadwal = JadwalKbm::where('guru_id', $absensi->guru_id)
            ->where('hari', $hari)
            ->where('tahun_ajaran_id', $absensi->tahun_ajaran_id)
            ->where('semester_id', $absensi->semester_id)
            ->get();

        foreach ($jadwal as $item) {
            $agenda = AgendaKelas::updateOrCreate(
                [
                    'guru_id' => $absensi->guru_id,
                    'kelas_id' => $item->kelas_id,
                    'jam_belajar_id' => $item->jam_belajar_id,
                    'tanggal' => $tanggal,
                    'tahun_ajaran_id' => $absensi->tahun_ajaran_id,
                    'semester_id' => $absensi->semester_id,
                ],
                [
                    'jenis_kegiatan' => 'kbm',
                    'kegiatan' => $kegiatan,
                    'dikunci_absensi_guru' => true,
                ]
            );
            $this->storageService->syncAgendaGuru($agenda);
        }
    }

    public function hapusTerkunci(int $guruId, string $tanggal): void
    {
        AgendaKelas::where('guru_id', $guruId)
            ->whereDate('tanggal', $tanggal)
            ->where('dikunci_absensi_guru', true)
            ->get()
            ->each(function (AgendaKelas $agenda) {
                $this->storageService->cleanupAgendaGuru($agenda);
                $agenda->delete();
            });
    }
}
