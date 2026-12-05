<?php

namespace App\Http\Controllers;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\LaporanGuruTidakHadir;
use App\Models\LaporanPelanggaranSiswa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PelaporanController extends Controller
{
    public function guruTidakHadir(Request $request)
    {
        $this->ensurePeninjau();

        $validated = $request->validate([
            'guru_id' => 'nullable|integer|exists:guru,id',
        ]);
        $query = LaporanGuruTidakHadir::with(['kelas', 'siswa'])
            ->latest('tanggal')
            ->latest('id');

        if (! empty($validated['guru_id'])) {
            $query->where('guru_id', $validated['guru_id']);
        }

        $laporan = $query->paginate(20)->withQueryString();

        return view('pelaporan.guru_tidak_hadir', [
            'laporan' => $laporan,
            'guruFilter' => $validated['guru_id'] ?? null,
            'isAdmin' => self::isAdmin(),
            'tindakLanjutOptions' => LaporanGuruTidakHadir::TINDAK_LANJUT_OPTIONS,
            'bisaAturStatus' => $this->isAdminAtauKepala(),
        ]);
    }

    public function statistikGuruTidakHadir()
    {
        $this->ensurePeninjau();

        $statistik = Guru::query()
            ->join('laporan_guru_tidak_hadir', 'laporan_guru_tidak_hadir.guru_id', '=', 'guru.id')
            ->select('guru.id', 'guru.nama', 'guru.nip')
            ->selectRaw('COUNT(laporan_guru_tidak_hadir.id) as jumlah_laporan')
            ->groupBy('guru.id', 'guru.nama', 'guru.nip')
            ->orderByDesc('jumlah_laporan')
            ->orderBy('guru.nama')
            ->get();

        $statistikKelas = Kelas::query()
            ->join('laporan_guru_tidak_hadir', 'laporan_guru_tidak_hadir.kelas_id', '=', 'kelas.id')
            ->select('kelas.id', 'kelas.nama_kelas')
            ->selectRaw('COUNT(laporan_guru_tidak_hadir.id) as jumlah_laporan')
            ->groupBy('kelas.id', 'kelas.nama_kelas')
            ->orderByDesc('jumlah_laporan')
            ->orderBy('kelas.nama_kelas')
            ->get();

        return view('pelaporan.statistik_guru_tidak_hadir', [
            'statistik' => $statistik,
            'chartStatistik' => $statistik->take(10)->values(),
            'statistikKelas' => $statistikKelas,
            'chartStatistikKelas' => $statistikKelas->take(10)->values(),
        ]);
    }

    public function pelanggaranSiswa()
    {
        $this->ensurePeninjauPelanggaran();

        $laporan = $this->pelanggaranQuery()
            ->with(['kelas', 'siswa'])
            ->latest('tanggal')
            ->latest('id')
            ->paginate(20);

        return view('pelaporan.pelanggaran_siswa', [
            'laporan' => $laporan,
            'isAdmin' => self::isAdmin(),
            'tindakLanjutOptions' => LaporanGuruTidakHadir::TINDAK_LANJUT_OPTIONS,
            'bisaAturStatus' => true,
        ]);
    }

    public function updateStatusGuruTidakHadir(Request $request, LaporanGuruTidakHadir $laporan)
    {
        $user = auth()->user();
        abort_unless($user && ($user->hasRole('Admin') || $user->hasRole('Kepala Sekolah')), 403);

        $laporan->update($this->validasiTindakLanjut($request, true));

        return back()->with('success', 'Status tindak lanjut laporan diperbarui.');
    }

    public function bulkVerifikasiGuruTidakHadir(Request $request)
    {
        $user = auth()->user();
        abort_unless($user && ($user->hasRole('Admin') || $user->hasRole('Kepala Sekolah')), 403);

        $validated = $request->validate([
            'laporan_ids' => 'required|array|min:1|max:20',
            'laporan_ids.*' => 'required|integer|distinct|exists:laporan_guru_tidak_hadir,id',
            'keterangan_tindak_lanjut' => 'required|string|max:1000',
        ]);
        $keterangan = trim($validated['keterangan_tindak_lanjut']);
        if ($keterangan === '') {
            throw ValidationException::withMessages([
                'keterangan_tindak_lanjut' => 'Keterangan verifikasi wajib diisi.',
            ]);
        }

        DB::transaction(function () use ($validated, $keterangan) {
            $laporan = LaporanGuruTidakHadir::whereIn('id', $validated['laporan_ids'])
                ->lockForUpdate()
                ->get();

            if ($laporan->count() !== count($validated['laporan_ids'])
                || $laporan->contains(fn ($item) => $item->status_tindak_lanjut === LaporanGuruTidakHadir::TINDAK_LANJUT_DITERIMA)) {
                throw ValidationException::withMessages([
                    'laporan_ids' => 'Pilih laporan yang belum diterima saja.',
                ]);
            }

            foreach ($laporan as $item) {
                $item->update([
                    'status_tindak_lanjut' => LaporanGuruTidakHadir::TINDAK_LANJUT_DITERIMA,
                    'keterangan_tindak_lanjut' => $keterangan,
                ]);
            }
        });

        return back()->with('success', 'Laporan terpilih berhasil diverifikasi.');
    }

    public function updateAksiGuruTidakHadir(Request $request, LaporanGuruTidakHadir $laporan)
    {
        $user = auth()->user();
        abort_unless($user && ($user->hasRole('Admin') || $user->hasRole('Kepala Sekolah')), 403);

        $validated = $request->validate([
            'tindak_lanjut_aksi' => 'nullable|in:' . implode(',', array_keys(LaporanGuruTidakHadir::AKSI_OPTIONS)),
            'keterangan_aksi' => [
                'nullable',
                'string',
                'max:1000',
                'required_if:tindak_lanjut_aksi,' . implode(',', LaporanGuruTidakHadir::AKSI_BUTUH_KETERANGAN),
            ],
        ]);

        $aksi = $validated['tindak_lanjut_aksi'] ?? null;
        $keterangan = $aksi ? trim((string) ($validated['keterangan_aksi'] ?? '')) : null;

        $updates = [
            'tindak_lanjut_aksi' => $aksi,
            'keterangan_aksi' => $keterangan !== '' ? $keterangan : null,
        ];

        if ($aksi !== null) {
            $updates['status_tindak_lanjut'] = LaporanGuruTidakHadir::TINDAK_LANJUT_DITERIMA;
            $updates['keterangan_tindak_lanjut'] = $keterangan !== ''
                ? $keterangan
                : LaporanGuruTidakHadir::AKSI_OPTIONS[$aksi];
        }

        $laporan->update($updates);

        if ($aksi === LaporanGuruTidakHadir::AKSI_DITERIMA) {
            $this->tulisAgendaDariKeterangan($laporan, $keterangan);
        }

        return back()->with('success', 'Tindak lanjut guru diperbarui. Agenda pada jam yang dilaporkan ' . ($aksi ? 'dikunci untuk guru (hanya Admin).' : 'dibuka kembali.'));
    }

    private function tulisAgendaDariKeterangan(LaporanGuruTidakHadir $laporan, string $keterangan): void
    {
        $jamKe = $laporan->jam_ke ?? [];
        if (! $laporan->guru_id || ! $laporan->kelas_id || empty($jamKe)) {
            return;
        }

        $tahun = \App\Models\TahunAjaran::where('is_active', true)->first();
        $semester = \App\Models\Semester::where('is_active', true)->first();
        $storage = app(\App\Services\AgendaKelasStorageService::class);

        $jadwal = \App\Models\JadwalKbm::query()
            ->where('guru_id', $laporan->guru_id)
            ->where('kelas_id', $laporan->kelas_id)
            ->whereIn('jam_ke', $jamKe)
            ->where('hari', $laporan->tanggal->locale('id')->isoFormat('dddd'))
            ->when($tahun, fn ($q) => $q->where('tahun_ajaran_id', $tahun->id))
            ->when($semester, fn ($q) => $q->where('semester_id', $semester->id))
            ->get();

        foreach ($jadwal as $item) {
            $agenda = \App\Models\AgendaKelas::updateOrCreate(
                [
                    'kelas_id' => $laporan->kelas_id,
                    'guru_id' => $laporan->guru_id,
                    'jam_belajar_id' => $item->jam_belajar_id,
                    'tanggal' => $laporan->tanggal->toDateString(),
                    'tahun_ajaran_id' => $item->tahun_ajaran_id,
                    'semester_id' => $item->semester_id,
                ],
                ['jenis_kegiatan' => 'kbm', 'kegiatan' => $keterangan]
            );
            $storage->syncAgendaGuru($agenda);
        }
    }

    public function updateStatusPelanggaranSiswa(Request $request, LaporanPelanggaranSiswa $laporan)
    {
        $this->ensurePeninjauPelanggaran();
        abort_unless($this->bolehMengelolaPelanggaran($laporan), 403);

        $laporan->update($this->validasiTindakLanjut($request));

        return back()->with('success', 'Status tindak lanjut laporan diperbarui.');
    }

    public function buktiGuruTidakHadir(LaporanGuruTidakHadir $laporan)
    {
        $this->ensurePeninjau();

        abort_unless($laporan->bukti_path && Storage::disk('local')->exists($laporan->bukti_path), 404);

        return Storage::disk('local')->download($laporan->bukti_path, $laporan->bukti_nama);
    }

    public function buktiPelanggaranSiswa(LaporanPelanggaranSiswa $laporan)
    {
        $this->ensurePeninjauPelanggaran();
        abort_unless($this->bolehMengelolaPelanggaran($laporan), 403);

        abort_unless($laporan->bukti_path && Storage::disk('local')->exists($laporan->bukti_path), 404);

        return Storage::disk('local')->download($laporan->bukti_path, $laporan->bukti_nama);
    }

    /**
     * Admin selalu dapat melihat identitas pelapor. Peninjau lain hanya melihatnya
     * jika laporan berstatus Terbuka (lihat tampilan).
     */
    public static function isAdmin(): bool
    {
        return auth()->user()?->hasRole('Admin') ?? false;
    }

    private function ensurePeninjau(): void
    {
        $user = auth()->user();

        abort_unless($user && ($user->hasRole('Admin') || $user->hasRole('Kepala Sekolah') || $user->hasRole('Guru BK')), 403);
    }

    /**
     * Laporan pelanggaran siswa juga dapat ditinjau oleh Wali Kelas, tetapi hanya untuk kelas binaannya.
     */
    private function ensurePeninjauPelanggaran(): void
    {
        $user = auth()->user();

        abort_unless($user && (
            $this->isPeninjauPenuh($user)
            || ($user->hasRole('Wali Kelas') && $user->guru_id !== null)
        ), 403);
    }

    private function isPeninjauPenuh($user): bool
    {
        return $user->hasRole('Admin') || $user->hasRole('Kepala Sekolah') || $user->hasRole('Guru BK');
    }

    private function isAdminAtauKepala(): bool
    {
        $user = auth()->user();

        return (bool) $user && ($user->hasRole('Admin') || $user->hasRole('Kepala Sekolah'));
    }

    private function pelanggaranQuery()
    {
        $user = auth()->user();
        $query = LaporanPelanggaranSiswa::query();

        if (! $this->isPeninjauPenuh($user)) {
            abort_unless($user->guru_id !== null, 403);
            $query->whereHas('kelas', fn ($q) => $q->where('wali_kelas_id', $user->guru_id));
        }

        return $query;
    }

    private function bolehMengelolaPelanggaran(LaporanPelanggaranSiswa $laporan): bool
    {
        $user = auth()->user();

        if ($this->isPeninjauPenuh($user)) {
            return true;
        }

        return $user->guru_id && $laporan->kelas?->wali_kelas_id === $user->guru_id;
    }

    private function validasiTindakLanjut(Request $request, bool $requireAcceptedNote = false): array
    {
        $rules = [
            'status_tindak_lanjut' => 'required|in:' . implode(',', array_keys(LaporanGuruTidakHadir::TINDAK_LANJUT_OPTIONS)),
        ];

        if ($requireAcceptedNote) {
            $rules['keterangan_tindak_lanjut'] = [
                'required_if:status_tindak_lanjut,' . LaporanGuruTidakHadir::TINDAK_LANJUT_DITERIMA,
                'nullable',
                'string',
                'max:1000',
            ];
        }

        return $request->validate($rules);
    }
}
