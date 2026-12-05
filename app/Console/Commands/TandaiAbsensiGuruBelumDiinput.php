<?php

namespace App\Console\Commands;

use App\Models\AbsensiGuru;
use App\Models\Guru;
use App\Services\AgendaAbsensiGuruService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class TandaiAbsensiGuruBelumDiinput extends Command
{
    protected $signature = 'absensi-guru:tandai-belum-diinput {--tanggal= : Tanggal absensi (Y-m-d), default hari ini}';

    protected $description = 'Catat Tanpa Keterangan untuk guru yang belum diinput absensinya oleh Guru Piket';

    public const KETERANGAN = 'Guru Piket belum menginput absensinya';

    public function handle(AgendaAbsensiGuruService $agendaService): int
    {
        $tanggal = $this->option('tanggal')
            ? Carbon::parse($this->option('tanggal'))->toDateString()
            : Carbon::today()->toDateString();

        $tahun = DB::table('tahun_ajaran')->where('is_active', 1)->first();
        $semester = DB::table('semester')->where('is_active', 1)->first();

        $sudahAdaAbsensi = AbsensiGuru::whereDate('tanggal', $tanggal)->pluck('guru_id');
        $terkunci = DB::table('absensi_guru_locks')->whereDate('tanggal', $tanggal)->pluck('guru_id');

        $guruIds = Guru::query()
            ->where('is_active', 1)
            ->whereDoesntHave('user', function ($user) {
                $excludedRoles = ['Admin', 'Pengawas Pembina'];
                $user->whereHas('role', fn ($role) => $role->whereIn('role_name', $excludedRoles))
                    ->orWhereHas('roles', fn ($role) => $role->whereIn('role_name', $excludedRoles));
            })
            ->whereNotIn('id', $sudahAdaAbsensi)
            ->whereNotIn('id', $terkunci)
            ->pluck('id');

        foreach ($guruIds as $guruId) {
            $absensi = AbsensiGuru::create([
                'guru_id' => $guruId,
                'pencatat_guru_id' => null,
                'tanggal' => $tanggal,
                'status' => 'tidak_hadir',
                'keterangan' => self::KETERANGAN,
                'tahun_ajaran_id' => $tahun->id ?? null,
                'semester_id' => $semester->id ?? null,
            ]);

            $agendaService->sinkron($absensi);
        }

        $this->info("Tercatat {$guruIds->count()} guru tanpa keterangan untuk tanggal {$tanggal}.");

        return self::SUCCESS;
    }
}
