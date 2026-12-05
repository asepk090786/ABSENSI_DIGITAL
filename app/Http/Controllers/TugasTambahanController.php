<?php

namespace App\Http\Controllers;

use App\Models\TugasTambahan;
use App\Models\TenagaPendidikan;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Tugas Tambahan Controller
 * 
 * Mengelola tugas-tugas tambahan/ekstrakurikuler yang diberikan kepada tenaga pendidikan.
 */
class TugasTambahanController extends Controller
{
    public function index()
    {
        $query = TugasTambahan::with('tenagaPendidikan')->orderBy('created_at', 'desc');
        $user = auth()->user();
        if ($user->hasOnlyTenagaPendidikanRole()) {
            $tenagaPendidikanId = $user->tenaga_pendidikan_id;
            $query->where('tenaga_pendidikan_id', $tenagaPendidikanId);
        }

        $items = $query->paginate(20);
        return view('tugas_tambahan.index', compact('items'));
    }

    public function create()
    {
        $tenagaPendidikan = TenagaPendidikan::where('is_active', true)
            ->orderBy('nama')
            ->get();
        return view('tugas_tambahan.create', compact('tenagaPendidikan'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'tenaga_pendidikan_id' => 'required|exists:tenaga_pendidikan,id',
            'tugas' => 'required|string|max:255',
            'keterangan' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        $validated['is_active'] = $validated['is_active'] ?? true;

        TugasTambahan::create($validated);

        return redirect()->route('tugas_tambahan.index')
            ->with('success', 'Tugas tambahan berhasil ditambahkan');
    }

    public function show(TugasTambahan $tugasTambahan)
    {
        $this->ensureCanAccessTask($tugasTambahan);

        return view('tugas_tambahan.show', compact('tugasTambahan'));
    }

    public function edit(TugasTambahan $tugasTambahan)
    {
        $tenagaPendidikan = TenagaPendidikan::where('is_active', true)
            ->orderBy('nama')
            ->get();
        return view('tugas_tambahan.edit', compact('tugasTambahan', 'tenagaPendidikan'));
    }

    public function update(Request $request, TugasTambahan $tugasTambahan)
    {
        $validated = $request->validate([
            'tenaga_pendidikan_id' => 'required|exists:tenaga_pendidikan,id',
            'tugas' => 'required|string|max:255',
            'keterangan' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        $validated['is_active'] = $validated['is_active'] ?? true;

        $tugasTambahan->update($validated);

        return redirect()->route('tugas_tambahan.index')
            ->with('success', 'Tugas tambahan berhasil diperbarui');
    }

    public function destroy(TugasTambahan $tugasTambahan)
    {
        $tugasTambahan->delete();

        return redirect()->route('tugas_tambahan.index')
            ->with('success', 'Tugas tambahan berhasil dihapus');
    }

    private function ensureCanAccessTask(TugasTambahan $task): void
    {
        $user = auth()->user();
        if (
            $user->hasOnlyTenagaPendidikanRole()
            && (int) $task->tenaga_pendidikan_id !== (int) $user->tenaga_pendidikan_id
        ) {
            throw new HttpException(403, 'Unauthorized');
        }
    }
}
