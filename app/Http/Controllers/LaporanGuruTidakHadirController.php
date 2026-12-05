<?php

namespace App\Http\Controllers;

use App\Models\Guru;
use App\Models\JadwalKbm;
use App\Models\LaporanGuruTidakHadir;
use App\Models\MataPelajaran;
use App\Models\Semester;
use App\Models\TahunAjaran;
use App\Models\TugasGuru;
use App\Rules\TidakMengandungKataTerlarang;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class LaporanGuruTidakHadirController extends Controller
{
    public function index()
    {
        $this->ensureSiswaOfficer();

        $laporan = LaporanGuruTidakHadir::where('user_id', auth()->id())
            ->whereNull('dihapus_pelapor_at')
            ->with('kelas')
            ->latest('tanggal')
            ->latest('id')
            ->paginate(15);

        return view('siswa.laporan_guru.index', compact('laporan'));
    }

    public function create()
    {
        $this->ensureSiswaOfficer();

        return view('siswa.laporan_guru.create', $this->formData());
    }

    public function jamKbm(Request $request)
    {
        $this->ensureSiswaOfficer();
        $validated = $request->validate([
            'guru_id' => 'required|exists:guru,id',
            'mata_pelajaran_id' => 'required|exists:mata_pelajaran,id',
            'tanggal' => 'required|date|before_or_equal:today',
        ]);

        return response()->json([
            'jam' => $this->jadwalKbmQuery(
                (int) auth()->user()->siswa->kelas_id,
                (int) $validated['guru_id'],
                (int) $validated['mata_pelajaran_id'],
                $validated['tanggal']
            )->get()
                ->groupBy('jam_ke')
                ->map(function ($jadwal, $jamKe) {
                    $jamBelajar = $jadwal->first()->jamBelajar;

                    return [
                        'jam_ke' => (int) $jamKe,
                        'jam_mulai' => $jamBelajar?->jam_mulai,
                        'jam_selesai' => $jamBelajar?->jam_selesai,
                    ];
                })
                ->values(),
        ]);
    }

    private function formData(): array
    {
        $penugasan = TugasGuru::active()
            ->whereHas('guru')
            ->whereHas('mataPelajaran')
            ->with(['guru:id,nama', 'mataPelajaran:id,nama_mapel'])
            ->get();

        $guruMapel = [];
        foreach ($penugasan as $tugas) {
            $guruId = $tugas->guru_id;
            $guruMapel[$guruId]['nama'] = $tugas->guru->nama;
            $guruMapel[$guruId]['mapel'][$tugas->mata_pelajaran_id] = [
                'id' => $tugas->mata_pelajaran_id,
                'nama' => $tugas->mataPelajaran->nama_mapel,
            ];
        }

        $guruOptions = collect($guruMapel)
            ->map(fn ($item, $id) => ['id' => $id, 'nama' => $item['nama'], 'mapel' => array_values($item['mapel'])])
            ->sortBy('nama')
            ->values();

        return [
            'guruOptions' => $guruOptions,
            'statusOptions' => LaporanGuruTidakHadir::STATUS_OPTIONS,
            'jenisOptions' => LaporanGuruTidakHadir::JENIS_OPTIONS,
        ];
    }

    public function store(Request $request)
    {
        $this->ensureSiswaOfficer();

        $validated = $this->validasi($request);

        $user = auth()->user();
        $guru = Guru::findOrFail($validated['guru_id']);
        $mapel = MataPelajaran::findOrFail($validated['mata_pelajaran_id']);
        $file = $request->file('bukti');

        LaporanGuruTidakHadir::create([
            'user_id' => $user->id,
            'siswa_id' => $user->siswa->id,
            'kelas_id' => $user->siswa->kelas_id,
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'jam_ke' => $validated['jam_ke'] ?? null,
            'nama_guru' => $guru->nama,
            'tanggal' => $validated['tanggal'],
            'mata_pelajaran' => $mapel->nama_mapel,
            'jenis' => $validated['jenis'] ?? LaporanGuruTidakHadir::JENIS_GURU_TIDAK_MASUK,
            'jenis_lainnya' => ($validated['jenis'] ?? null) === LaporanGuruTidakHadir::JENIS_LAINNYA ? $validated['jenis_lainnya'] : null,
            'keterangan' => $validated['keterangan'] ?? null,
            'status' => $validated['status'],
            'bukti_path' => $file ? $file->store('laporan-guru-tidak-hadir', 'local') : null,
            'bukti_nama' => $file?->getClientOriginalName(),
        ]);

        return redirect()->route('siswa.laporan_guru.index')
            ->with('success', 'Laporan guru tidak masuk berhasil dikirim.');
    }

    public function edit(LaporanGuruTidakHadir $laporan)
    {
        $this->ensureEditor($laporan);

        return view('siswa.laporan_guru.create', $this->formData() + ['laporan' => $laporan]);
    }

    public function update(Request $request, LaporanGuruTidakHadir $laporan)
    {
        $this->ensureEditor($laporan);

        $validated = $this->validasi($request);
        $guru = Guru::findOrFail($validated['guru_id']);
        $mapel = MataPelajaran::findOrFail($validated['mata_pelajaran_id']);
        $file = $request->file('bukti');

        $laporan->update([
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'jam_ke' => $validated['jam_ke'] ?? null,
            'nama_guru' => $guru->nama,
            'tanggal' => $validated['tanggal'],
            'mata_pelajaran' => $mapel->nama_mapel,
            'jenis' => $validated['jenis'] ?? LaporanGuruTidakHadir::JENIS_GURU_TIDAK_MASUK,
            'jenis_lainnya' => ($validated['jenis'] ?? null) === LaporanGuruTidakHadir::JENIS_LAINNYA ? $validated['jenis_lainnya'] : null,
            'keterangan' => $validated['keterangan'] ?? null,
            'status' => $validated['status'],
        ]);

        if ($file) {
            $this->hapusBukti($laporan);
            $laporan->update([
                'bukti_path' => $file->store('laporan-guru-tidak-hadir', 'local'),
                'bukti_nama' => $file->getClientOriginalName(),
            ]);
        }

        return $this->redirectSetelahAksi('Laporan guru tidak masuk berhasil diperbarui.');
    }

    public function destroy(LaporanGuruTidakHadir $laporan)
    {
        $this->ensureEditor($laporan);

        if (auth()->user()->hasRole('Admin')) {
            $this->hapusBukti($laporan);
            $laporan->delete();

            return $this->redirectSetelahAksi('Laporan guru tidak masuk berhasil dihapus permanen.');
        }

        // Siswa hanya menyembunyikan laporan; data dan bukti tetap tersimpan untuk Admin.
        $laporan->update(['dihapus_pelapor_at' => now()]);

        return $this->redirectSetelahAksi('Laporan guru tidak masuk berhasil dihapus dari daftar Anda.');
    }

    private function validasi(Request $request): array
    {
        $validated = $request->validate([
            'guru_id' => 'required|exists:guru,id',
            'mata_pelajaran_id' => 'required|exists:mata_pelajaran,id',
            'jenis' => 'nullable|in:' . implode(',', array_keys(LaporanGuruTidakHadir::JENIS_OPTIONS)),
            'jenis_lainnya' => ['required_if:jenis,' . LaporanGuruTidakHadir::JENIS_LAINNYA, 'nullable', 'string', 'max:255', new TidakMengandungKataTerlarang],
            'tanggal' => 'required|date|before_or_equal:today',
            'status' => 'required|in:' . implode(',', array_keys(LaporanGuruTidakHadir::STATUS_OPTIONS)),
            'keterangan' => ['nullable', 'string', 'max:1000', new TidakMengandungKataTerlarang],
            'jam_ke' => 'nullable|array',
            'jam_ke.*' => 'required|integer|min:1|distinct',
            'bukti' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        $jadwal = $this->jadwalKbmQuery(
            (int) auth()->user()->siswa->kelas_id,
            (int) $validated['guru_id'],
            (int) $validated['mata_pelajaran_id'],
            $validated['tanggal']
        )->get();
        $jamTersedia = $jadwal->pluck('jam_ke')->map(fn ($jamKe) => (int) $jamKe)->unique()->values();
        $jamDipilih = collect($validated['jam_ke'] ?? [])->map(fn ($jamKe) => (int) $jamKe);

        if ($jamTersedia->isNotEmpty() && $jamDipilih->isEmpty()) {
            throw ValidationException::withMessages([
                'jam_ke' => 'Pilih minimal satu jam KBM sesuai jadwal guru pada tanggal tersebut.',
            ]);
        }

        if ($jamDipilih->diff($jamTersedia)->isNotEmpty()) {
            throw ValidationException::withMessages([
                'jam_ke' => 'Jam yang dipilih tidak sesuai dengan jadwal KBM guru, mata pelajaran, kelas, dan tanggal.',
            ]);
        }

        $mapelDiampu = TugasGuru::active()
            ->where('guru_id', $validated['guru_id'])
            ->where('mata_pelajaran_id', $validated['mata_pelajaran_id'])
            ->exists();

        if (! $mapelDiampu) {
            throw ValidationException::withMessages([
                'mata_pelajaran_id' => 'Mata pelajaran tidak sesuai dengan guru yang dipilih.',
            ]);
        }

        return $validated;
    }

    private function jadwalKbmQuery(int $kelasId, int $guruId, int $mataPelajaranId, string $tanggal)
    {
        $hari = match (Carbon::parse($tanggal)->format('l')) {
            'Monday' => 'Senin',
            'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu',
            'Thursday' => 'Kamis',
            'Friday' => 'Jumat',
            'Saturday' => 'Sabtu',
            'Sunday' => 'Minggu',
        };

        $query = JadwalKbm::query()
            ->where('kelas_id', $kelasId)
            ->where('guru_id', $guruId)
            ->where('mata_pelajaran_id', $mataPelajaranId)
            ->where('hari', $hari)
            ->with('jamBelajar')
            ->orderBy('jam_ke');

        $tahunAjaranAktif = TahunAjaran::where('is_active', true)->first();
        $semesterAktif = Semester::where('is_active', true)->first();

        if ($tahunAjaranAktif) {
            $query->where('tahun_ajaran_id', $tahunAjaranAktif->id);
        }
        if ($semesterAktif) {
            $query->where('semester_id', $semesterAktif->id);
        }

        return $query;
    }

    private function hapusBukti(LaporanGuruTidakHadir $laporan): void
    {
        if ($laporan->bukti_path) {
            Storage::disk('local')->delete($laporan->bukti_path);
        }
    }

    private function redirectSetelahAksi(string $pesan)
    {
        $route = auth()->user()->hasRole('Admin') ? 'pelaporan.guru.index' : 'siswa.laporan_guru.index';

        return redirect()->route($route)->with('success', $pesan);
    }

    /**
     * Admin dapat mengubah atau menghapus semua laporan, siswa hanya laporan miliknya sendiri.
     */
    private function ensureEditor(LaporanGuruTidakHadir $laporan): void
    {
        $user = auth()->user();

        if ($user && $user->hasRole('Admin')) {
            return;
        }

        $this->ensureSiswaOfficer();
        abort_unless($laporan->user_id === $user->id, 403);
        abort_if($laporan->dihapus_pelapor_at !== null, 404);
        abort_if(
            $laporan->status_tindak_lanjut === LaporanGuruTidakHadir::TINDAK_LANJUT_DITERIMA,
            403,
            'Laporan yang sudah diterima tidak dapat diubah atau dihapus.'
        );
    }

    public function bukti(LaporanGuruTidakHadir $laporan)
    {
        $this->ensureSiswaOfficer();

        abort_unless($laporan->user_id === auth()->id(), 403);
        abort_unless($laporan->bukti_path && Storage::disk('local')->exists($laporan->bukti_path), 404);

        return Storage::disk('local')->download($laporan->bukti_path, $laporan->bukti_nama);
    }


    /**
     * Hanya siswa dengan role Siswa dan jabatan kelas aktif yang boleh mengakses fitur ini.
     */
    private function ensureSiswaOfficer(): void
    {
        $user = auth()->user();

        abort_unless($user && $user->hasRole('Siswa') && $user->hasClassPosition() && $user->siswa, 403, 'Hanya siswa dengan jabatan kelas yang dapat membuat laporan.');
    }
}
