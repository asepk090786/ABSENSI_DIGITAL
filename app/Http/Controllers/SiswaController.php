<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\Siswa;
use App\Models\Kelas;
use App\Models\Role;
use App\Models\User;
use App\Exports\SiswaExport;
use App\Exports\SiswaTemplateExport;
use App\Imports\SiswaImport;

class SiswaController extends Controller
{
    private function ensureWaliKelasCanEditSiswa(Siswa $siswa): void
    {
        $user = auth()->user();

        if (! $user || ! $user->hasRole('Wali Kelas')) {
            return;
        }

        $guru = $user->guru;
        if (! $guru) {
            abort(403, 'Akses ditolak. Anda tidak terdaftar sebagai guru.');
        }

        $isKelasBinaan = Kelas::where('id', $siswa->kelas_id)
            ->where('wali_kelas_id', $guru->id)
            ->exists();

        if (! $isKelasBinaan) {
            abort(403, 'Akses ditolak. Anda hanya dapat mengubah data siswa di kelas binaan Anda.');
        }
    }

    private function ensureWaliKelasCanStoreSiswa(Request $request): void
    {
        $user = auth()->user();

        if (! $user || ! $user->hasRole('Wali Kelas')) {
            return;
        }

        $guru = $user->guru;
        if (! $guru) {
            abort(403, 'Akses ditolak. Anda tidak terdaftar sebagai guru.');
        }

        $kelasBinaan = Kelas::where('wali_kelas_id', $guru->id)->first();
        if (! $kelasBinaan) {
            abort(403, 'Akses ditolak. Anda tidak ditugaskan sebagai wali kelas.');
        }

        if ((int) $request->input('kelas_id') !== $kelasBinaan->id) {
            abort(403, 'Akses ditolak. Anda hanya dapat menambahkan siswa ke kelas binaan Anda.');
        }
    }

    private function canManageClassPositions(): bool
    {
        return auth()->check() && auth()->user()->hasAnyRole(['Admin', 'Wali Kelas']);
    }

    private function canManageClassPositionsForStudent(Siswa $siswa): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        if ($this->canManageClassPositions()) {
            return true;
        }

        $guru = $user->guru;
        if (! $guru) {
            return false;
        }

        return Kelas::where('id', $siswa->kelas_id)
            ->where('wali_kelas_id', $guru->id)
            ->exists();
    }

    public function index()
    {
        $reviewer = auth()->user();
        $reviewer->loadMissing(['role', 'roles']);
        $canReviewAllPhotos = $reviewer->hasAssignedRole('Admin');
        $photoReviewWaliGuruId = ! $canReviewAllPhotos && $reviewer->hasAssignedRole('Wali Kelas')
            ? $reviewer->guru_id
            : null;
        $items = Siswa::with(['user', 'kelas'])->orderBy('nama')->get();
        return view('siswa.index', compact('items', 'canReviewAllPhotos', 'photoReviewWaliGuruId'));
    }

    public function updateStatusFoto(Request $request, Siswa $siswa)
    {
        $reviewer = $request->user();
        abort_unless($reviewer->hasAssignedRole('Admin') || $reviewer->hasAssignedRole('Wali Kelas'), 403);

        if (! $reviewer->hasAssignedRole('Admin')) {
            abort_unless($reviewer->guru_id && Kelas::whereKey($siswa->kelas_id)
                ->where('wali_kelas_id', $reviewer->guru_id)->exists(), 403);
        }

        $validated = $request->validate([
            'status_foto' => 'required|in:layak,tidak_layak',
            'foto' => 'required|string',
            'status_sebelumnya' => 'nullable|in:menunggu,layak,tidak_layak',
        ]);

        $updated = User::where('siswa_id', $siswa->id)
            ->where('foto', $validated['foto'])
            ->where('status_foto', $validated['status_sebelumnya'] ?? 'menunggu')
            ->update(['status_foto' => $validated['status_foto']]);

        if (! $updated) {
            return back()->with('error', 'Foto atau status telah berubah. Muat ulang halaman sebelum menilai.');
        }

        return back()->with('success', 'Penilaian foto siswa berhasil disimpan.');
    }

    public function bulkUpdateStatusFoto(Request $request)
    {
        $reviewer = $request->user();
        $isAdmin = $reviewer->hasAssignedRole('Admin');
        abort_unless($isAdmin || $reviewer->hasAssignedRole('Wali Kelas'), 403);

        $validated = $request->validate([
            'status_foto' => 'required|in:layak,tidak_layak',
            'siswa' => 'required|array|min:1',
            'siswa.*.id' => 'required|integer|distinct',
            'siswa.*.foto' => 'required|string',
            'siswa.*.status_sebelumnya' => 'required|in:menunggu,layak,tidak_layak',
        ]);

        $selected = collect($validated['siswa'])->keyBy('id');

        DB::transaction(function () use ($selected, $validated, $reviewer, $isAdmin) {
            $students = Siswa::whereIn('id', $selected->keys())->lockForUpdate()->get();
            abort_if($students->count() !== $selected->count(), 409, 'Data siswa telah berubah. Muat ulang halaman.');

            if (! $isAdmin) {
                $classIds = $students->pluck('kelas_id')->filter()->unique();
                $classes = Kelas::whereIn('id', $classIds)->lockForUpdate()->get()->keyBy('id');
                abort_if(! $reviewer->guru_id || $students->contains(function ($student) use ($classes, $reviewer) {
                    return ! $student->kelas_id
                        || ! isset($classes[$student->kelas_id])
                        || $classes[$student->kelas_id]->wali_kelas_id != $reviewer->guru_id;
                }), 403, 'Anda hanya dapat menilai foto siswa di kelas binaan Anda.');
            }

            $accounts = User::whereIn('siswa_id', $selected->keys())->lockForUpdate()->get();
            abort_if($accounts->count() !== $selected->count()
                || $accounts->pluck('siswa_id')->unique()->count() !== $selected->count(), 409,
                'Akun siswa telah berubah. Muat ulang halaman.');

            foreach ($accounts as $account) {
                $snapshot = $selected[$account->siswa_id];
                abort_if($account->getRawOriginal('foto') !== $snapshot['foto']
                    || $account->status_foto !== $snapshot['status_sebelumnya'], 409,
                    'Foto atau status telah berubah. Muat ulang halaman sebelum menilai.');
            }

            User::whereIn('id', $accounts->modelKeys())->update(['status_foto' => $validated['status_foto']]);
        });

        return response()->json(['message' => 'Penilaian foto ' . $selected->count() . ' siswa berhasil disimpan.']);
    }

    public function create()
    {
        $kelasList = Kelas::orderBy('nama_kelas')->get();
        return view('siswa.create', compact('kelasList'));
    }

    public function store(Request $request)
    {
        $this->ensureWaliKelasCanStoreSiswa($request);

        $validated = $request->validate([
            'nis' => 'required|string|max:50|unique:siswa,nis',
            'nisn' => 'required|string|max:50|unique:siswa,nisn',
            'nama' => 'required|string|max:255',
            'jenis_kelamin' => 'required|in:L,P',
            'kelas_id' => 'required|exists:kelas,id',
            'email' => 'required|email|max:255|unique:users,email|unique:siswa,email',
            'username' => 'required|string|max:255|unique:users,username',
            'password' => 'required|string|min:6|confirmed',
            'jabatan_kelas' => 'nullable|in:ketua,wakil,sekretaris,bendahara',
        ]);

        $roleSiswa = Role::where('role_name', 'Siswa')->first();

        if (! $roleSiswa) {
            return redirect()->route('siswa.index')->with('error', 'Role Siswa belum tersedia.');
        }

        $siswaData = [
            'nis' => $validated['nis'],
            'nisn' => $validated['nisn'],
            'nama' => $validated['nama'],
            'jenis_kelamin' => $validated['jenis_kelamin'],
            'kelas_id' => $validated['kelas_id'],
            'email' => $validated['email'],
            'status_aktif' => true,
        ];

        if ($this->canManageClassPositions()) {
            $siswaData['jabatan_kelas'] = $validated['jabatan_kelas'] ?? null;
        }

        $siswa = Siswa::create($siswaData);

        User::create([
            'name' => $validated['nama'],
            'username' => $validated['username'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'jenis_kelamin' => $validated['jenis_kelamin'],
            'role_id' => $roleSiswa->id,
            'siswa_id' => $siswa->id,
            'is_active' => true,
        ]);

        return redirect()->route('siswa.index')->with('success', 'Data siswa dan akun berhasil ditambahkan.');
    }

    public function edit(Siswa $siswa)
    {
        $this->ensureWaliKelasCanEditSiswa($siswa);

        $kelasList = Kelas::orderBy('nama_kelas')->get();
        $canManageClassPositions = $this->canManageClassPositionsForStudent($siswa);
        $backRoute = $canManageClassPositions ? route('wali_kelas.siswa') : route('siswa.index');

        return view('siswa.edit', compact('siswa', 'kelasList', 'canManageClassPositions', 'backRoute'));
    }

    public function update(Request $request, Siswa $siswa)
    {
        $this->ensureWaliKelasCanEditSiswa($siswa);
        $redirectToWaliKelasSiswa = $this->canManageClassPositionsForStudent($siswa);

        $userId = $siswa->user->id ?? null;

        $validated = $request->validate([
            'nis' => 'required|string|max:50|unique:siswa,nis,' . $siswa->id,
            'nisn' => 'required|string|max:50|unique:siswa,nisn,' . $siswa->id,
            'nama' => 'required|string|max:255',
            'jenis_kelamin' => 'required|in:L,P',
            'kelas_id' => 'required|exists:kelas,id',
            'email' => 'required|email|max:255|unique:users,email,' . $userId . '|unique:siswa,email,' . $siswa->id,
            'username' => 'required|string|max:255|unique:users,username,' . $userId,
            'password' => 'nullable|string|min:6|confirmed',
            'jabatan_kelas' => 'nullable|in:ketua,wakil,sekretaris,bendahara',
            'foto' => 'sometimes|nullable|image|mimes:jpeg,png,jpg|max:2048',
        ]);

        $roleSiswa = Role::where('role_name', 'Siswa')->first();

        if (! $roleSiswa) {
            return redirect()->route('siswa.index')->with('error', 'Role Siswa belum tersedia.');
        }

        $siswaData = [
            'nis' => $validated['nis'],
            'nisn' => $validated['nisn'],
            'nama' => $validated['nama'],
            'jenis_kelamin' => $validated['jenis_kelamin'],
            'kelas_id' => $validated['kelas_id'],
            'email' => $validated['email'],
        ];

        if ($this->canManageClassPositionsForStudent($siswa)) {
            $siswaData['jabatan_kelas'] = $validated['jabatan_kelas'] ?? null;
        }

        $siswa->update($siswaData);

        $user = $siswa->user ?: User::where('siswa_id', $siswa->id)->first();

        $userData = [
            'name' => $validated['nama'],
            'username' => $validated['username'],
            'email' => $validated['email'],
            'jenis_kelamin' => $validated['jenis_kelamin'],
            'role_id' => $roleSiswa->id,
            'siswa_id' => $siswa->id,
        ];

        if (! empty($validated['password'])) {
            $userData['password'] = Hash::make($validated['password']);
        }

        if ($request->hasFile('foto')) {
            $oldPhoto = $user?->getRawOriginal('foto');
            $userData['foto'] = $request->file('foto')->store('user_photos', 'public');
            if (! $userData['foto']) {
                throw new \RuntimeException('Gagal menyimpan foto profil.');
            }
            if (! $user || $user->status_foto !== 'tidak_layak') {
                $userData['status_foto'] = 'menunggu';
            }
        }

        if ($user) {
            $user->update($userData);
        } else {
            $userData['password'] = $userData['password'] ?? Hash::make('password123');
            $userData['is_active'] = true;
            User::create($userData);
        }

        if (! empty($userData['foto']) && ! empty($oldPhoto) && $oldPhoto !== $userData['foto']) {
            Storage::disk('public')->delete($oldPhoto);
        }

        if ($redirectToWaliKelasSiswa) {
            return redirect()->route('wali_kelas.siswa')->with('success', 'Data siswa berhasil diperbarui.');
        }

        return redirect()->route('siswa.index')->with('success', 'Data siswa berhasil diperbarui.');
    }

    public function destroy(Siswa $siswa)
    {
        if ($siswa->user) {
            $siswa->user->delete();
        }

        $siswa->delete();

        return redirect()->route('siswa.index')->with('success', 'Data siswa berhasil dihapus.');
    }

    /**
     * Delete multiple siswa at once
     */
    public function bulkDelete(Request $request)
    {
        $validated = $request->validate([
            'siswa_ids' => 'required|array',
            'siswa_ids.*' => 'required|integer|exists:siswa,id'
        ]);

        try {
            $count = 0;
            foreach ($validated['siswa_ids'] as $id) {
                $siswa = Siswa::find($id);
                if (! $siswa) continue;

                // Check permissions for Wali Kelas
                $this->ensureWaliKelasCanEditSiswa($siswa);

                if ($siswa->user) {
                    $siswa->user->delete();
                }
                $siswa->delete();
                $count++;
            }

            if ($request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => "Berhasil menghapus {$count} data siswa.",
                    'count' => $count
                ]);
            }

            return redirect()->route('siswa.index')->with('success', "Berhasil menghapus {$count} data siswa.");
        } catch (\Exception $e) {
            if ($request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Gagal menghapus data siswa: ' . $e->getMessage()
                ], 500);
            }
            return redirect()->route('siswa.index')->with('error', 'Gagal menghapus data siswa: ' . $e->getMessage());
        }
    }

    public function export()
    {
        return Excel::download(new SiswaExport, 'data_siswa_' . date('Ymd_His') . '.xlsx');
    }

    public function templateDownload()
    {
        return Excel::download(new SiswaTemplateExport, 'template_import_siswa.xlsx');
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|mimes:xlsx,xls|max:2048',
        ]);

        try {
            $import = new SiswaImport();
            Excel::import($import, $request->file('file'));

            $errors = $import->getErrors();

            if (count($errors) > 0) {
                return redirect()->route('siswa.index')
                    ->with('warning', 'Import selesai dengan beberapa error.')
                    ->with('import_errors', $errors);
            }

            return redirect()->route('siswa.index')->with('success', 'Data siswa berhasil diimport.');
        } catch (\Exception $e) {
            return redirect()->route('siswa.index')->with('error', 'Gagal import: ' . $e->getMessage());
        }
    }
}
