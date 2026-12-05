<?php

namespace App\Http\Controllers;

use App\Models\LaporanPelanggaranSiswa;
use App\Models\Siswa;
use App\Rules\TidakMengandungKataTerlarang;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class LaporanPelanggaranSiswaController extends Controller
{
    public function index()
    {
        $this->ensurePelapor();

        $laporan = LaporanPelanggaranSiswa::where('user_id', auth()->id())
            ->whereNull('dihapus_pelapor_at')
            ->with('kelas')
            ->latest('tanggal')
            ->latest('id')
            ->paginate(15);

        return view('siswa.laporan_pelanggaran.index', compact('laporan'));
    }

    public function create()
    {
        $this->ensurePelapor();

        return view('siswa.laporan_pelanggaran.create', [
            'siswaOptions' => $this->siswaTerlapor(),
            'jenisOptions' => LaporanPelanggaranSiswa::JENIS_OPTIONS,
            'statusOptions' => LaporanPelanggaranSiswa::STATUS_OPTIONS,
        ]);
    }

    public function store(Request $request)
    {
        $this->ensurePelapor();

        $user = auth()->user();
        $attributes = $this->dataPelanggaran($request);

        LaporanPelanggaranSiswa::create(array_merge($attributes, [
            'user_id' => $user->id,
            'siswa_id' => $this->pelaporSiswa()?->id,
        ]));

        return redirect()->route('siswa.laporan_pelanggaran.index')
            ->with('success', 'Laporan pelanggaran siswa berhasil dikirim.');
    }

    public function edit(LaporanPelanggaranSiswa $laporan)
    {
        $this->ensureEditor($laporan);

        return view('siswa.laporan_pelanggaran.create', [
            'siswaOptions' => $this->siswaTerlapor(),
            'jenisOptions' => LaporanPelanggaranSiswa::JENIS_OPTIONS,
            'statusOptions' => LaporanPelanggaranSiswa::STATUS_OPTIONS,
            'laporan' => $laporan,
        ]);
    }

    public function update(Request $request, LaporanPelanggaranSiswa $laporan)
    {
        $this->ensureEditor($laporan);

        $attributes = $this->dataPelanggaran($request);
        $file = $request->file('bukti');

        $laporan->update($attributes);

        if ($file) {
            $this->hapusBukti($laporan);
            $laporan->update([
                'bukti_path' => $file->store('laporan-pelanggaran-siswa', 'local'),
                'bukti_nama' => $file->getClientOriginalName(),
            ]);
        }

        return $this->redirectSetelahAksi('Laporan pelanggaran siswa berhasil diperbarui.');
    }

    public function destroy(LaporanPelanggaranSiswa $laporan)
    {
        $this->ensureEditor($laporan);

        if (auth()->user()->hasRole('Admin')) {
            $this->hapusBukti($laporan);
            $laporan->delete();

            return $this->redirectSetelahAksi('Laporan pelanggaran siswa berhasil dihapus permanen.');
        }

        // Siswa/guru pelapor hanya menyembunyikan laporan; data dan bukti tetap tersimpan untuk Admin.
        $laporan->update(['dihapus_pelapor_at' => now()]);

        return $this->redirectSetelahAksi('Laporan pelanggaran siswa berhasil dihapus dari daftar Anda.');
    }

    /**
     * Validasi dan susun data laporan. Untuk siswa pelapor, siswa terlapor harus sekelas.
     */
    private function dataPelanggaran(Request $request): array
    {
        $validated = $request->validate([
            'siswa_terlapor_id' => 'required|exists:siswa,id',
            'tanggal' => 'required|date|before_or_equal:today',
            'jenis_pelanggaran' => 'required|in:' . implode(',', LaporanPelanggaranSiswa::JENIS_OPTIONS),
            'status' => 'required|in:' . implode(',', array_keys(LaporanPelanggaranSiswa::STATUS_OPTIONS)),
            'keterangan' => ['nullable', 'string', 'max:1000', new TidakMengandungKataTerlarang],
            'bukti' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        $terlapor = Siswa::findOrFail($validated['siswa_terlapor_id']);
        $pelapor = $this->pelaporSiswa();

        if ($pelapor) {
            $kelasId = $pelapor->kelas_id;

            if (! $kelasId || $terlapor->kelas_id !== $kelasId || $terlapor->id === $pelapor->id) {
                throw ValidationException::withMessages([
                    'siswa_terlapor_id' => 'Siswa yang dilaporkan harus berasal dari kelas yang sama dan bukan diri Anda sendiri.',
                ]);
            }
        } else {
            $kelasId = $terlapor->kelas_id;
        }

        $file = $request->file('bukti');

        $attributes = [
            'kelas_id' => $kelasId,
            'siswa_terlapor_id' => $terlapor->id,
            'nama_siswa_terlapor' => $terlapor->nama,
            'tanggal' => $validated['tanggal'],
            'jenis_pelanggaran' => $validated['jenis_pelanggaran'],
            'keterangan' => $validated['keterangan'] ?? null,
            'status' => $validated['status'],
        ];

        if ($file) {
            $attributes['bukti_path'] = $file->store('laporan-pelanggaran-siswa', 'local');
            $attributes['bukti_nama'] = $file->getClientOriginalName();
        }

        return $attributes;
    }

    private function hapusBukti(LaporanPelanggaranSiswa $laporan): void
    {
        if ($laporan->bukti_path) {
            Storage::disk('local')->delete($laporan->bukti_path);
        }
    }

    private function redirectSetelahAksi(string $pesan)
    {
        $route = auth()->user()->hasRole('Admin') ? 'pelaporan.pelanggaran.index' : 'siswa.laporan_pelanggaran.index';

        return redirect()->route($route)->with('success', $pesan);
    }

    /**
     * Admin dapat mengubah atau menghapus semua laporan, pelapor hanya laporan miliknya sendiri.
     */
    private function ensureEditor(LaporanPelanggaranSiswa $laporan): void
    {
        $user = auth()->user();

        if ($user && $user->hasRole('Admin')) {
            return;
        }

        $this->ensurePelapor();
        abort_unless($laporan->user_id === $user->id, 403);
        abort_if($laporan->dihapus_pelapor_at !== null, 404);
    }

    public function bukti(LaporanPelanggaranSiswa $laporan)
    {
        $this->ensurePelapor();

        abort_unless($laporan->user_id === auth()->id(), 403);
        abort_unless($laporan->bukti_path && Storage::disk('local')->exists($laporan->bukti_path), 404);

        return Storage::disk('local')->download($laporan->bukti_path, $laporan->bukti_nama);
    }

    /**
     * Siswa yang dapat dilaporkan: siswa sekelas untuk ketua/wakil/sekretaris kelas,
     * atau seluruh siswa (dikelompokkan per kelas) untuk guru.
     */
    private function siswaTerlapor()
    {
        if ($this->pelaporSiswa()) {
            $kelasId = auth()->user()->siswa->kelas_id;

            if (! $kelasId) {
                return collect();
            }

            return Siswa::with('kelas')
                ->where('kelas_id', $kelasId)
                ->where('id', '!=', auth()->user()->siswa->id)
                ->orderBy('nama')
                ->get(['id', 'nama', 'nis', 'kelas_id']);
        }

        return Siswa::with('kelas')
            ->whereNotNull('kelas_id')
            ->orderBy('kelas_id')
            ->orderBy('nama')
            ->get(['id', 'nama', 'nis', 'kelas_id']);
    }

    private function pelaporSiswa(): ?Siswa
    {
        $user = auth()->user();

        return $user && $user->hasRole('Siswa') && $user->hasClassPosition() && $user->siswa ? $user->siswa : null;
    }

    /**
     * Pelapor adalah siswa dengan jabatan kelas aktif, atau guru (akun terhubung ke data guru).
     */
    private function ensurePelapor(): void
    {
        $user = auth()->user();

        abort_unless($user && ($this->pelaporSiswa() || $user->guru_id), 403, 'Hanya siswa dengan jabatan kelas atau guru yang dapat membuat laporan.');
    }
}
