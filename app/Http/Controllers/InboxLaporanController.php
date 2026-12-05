<?php

namespace App\Http\Controllers;

use App\Models\LaporanGuruTidakHadir;
use App\Models\LaporanPelanggaranSiswa;

class InboxLaporanController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        abort_unless($user && $user->hasRole('Siswa') && $user->hasClassPosition() && $user->siswa, 403, 'Inbox hanya tersedia untuk siswa dengan jabatan kelas.');

        $laporanGuru = LaporanGuruTidakHadir::where('user_id', $user->id)
            ->latest('tanggal')
            ->latest('id')
            ->get();

        $laporanPelanggaran = LaporanPelanggaranSiswa::where('user_id', $user->id)
            ->latest('tanggal')
            ->latest('id')
            ->get();

        return view('inbox.index', [
            'laporanGuru' => $laporanGuru,
            'laporanPelanggaran' => $laporanPelanggaran,
        ]);
    }
}
