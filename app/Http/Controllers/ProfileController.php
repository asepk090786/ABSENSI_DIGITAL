<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\Guru;
use App\Models\KepalaSekolah;
use App\Models\Siswa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    /**
     * Show the profile edit form
     */
    public function edit()
    {
        $roles = Role::orderBy('role_name')->get();
        $guru = Guru::orderBy('nama')->get();
        $kepala = KepalaSekolah::with('guru')->orderBy('nama')->get();
        $siswa = Siswa::orderBy('nama')->get();
        
        return view('profile.edit', [
            'user' => Auth::user(),
            'roles' => $roles,
            'guru' => $guru,
            'kepala' => $kepala,
            'siswa' => $siswa
        ]);
    }

    /**
     * Update the user's profile information
     */
    public function update(Request $request)
    {
        $user = Auth::user();

        $tenagaPendidikan = $user->tenagaPendidikan;
        $syncTenagaPendidikan = $user->hasAnyRole(['Tenaga Pendidikan', 'Kepala Tata Usaha'])
            && ! $user->hasAssignedRole('Admin')
            && $tenagaPendidikan;
        $rules = [
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'nip' => ['sometimes', 'nullable', 'string', 'max:50'],
            'email' => ['sometimes', 'nullable', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'jenis_kelamin' => ['sometimes', 'nullable', 'in:L,P'],
            'foto' => ['sometimes', 'nullable', 'image', 'mimes:jpeg,png,jpg', 'max:2048'],
            'foto_data' => ['sometimes', 'nullable', 'string'],
        ];

        if ($syncTenagaPendidikan) {
            $rules['nip'][] = Rule::unique('tenaga_pendidikan', 'nip')->ignore($tenagaPendidikan->id);
            $rules['email'][] = Rule::unique('tenaga_pendidikan', 'email')->ignore($tenagaPendidikan->id);
        }

        $validated = $request->validate($rules);

        $oldPhoto = $user->getRawOriginal('foto');
        $newPhoto = null;
        if ($request->hasFile('foto')) {
            $newPhoto = $request->file('foto')->store('user_photos', 'public');
            if (! $newPhoto) {
                throw new \RuntimeException('Gagal menyimpan foto profil.');
            }
        } elseif (! empty($validated['foto_data'])) {
            if (! preg_match('/^data:image\/(jpeg|png);base64,(.*)$/s', $validated['foto_data'], $matches)
                || ($decoded = base64_decode(str_replace(' ', '+', $matches[2]), true)) === false
                || strlen($decoded) > 2 * 1024 * 1024
                || ! ($image = @getimagesizefromstring($decoded))
                || $image['mime'] !== 'image/' . $matches[1]) {
                throw ValidationException::withMessages(['foto' => 'Foto harus berupa gambar JPG atau PNG dengan ukuran maksimal 2MB.']);
            }

            $newPhoto = 'user_photos/' . uniqid('profile_', true) . '.' . ($matches[1] === 'jpeg' ? 'jpg' : 'png');
            if (! Storage::disk('public')->put($newPhoto, $decoded)) {
                throw new \RuntimeException('Gagal menyimpan foto profil.');
            }
        }

        if ($newPhoto) {
            $user->foto = $newPhoto;
            if ($user->siswa_id) {
                $user->status_foto = 'menunggu';
            }
        }

        if ($request->has('name')) {
            $user->name = $validated['name'] ?? $user->name;
        }

        if ($request->has('nip')) {
            $user->nip = $validated['nip'] ?? null;
        }

        if ($request->has('email')) {
            $user->email = $validated['email'] ?? null;
        }

        if ($request->has('jenis_kelamin')) {
            $user->jenis_kelamin = $validated['jenis_kelamin'] ?? $user->jenis_kelamin;
        }

        $user->save();

        if ($newPhoto && $oldPhoto && $oldPhoto !== $newPhoto) {
            Storage::disk('public')->delete($oldPhoto);
        }

        if ($syncTenagaPendidikan) {
            $tenagaPendidikan->update([
                'nama' => $user->name,
                'nip' => $user->nip,
                'email' => $user->email,
                'jenis_kelamin' => $user->jenis_kelamin,
            ]);
        }

        return redirect()->route('profile.edit')->with('success', 'Profile berhasil diperbarui!');
    }

    /**
     * Show the usage guide
     */
    public function panduan()
    {
        $user = Auth::user();
        $roles = explode(',', $user->roles ?? '');
        
        return view('profile.panduan', [
            'user' => $user,
            'roles' => $roles,
        ]);
    }

    /**
     * Update the user's password
     */
    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'old_password' => ['required'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = Auth::user();

        if (!Hash::check($validated['old_password'], $user->password)) {
            return back()->withErrors(['old_password' => 'Password saat ini tidak sesuai.']);
        }

        $user->password = Hash::make($validated['password']);
        $user->save();

        return redirect()->route('profile.edit')->with('password_status', 'Password berhasil diubah!');
    }
}
