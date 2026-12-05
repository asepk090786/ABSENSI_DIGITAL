<?php

namespace App\Http\Controllers;

use App\Models\KataTerlarang;
use Illuminate\Http\Request;

class KataTerlarangController extends Controller
{
    public function index()
    {
        return view('setting.kata_terlarang', [
            'daftar' => KataTerlarang::query()->orderBy('kata')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'kata' => ['required', 'string', 'max:5000'],
        ]);

        $baru = collect(preg_split('/[\r\n,]+/', $validated['kata']))
            ->map(fn (string $item) => mb_strtolower(trim($item)))
            ->filter()
            ->unique()
            ->values();

        if ($baru->isEmpty()) {
            return back()->withInput()->withErrors(['kata' => 'Isi minimal satu kata.']);
        }

        if ($baru->contains(fn (string $item) => mb_strlen($item) > 100)) {
            return back()->withInput()->withErrors(['kata' => 'Setiap kata maksimal 100 karakter.']);
        }

        $sudahAda = KataTerlarang::query()->whereIn('kata', $baru)->pluck('kata');

        $tersimpan = 0;
        foreach ($baru->diff($sudahAda) as $kata) {
            KataTerlarang::create(['kata' => $kata]);
            $tersimpan++;
        }

        $pesan = "{$tersimpan} kata terlarang berhasil ditambahkan.";
        if ($sudahAda->isNotEmpty()) {
            $pesan .= ' Dilewati (sudah ada): ' . $sudahAda->implode(', ') . '.';
        }

        return redirect()->route('setting.kata_terlarang')->with('success', $pesan);
    }

    public function destroy(KataTerlarang $kataTerlarang)
    {
        $kataTerlarang->delete();

        return redirect()->route('setting.kata_terlarang')->with('success', 'Kata terlarang berhasil dihapus.');
    }
}
