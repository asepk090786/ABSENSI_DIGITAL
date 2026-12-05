<?php

namespace App\Http\Controllers;

use App\Models\PengajuanAbsensiGuru;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PengajuanAbsensiGuruController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'tenaga_pendidikan.access']);
        $this->middleware(function ($request, $next) {
            $user = $request->user();
            abort_unless(
                $user
                && $user->guru_id
                && $user->hasAnyRole(['Guru', 'Guru Mapel', 'Guru Kelas', 'Wali Kelas', 'Guru BK', 'Guru Piket', 'Pembina']),
                403
            );

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $pengajuan = PengajuanAbsensiGuru::query()
            ->where('user_id', $request->user()->id)
            ->latest('tanggal')
            ->latest('id')
            ->paginate(15);

        return view('guru.absensi_pengajuan', [
            'pengajuan' => $pengajuan,
            'statusOptions' => PengajuanAbsensiGuru::STATUS_ABSENSI_OPTIONS,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'tanggal' => 'required|date',
            'status_absensi' => 'required|in:'.implode(',', array_keys(PengajuanAbsensiGuru::STATUS_ABSENSI_OPTIONS)),
            'keterangan' => 'required|string|max:255',
            'bukti' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        $sudahMenunggu = PengajuanAbsensiGuru::query()
            ->where('guru_id', $request->user()->guru_id)
            ->whereDate('tanggal', $validated['tanggal'])
            ->where('status_verifikasi', PengajuanAbsensiGuru::STATUS_MENUNGGU)
            ->exists();

        if ($sudahMenunggu) {
            return back()
                ->withInput()
                ->withErrors(['tanggal' => 'Pengajuan untuk tanggal tersebut masih menunggu verifikasi Admin.']);
        }

        $buktiPath = null;
        if ($request->hasFile('bukti')) {
            $buktiPath = $request->file('bukti')->store('pengajuan_absensi_guru/bukti', 'local');
            if (! $buktiPath) {
                throw new \RuntimeException('Bukti pengajuan absensi gagal disimpan.');
            }
        }

        try {
            unset($validated['bukti']);

            PengajuanAbsensiGuru::create([
                ...$validated,
                'bukti_path' => $buktiPath,
                'bukti_nama' => $request->file('bukti')?->getClientOriginalName(),
                'user_id' => $request->user()->id,
                'guru_id' => $request->user()->guru_id,
                'status_verifikasi' => PengajuanAbsensiGuru::STATUS_MENUNGGU,
            ]);
        } catch (\Throwable $exception) {
            if ($buktiPath) {
                Storage::disk('local')->delete($buktiPath);
            }

            throw $exception;
        }

        return redirect()->route('guru.absensi_guru.pengajuan')
            ->with('success', 'Pengajuan absensi berhasil dikirim dan menunggu verifikasi Admin.');
    }

    public function bukti(Request $request, PengajuanAbsensiGuru $pengajuan)
    {
        abort_unless($pengajuan->user_id === $request->user()->id, 403);
        abort_unless($pengajuan->bukti_path && Storage::disk('local')->exists($pengajuan->bukti_path), 404);

        return Storage::disk('local')->download($pengajuan->bukti_path, $pengajuan->bukti_nama);
    }
}
