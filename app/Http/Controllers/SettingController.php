<?php

namespace App\Http\Controllers;

use App\Models\TahunAjaran;
use App\Models\Semester;
use App\Models\Sekolah;
use App\Models\ApiKey;
use App\Models\CbtSsoTicket;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Services\BackupService;
use App\Services\ProfilePhotoBackupService;
use App\Services\SettingsManager;
use App\Services\IntegrationSettings;
use App\Services\AppVersionService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Process\Process;

class SettingController extends Controller
{
    public function index()
    {
        $tahuns = TahunAjaran::all();
        $active_tahun = TahunAjaran::where('is_active', 1)->first();
        $active_semester = $active_tahun ? Semester::where('tahun_ajaran_id', $active_tahun->id)->where('is_active', 1)->first() : null;
        $sekolah = Sekolah::first();

        return view('setting.index', compact('tahuns', 'active_tahun', 'active_semester', 'sekolah'));
    }

    public function api()
    {
        return view('setting.api', [
            'masterDataEndpoint' => url('/api/master-data'),
            'apiKeys' => ApiKey::query()->with('generatedBy:id,name')->latest()->get(),
        ]);
    }

    public function generateApiKey(Request $request)
    {
        $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        $plainKey = 'abs_' . Str::random(64);
        ApiKey::create([
            'name' => $request->input('name') ?: 'Master Data',
            'key_prefix' => substr($plainKey, 0, 12),
            'key_hash' => hash('sha256', $plainKey),
            'encrypted_key' => Crypt::encryptString($plainKey),
            'generated_by' => $request->user()->id,
        ]);

        return redirect()->route('setting.api')->with('generated_api_key', $plainKey);
    }

    public function revokeApiKey(ApiKey $apiKey)
    {
        $apiKey->update(['revoked_at' => now()]);

        return redirect()->route('setting.api')->with('success', 'API key berhasil dicabut.');
    }

    public function showApiKey(ApiKey $apiKey)
    {
        return view('setting.api-show', compact('apiKey'));
    }

    public function editApiKey(ApiKey $apiKey)
    {
        return view('setting.api-edit', compact('apiKey'));
    }

    public function updateApiKey(Request $request, ApiKey $apiKey)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $apiKey->update($validated);

        return redirect()->route('setting.api')->with('success', 'Nama API key berhasil diperbarui.');
    }

    public function deleteApiKey(ApiKey $apiKey)
    {
        $apiKey->delete();

        return redirect()->route('setting.api')->with('success', 'API key berhasil dihapus.');
    }

    public function absensi(SettingsManager $settings)
    {
        return view('setting.pengaturan', [
            'absensiSettings' => [
                'allow_edit_past_for_guru' => (bool) $settings->get('attendance.allow_edit_past_for_guru', false),
                'allow_edit_past_for_siswa_officer' => (bool) $settings->get('attendance.allow_edit_past_for_siswa_officer', false),
                'verification_enabled' => (bool) $settings->get('attendance.verification_enabled', true),
                'verification_timeout_seconds' => (int) $settings->get('attendance.verification_timeout_seconds', 300),
                'block_past_dates_for_guru_piket' => (bool) $settings->get('attendance.block_past_dates_for_guru_piket', false),
            ],
            'menuVisibility' => $settings->get('menu_visibility', [
                'guru' => [],
                'siswa' => [],
            ]),
            'standardGuruMenus' => [
                'akademik_jadwal_kbm',
                'akademik_jadwal_piket',
                'akademik_pengaturan_jam',
                'akademik_pengembangan_diri',
                'akademik_beban_kerja_guru',
                'akademik_sk_tugas',
                'akademik_komponen_penilaian',
                'akademik_mata_pelajaran',
                'akademik_modul_ajar',
                'akademik_editor_modul',
                'akademik_tool',
                'kartu_login',
                'pembelajaran_absensi',
                'pembelajaran_agenda_kelas',
                'pembelajaran_agenda_guru',
                'pembelajaran_nilai',
                'pembelajaran_rekap_nilai',
                'pembelajaran_materi',
                'pembelajaran_pembina_ekskul',
                'piket_kbm_absensi_guru',
                'piket_kbm_absensi_siswa',
                'piket_kbm_pelanggaran',
                'wali_kelas_dashboard',
                'wali_kelas_data_siswa',
                'wali_kelas_absensi_kelas',
                'wali_kelas_laporan_guru',
                'wali_kelas_nilai_siswa',
                'wali_kelas_rekap_nilai',
                'guru_bk',
            ],
            'standardSiswaMenus' => [
                'pembelajaran_materi',
                'kartu_login',
            ],
        ]);
    }

    public function updateAbsensi(Request $request)
    {
        $validated = $request->validate([
            'allow_edit_past_for_guru' => 'nullable|boolean',
            'allow_edit_past_for_siswa_officer' => 'nullable|boolean',
            'verification_enabled' => 'nullable|boolean',
            'verification_timeout_seconds' => 'nullable|integer|min:10|max:3600',
        ]);

        $settings = new SettingsManager();
        $settings->set('attendance.allow_edit_past_for_guru', (bool) ($validated['allow_edit_past_for_guru'] ?? false));
        $settings->set('attendance.allow_edit_past_for_siswa_officer', (bool) ($validated['allow_edit_past_for_siswa_officer'] ?? false));
        $settings->set('attendance.verification_enabled', (bool) ($validated['verification_enabled'] ?? true));
        $settings->set('attendance.verification_timeout_seconds', (int) ($validated['verification_timeout_seconds'] ?? 300));

        return redirect()->route('setting.absensi')->with('success', 'Pengaturan absensi disimpan.');
    }

    public function updateGuruPiketAttendance(Request $request, SettingsManager $settings)
    {
        abort_unless($request->user()->hasRole('Admin'), 403);

        $validated = $request->validate([
            'block_past_dates_for_guru_piket' => 'nullable|boolean',
        ]);

        $settings->set(
            'attendance.block_past_dates_for_guru_piket',
            (bool) ($validated['block_past_dates_for_guru_piket'] ?? false)
        );

        return redirect()
            ->route('setting.absensi', ['tab' => 'guru-piket'])
            ->with('success', 'Pengaturan absensi Guru Piket disimpan.');
    }

    public function agenda()
    {
        $settings = new SettingsManager();

        return view('setting.pengaturan', [
            'agendaSettings' => [
                'allow_edit_past_for_guru' => (bool) $settings->get('agenda.allow_edit_past_for_guru', false),
                'allow_edit_past_for_siswa_officer' => (bool) $settings->get('agenda.allow_edit_past_for_siswa_officer', false),
            ],
            'menuVisibility' => $settings->get('menu_visibility', [
                'guru' => [],
                'siswa' => [],
            ]),
            'standardGuruMenus' => [
                'akademik_jadwal_kbm',
                'akademik_jadwal_piket',
                'akademik_pengaturan_jam',
                'akademik_pengembangan_diri',
                'akademik_beban_kerja_guru',
                'akademik_sk_tugas',
                'akademik_komponen_penilaian',
                'akademik_mata_pelajaran',
                'akademik_modul_ajar',
                'akademik_editor_modul',
                'akademik_tool',
                'kartu_login',
                'pembelajaran_absensi',
                'pembelajaran_agenda_kelas',
                'pembelajaran_agenda_guru',
                'pembelajaran_nilai',
                'pembelajaran_rekap_nilai',
                'pembelajaran_materi',
                'pembelajaran_pembina_ekskul',
                'piket_kbm_absensi_guru',
                'piket_kbm_absensi_siswa',
                'piket_kbm_pelanggaran',
                'wali_kelas_dashboard',
                'wali_kelas_data_siswa',
                'wali_kelas_absensi_kelas',
                'wali_kelas_laporan_guru',
                'wali_kelas_nilai_siswa',
                'wali_kelas_rekap_nilai',
                'guru_bk',
            ],
            'standardSiswaMenus' => [
                'pembelajaran_materi',
                'kartu_login',
            ],
        ]);
    }

    public function updateAgenda(Request $request)
    {
        $validated = $request->validate([
            'allow_edit_past_for_guru' => 'nullable|boolean',
            'allow_edit_past_for_siswa_officer' => 'nullable|boolean',
        ]);

        $settings = new SettingsManager();
        $settings->set('agenda.allow_edit_past_for_guru', (bool) ($validated['allow_edit_past_for_guru'] ?? false));
        $settings->set('agenda.allow_edit_past_for_siswa_officer', (bool) ($validated['allow_edit_past_for_siswa_officer'] ?? false));

        return redirect()->route('setting.agenda')->with('success', 'Pengaturan agenda disimpan.');
    }

    public function guruPiketPopup(SettingsManager $settings)
    {
        return view('setting.pengaturan', [
            'guruPiketPopupSettings' => [
                'title' => $settings->get('guru_piket_popup.title', 'Tugas Piket Hari Ini'),
                'content' => $settings->get(
                    'guru_piket_popup.content',
                    'Anda mendapatkan tugas piket hari ini. Silakan melaksanakan tugas sesuai jadwal dan ketentuan sekolah.'
                ),
            ],
        ]);
    }

    public function updateGuruPiketPopup(
        Request $request,
        SettingsManager $settings,
        \App\Services\GuruPiketPopupService $guruPiketPopupService
    )
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'content' => ['required', 'string', 'max:30000'],
        ]);

        $settings->set('guru_piket_popup.title', trim($validated['title']));
        $settings->set(
            'guru_piket_popup.content',
            $guruPiketPopupService->sanitizeContent($validated['content'])
        );

        return redirect()->route('setting.guru_piket_popup')->with('success', 'Konten popup Guru Piket disimpan.');
    }

    public function editor()
    {
        $settings = new SettingsManager();

        return view('setting.pengaturan', [
            'editorSettings' => [
                'collabora_enabled' => (bool) $settings->get('collabora.enabled', true),
                'collabora_require_wopi_token' => (bool) $settings->get('collabora.require_wopi_token', true),
                'collabora_url' => (string) $settings->get('collabora.url', config('services.collabora.url')),
                'collabora_wopi_host' => (string) $settings->get('collabora.wopi_host', config('services.collabora.wopi_host')),
            ],
        ]);
    }

    public function updateEditor(Request $request)
    {
        $validated = $request->validate([
            'collabora_enabled' => 'nullable|boolean',
            'collabora_require_wopi_token' => 'nullable|boolean',
            'collabora_url' => 'required|string|url',
            'collabora_wopi_host' => 'required|string|url',
        ]);

        $settings = new SettingsManager();
        $settings->set('collabora.enabled', (bool) ($validated['collabora_enabled'] ?? false));
        $settings->set('collabora.require_wopi_token', (bool) ($validated['collabora_require_wopi_token'] ?? false));
        $settings->set('collabora.url', trim($validated['collabora_url']));
        $settings->set('collabora.wopi_host', trim($validated['collabora_wopi_host']));

        return redirect()->route('setting.editor')->with('success', 'Pengaturan editor modul disimpan.');
    }

    public function menu(SettingsManager $settings, IntegrationSettings $integrationSettings)
    {
        $menuVisibility = $settings->get('menu_visibility', [
            'guru' => [],
            'siswa' => [],
        ]);

        $standardGuruMenus = [
            'akademik_jadwal_kbm',
            'akademik_jadwal_piket',
            'akademik_pengaturan_jam',
            'akademik_pengembangan_diri',
            'akademik_beban_kerja_guru',
            'akademik_sk_tugas',
            'akademik_komponen_penilaian',
            'akademik_mata_pelajaran',
            'akademik_modul_ajar',
            'akademik_editor_modul',
            'akademik_tool',
            'kartu_login',
            'integrations_erapor_sso',
            'integrations_cbt_sso',
            'pembelajaran_absensi',
            'pembelajaran_agenda_kelas',
            'pembelajaran_agenda_guru',
            'pembelajaran_nilai',
            'pembelajaran_rekap_nilai',
            'pembelajaran_materi',
            'pembelajaran_pembina_ekskul',
            'piket_kbm_absensi_guru',
            'piket_kbm_absensi_siswa',
            'piket_kbm_pelanggaran',
        ];

        $standardSiswaMenus = [
            'pembelajaran_materi',
            'kartu_login',
            'integrations_erapor_sso',
            'integrations_cbt_sso',
        ];

        return view('setting.pengaturan', [
            'absensiSettings' => [
                'allow_edit_past_for_guru' => (bool) $settings->get('attendance.allow_edit_past_for_guru', false),
                'allow_edit_past_for_siswa_officer' => (bool) $settings->get('attendance.allow_edit_past_for_siswa_officer', false),
                'verification_timeout_seconds' => (int) $settings->get('attendance.verification_timeout_seconds', 300),
            ],
            'menuVisibility' => $menuVisibility,
            'standardGuruMenus' => $standardGuruMenus,
            'standardSiswaMenus' => $standardSiswaMenus,
            'cbtSsoEnabled' => (bool) $settings->get('integrations.cbt_sso.enabled', false),
            'canManageCbtSso' => auth()->user()?->hasRole('Admin') ?? false,
            'cbtMasterDataDryRunUrl' => $this->cbtMasterDataDryRunUrl($integrationSettings),
        ]);
    }

    private function cbtMasterDataDryRunUrl(IntegrationSettings $integrationSettings): ?string
    {
        $startUrl = (string) $integrationSettings->get('cbt_sso_start_url');
        $parts = parse_url($startUrl);

        if (
            ! $parts
            || ($parts['scheme'] ?? '') !== 'https'
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            return null;
        }

        $authority = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');

        return 'https://' . $authority . '/sso/master-data/dry-run';
    }

    public function updateMenu(Request $request)
    {
        $validated = $request->validate([
            'guru_menus' => 'nullable|array',
            'guru_menus.*' => 'string',
            'siswa_menus' => 'nullable|array',
            'siswa_menus.*' => 'string',
        ]);

        $settings = app(SettingsManager::class);
        $settings->set('menu_visibility.guru', $validated['guru_menus'] ?? []);
        $settings->set('menu_visibility.siswa', $validated['siswa_menus'] ?? []);

        return redirect()->route('setting.menu')->with('success', 'Pengaturan menu disimpan.');
    }

    public function updateCbtSso(Request $request, SettingsManager $settings, IntegrationSettings $integrationSettings)
    {
        $validated = $request->validate([
            'cbt_sso_enabled' => ['required', 'boolean'],
        ]);

        if ((bool) $validated['cbt_sso_enabled']) {
            $startUrl = (string) $integrationSettings->get('cbt_sso_start_url');
            $start = parse_url($startUrl);
            if (
                ! $start
                || ($start['scheme'] ?? '') !== 'https'
                || empty($start['host'])
                || ! empty($start['query'])
                || ! empty($start['fragment'])
            ) {
                return back()
                    ->withErrors(['cbt_sso_enabled' => 'Konfigurasikan URL HTTPS Garuda CBT terlebih dahulu.'])
                    ->withInput();
            }
        }

        $settings->set('integrations.cbt_sso.enabled', (bool) $validated['cbt_sso_enabled']);

        return redirect()->route('setting.menu')->with('success', 'Pengaturan login CBT disimpan.');
    }

    public function tahunAjaran()
    {
        $tahuns = TahunAjaran::all();
        return view('setting.tahun_ajaran', compact('tahuns'));
    }

    public function createTahunAjaran()
    {
        return view('setting.tahun_ajaran_create');
    }

    public function showTahunAjaran(TahunAjaran $tahunAjaran)
    {
        $semesters = $tahunAjaran->semesters()->get();
        return view('setting.tahun_ajaran_show', compact('tahunAjaran','semesters'));
    }

    public function editTahunAjaran(TahunAjaran $tahunAjaran)
    {
        return view('setting.tahun_ajaran_edit', compact('tahunAjaran'));
    }

    public function storeTahunAjaran(Request $request)
    {
        $data = $request->validate([
            'nama_tahun' => 'required|string|unique:tahun_ajaran,nama_tahun',
        ]);

        TahunAjaran::create($data);
        return redirect()->route('setting.tahun_ajaran')->with('success', 'Tahun ajaran ditambahkan');
    }

    public function updateTahunAjaran(Request $request, TahunAjaran $tahunAjaran)
    {
        $data = $request->validate([
            'nama_tahun' => 'required|string|unique:tahun_ajaran,nama_tahun,' . $tahunAjaran->id,
        ]);

        $tahunAjaran->update($data);
        return redirect()->route('setting.tahun_ajaran')->with('success', 'Tahun ajaran diperbarui');
    }

    public function activateTahunAjaran(TahunAjaran $tahunAjaran)
    {
        DB::table('tahun_ajaran')->update(['is_active' => 0]);
        $tahunAjaran->update(['is_active' => 1]);

        // Ensure semester state stays consistent when switching active year.
        DB::table('semester')
            ->where('tahun_ajaran_id', '!=', $tahunAjaran->id)
            ->update(['is_active' => 0]);

        return back()->with('success', 'Tahun ajaran ' . $tahunAjaran->nama_tahun . ' diaktifkan');
    }

    public function deactivateTahunAjaran(TahunAjaran $tahunAjaran)
    {
        $tahunAjaran->update(['is_active' => 0]);
        return back()->with('success', 'Tahun ajaran dinonaktifkan');
    }

    public function destroyTahunAjaran(TahunAjaran $tahunAjaran)
    {
        try {
            $tahunAjaran->delete();
            return redirect()->route('setting.tahun_ajaran')->with('success', 'Tahun ajaran dihapus');
        } catch (\Throwable $e) {
            return back()->withErrors('Tidak dapat menghapus: masih ada data terkait.');
        }
    }

    public function semester()
    {
        $active_tahun = TahunAjaran::where('is_active', 1)->first();
        $semesters = $active_tahun ? Semester::where('tahun_ajaran_id', $active_tahun->id)->get() : [];

        return view('setting.semester', compact('semesters', 'active_tahun'));
    }

    public function createSemester()
    {
        $active_tahun = TahunAjaran::where('is_active', 1)->first();

        if (! $active_tahun) {
            return back()->withErrors('Pilih tahun ajaran aktif dulu');
        }

        return view('setting.semester_create', compact('active_tahun'));
    }

    public function storeSemester(Request $request)
    {
        $data = $request->validate([
            'tahun_ajaran_id' => 'required|integer|exists:tahun_ajaran,id',
            'nama_semester' => 'required|string|in:Semester 1 (Ganjil),Semester 2 (Genap)',
            'tanggal_mulai' => 'nullable|date_format:Y-m-d',
        ]);

        $exists = Semester::where('tahun_ajaran_id', $data['tahun_ajaran_id'])
            ->where('nama_semester', $data['nama_semester'])
            ->exists();
        if ($exists) {
            return back()->withErrors('Semester sudah ada untuk tahun ajaran ini');
        }

        Semester::create($data);
        return redirect()->route('setting.semester')->with('success', 'Semester ditambahkan');
    }

    public function activateSemester(Semester $semester)
    {
        DB::table('semester')->where('tahun_ajaran_id', $semester->tahun_ajaran_id)->update(['is_active' => 0]);
        $semester->update(['is_active' => 1]);

        return back()->with('success', 'Semester ' . $semester->nama_semester . ' diaktifkan');
    }

    public function showSemester(Semester $semester)
    {
        return view('setting.semester_show', compact('semester'));
    }

    public function editSemester(Semester $semester)
    {
        $active_tahun = TahunAjaran::find($semester->tahun_ajaran_id);
        return view('setting.semester_edit', compact('semester','active_tahun'));
    }

    public function updateSemester(Request $request, Semester $semester)
    {
        $data = $request->validate([
            'nama_semester' => 'required|string|in:Semester 1 (Ganjil),Semester 2 (Genap)',
            'tanggal_mulai' => 'nullable|date_format:Y-m-d',
        ]);

        $exists = Semester::where('tahun_ajaran_id', $semester->tahun_ajaran_id)
            ->where('nama_semester', $data['nama_semester'])
            ->where('id', '!=', $semester->id)
            ->exists();
        if ($exists) {
            return back()->withErrors('Semester sudah ada untuk tahun ajaran ini');
        }

        $semester->update($data);
        return redirect()->route('setting.semester')->with('success','Semester diperbarui');
    }

    public function deactivateSemester(Semester $semester)
    {
        $semester->update(['is_active' => 0]);
        return back()->with('success','Semester dinonaktifkan');
    }

    public function destroySemester(Semester $semester)
    {
        try {
            $semester->delete();
            return redirect()->route('setting.semester')->with('success','Semester dihapus');
        } catch (\Throwable $e) {
            return back()->withErrors('Tidak dapat menghapus: masih ada data terkait.');
        }
    }

    public function updateJadwalVisibility(Request $request)
    {
        $validated = $request->validate([
            'tampilkan_jadwal_guru' => 'required|boolean',
            'tampilkan_jadwal_siswa' => 'required|boolean',
            'tampilkan_nama_wali_kelas_guru' => 'required|boolean',
            'tampilkan_nama_wali_kelas_siswa' => 'required|boolean',
            'jadwal_maintenance_message' => 'nullable|string',
            'wali_kelas_hidden_message' => 'nullable|string',
        ]);

        $sekolah = Sekolah::first();
        if (! $sekolah) {
            $sekolah = new Sekolah();
            $sekolah->nama_sekolah = config('app.name', 'SEKOLAH');
            $sekolah->alamat = '-';
            $sekolah->kota = '-';
            $sekolah->provinsi = '-';
        }

        $sekolah->tampilkan_jadwal_guru = $validated['tampilkan_jadwal_guru'];
        $sekolah->tampilkan_jadwal_siswa = $validated['tampilkan_jadwal_siswa'];
        $sekolah->tampilkan_nama_wali_kelas_guru = $validated['tampilkan_nama_wali_kelas_guru'];
        $sekolah->tampilkan_nama_wali_kelas_siswa = $validated['tampilkan_nama_wali_kelas_siswa'];
        $sekolah->tampilkan_jadwal = $validated['tampilkan_jadwal_guru'] || $validated['tampilkan_jadwal_siswa'];
        $sekolah->tampilkan_nama_wali_kelas = $validated['tampilkan_nama_wali_kelas_guru'] || $validated['tampilkan_nama_wali_kelas_siswa'];

        // Sanitasi sederhana untuk menghindari script injection
        $rawMessage = $validated['jadwal_maintenance_message'] ?? null;
        if ($rawMessage) {
            // Hapus tag <script> dan <iframe> beserta isinya
            $msg = preg_replace('#<script(.*?)>(.*?)</script>#is', '', $rawMessage);
            $msg = preg_replace('#<iframe(.*?)>(.*?)</iframe>#is', '', $msg);

            // Hapus atribut event handler seperti onclick, onerror, dsb.
            $msg = preg_replace('/\s+on[a-zA-Z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $msg);

            // Hapus href/src yang menggunakan javascript:
            $msg = preg_replace_callback('/(href|src)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', function($m) {
                $attr = $m[0];
                // ambil value
                $parts = explode('=', $attr, 2);
                if (count($parts) < 2) return '';
                $name = $parts[0];
                $val = trim($parts[1]);
                $valUnquoted = trim($val, " \t\n\r\0\x0B\'\"");
                if (preg_match('/^javascript:/i', $valUnquoted)) {
                    return '';
                }
                return ' ' . $name . '=' . $val;
            }, $msg);

            // Trim panjang konten untuk keamanan
            $msg = substr($msg, 0, 2000);
            $sekolah->jadwal_maintenance_message = $msg;
        } else {
            $sekolah->jadwal_maintenance_message = null;
        }

        $rawHiddenMessage = $validated['wali_kelas_hidden_message'] ?? null;
        if ($rawHiddenMessage) {
            $hiddenMsg = preg_replace('#<script(.*?)>(.*?)</script>#is', '', $rawHiddenMessage);
            $hiddenMsg = preg_replace('#<iframe(.*?)>(.*?)</iframe>#is', '', $hiddenMsg);
            $hiddenMsg = preg_replace('/\s+on[a-zA-Z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $hiddenMsg);
            $hiddenMsg = preg_replace_callback('/(href|src)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', function($m) {
                $attr = $m[0];
                $parts = explode('=', $attr, 2);
                if (count($parts) < 2) return '';
                $name = $parts[0];
                $val = trim($parts[1]);
                $valUnquoted = trim($val, " \t\n\r\0\x0B\'\"");
                if (preg_match('/^javascript:/i', $valUnquoted)) {
                    return '';
                }
                return ' ' . $name . '=' . $val;
            }, $hiddenMsg);
            $hiddenMsg = substr($hiddenMsg, 0, 2000);
            $sekolah->wali_kelas_hidden_message = $hiddenMsg;
        } else {
            $sekolah->wali_kelas_hidden_message = null;
        }

        $sekolah->save();

        return back()->with('success', 'Pengaturan tampilan jadwal berhasil disimpan.');
    }

    public function header()
    {
        $sekolah = \App\Models\Sekolah::first();
        return view('setting.header', compact('sekolah'));
    }

    public function bumpVersionFromGit(Request $request)
    {
        $versionService = new AppVersionService();
        $result = $versionService->syncFromGit('manual_sync', $request->input('notes'));

        return back()->with('success', 'Versi SIMADIS dinaikkan menjadi ' . $result['version'] . ' dan keterangan update disimpan.');
    }

    // About: server specifications & installed library/plugin status
    public function about()
    {
        $server = $this->collectServerSpecs();
        $phpLibraries = $this->collectComposerLibraries();
        $jsLibraries = $this->collectNpmLibraries();
        $appInfo = $this->collectAppInfo();

        return view('setting.about', compact('server', 'phpLibraries', 'jsLibraries', 'appInfo'));
    }

    public function checkForUpdates()
    {
        $status = $this->checkRemoteUpdateStatus();

        return back()
            ->with($status['has_update'] ? 'success' : 'info', $status['message'])
            ->with('update_status', $status);
    }

    public function applyUpdate()
    {
        $process = new Process(['git', 'fetch', '--all', '--tags'], base_path(), null, null, 300);
        try {
            $process->run();
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal mengambil data remote GitHub: ' . $e->getMessage());
        }

        $fetchOutput = trim($process->getOutput() ?: $process->getErrorOutput());
        if (! $process->isSuccessful()) {
            return back()->with('error', 'Gagal mengambil data remote GitHub: ' . Str::limit($fetchOutput ?: 'Tidak ada output dari Git.', 1000));
        }

        $branch = $this->getRemoteBranchName(base_path());
        $pullProcess = new Process(['git', 'pull', '--ff-only', 'origin', $branch], base_path(), null, null, 300);
        try {
            $pullProcess->run();
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal menjalankan update: ' . $e->getMessage());
        }

        $output = trim($pullProcess->getOutput() ?: $pullProcess->getErrorOutput());
        $success = $pullProcess->isSuccessful();
        $message = $success
            ? 'Update berhasil dijalankan. ' . ($output ? Str::limit($output, 1000) : 'Repository sudah sesuai dengan versi terbaru.')
            : 'Update gagal: ' . Str::limit($output ?: 'Tidak ada output dari Git.', 1000);

        if ($success) {
            $versionService = new AppVersionService();
            $versionService->syncFromGit('github_update', 'Update diterapkan dari GitHub');
        }

        return back()->with($success ? 'success' : 'error', $message);
    }

    // Runs the OS-appropriate install command to sync missing dependencies (composer/npm)
    public function installLibrary(Request $request, string $type)
    {
        abort_unless(in_array($type, ['composer', 'npm'], true), 404);

        $isWindows = PHP_OS_FAMILY === 'Windows';

        if ($type === 'composer') {
            $command = [$isWindows ? 'composer.bat' : 'composer', 'install', '--no-interaction', '--no-ansi', '--prefer-dist'];
        } else {
            $command = [$isWindows ? 'npm.cmd' : 'npm', 'install', '--no-audit', '--no-fund'];
        }

        $process = new Process($command, base_path(), null, null, 300);

        try {
            $process->run();
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal menjalankan proses instalasi: ' . $e->getMessage());
        }

        if (!$process->isSuccessful()) {
            $output = trim($process->getErrorOutput() ?: $process->getOutput());
            return back()->with('error', 'Instalasi ' . strtoupper($type) . ' gagal: ' . Str::limit($output, 1000));
        }

        return back()->with('success', 'Dependencies ' . strtoupper($type) . ' berhasil diinstal.');
    }

    private function collectAppInfo(): array
    {
        $status = session('update_status') ?: $this->checkRemoteUpdateStatus();

        $versionService = new AppVersionService();
        $versionInfo = $versionService->getVersionInfo();

        return [
            'name' => 'SIMADIS',
            'description' => 'Sistem Informasi Manajemen Absensi Digital untuk sekolah, yang membantu pengelolaan absensi, jadwal, data siswa, guru, dan pelaporan secara terintegrasi.',
            'logo' => asset('images/icon_simadisnew.png'),
            'version' => $versionInfo['version'],
            'repository' => env('APP_REPOSITORY_URL', 'https://github.com/asepk090786/ABSENSI_DIGITAL'),
            'current_commit' => $status['current_commit'] ?? '-',
            'remote_commit' => $status['remote_commit'] ?? '-',
            'update_available' => (bool) ($status['has_update'] ?? false),
            'update_message' => $status['message'] ?? 'Belum ada informasi update.',
            'history' => $versionInfo['history'],
            'whats_new' => $versionInfo['whats_new'] ?? [],
        ];
    }

    private function checkRemoteUpdateStatus(): array
    {
        $repoPath = base_path();

        if (! is_dir($repoPath . '/.git')) {
            return [
                'has_update' => false,
                'current_commit' => '-',
                'remote_commit' => '-',
                'message' => 'Repository Git tidak ditemukan di direktori aplikasi.',
            ];
        }

        $currentCommit = $this->runGitCommand(['git', 'rev-parse', '--short', 'HEAD'], $repoPath);
        $branch = $this->getRemoteBranchName($repoPath);
        $remoteOutput = $this->runGitCommand(['git', 'ls-remote', '--heads', 'origin', $branch], $repoPath);
        $remoteCommit = null;

        if ($remoteOutput) {
            preg_match('/^([0-9a-f]+)/', trim($remoteOutput), $matches);
            $remoteCommit = $matches[1] ?? null;
            $remoteCommit = $remoteCommit ? substr($remoteCommit, 0, 7) : null;
        }

        $versionService = new AppVersionService();
        $localVersionInfo = $versionService->getVersionInfo();
        $remoteVersionInfo = $this->getRemoteVersionInfo($repoPath);

        if (! $currentCommit) {
            return [
                'has_update' => false,
                'current_commit' => '-',
                'remote_commit' => $remoteCommit ?? '-',
                'message' => 'Tidak dapat membaca commit lokal dari Git.',
            ];
        }

        if (! $remoteCommit) {
            return [
                'has_update' => false,
                'current_commit' => $currentCommit,
                'remote_commit' => '-',
                'message' => 'Tidak dapat memeriksa remote GitHub saat ini. Periksa koneksi atau remote repository.',
            ];
        }

        $hasUpdate = false;
        $message = 'Aplikasi sudah terupdate dengan versi yang tersedia di GitHub.';

        if ($remoteVersionInfo) {
            $hasUpdate = $this->isVersionNewer($localVersionInfo, $remoteVersionInfo);
            $message = $hasUpdate
                ? 'Versi terbaru tersedia di GitHub. Anda dapat melakukan update melalui tombol di bawah ini.'
                : 'Versi aplikasi Anda sudah sesuai dengan repository GitHub.';
        } elseif ($currentCommit !== $remoteCommit) {
            $isBehind = $this->runGitCommand(['git', 'log', '--oneline', $currentCommit . '..' . $remoteCommit], $repoPath);
            $hasUpdate = (bool) $isBehind;
            $message = $hasUpdate
                ? 'Versi terbaru tersedia di GitHub. Anda dapat melakukan update melalui tombol di bawah ini.'
                : 'Versi aplikasi Anda sudah sesuai dengan repository GitHub.';
        }

        if ($hasUpdate && $currentCommit !== $remoteCommit) {
            $versionService->syncFromGit('remote_update');
        }

        return [
            'has_update' => $hasUpdate,
            'current_commit' => $currentCommit,
            'remote_commit' => $remoteCommit,
            'message' => $message,
        ];
    }

    private function getRemoteVersionInfo(string $repoPath): ?array
    {
        $tagsOutput = $this->runGitCommand(['git', 'ls-remote', '--tags', 'origin'], $repoPath);
        if (! $tagsOutput) {
            return null;
        }

        $versions = [];
        $tagPattern = '/refs\/tags\/(?:v|Ver\.?|)?(\d+)\.(\d+)\.(\d+)(?:[.-].*)?$/im';

        preg_match_all($tagPattern, $tagsOutput, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $major = (int) $match[1];
            $minor = (int) $match[2];
            $patch = (int) $match[3];

            if ($major > 0 || $minor > 0 || $patch > 0) {
                $versions[] = [
                    'major' => $major,
                    'minor' => $minor,
                    'patch' => $patch,
                ];
            }
        }

        if (empty($versions)) {
            return null;
        }

        usort($versions, function ($a, $b) {
            if ($a['major'] !== $b['major']) {
                return $a['major'] <=> $b['major'];
            }
            if ($a['minor'] !== $b['minor']) {
                return $a['minor'] <=> $b['minor'];
            }
            return $a['patch'] <=> $b['patch'];
        });

        return end($versions);
    }

    private function isVersionNewer(array $localVersionInfo, array $remoteVersionInfo): bool
    {
        $local = [$localVersionInfo['major'] ?? 0, $localVersionInfo['minor'] ?? 0, $localVersionInfo['patch'] ?? 0];
        $remote = [$remoteVersionInfo['major'] ?? 0, $remoteVersionInfo['minor'] ?? 0, $remoteVersionInfo['patch'] ?? 0];

        $isSemverLike = static function (array $version): bool {
            return count(array_filter($version, fn ($value) => is_int($value) && $value >= 0)) === 3
                && $version[0] < 1000
                && $version[1] < 1000
                && $version[2] < 1000;
        };

        if (! $isSemverLike($local) || ! $isSemverLike($remote)) {
            return false;
        }

        for ($i = 0; $i < 3; $i++) {
            if ($local[$i] < $remote[$i]) {
                return true;
            }
            if ($local[$i] > $remote[$i]) {
                return false;
            }
        }

        return false;
    }

    private function getRemoteBranchName(string $repoPath): string
    {
        $defaultBranch = $this->runGitCommand(['git', 'symbolic-ref', '--short', 'refs/remotes/origin/HEAD'], $repoPath);
        if ($defaultBranch) {
            return preg_replace('/^origin\//', '', trim($defaultBranch)) ?: 'main';
        }

        foreach (['main', 'master'] as $branch) {
            $branchRef = 'refs/remotes/origin/' . $branch;
            $branchExists = $this->runGitCommand(['git', 'show-ref', '--verify', '--quiet', $branchRef], $repoPath);
            if ($branchExists !== null || $branchExists === '') {
                return $branch;
            }
        }

        return 'main';
    }

    private function runGitCommand(array $command, string $workingDirectory): ?string
    {
        $process = new Process($command, $workingDirectory, null, null, 300);
        $process->run();

        if (! $process->isSuccessful()) {
            return null;
        }

        return trim($process->getOutput());
    }

    private function collectServerSpecs(): array
    {
        $basePath = base_path();
        $freeSpace = @disk_free_space($basePath);
        $totalSpace = @disk_total_space($basePath);

        try {
            $dbVersion = DB::selectOne('select version() as v')->v ?? null;
        } catch (\Throwable $e) {
            $dbVersion = null;
        }

        return [
            'os' => php_uname(),
            'php_version' => PHP_VERSION,
            'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'CLI / Tidak diketahui',
            'laravel_version' => app()->version(),
            'database_driver' => config('database.default'),
            'database_version' => $dbVersion,
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time') . 's',
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size'),
            'timezone' => config('app.timezone'),
            'server_time' => now()->format('Y-m-d H:i:s'),
            'disk_free' => $freeSpace ? $this->formatBytes($freeSpace) : 'N/A',
            'disk_total' => $totalSpace ? $this->formatBytes($totalSpace) : 'N/A',
        ];
    }

    private function formatBytes($bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }
        return round($bytes, 2) . ' ' . $units[$i];
    }

    private function collectComposerLibraries(): array
    {
        $composerJsonPath = base_path('composer.json');
        if (!file_exists($composerJsonPath)) {
            return [];
        }

        $composerJson = json_decode(file_get_contents($composerJsonPath), true) ?? [];
        $required = array_merge($composerJson['require'] ?? [], $composerJson['require-dev'] ?? []);
        unset($required['php']);

        $installedPath = base_path('vendor/composer/installed.json');
        $installedVersions = [];
        if (file_exists($installedPath)) {
            $installedData = json_decode(file_get_contents($installedPath), true) ?? [];
            $packages = $installedData['packages'] ?? $installedData;
            foreach ($packages as $pkg) {
                if (isset($pkg['name'])) {
                    $installedVersions[$pkg['name']] = ltrim($pkg['version'] ?? '-', 'v');
                }
            }
        }

        $libraries = [];
        foreach ($required as $name => $constraint) {
            $isInstalled = isset($installedVersions[$name]) && is_dir(base_path('vendor/' . $name));
            $libraries[] = [
                'name' => $name,
                'constraint' => $constraint,
                'installed_version' => $installedVersions[$name] ?? '-',
                'installed' => $isInstalled,
            ];
        }

        usort($libraries, fn($a, $b) => strcmp($a['name'], $b['name']));

        return $libraries;
    }

    private function collectNpmLibraries(): array
    {
        $packageJsonPath = base_path('package.json');
        if (!file_exists($packageJsonPath)) {
            return [];
        }

        $packageJson = json_decode(file_get_contents($packageJsonPath), true) ?? [];
        $required = array_merge($packageJson['dependencies'] ?? [], $packageJson['devDependencies'] ?? []);

        $lockVersions = [];
        $lockPath = base_path('package-lock.json');
        if (file_exists($lockPath)) {
            $lockData = json_decode(file_get_contents($lockPath), true) ?? [];
            foreach ($lockData['packages'] ?? [] as $pkgPath => $pkgInfo) {
                if ($pkgPath === '' || !str_starts_with($pkgPath, 'node_modules/')) {
                    continue;
                }
                $pkgName = substr($pkgPath, strlen('node_modules/'));
                $lockVersions[$pkgName] = $pkgInfo['version'] ?? '-';
            }
        }

        $libraries = [];
        foreach ($required as $name => $constraint) {
            $isInstalled = is_dir(base_path('node_modules/' . $name));
            $libraries[] = [
                'name' => $name,
                'constraint' => $constraint,
                'installed_version' => $lockVersions[$name] ?? '-',
                'installed' => $isInstalled,
            ];
        }

        usort($libraries, fn($a, $b) => strcmp($a['name'], $b['name']));

        return $libraries;
    }

    // Backup settings UI
    public function backupIndex()
    {
        $settings = new SettingsManager();
        $backupSettings = $settings->all();
        $svc = new BackupService();
        $photoSvc = new ProfilePhotoBackupService();
        $backups = $svc->listBackups();
        $photoBackups = $photoSvc->listBackups();
        return view('setting.backup', compact('backupSettings','backups','photoBackups'));
    }

    public function backupManual(Request $request)
    {
        $request->validate(['format' => 'nullable|in:sql,zip']);
        $format = $request->get('format', 'sql');
        $svc = new BackupService();
        try {
            $name = $svc->createBackup($format);
        } catch (\Throwable $exception) {
            \Log::error('Database backup failed', [
                'user_id' => auth()->id(),
                'exception' => $exception,
            ]);

            return back()->withErrors('Backup database gagal: ' . $exception->getMessage());
        }

        // If the request asked for immediate download, return the file
        if ($request->boolean('download')) {
            $path = $svc->downloadPath($name);
            if ($path && file_exists($path)) {
                return response()->download($path, basename($path))->deleteFileAfterSend(false);
            }
            return back()->withErrors('Gagal membuat backup untuk diunduh');
        }

        return back()->with('success', 'Backup dibuat: ' . $name);
    }

    public function backupDownload($name)
    {
        $svc = new BackupService();
        $path = $svc->downloadPath($name);
        if (! $path) return back()->withErrors('File tidak ditemukan');
        return response()->download($path, basename($path));
    }

    public function backupDelete($name)
    {
        $svc = new BackupService();
        $ok = $svc->delete($name);
        if ($ok) return back()->with('success','Backup dihapus');
        return back()->withErrors('Gagal menghapus backup');
    }

    public function backupProfileExport(Request $request)
    {
        $svc = new ProfilePhotoBackupService();
        $name = $svc->export();

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Backup foto profil dibuat: ' . $name]);
        }

        return back()->with('success', 'Backup foto profil dibuat: ' . $name);
    }

    public function backupProfileDownload($name)
    {
        $svc = new ProfilePhotoBackupService();
        $path = $svc->downloadPath($name);
        if (! $path) {
            return back()->withErrors('File backup foto profil tidak ditemukan');
        }

        return response()->download($path, $name);
    }

    public function backupProfileDelete($name)
    {
        $svc = new ProfilePhotoBackupService();
        $ok = $svc->delete($name);
        if ($ok) {
            return back()->with('success', 'Backup foto profil dihapus');
        }

        return back()->withErrors('Gagal menghapus backup foto profil');
    }

    public function backupProfileImport(Request $request)
    {
        set_time_limit(0);
        ini_set('max_execution_time', '0');
        ini_set('max_input_time', '0');
        ini_set('memory_limit', '1024M');

        \Log::info('backupProfileImport start', [
            'user_id' => auth()->id(),
            'ajax' => $request->ajax(),
            'wantsJson' => $request->wantsJson(),
            'has_file' => $request->hasFile('profile_photo_backup'),
            'content_length' => $request->header('content-length'),
        ]);

        $request->validate([
            'profile_photo_backup' => ['required', 'file', 'mimes:zip', 'max:1048576'],
        ]);

        $path = $request->file('profile_photo_backup')->store('temp/profile_photo_imports');
        $fullPath = storage_path('app/' . $path);
        \Log::info('backupProfileImport uploaded file', [
            'path' => $fullPath,
            'size' => $request->file('profile_photo_backup')->getSize(),
            'original_name' => $request->file('profile_photo_backup')->getClientOriginalName(),
        ]);
        $svc = new ProfilePhotoBackupService();

        $ok = false;
        try {
            $ok = $svc->import($fullPath);
        } catch (\Throwable $e) {
            \Log::error('Backup foto profil import failed', [
                'path' => $fullPath,
                'exception' => $e,
                'user_id' => auth()->id(),
            ]);

            if (file_exists($fullPath)) {
                @unlink($fullPath);
            }

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Terjadi kesalahan saat mengimpor backup foto profil. Silakan periksa log.'], 500);
            }

            return back()->withErrors('Terjadi kesalahan saat mengimpor backup foto profil. Silakan periksa log.');
        }

        if (file_exists($fullPath)) {
            @unlink($fullPath);
        }

        if ($ok) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => true, 'message' => 'Import foto profil selesai']);
            }

            return back()->with('success', 'Import foto profil selesai');
        }

        \Log::warning('Backup foto profil import completed without importing any files', [
            'path' => $fullPath,
            'user_id' => auth()->id(),
        ]);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => false, 'message' => 'Backup foto profil diterima tetapi tidak ada foto yang berhasil diimpor. Periksa format ZIP atau manifest.'], 422);
        }

        return back()->withErrors('Backup foto profil diterima tetapi tidak ada foto yang berhasil diimpor. Periksa format ZIP atau manifest.');
    }

    public function backupDatabaseImport(Request $request)
    {
        set_time_limit(0);
        ini_set('max_execution_time', '0');
        ini_set('max_input_time', '0');
        ini_set('memory_limit', '1024M');

        $request->validate([
            'database_backup' => ['required', 'file', 'mimes:txt,sql,zip', 'extensions:sql,zip', 'max:1048576'],
        ]);

        $path = $request->file('database_backup')->store('backups/database/imports');
        if (! is_string($path)) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'File backup gagal disimpan sementara.'], 500);
            }

            return back()->withErrors('File backup gagal disimpan sementara.');
        }

        $fullPath = storage_path('app/' . $path);
        $svc = new BackupService();

        try {
            $ok = $svc->import($fullPath);
        } catch (\Throwable $e) {
            \Log::error('Backup database import failed', [
                'path' => $fullPath,
                'user_id' => auth()->id(),
                'exception' => $e,
            ]);

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Import database gagal: ' . $e->getMessage(),
                ], 500);
            }

            return back()->withErrors('Import database gagal: ' . $e->getMessage());
        } finally {
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }

        if ($ok) {
            if (Schema::hasTable('cbt_sso_tickets')) {
                CbtSsoTicket::query()->delete();
            }

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => true, 'message' => 'Import database selesai']);
            }

            return back()->with('success', 'Import database selesai');
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => false, 'message' => 'Gagal mengimpor database. Pastikan file backup valid dan proses import tidak melebihi batas server.'], 500);
        }

        return back()->withErrors('Gagal mengimpor database. Pastikan file backup valid dan proses import tidak melebihi batas server.');
    }

    public function backupUpdateSettings(Request $request)
    {
        $v = $request->validate([
            'enabled' => 'nullable|boolean',
            'format' => 'nullable|in:sql,zip',
        ]);
        $settings = new SettingsManager();
        $settings->set('backup.enabled', (bool) ($v['enabled'] ?? false));
        if (isset($v['format'])) $settings->set('backup.format', $v['format']);
        return back()->with('success','Pengaturan backup disimpan');
    }

    public function updateHeader(Request $request)
    {
        \Log::info('updateHeader called');
        \Log::info('Request data:', $request->all());
        \Log::info('Has logo_header_kiri file:', ['has' => $request->hasFile('logo_header_kiri')]);
        \Log::info('Has logo file:', ['has' => $request->hasFile('logo')]);
        
        $validated = $request->validate([
            'header_html' => 'nullable|string',
            'logo_header_kiri' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            // Header text lines (HTML from Summernote)
            'header_line1' => 'nullable|string',
            'header_line1_spacing' => 'nullable|numeric|min:0.1|max:5',
            'header_line2' => 'nullable|string',
            'header_line2_spacing' => 'nullable|numeric|min:0.1|max:5',
            'header_line3' => 'nullable|string',
            'header_line3_spacing' => 'nullable|numeric|min:0.1|max:5',
            'header_line4' => 'nullable|string',
            'header_line4_spacing' => 'nullable|numeric|min:0.1|max:5',
        ]);

        try {
            \Log::info('Validation passed');
            $sekolah = \App\Models\Sekolah::first();
            
            if (!$sekolah) {
                $sekolah = new \App\Models\Sekolah();
                // Set required fields untuk record baru
                $sekolah->nama_sekolah = config('app.name', 'SEKOLAH');
                $sekolah->kota = 'Banten';
                $sekolah->provinsi = 'Banten';
                $sekolah->alamat = '-';
            }

            $sekolah->header_html = $validated['header_html'] ?? null;

            // Save header text lines as HTML from Summernote
            $sekolah->header_line1 = $validated['header_line1'] ?? null;
            $sekolah->header_line1_spacing = $validated['header_line1_spacing'] ?? 1.0;
            $sekolah->header_line2 = $validated['header_line2'] ?? null;
            $sekolah->header_line2_spacing = $validated['header_line2_spacing'] ?? 1.0;
            $sekolah->header_line3 = $validated['header_line3'] ?? null;
            $sekolah->header_line3_spacing = $validated['header_line3_spacing'] ?? 1.0;
            $sekolah->header_line4 = $validated['header_line4'] ?? null;
            $sekolah->header_line4_spacing = $validated['header_line4_spacing'] ?? 1.0;

            // Handle logo_header_kiri
            if ($request->hasFile('logo_header_kiri')) {
                \Log::info('Processing logo_header_kiri upload');
                if ($sekolah->logo_header_kiri && \Illuminate\Support\Facades\Storage::disk('public')->exists($sekolah->logo_header_kiri)) {
                    \Log::info('Deleting old logo_header_kiri: ' . $sekolah->logo_header_kiri);
                    \Illuminate\Support\Facades\Storage::disk('public')->delete($sekolah->logo_header_kiri);
                }
                try {
                    $file = $request->file('logo_header_kiri');
                    $path = $file->store('logos', 'public');
                    \Log::info('Logo kiri stored at: ' . $path);
                    $sekolah->logo_header_kiri = $path;
                } catch (\Exception $ex) {
                    \Log::error('Error storing logo_header_kiri: ' . $ex->getMessage());
                    throw $ex;
                }
            }

            // Handle logo (school logo)
            if ($request->hasFile('logo')) {
                \Log::info('Processing logo upload');
                if ($sekolah->logo && \Illuminate\Support\Facades\Storage::disk('public')->exists($sekolah->logo)) {
                    \Log::info('Deleting old logo: ' . $sekolah->logo);
                    \Illuminate\Support\Facades\Storage::disk('public')->delete($sekolah->logo);
                }
                try {
                    $file = $request->file('logo');
                    $path = $file->store('logos', 'public');
                    \Log::info('Logo stored at: ' . $path);
                    $sekolah->logo = $path;
                } catch (\Exception $ex) {
                    \Log::error('Error storing logo: ' . $ex->getMessage());
                    throw $ex;
                }
            }

            \Log::info('Saving sekolah record', ['logo' => $sekolah->logo, 'logo_header_kiri' => $sekolah->logo_header_kiri]);
            $sekolah->save();
            \Log::info('Sekolah saved successfully');

            return redirect()->route('setting.header')
                ->with('success', 'Header berhasil disimpan');
        } catch (\Exception $e) {
            \Log::error('Error updating header: ' . $e->getMessage());
            return back()
                ->with('error', 'Gagal menyimpan pengaturan: ' . $e->getMessage());
        }
    }


}