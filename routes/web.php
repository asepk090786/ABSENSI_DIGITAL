<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\JamBelajarController;
use App\Http\Controllers\AgendaKelasController;
use App\Http\Controllers\AgendaGuruController;
use App\Http\Controllers\KataTerlarangController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\IntegrationSettingsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\KurikulumController;
use App\Http\Controllers\RencanaPembelajaranController;
use App\Http\Controllers\JadwalKbmController;
use App\Http\Controllers\SupervisiController;
use App\Http\Controllers\UpdateController;
use App\Http\Controllers\KegiatanController;
use App\Http\Controllers\JenisKegiatanController;
use App\Http\Controllers\EkstrakurikulerController;
use App\Http\Controllers\TenagaPendidikanController;
use App\Http\Controllers\EraporSsoController;
use App\Http\Controllers\TugasTambahanController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\KartuLoginController;
use App\Http\Controllers\AdministrasiPtkController;
use App\Http\Controllers\DokumenKepegawaanController;
use App\Http\Controllers\TemplateDokumenController;
use App\Http\Controllers\PengajuanController;
use App\Http\Controllers\VerifikasiController;
use App\Http\Controllers\AbsensiQrController;

Route::get('/', function(){
    return redirect()->route('home');
});

// GitHub webhook deploy is disabled. Keep manual deploy script usage instead.
// Route::post('github/webhook', [App\Http\Controllers\GitHubDeployController::class, 'handle'])->name('github.webhook');

// Public certificate verification (allow QR scans without login)
Route::get('pengembangan/verify/{code}', [App\Http\Controllers\PengembanganController::class, 'verify'])->name('pengembangan.verify');
Route::get('ekskul/sertifikat/verify/{code}', [App\Http\Controllers\EkskulController::class, 'verifyEkskulCertificate'])->name('ekskul.certificates.verify');

// Public read-only information pages
Route::get('public/rekap-absensi', [App\Http\Controllers\PublicInformationController::class, 'rekapAbsensi'])->name('public.rekap-absensi');
Route::get('public/agenda-kelas', [App\Http\Controllers\PublicInformationController::class, 'agendaKelas'])->name('public.agenda-kelas');
Route::get('public/rekap-absensi-guru', [App\Http\Controllers\PublicInformationController::class, 'rekapAbsensiGuru'])->name('public.rekap-absensi-guru');
Route::get('public/perencanaan-pembelajaran', [App\Http\Controllers\PublicPerencanaanPembelajaranController::class, 'index'])->name('public.perencanaan-pembelajaran');
Route::get('public/perencanaan-pembelajaran/modul-ajar/{id}/download', [App\Http\Controllers\PublicPerencanaanPembelajaranController::class, 'download'])
    ->whereNumber('id')
    ->name('public.perencanaan-pembelajaran.download');
Route::get('public/absensi-guru/bukti/{token}', [App\Http\Controllers\PublicAbsensiGuruEvidenceController::class, 'show'])
    ->whereUuid('token')
    ->name('public.absensi-guru.evidence');
Route::get('public/jadwal-pembelajaran-daring', [App\Http\Controllers\PublicInformationController::class, 'jadwalPembelajaranDaring'])->name('public.jadwal-pembelajaran-daring');

Route::middleware('guest')->group(function () {
    Route::get('login',[AuthController::class,'showLogin'])->name('login');
    Route::post('login',[AuthController::class,'login'])->name('login.post');
});
Route::get('qr-login/{token}', [KartuLoginController::class, 'consume'])
    ->middleware('throttle:10,1')
    ->name('qr_login.consume');
// Note: public Help page removed temporarily. Admin editor remains under /help/admin
Route::post('logout',[AuthController::class,'logout'])->name('logout');
Route::get('/sso/cbt/login', [App\Http\Controllers\CbtSsoController::class, 'login'])
    ->middleware(['auth', 'tenaga_pendidikan.access'])
    ->name('sso.cbt.login');
Route::get('/sso/cbt/launch', [App\Http\Controllers\CbtSsoController::class, 'launch'])
    ->middleware(['auth', 'tenaga_pendidikan.access'])
    ->name('sso.cbt.launch');

Route::get('/home', [DashboardController::class, 'index'])
    ->middleware(['auth', 'tenaga_pendidikan.access'])
    ->name('home');

Route::middleware(['auth', 'tenaga_pendidikan.access'])->group(function () {
    Route::get('/absensi/scan-qr', [AbsensiQrController::class, 'index'])->name('absensi.qr.index');
    Route::post('/absensi/scan-qr', [AbsensiQrController::class, 'scan'])->name('absensi.qr.scan');
    Route::post('/absensi/scan-qr/save', [AbsensiQrController::class, 'save'])->name('absensi.qr.save');
});

// Wali Kelas routes
Route::middleware(['auth', 'tenaga_pendidikan.access'])->prefix('wali-kelas')->name('wali_kelas.')->group(function () {
    Route::get('/', [App\Http\Controllers\WaliKelasController::class, 'index'])->name('index');
    Route::get('/siswa', [App\Http\Controllers\WaliKelasController::class, 'siswa'])->name('siswa');
    Route::post('/siswa/{siswa}/jabatan', [App\Http\Controllers\WaliKelasController::class, 'updateJabatan'])->name('siswa.jabatan.update');
    Route::get('/absensi', [App\Http\Controllers\WaliKelasController::class, 'absensi'])->name('absensi');
    Route::get('/absensi/rekap-semester/export', [App\Http\Controllers\WaliKelasController::class, 'exportRekapKetidakhadiranSemester'])->name('absensi.rekap_semester.export');
    Route::get('/absensi/rekap', [App\Http\Controllers\WaliKelasController::class, 'rekapAbsensi'])->name('rekap_absensi');
    Route::get('/laporan-guru', [App\Http\Controllers\WaliKelasController::class, 'laporanGuru'])->name('laporan_guru');
    Route::post('/laporan-guru', [App\Http\Controllers\WaliKelasController::class, 'storeLaporanGuru'])->name('laporan_guru.store');
    Route::get('/nilai', [App\Http\Controllers\WaliKelasController::class, 'nilai'])->name('nilai');
    Route::get('/nilai/{siswa}', [App\Http\Controllers\WaliKelasController::class, 'nilaiSiswa'])->name('nilai_siswa');
});

// Jam Belajar routes
Route::middleware(['auth', 'tenaga_pendidikan.access'])->group(function(){
    // Guru routes with export/import
    Route::resource('guru','App\Http\Controllers\GuruController');
    Route::post('guru/bulk-delete', ['App\Http\Controllers\GuruController', 'bulkDelete'])->name('guru.bulk-delete');
    Route::post('guru/{guru}/generate-account', ['App\Http\Controllers\GuruController', 'generateAccount'])->name('guru.generate-account');
    Route::post('guru/{guru}/generate-pengawas-account', ['App\Http\Controllers\GuruController', 'generatePengawasAccount'])->name('guru.generate-pengawas-account');
    Route::get('guru-export', ['App\Http\Controllers\GuruController', 'export'])->name('guru.export');
    Route::get('guru-template', ['App\Http\Controllers\GuruController', 'templateDownload'])->name('guru.template');
    Route::post('guru-import', ['App\Http\Controllers\GuruController', 'import'])->name('guru.import');
    
    Route::patch('siswa/status-foto/bulk', [App\Http\Controllers\SiswaController::class, 'bulkUpdateStatusFoto'])->name('siswa.status-foto.bulk');
    Route::patch('siswa/{siswa}/status-foto', [App\Http\Controllers\SiswaController::class, 'updateStatusFoto'])->name('siswa.status-foto');
    Route::resource('siswa','App\Http\Controllers\SiswaController');
    Route::post('siswa/bulk-delete', ['App\Http\Controllers\SiswaController', 'bulkDelete'])->name('siswa.bulk-delete');
    Route::get('siswa-export', ['App\Http\Controllers\SiswaController', 'export'])->name('siswa.export');
    Route::get('siswa-template', ['App\Http\Controllers\SiswaController', 'templateDownload'])->name('siswa.template');
    Route::post('siswa-import', ['App\Http\Controllers\SiswaController', 'import'])->name('siswa.import');

    Route::resource('ekstrakurikuler', EkstrakurikulerController::class)->only(['index', 'create', 'store']);

    Route::prefix('akademik')->name('akademik.')->group(function () {
        Route::get('supervisi', [SupervisiController::class, 'index'])->name('supervisi');
        Route::get('supervisi/create', [SupervisiController::class, 'create'])->name('supervisi.create');
        Route::post('supervisi', [SupervisiController::class, 'store'])->name('supervisi.store');
        Route::get('supervisi/{supervisi}', [SupervisiController::class, 'show'])->name('supervisi.show');
        Route::get('supervisi/{supervisi}/edit', [SupervisiController::class, 'edit'])->name('supervisi.edit');
        Route::put('supervisi/{supervisi}', [SupervisiController::class, 'update'])->name('supervisi.update');
        Route::delete('supervisi/{supervisi}', [SupervisiController::class, 'destroy'])->name('supervisi.destroy');
        Route::get('supervisi/get-available-dates/{guru}', [SupervisiController::class, 'getAvailableDates'])->name('supervisi.available_dates');
        Route::get('supervisi/get-jadwal-options/{guru}/{tanggal}', [SupervisiController::class, 'getJadwalOptions'])->name('supervisi.get_jadwal_options');

        Route::get('tool', [App\Http\Controllers\CollaboraController::class, 'index'])->name('tool');
        Route::get('editor-modul', [App\Http\Controllers\CollaboraController::class, 'modulIndex'])->name('editor_modul.index');
        Route::post('editor-modul/upload', [App\Http\Controllers\RencanaPembelajaranController::class, 'storeFromUpload'])->name('editor_modul.store');
        Route::get('editor-modul/{id}', [App\Http\Controllers\CollaboraController::class, 'modulEdit'])->name('editor_modul.edit');
        Route::post('editor-modul/{id}/upload', [App\Http\Controllers\RencanaPembelajaranController::class, 'uploadDocument'])->name('editor_modul.upload');
    });

    Route::prefix('supervisi')->name('supervisi.')->group(function () {
        Route::post('semester', [SupervisiController::class, 'selectSemester'])->name('semester.select');
        Route::get('dashboard', [SupervisiController::class, 'dashboard'])->name('dashboard');
        Route::get('prasupervisi', [SupervisiController::class, 'prasupervisi'])->name('prasupervisi');
        Route::get('pelaksanaan', [SupervisiController::class, 'pelaksanaan'])->name('pelaksanaan');
        Route::get('pascasupervisi', [SupervisiController::class, 'pascasupervisi'])->name('pascasupervisi');
        Route::get('tindak-lanjut', [SupervisiController::class, 'tindakLanjut'])->name('tindak-lanjut');
        Route::get('monitoring', [SupervisiController::class, 'monitoring'])->name('monitoring');
        Route::get('laporan', [SupervisiController::class, 'laporan'])->name('laporan');
        Route::get('laporan/{supervisi}/export-pdf', [SupervisiController::class, 'exportPdf'])->name('laporan.export-pdf');
        Route::get('laporan/export-excel', [SupervisiController::class, 'exportExcel'])->name('laporan.export-excel');

        // Prasupervisi / Pre-Conference
        Route::get('prasupervisi/{supervisi}/edit', [SupervisiController::class, 'prasupervisiEdit'])->name('prasupervisi.edit');
        Route::put('prasupervisi/{supervisi}', [SupervisiController::class, 'prasupervisiUpdate'])->name('prasupervisi.update');

        // Observasi
        Route::get('observasi/{supervisi}', [SupervisiController::class, 'observasiShow'])->name('observasi.show');
        Route::post('observasi/{supervisi}', [SupervisiController::class, 'observasiStore'])->name('observasi.store');

        // Post-Conference & Feedback
        Route::get('post-conference/{supervisi}', [SupervisiController::class, 'postConferenceShow'])->name('post-conference.show');
        Route::post('post-conference/{supervisi}', [SupervisiController::class, 'postConferenceStore'])->name('post-conference.store');

        // Action Plan
        Route::get('action-plan/{supervisi}', [SupervisiController::class, 'actionPlanShow'])->name('action-plan.show');
        Route::post('action-plan/{supervisi}', [SupervisiController::class, 'actionPlanStore'])->name('action-plan.store');
        Route::get('action-plan/{actionPlan}/edit', [SupervisiController::class, 'actionPlanEdit'])->name('action-plan.edit');
        Route::put('action-plan/{actionPlan}', [SupervisiController::class, 'actionPlanUpdate'])->name('action-plan.update');

        // Action Plan Monitoring
        Route::post('monitoring/{actionPlan}', [SupervisiController::class, 'monitoringStore'])->name('monitoring.store');

        Route::prefix('instrumen')->name('instrumen.')->group(function () {
            Route::get('/', [SupervisiController::class, 'instrumenIndex'])->name('index');
            Route::get('/create', [SupervisiController::class, 'instrumenCreate'])->name('create');
            Route::post('/', [SupervisiController::class, 'instrumenStore'])->name('store');
            Route::get('/{instrumen}/edit', [SupervisiController::class, 'instrumenEdit'])->name('edit');
            Route::put('/{instrumen}', [SupervisiController::class, 'instrumenUpdate'])->name('update');
            Route::delete('/{instrumen}', [SupervisiController::class, 'instrumenDelete'])->name('delete');
        });

        Route::prefix('indikator')->name('indikator.')->group(function () {
            Route::get('/', [SupervisiController::class, 'indikatorIndex'])->name('index');
            Route::get('/create', [SupervisiController::class, 'indikatorCreate'])->name('create');
            Route::post('/', [SupervisiController::class, 'indikatorStore'])->name('store');
            Route::get('/{indikator}/edit', [SupervisiController::class, 'indikatorEdit'])->name('edit');
            Route::put('/{indikator}', [SupervisiController::class, 'indikatorUpdate'])->name('update');
            Route::delete('/{indikator}', [SupervisiController::class, 'indikatorDelete'])->name('delete');
        });
    });

    // Ekstrakurikuler Routes (full feature)
    Route::prefix('ekskul')->name('ekskul.')->group(function () {
        Route::get('/', [App\Http\Controllers\EkskulController::class, 'index'])->name('index');
        Route::get('/create', [App\Http\Controllers\EkskulController::class, 'create'])->name('create');
        Route::post('/', [App\Http\Controllers\EkskulController::class, 'store'])->name('store');
        Route::get('/{ekskul}/edit', [App\Http\Controllers\EkskulController::class, 'edit'])->name('edit');
        Route::put('/{ekskul}', [App\Http\Controllers\EkskulController::class, 'update'])->name('update');
        Route::delete('/{ekskul}', [App\Http\Controllers\EkskulController::class, 'destroy'])->name('destroy');
        Route::get('/{ekskul}/anggota', [App\Http\Controllers\EkskulController::class, 'manageAnggota'])->name('anggota');
        Route::post('/{ekskul}/generate-certificates', [App\Http\Controllers\EkskulController::class, 'generateCertificates'])->name('certificates.generate');
        Route::get('/{ekskul}/sertifikat/{certificate}/download', [App\Http\Controllers\EkskulController::class, 'downloadEkskulCertificate'])->name('certificates.download');
        Route::get('/{ekskul}/siswa', [App\Http\Controllers\EkskulController::class, 'getSiswa'])->name('get-siswa');
        Route::post('/{ekskul}/anggota/status', [App\Http\Controllers\EkskulController::class, 'updateStatusAnggota'])->name('anggota.status');
        Route::post('/{ekskul}/anggota/bulk', [App\Http\Controllers\EkskulController::class, 'storeAnggotaBulk'])->name('anggota.bulk');
        Route::get('/{ekskul}/anggota/{anggota}', [App\Http\Controllers\EkskulController::class, 'showAnggota'])->name('anggota.show');
        Route::get('/{ekskul}/anggota/{anggota}/edit', [App\Http\Controllers\EkskulController::class, 'editAnggota'])->name('anggota.edit');
        Route::put('/{ekskul}/anggota/{anggota}', [App\Http\Controllers\EkskulController::class, 'updateAnggota'])->name('anggota.update');
        Route::delete('/{ekskul}/anggota/{anggota}', [App\Http\Controllers\EkskulController::class, 'destroyAnggota'])->name('anggota.destroy');
        Route::post('/{ekskul}/daftar', [App\Http\Controllers\EkskulController::class, 'daftar'])->name('daftar');
        Route::get('/{ekskul}/jadwal', [App\Http\Controllers\EkskulController::class, 'jadwal'])->name('jadwal');
        Route::post('/{ekskul}/jadwal', [App\Http\Controllers\EkskulController::class, 'storeJadwal'])->name('jadwal.store');
        Route::delete('/{ekskul}/jadwal/{jadwal}', [App\Http\Controllers\EkskulController::class, 'deleteJadwal'])->name('jadwal.delete');
        Route::get('/{ekskul}/agenda', [App\Http\Controllers\EkskulController::class, 'agenda'])->name('agenda');
        Route::post('/{ekskul}/agenda', [App\Http\Controllers\EkskulController::class, 'storeAgenda'])->name('agenda.store');
        Route::get('/{ekskul}/absensi/{agenda?}', [App\Http\Controllers\EkskulController::class, 'absensi'])->name('absensi');
        Route::post('/{ekskul}/absensi', [App\Http\Controllers\EkskulController::class, 'storeAbsensi'])->name('absensi.store');
        Route::get('/{ekskul}/absensi-pembina', [App\Http\Controllers\EkskulController::class, 'absensiPembina'])->name('absensi_pembina');
        Route::post('/{ekskul}/absensi-pembina', [App\Http\Controllers\EkskulController::class, 'storeAbsensiPembina'])->name('absensi_pembina.store');
        Route::get('/{ekskul}/bukti', [App\Http\Controllers\EkskulController::class, 'buktiKegiatan'])->name('bukti');
        Route::post('/{ekskul}/bukti', [App\Http\Controllers\EkskulController::class, 'storeBuktiKegiatan'])->name('bukti.store');
        Route::get('/{ekskul}/rekap', [App\Http\Controllers\EkskulController::class, 'rekap'])->name('rekap');
    });

    Route::resource('kelas','App\Http\Controllers\KelasController');
    Route::get('kelas-export', ['App\Http\Controllers\KelasController', 'export'])->name('kelas.export');
    Route::get('kelas-template', ['App\Http\Controllers\KelasController', 'templateDownload'])->name('kelas.template');
    Route::post('kelas-import', ['App\Http\Controllers\KelasController', 'import'])->name('kelas.import');
    Route::get('kelas/{kela}/siswa-export', ['App\Http\Controllers\KelasController', 'studentExport'])->name('kelas.siswa.export');
    Route::get('kelas/{kela}/siswa-template', ['App\Http\Controllers\KelasController', 'studentTemplate'])->name('kelas.siswa.template');
    
    // Debug test route
    Route::get('test-template-structure/{id}', function($id) {
        $export = new \App\Exports\KelasSiswaTemplateExportNew($id);
        $data = $export->array();
        return response()->json([
            'class' => get_class($export),
            'total_rows' => count($data),
            'row_1' => $data[0] ?? null,
            'row_7_header' => $data[6] ?? null,
            'column_count' => isset($data[6]) ? count($data[6]) : 0,
        ]);
    });
    
    Route::post('kelas/{kela}/siswa-import', ['App\Http\Controllers\KelasController', 'studentImport'])->name('kelas.siswa.import');
    Route::post('kelas/{kela}/siswa-add', ['App\Http\Controllers\KelasController', 'addStudent'])->name('kelas.siswa.add');
    Route::post('kelas/{kela}/siswa-assign', ['App\Http\Controllers\KelasController', 'assignExistingStudent'])->name('kelas.siswa.assign');
    Route::delete('kelas/{kela}/siswa/{siswa}', ['App\Http\Controllers\KelasController', 'deleteStudent'])->name('kelas.siswa.delete');
    Route::post('kelas/{kela}/siswa-bulk-delete', ['App\Http\Controllers\KelasController', 'bulkDeleteStudent'])->name('kelas.siswa.bulk-delete');
    Route::post('kelas/{kela}/siswa-bulk-deactivate', ['App\Http\Controllers\KelasController', 'bulkDeactivateStudent'])->name('kelas.siswa.bulk-deactivate');
    Route::post('kelas/{kela}/siswa-bulk-activate', ['App\Http\Controllers\KelasController', 'bulkActivateStudent'])->name('kelas.siswa.bulk-activate');
    Route::get('absensi/get-siswa', ['App\Http\Controllers\AbsensiController', 'getSiswa'])->name('absensi.get-siswa');
    Route::post('absensi/verification/refresh', ['App\Http\Controllers\AbsensiController', 'refreshVerification'])->name('absensi.verification.refresh');
    Route::post('absensi/verification/save', ['App\Http\Controllers\AbsensiController', 'saveVerificationConfig'])->name('absensi.verification.save');
    Route::post('absensi/verification/manual/save', ['App\Http\Controllers\AbsensiController', 'saveManualVerificationConfig'])->name('absensi.verification.manual.save');
    Route::post('absensi/verification/load-state', ['App\Http\Controllers\AbsensiController', 'loadVerificationState'])->name('absensi.verification.load-state');
    Route::post('absensi/semester', ['App\Http\Controllers\AbsensiController', 'selectSemester'])->name('absensi.semester.select');
    Route::get('absensi/generate', ['App\Http\Controllers\AbsensiController', 'generateForm'])->name('absensi.generate.form');
    Route::post('absensi/generate', ['App\Http\Controllers\AbsensiController', 'generateStore'])->name('absensi.generate.store');
    Route::delete('absensi/delete-by-date', ['App\Http\Controllers\AbsensiController', 'destroyByDate'])->name('absensi.destroy-by-date');
    Route::get('absensi/laporan-siswa/print', ['App\Http\Controllers\AbsensiController', 'printLaporanSiswa'])->name('absensi.laporan-siswa.print');
    Route::get('absensi/laporan-siswa/export', ['App\Http\Controllers\AbsensiController', 'exportLaporanSiswa'])->name('absensi.laporan-siswa.export');
    Route::get('absensi/laporan-guru/print', ['App\Http\Controllers\AbsensiController', 'printLaporanGuru'])->name('absensi.laporan-guru.print');
    Route::get('absensi/guru/print', ['App\Http\Controllers\AbsensiController', 'printGuruRekap'])->name('absensi.guru.print');
    Route::get('piket-kbm/pelanggaran', ['App\Http\Controllers\PiketPelanggaranController', 'index'])->name('piket.pelanggaran.index');
    Route::post('piket-kbm/pelanggaran', ['App\Http\Controllers\PiketPelanggaranController', 'store'])->name('piket.pelanggaran.store');
    Route::get('absensi/bk-monitoring/export', ['App\Http\Controllers\AbsensiController', 'exportBkMonitoring'])->name('absensi.bk-monitoring.export');
    Route::post('absensi/{absensi}/laporan-siswa', ['App\Http\Controllers\AbsensiController', 'storeLaporanSiswa'])->name('absensi.laporan-siswa.store');
    Route::post('absensi/{absensi}/izin-kegiatan', ['App\Http\Controllers\AbsensiController', 'storeIzinKegiatan'])->name('absensi.izin-kegiatan.store');
    Route::post('ekskul/{ekskul}/izin-kegiatan', ['App\Http\Controllers\EkskulController', 'storeIzinKegiatan'])->name('ekskul.izin-kegiatan.store');
    // Pikret: allow update status for a student in an absensi record
    Route::post('absensi/{absensi}/siswa/{siswa}/status', ['App\Http\Controllers\AbsensiController', 'updateSiswaStatus'])->name('absensi.siswa.update_status');
    Route::post('absensi/verify-student', ['App\Http\Controllers\AbsensiController', 'verifyStudent'])->name('absensi.verify.student');
    Route::get('absensi/rekap-kelas', ['App\Http\Controllers\AbsensiController', 'rekapKelas'])->name('absensi.rekap-kelas');
    Route::get('absensi/rekap-kelas-keseluruhan', ['App\Http\Controllers\AbsensiController', 'rekapKelasKeseluruhan'])->name('absensi.rekap-kelas-keseluruhan');
    Route::get('absensi/rekap-bulanan', ['App\Http\Controllers\AbsensiController', 'rekapBulanan'])->name('absensi.rekap-bulanan');
    Route::get('absensi/rekap-bulanan/detail', ['App\Http\Controllers\AbsensiController', 'rekapBulananDetail'])->name('absensi.rekap-bulanan.detail');
    Route::get('absensi/rekap-bulanan/export', ['App\Http\Controllers\AbsensiController', 'exportRekapBulanan'])->name('absensi.rekap-bulanan.export');
    Route::get('absensi/rekap-bulanan/print', ['App\Http\Controllers\AbsensiController', 'printRekapBulanan'])->name('absensi.rekap-bulanan.print');
    Route::resource('absensi','App\Http\Controllers\AbsensiController');
    Route::post('nilai/semester', ['App\Http\Controllers\NilaiController', 'selectSemester'])->name('nilai.semester.select');
    Route::resource('nilai','App\Http\Controllers\NilaiController')->only(['index', 'store']);
    Route::post('nilai/update-batch', ['App\Http\Controllers\NilaiController', 'updateBatch'])->name('nilai.update-batch');
    Route::post('nilai/preview-input', ['App\Http\Controllers\NilaiController', 'previewInput'])->name('nilai.preview-input');
    Route::post('nilai/import-input', ['App\Http\Controllers\NilaiController', 'importInput'])->name('nilai.import-input');
    Route::get('nilai/template-input', ['App\Http\Controllers\NilaiController', 'inputTemplate'])->name('nilai.template-input');
    Route::post('nilai/import', ['App\Http\Controllers\NilaiController', 'import'])->name('nilai.import');
    Route::get('nilai/template', ['App\Http\Controllers\NilaiController', 'template'])->name('nilai.template');
    Route::get('nilai/asesmen-formatif', ['App\Http\Controllers\NilaiController', 'asesmenFormatif'])->name('nilai.asesmen.formatif');
    Route::patch('nilai/asesmen-formatif/judul', ['App\Http\Controllers\NilaiController', 'updateFormativeAssessmentTitle'])->name('nilai.asesmen.formatif.judul.update');
        Route::get('nilai/asesmen-sumatif', ['App\Http\Controllers\NilaiController', 'asesmenSumatif'])->name('nilai.asesmen.sumatif');
    Route::post('nilai/asesmen-sumatif/sinkron-cbt', ['App\Http\Controllers\NilaiController', 'syncCbtAssessments'])->name('nilai.asesmen.sumatif.sync-cbt');
    Route::get('nilai/rekap/formatif', ['App\Http\Controllers\NilaiController', 'rekapAsesmenFormatif'])->name('nilai.rekap.formatif');
    Route::get('nilai/rekap/sumatif', ['App\Http\Controllers\NilaiController', 'rekapAsesmenSumatif'])->name('nilai.rekap.sumatif');
        Route::post('nilai/bobot-akhir-asesmen', ['App\Http\Controllers\NilaiController', 'simpanBobotNilaiAkhirAsesmen'])->name('nilai.bobot-akhir-asesmen.update');
        Route::get('nilai/rekap/akhir-asesmen', ['App\Http\Controllers\NilaiController', 'rekapNilaiAkhirAsesmen'])->name('nilai.rekap.akhir-asesmen');
        Route::get('nilai/rekap/akhir-asesmen/preview', ['App\Http\Controllers\NilaiController', 'previewNilaiAkhirAsesmenExport'])->name('nilai.rekap.akhir-asesmen.preview');
        Route::get('nilai/rekap/akhir-asesmen/export', ['App\Http\Controllers\NilaiController', 'exportNilaiAkhirAsesmen'])->name('nilai.rekap.akhir-asesmen.export');
    Route::get('nilai/kategorisasi', ['App\Http\Controllers\NilaiController', 'kategorisasiAsesmen'])->name('nilai.kategorisasi');
    Route::post('nilai/kategorisasi', ['App\Http\Controllers\NilaiController', 'updateKategoriAsesmen'])->name('nilai.kategorisasi.update');
    Route::delete('nilai/penilaian', ['App\Http\Controllers\NilaiController', 'destroyPenilaian'])->name('nilai.penilaian.destroy');
    
    // Capaian Pembelajaran Export/Import Routes
    Route::get('capaian_pembelajaran/export', ['App\Http\Controllers\CapaianPembelajaranController', 'export'])->name('capaian_pembelajaran.export');
    Route::get('capaian_pembelajaran/template', ['App\Http\Controllers\CapaianPembelajaranController', 'template'])->name('capaian_pembelajaran.template');
    Route::post('capaian_pembelajaran/import', ['App\Http\Controllers\CapaianPembelajaranController', 'import'])->name('capaian_pembelajaran.import');
    
    // Komponen Nilai Export/Import Routes
    Route::get('komponen_nilai/export', ['App\Http\Controllers\KomponenNilaiController', 'export'])->name('komponen_nilai.export');
    Route::get('komponen_nilai/template', ['App\Http\Controllers\KomponenNilaiController', 'template'])->name('komponen_nilai.template');
    Route::post('komponen_nilai/import', ['App\Http\Controllers\KomponenNilaiController', 'import'])->name('komponen_nilai.import');
    
    Route::resource('komponen_nilai', 'App\Http\Controllers\KomponenNilaiController')->except(['show', 'create']);
    Route::resource('capaian_pembelajaran', 'App\Http\Controllers\CapaianPembelajaranController')->except(['show', 'create', 'index']);
    Route::get('capaian_pembelajaran/list', ['App\Http\Controllers\CapaianPembelajaranController', 'list'])->name('capaian_pembelajaran.list');
    
    // Rekap Nilai
    Route::get('rekap-nilai', ['App\Http\Controllers\RekapNilaiController', 'index'])->name('rekap_nilai.index');
    Route::get('rekap-nilai/export', ['App\Http\Controllers\RekapNilaiController', 'export'])->name('rekap_nilai.export');

    // Penilaian Akhir
    Route::get('nilai-akhir', ['App\Http\Controllers\NilaiAkhirController', 'index'])->name('nilai_akhir.index');
    Route::get('nilai-akhir/rekap', ['App\Http\Controllers\NilaiAkhirController', 'rekap'])->name('nilai_akhir.rekap');
    Route::get('nilai-akhir/detail/{siswa}', ['App\Http\Controllers\NilaiAkhirController', 'detail'])->name('nilai_akhir.detail');

        // Struktur Kurikulum
        Route::get('kurikulum', [KurikulumController::class, 'index'])->name('kurikulum.index');
        Route::post('kurikulum', [KurikulumController::class, 'store'])->name('kurikulum.store');
        Route::get('kurikulum-export', [KurikulumController::class, 'export'])->name('kurikulum.export');
        Route::post('kurikulum-import', [KurikulumController::class, 'import'])->name('kurikulum.import');
        Route::post('kurikulum-item', [KurikulumController::class, 'addItem'])->name('kurikulum.add-item');
        Route::put('kurikulum-item/{id}', [KurikulumController::class, 'updateItem'])->name('kurikulum.update-item');
        Route::delete('kurikulum-item/{id}', [KurikulumController::class, 'deleteItem'])->name('kurikulum.delete-item');
    
        // Jadwal KBM routes
        Route::get('jadwal-kbm', [JadwalKbmController::class, 'index'])->name('jadwal-kbm.index');
        Route::get('jadwal-kbm/create-by-kelas/{kelas}', [JadwalKbmController::class, 'createByKelas'])->name('jadwal-kbm.create-by-kelas');
        Route::get('jadwal-kbm/print/{kelas}', [JadwalKbmController::class, 'printByKelas'])->name('jadwal-kbm.print');
        Route::get('jadwal-kbm/export-pdf/{kelas}', [JadwalKbmController::class, 'exportPdfByKelas'])->name('jadwal-kbm.export-pdf');
        Route::get('jadwal-kbm/export-pdf-guru/{guru}', [JadwalKbmController::class, 'exportPdfByGuru'])->name('jadwal-kbm.export-pdf-guru');
        Route::get('jadwal-kbm/export-pdf-keseluruhan', [JadwalKbmController::class, 'exportPdfKeseluruhan'])->name('jadwal-kbm.export-pdf-keseluruhan');
        Route::get('jadwal-kbm/export-pdf-keseluruhan-mapel', [JadwalKbmController::class, 'exportPdfKeseluruhanMapel'])->name('jadwal-kbm.export-pdf-keseluruhan-mapel');
        Route::post('jadwal-kbm/store', [JadwalKbmController::class, 'store'])->name('jadwal-kbm.store');
        Route::get('jadwal-kbm/guru/{guru}', [JadwalKbmController::class, 'showByGuru'])->name('jadwal-kbm.show-by-guru');
        Route::get('jadwal-kbm/kelas/{kelas}', [JadwalKbmController::class, 'showByKelas'])->name('jadwal-kbm.show-by-kelas');
        Route::get('jadwal-kbm/keseluruhan', [JadwalKbmController::class, 'showKeseluruhan'])->name('jadwal-kbm.keseluruhan');
        Route::get('jadwal-kbm/hari-ini', [JadwalKbmController::class, 'showToday'])->name('jadwal-kbm.today');
        Route::put('jadwal-kbm/{id}', [JadwalKbmController::class, 'update'])->name('jadwal-kbm.update');
        Route::delete('jadwal-kbm/{id}', [JadwalKbmController::class, 'destroy'])->name('jadwal-kbm.destroy');
        Route::delete('jadwal-kbm-destroy-all', [JadwalKbmController::class, 'destroyAll'])->name('jadwal-kbm.destroy-all');
        Route::get('jadwal-kbm/get-jadwal-by-kelas/{kelas}', [JadwalKbmController::class, 'getJadwalByKelas'])->name('jadwal-kbm.get-by-kelas');
        Route::get('jadwal-kbm/get-guru-by-mapel', [JadwalKbmController::class, 'getGuruByMapel'])->name('jadwal-kbm.get-guru-by-mapel');
        Route::post('jadwal-kbm/check-konflik-guru', [JadwalKbmController::class, 'checkKonflikGuru'])->name('jadwal-kbm.check-konflik-guru');
        Route::put('jadwal-kbm/update-header', [JadwalKbmController::class, 'updateHeader'])->name('jadwal-kbm.update-header');
    
        // Pengaturan Jam Belajar routes (old jadwal_kbm)
        Route::get('pengaturan-jam', [JamBelajarController::class, 'index'])->name('jadwal_kbm.index');
        Route::get('pengaturan-jam/create', [JamBelajarController::class, 'create'])->name('jadwal_kbm.create');
        Route::post('pengaturan-jam', [JamBelajarController::class, 'store'])->name('jadwal_kbm.store');
        Route::get('pengaturan-jam/{jam_belajar}/edit', [JamBelajarController::class, 'edit'])->name('jadwal_kbm.edit');
        Route::put('pengaturan-jam/{jam_belajar}', [JamBelajarController::class, 'update'])->name('jadwal_kbm.update');
        Route::delete('pengaturan-jam/{jam_belajar}', [JamBelajarController::class, 'destroy'])->name('jadwal_kbm.destroy');
        Route::get('pengaturan-jam-export', [JamBelajarController::class, 'export'])->name('jadwal_kbm.export');
        Route::get('pengaturan-jam-template', [JamBelajarController::class, 'templateDownload'])->name('jadwal_kbm.template');
        Route::post('pengaturan-jam-import', [JamBelajarController::class, 'import'])->name('jadwal_kbm.import');
    
    // Keep old jam_belajar routes for backward compatibility
    Route::resource('jam_belajar', JamBelajarController::class)->except(['show']);
    Route::post('jam-belajar/insert-slot', [JamBelajarController::class, 'insertSlot'])->name('jam_belajar.insert_slot');
    Route::post('jam-belajar/copy-pattern', [JamBelajarController::class, 'copyPattern'])->name('jam_belajar.copy_pattern');
    Route::post('jam-belajar/save-as-pattern', [JamBelajarController::class, 'saveAsPattern'])->name('jam_belajar.save_as_pattern');
    Route::post('jam-belajar/apply-pattern', [JamBelajarController::class, 'applyPattern'])->name('jam_belajar.apply_pattern');
    Route::get('jam-belajar/patterns', [JamBelajarController::class, 'patterns'])->name('jam_belajar.patterns');
    Route::delete('jam-belajar/patterns/{pola}', [JamBelajarController::class, 'deletePattern'])->name('jam_belajar.delete_pattern');
    Route::get('jam-belajar-export', [JamBelajarController::class, 'export'])->name('jam_belajar.export');
    Route::get('jam-belajar-template', [JamBelajarController::class, 'templateDownload'])->name('jam_belajar.template');
    Route::post('jam-belajar-import', [JamBelajarController::class, 'import'])->name('jam_belajar.import');
    Route::delete('jam-belajar-destroy-all', [JamBelajarController::class, 'destroyAll'])->name('jam_belajar.destroy_all');
    
    Route::get('agenda_kelas/preview', [AgendaKelasController::class, 'preview'])->name('agenda_kelas.preview');
    Route::post('agenda_kelas/{agenda}/pembelajaran-daring', [AgendaKelasController::class, 'updatePembelajaranDaring'])->name('agenda_kelas.pembelajaran-daring.update');
    Route::resource('agenda_kelas', AgendaKelasController::class)->only(['index','create','store','show','edit','update','destroy']);
    
    Route::get('agenda_guru/export', [AgendaGuruController::class, 'export'])->name('agenda_guru.export');
    Route::get('agenda_guru/absensi/export/pdf', [AgendaGuruController::class, 'exportAbsensiGuruPdf'])->name('agenda_guru.absensi.export.pdf');
    Route::get('agenda_guru/absensi/export/excel', [AgendaGuruController::class, 'exportAbsensiGuruExcel'])->name('agenda_guru.absensi.export.excel');
    Route::get('agenda_guru/absensi/export/range/{type}', [AgendaGuruController::class, 'exportAbsensiGuruRange'])->name('agenda_guru.absensi.export.range');
    Route::get('agenda_guru/absensi/export/month/{type}', [AgendaGuruController::class, 'exportAbsensiGuruMonth'])->name('agenda_guru.absensi.export.month');
    Route::post('agenda_guru/absensi', [AgendaGuruController::class, 'storeAbsensiGuru'])->name('agenda_guru.absensi.store');
    Route::resource('agenda_guru', AgendaGuruController::class)->only(['index','create','store','edit','update','destroy']);
    
    Route::resource('jenis_kegiatan', JenisKegiatanController::class)->middleware('auth');
    Route::get('jenis_pelanggaran/export', ['App\Http\Controllers\JenisPelanggaranController', 'export'])->name('jenis_pelanggaran.export');
    Route::get('jenis_pelanggaran/template', ['App\Http\Controllers\JenisPelanggaranController', 'template'])->name('jenis_pelanggaran.template');
    Route::post('jenis_pelanggaran/import', ['App\Http\Controllers\JenisPelanggaranController', 'import'])->name('jenis_pelanggaran.import');
    Route::resource('jenis_pelanggaran', 'App\Http\Controllers\JenisPelanggaranController')->except(['show']);

    // Maintenance update routes
    Route::get('maintenance/update', [UpdateController::class, 'index'])->name('maintenance.update.index');
    Route::post('maintenance/update/run', [UpdateController::class, 'run'])->name('maintenance.update.run');
    
    // Data Master routes
    Route::resource('sekolah', 'App\Http\Controllers\SekolahController');
    Route::resource('kepala_sekolah', 'App\Http\Controllers\KepalaSekolahController');
    Route::post('kepala_sekolah/{kepala_sekolah}/generate-account', [App\Http\Controllers\KepalaSekolahController::class, 'generateAccount'])->name('kepala_sekolah.generate-account');
    Route::resource('wakil_kepala_sekolah', 'App\Http\Controllers\WakilKepalaSekolahController');
    Route::resource('guru_bk', 'App\Http\Controllers\GuruBkController');
    Route::prefix('guru-bk')->name('guru_bk_layanan.')->group(function () {
        Route::get('kelas-binaan/{kelas}', [App\Http\Controllers\GuruBkLayananController::class, 'menu'])->name('menu');
        Route::get('kelas-binaan/{kelas}/layanan', [App\Http\Controllers\GuruBkLayananController::class, 'layanan'])->name('layanan');
        Route::post('kelas-binaan/{kelas}/layanan', [App\Http\Controllers\GuruBkLayananController::class, 'storeLayanan'])->name('layanan.store');
        Route::get('kelas-binaan/{kelas}/layanan/print', [App\Http\Controllers\GuruBkLayananController::class, 'printLayanan'])->name('layanan.print');
        Route::get('kelas-binaan/{kelas}/daftar-hadir', [App\Http\Controllers\GuruBkLayananController::class, 'daftarHadir'])->name('daftar_hadir');
        Route::get('kelas-binaan/{kelas}/daftar-hadir/print', [App\Http\Controllers\GuruBkLayananController::class, 'printDaftarHadir'])->name('daftar_hadir.print');
        Route::get('kelas-binaan/{kelas}/pembinaan', [App\Http\Controllers\GuruBkLayananController::class, 'pembinaan'])->name('pembinaan');
        Route::post('kelas-binaan/{kelas}/pembinaan', [App\Http\Controllers\GuruBkLayananController::class, 'storePembinaan'])->name('pembinaan.store');
        Route::get('kelas-binaan/{kelas}/pembinaan/rekap-absensi', [App\Http\Controllers\GuruBkLayananController::class, 'rekapAbsensiSiswa'])->name('pembinaan.rekap_absensi');
        Route::get('kelas-binaan/{kelas}/pembinaan/print', [App\Http\Controllers\GuruBkLayananController::class, 'printPembinaan'])->name('pembinaan.print');
        Route::get('kelas-binaan/{kelas}/kartu-kendali', [App\Http\Controllers\GuruBkLayananController::class, 'kartuKendali'])->name('kartu_kendali');
        Route::post('kelas-binaan/{kelas}/kartu-kendali', [App\Http\Controllers\GuruBkLayananController::class, 'storeKartuKendali'])->name('kartu_kendali.store');
        Route::get('kelas-binaan/{kelas}/kartu-kendali/print', [App\Http\Controllers\GuruBkLayananController::class, 'printKartuKendali'])->name('kartu_kendali.print');
        Route::get('kelas-binaan/{kelas}/tindak-lanjut', [App\Http\Controllers\GuruBkLayananController::class, 'tindakLanjut'])->name('tindak_lanjut');
        Route::post('kelas-binaan/{kelas}/tindak-lanjut', [App\Http\Controllers\GuruBkLayananController::class, 'storeTindakLanjut'])->name('tindak_lanjut.store');
        Route::get('kelas-binaan/{kelas}/tindak-lanjut/{tindakLanjut}/print', [App\Http\Controllers\GuruBkLayananController::class, 'printTindakLanjut'])->name('tindak_lanjut.print');
        Route::get('kelas-binaan/{kelas}/tindak-lanjut/{tindakLanjut}/pdf', [App\Http\Controllers\GuruBkLayananController::class, 'pdfTindakLanjut'])->name('tindak_lanjut.pdf');
    });
    Route::post('guru_piket/generate', ['App\Http\Controllers\GuruPiketController', 'generate'])->name('guru_piket.generate');
    Route::post('guru_piket/bulk-destroy', ['App\Http\Controllers\GuruPiketController', 'bulkDestroy'])->name('guru_piket.bulk_destroy');
    Route::get('guru_piket/download', ['App\Http\Controllers\GuruPiketController', 'download'])->name('guru_piket.download');
    Route::resource('guru_piket', 'App\Http\Controllers\GuruPiketController');
    Route::resource('pembina', 'App\Http\Controllers\PembinaController');
    Route::get('tenaga-pendidikan/data-saya', [TenagaPendidikanController::class, 'myData'])
        ->name('tenaga_pendidikan.my_data');
    Route::put('tenaga-pendidikan/data-saya', [TenagaPendidikanController::class, 'updateMyData'])
        ->name('tenaga_pendidikan.my_data.update');
    Route::resource('tenaga_pendidikan', TenagaPendidikanController::class);
    Route::get('tenaga_pendidikan/{tenaga_pendidikan}/generate-account', [TenagaPendidikanController::class, 'generateAccount'])->name('tenaga_pendidikan.generate-account');
    Route::get('tenaga-pendidikan-export', [TenagaPendidikanController::class, 'export'])->name('tenaga_pendidikan.export');
    Route::get('tenaga-pendidikan-template', [TenagaPendidikanController::class, 'templateDownload'])->name('tenaga_pendidikan.template');
    Route::post('tenaga-pendidikan-import', [TenagaPendidikanController::class, 'import'])->name('tenaga_pendidikan.import');
    
    // Fitur baru - Tugas Tambahan
    Route::resource('tugas_tambahan', TugasTambahanController::class);
    
    // Fitur baru - Role & Permission
    Route::resource('role_permission', RolePermissionController::class);

    Route::get('kartu-login/generate', [KartuLoginController::class, 'generatePage'])->name('kartu_login.generate');
    Route::post('kartu-login/generate', [KartuLoginController::class, 'generate'])->name('kartu_login.generate.submit');
    Route::get('kartu-login/saya', [KartuLoginController::class, 'personal'])->name('kartu_login.personal');
    Route::get('kartu-login', [KartuLoginController::class, 'index'])->name('kartu_login.index');
    
    // Fitur baru - Administrasi PTK
    Route::resource('administrasi_ptk', AdministrasiPtkController::class);
    Route::resource('dokumen_kepegawaian', DokumenKepegawaanController::class);
    Route::resource('template_dokumen', TemplateDokumenController::class);
    Route::resource('pengajuan', PengajuanController::class);
    Route::resource('verifikasi', VerifikasiController::class);
    
    Route::get('mata-pelajaran/guru', ['App\Http\Controllers\MataPelajaranController', 'guruIndex'])->name('mata_pelajaran.guru');
    Route::resource('mata_pelajaran', 'App\Http\Controllers\MataPelajaranController');
    Route::get('mata-pelajaran-export', ['App\Http\Controllers\MataPelajaranController', 'export'])->name('mata_pelajaran.export');
    Route::get('mata-pelajaran-template', ['App\Http\Controllers\MataPelajaranController', 'templateDownload'])->name('mata_pelajaran.template');
    Route::post('mata-pelajaran-import', ['App\Http\Controllers\MataPelajaranController', 'import'])->name('mata_pelajaran.import');
    
    // Tugas Guru routes
    Route::get('tugas-guru/get-kelas-by-tingkat', ['App\Http\Controllers\TugasGuruController', 'getKelasByTingkat'])->name('tugas_guru.get_kelas_by_tingkat');
    Route::get('tugas-guru/guru/{guru}', ['App\Http\Controllers\TugasGuruController', 'showByGuru'])->name('tugas_guru.show_by_guru');
    Route::get('tugas-guru/beban-kerja/export-excel', ['App\Http\Controllers\TugasGuruController', 'exportBebanKerjaExcel'])->name('tugas_guru.beban_kerja.export_excel');
    Route::get('tugas-guru/beban-kerja/export-pdf', ['App\Http\Controllers\TugasGuruController', 'exportBebanKerjaPdf'])->name('tugas_guru.beban_kerja.export_pdf');
    Route::get('tugas-guru/beban-kerja/print', ['App\Http\Controllers\TugasGuruController', 'printBebanKerja'])->name('tugas_guru.beban_kerja.print');
    Route::get('sk-tugas', [App\Http\Controllers\SkTugasController::class, 'index'])->name('sk_tugas.index');
    Route::get('sk-tugas/create', [App\Http\Controllers\SkTugasController::class, 'create'])->name('sk_tugas.create')->middleware('role:Admin');
    Route::post('sk-tugas', [App\Http\Controllers\SkTugasController::class, 'store'])->name('sk_tugas.store')->middleware('role:Admin');
    Route::get('sk-tugas/{sk_tugas}/edit', [App\Http\Controllers\SkTugasController::class, 'edit'])->name('sk_tugas.edit')->middleware('role:Admin');
    Route::put('sk-tugas/{sk_tugas}', [App\Http\Controllers\SkTugasController::class, 'update'])->name('sk_tugas.update')->middleware('role:Admin');
    Route::get('sk-tugas/{sk_tugas}/preview', [App\Http\Controllers\SkTugasController::class, 'preview'])->name('sk_tugas.preview');
    Route::post('sk-tugas/{sk_tugas}/toggle-visibility', [App\Http\Controllers\SkTugasController::class, 'toggleVisibility'])->name('sk_tugas.toggle_visibility')->middleware('role:Admin');
    Route::delete('sk-tugas/{sk_tugas}', [App\Http\Controllers\SkTugasController::class, 'destroy'])->name('sk_tugas.destroy')->middleware('role:Admin');
    Route::get('sk-tugas/{sk_tugas}/download', [App\Http\Controllers\SkTugasController::class, 'download'])->name('sk_tugas.download');

    Route::resource('tugas_guru', 'App\Http\Controllers\TugasGuruController');

    Route::get('modul-ajar', [RencanaPembelajaranController::class, 'index'])->name('rencana_pembelajaran.index');
    Route::get('modul-ajar/create', [RencanaPembelajaranController::class, 'create'])->name('rencana_pembelajaran.create');
    Route::get('modul-ajar/import-pdf', [RencanaPembelajaranController::class, 'importPdf'])->name('rencana_pembelajaran.import_pdf');
    Route::post('modul-ajar', [RencanaPembelajaranController::class, 'store'])->name('rencana_pembelajaran.store');
    Route::get('modul-ajar/{id}/edit', [RencanaPembelajaranController::class, 'edit'])->name('rencana_pembelajaran.edit');
    Route::put('modul-ajar/{id}', [RencanaPembelajaranController::class, 'update'])->name('rencana_pembelajaran.update');
    Route::post('modul-ajar/{id}/upload', [RencanaPembelajaranController::class, 'uploadDocument'])->name('rencana_pembelajaran.upload');
    Route::get('modul-ajar/{id}/preview', [RencanaPembelajaranController::class, 'preview'])->name('rencana_pembelajaran.preview');
    Route::get('modul-ajar/{id}/download', [RencanaPembelajaranController::class, 'downloadSavedDocument'])->name('rencana_pembelajaran.download');
    Route::post('modul-ajar/{id}/comment', [RencanaPembelajaranController::class, 'storeComment'])->name('rencana_pembelajaran.comment.store');
    Route::get('modul-ajar/{id}/versions', [RencanaPembelajaranController::class, 'versions'])->name('rencana_pembelajaran.versions');
    Route::post('modul-ajar/{id}/versions/{version}/restore', [RencanaPembelajaranController::class, 'restoreVersion'])->name('rencana_pembelajaran.versions.restore');
    Route::get('modul-ajar/template', [RencanaPembelajaranController::class, 'downloadTemplate'])->name('rencana_pembelajaran.template');
    Route::get('modul-ajar/template-preview', [RencanaPembelajaranController::class, 'downloadPreviewTemplate'])->name('rencana_pembelajaran.template_preview');
    Route::post('modul-ajar/import', [RencanaPembelajaranController::class, 'import'])->name('rencana_pembelajaran.import');
    Route::delete('modul-ajar/{id}', [RencanaPembelajaranController::class, 'destroy'])->name('rencana_pembelajaran.destroy');
    Route::get('modul-ajar/preview-docx', [RencanaPembelajaranController::class, 'previewDocx'])->name('rencana_pembelajaran.preview_docx');
    Route::post('modul-ajar/{id}/save-preview-docx', [RencanaPembelajaranController::class, 'savePreviewAsDocx'])->name('rencana_pembelajaran.save_preview_docx');
    Route::post('modul-ajar/{id}/sync-from-collabora', [RencanaPembelajaranController::class, 'syncFromCollabora'])->name('rencana_pembelajaran.sync_from_collabora');

    // Materi Pembelajaran routes
    Route::resource('materi_pembelajaran', 'App\Http\Controllers\MateriPembelajaranController');

    // Siswa Pembelajaran routes
    Route::prefix('siswa/pembelajaran')->name('siswa.pembelajaran.')->middleware('auth')->group(function () {
        Route::get('materi', [App\Http\Controllers\SiswaPembelajaranController::class, 'index'])->name('materi');
        Route::get('materi/{id}', [App\Http\Controllers\SiswaPembelajaranController::class, 'show'])->name('show');
    });

    // Laporan guru tidak masuk (hanya siswa dengan jabatan kelas, dicek di controller)
    Route::prefix('lapor-guru')->name('siswa.laporan_guru.')->middleware('auth')->group(function () {
        Route::get('/', [App\Http\Controllers\LaporanGuruTidakHadirController::class, 'index'])->name('index');
        Route::get('create', [App\Http\Controllers\LaporanGuruTidakHadirController::class, 'create'])->name('create');
        Route::get('jam-kbm', [App\Http\Controllers\LaporanGuruTidakHadirController::class, 'jamKbm'])->name('jam-kbm');
        Route::post('/', [App\Http\Controllers\LaporanGuruTidakHadirController::class, 'store'])->name('store');
        Route::get('{laporan}/bukti', [App\Http\Controllers\LaporanGuruTidakHadirController::class, 'bukti'])->name('bukti');
        Route::get('{laporan}/edit', [App\Http\Controllers\LaporanGuruTidakHadirController::class, 'edit'])->name('edit');
        Route::put('{laporan}', [App\Http\Controllers\LaporanGuruTidakHadirController::class, 'update'])->name('update');
        Route::delete('{laporan}', [App\Http\Controllers\LaporanGuruTidakHadirController::class, 'destroy'])->name('destroy');
    });

    // Lapor pelanggaran siswa (hanya siswa dengan jabatan kelas, dicek di controller)
    Route::prefix('lapor-pelanggaran')->name('siswa.laporan_pelanggaran.')->middleware('auth')->group(function () {
        Route::get('/', [App\Http\Controllers\LaporanPelanggaranSiswaController::class, 'index'])->name('index');
        Route::get('create', [App\Http\Controllers\LaporanPelanggaranSiswaController::class, 'create'])->name('create');
        Route::post('/', [App\Http\Controllers\LaporanPelanggaranSiswaController::class, 'store'])->name('store');
        Route::get('{laporan}/bukti', [App\Http\Controllers\LaporanPelanggaranSiswaController::class, 'bukti'])->name('bukti');
        Route::get('{laporan}/edit', [App\Http\Controllers\LaporanPelanggaranSiswaController::class, 'edit'])->name('edit');
        Route::put('{laporan}', [App\Http\Controllers\LaporanPelanggaranSiswaController::class, 'update'])->name('update');
        Route::delete('{laporan}', [App\Http\Controllers\LaporanPelanggaranSiswaController::class, 'destroy'])->name('destroy');
    });

    // Peninjauan laporan (Admin, Kepala Sekolah, Guru BK), dicek di controller
    Route::prefix('pelaporan')->name('pelaporan.')->middleware('auth')->group(function () {
        Route::get('guru-tidak-hadir', [App\Http\Controllers\PelaporanController::class, 'guruTidakHadir'])->name('guru.index');
        Route::get('statistik-guru-tidak-hadir', [App\Http\Controllers\PelaporanController::class, 'statistikGuruTidakHadir'])->name('guru.statistik');
        Route::get('guru-tidak-hadir/{laporan}/bukti', [App\Http\Controllers\PelaporanController::class, 'buktiGuruTidakHadir'])->name('guru.bukti');
        Route::get('pelanggaran-siswa', [App\Http\Controllers\PelaporanController::class, 'pelanggaranSiswa'])->name('pelanggaran.index');
        Route::get('pelanggaran-siswa/{laporan}/bukti', [App\Http\Controllers\PelaporanController::class, 'buktiPelanggaranSiswa'])->name('pelanggaran.bukti');
        Route::patch('guru-tidak-hadir/bulk-verifikasi', [App\Http\Controllers\PelaporanController::class, 'bulkVerifikasiGuruTidakHadir'])->name('guru.bulk-verifikasi');
        Route::patch('guru-tidak-hadir/{laporan}/status', [App\Http\Controllers\PelaporanController::class, 'updateStatusGuruTidakHadir'])->name('guru.status');
        Route::patch('guru-tidak-hadir/{laporan}/aksi', [App\Http\Controllers\PelaporanController::class, 'updateAksiGuruTidakHadir'])->name('guru.aksi');
        Route::patch('pelanggaran-siswa/{laporan}/status', [App\Http\Controllers\PelaporanController::class, 'updateStatusPelanggaranSiswa'])->name('pelanggaran.status');
    });

    // Inbox siswa dengan jabatan kelas: status tindak lanjut laporan miliknya
    Route::get('inbox', [App\Http\Controllers\InboxLaporanController::class, 'index'])->name('inbox.index')->middleware('auth');
    
    Route::resource('kegiatan', 'App\Http\Controllers\KegiatanController');

    // Pengembangan Diri module
    Route::get('pengembangan', [App\Http\Controllers\PengembanganController::class, 'index'])->name('pengembangan.index');
    Route::get('pengembangan/create', [App\Http\Controllers\PengembanganController::class, 'create'])->name('pengembangan.create');
    Route::post('pengembangan', [App\Http\Controllers\PengembanganController::class, 'store'])->name('pengembangan.store');
    // Pengembangan template sertifikat
    Route::get('pengembangan/templates', [App\Http\Controllers\PengembanganTemplateController::class, 'index'])->name('pengembangan.templates.index');
    Route::get('pengembangan/templates/create', [App\Http\Controllers\PengembanganTemplateController::class, 'create'])->name('pengembangan.templates.create');
    Route::post('pengembangan/templates', [App\Http\Controllers\PengembanganTemplateController::class, 'store'])->name('pengembangan.templates.store');
    Route::get('pengembangan/templates/{id}/edit', [App\Http\Controllers\PengembanganTemplateController::class, 'edit'])->name('pengembangan.templates.edit');
    Route::put('pengembangan/templates/{id}', [App\Http\Controllers\PengembanganTemplateController::class, 'update'])->name('pengembangan.templates.update');
    Route::delete('pengembangan/templates/{id}', [App\Http\Controllers\PengembanganTemplateController::class, 'destroy'])->name('pengembangan.templates.destroy');
    Route::get('pengembangan/sertifikat/my', [App\Http\Controllers\PengembanganController::class, 'myCertificates'])->name('pengembangan.my_certificates');
    Route::get('pengembangan/sertifikat/{id}/preview', [App\Http\Controllers\PengembanganController::class, 'viewCertificate'])->name('pengembangan.certificates.preview');
    Route::get('pengembangan/sertifikat/{id}/download', [App\Http\Controllers\PengembanganController::class, 'downloadCertificate'])->name('pengembangan.certificates.download');
    Route::post('pengembangan/sertifikat/{id}/toggle-visibility', [App\Http\Controllers\PengembanganController::class, 'toggleCertificateVisibility'])->name('pengembangan.certificates.toggle_visibility');
    Route::post('pengembangan/{id}/toggle-certificates-visibility', [App\Http\Controllers\PengembanganController::class, 'toggleAllCertificatesVisibility'])->name('pengembangan.certificates.toggle_visibility_all');
    Route::delete('pengembangan/sertifikat/{id}', [App\Http\Controllers\PengembanganController::class, 'destroyCertificate'])->name('pengembangan.certificates.destroy');
    Route::delete('pengembangan/sertifikat/{id}/bukti/{type}/{index?}', [App\Http\Controllers\PengembanganController::class, 'destroyCertificateEvidence'])->name('pengembangan.certificates.evidence.destroy');
    Route::post('pengembangan/bulk-hapus-sertifikat', [App\Http\Controllers\PengembanganController::class, 'bulkDestroyCertificates'])->name('pengembangan.certificates.bulk_destroy');
    
    Route::get('pengembangan/{id}', [App\Http\Controllers\PengembanganController::class, 'show'])->name('pengembangan.show');
    Route::post('pengembangan/{id}/generate-certificates', [App\Http\Controllers\PengembanganController::class, 'generateCertificates'])->name('pengembangan.generate_certificates');
    Route::get('pengembangan/{id}/edit', [App\Http\Controllers\PengembanganController::class, 'edit'])->name('pengembangan.edit');
    Route::put('pengembangan/{id}', [App\Http\Controllers\PengembanganController::class, 'update'])->name('pengembangan.update');
    Route::delete('pengembangan/{id}', [App\Http\Controllers\PengembanganController::class, 'destroy'])->name('pengembangan.destroy');
    Route::get('pengembangan/{id}/preview-certificate', [App\Http\Controllers\PengembanganController::class, 'previewCertificate'])->name('pengembangan.preview_certificate');
    
    // ASC Timetable routes
    Route::get('asc-timetable', ['App\Http\Controllers\AscTimetableController', 'index'])->name('asc_timetable.index');
    Route::post('asc-timetable/parse', ['App\Http\Controllers\AscTimetableController', 'parseXml'])->name('asc_timetable.parse');
    Route::post('asc-timetable/confirm-import', ['App\Http\Controllers\AscTimetableController', 'confirmImport'])->name('asc_timetable.confirm_import');
    Route::get('asc-timetable/download-template', ['App\Http\Controllers\AscTimetableController', 'downloadTemplate'])->name('asc_timetable.download_template');
    
    // User Management routes
    Route::get('users/admin', [UserManagementController::class, 'index'])->name('users.admin')->defaults('role', 'Admin');
    Route::resource('users', UserManagementController::class)->only(['index','create','store','show','edit','update','destroy']);
    Route::patch('users/{user}/activate', [UserManagementController::class, 'activate'])->name('users.activate');
    Route::get('users/export/excel', [UserManagementController::class, 'export'])->name('users.export');
    Route::get('users/template/download', [UserManagementController::class, 'templateDownload'])->name('users.template');
    Route::post('users/import/excel', [UserManagementController::class, 'import'])->name('users.import');
    Route::delete('users/bulk/delete', [UserManagementController::class, 'bulkDelete'])->name('users.bulkDelete');

    Route::get('guru/absensi/pengajuan', [App\Http\Controllers\PengajuanAbsensiGuruController::class, 'index'])
        ->name('guru.absensi_guru.pengajuan');
    Route::post('guru/absensi/pengajuan', [App\Http\Controllers\PengajuanAbsensiGuruController::class, 'store'])
        ->name('guru.absensi_guru.pengajuan.store');
    Route::get('guru/absensi/pengajuan/{pengajuan}/bukti', [App\Http\Controllers\PengajuanAbsensiGuruController::class, 'bukti'])
        ->name('guru.absensi_guru.pengajuan.bukti');

    // Settings routes (tahun ajaran & semester) - Only Admin and Kepala Sekolah
    Route::middleware(['admin.or.kepala'])->group(function () {
        Route::get('/setting', [SettingController::class, 'index'])->name('tahun_ajaran.index');
        Route::middleware('role:Admin')->group(function () {
            Route::get('/setting/api', [SettingController::class, 'api'])->name('setting.api');
            Route::post('/setting/api/keys', [SettingController::class, 'generateApiKey'])->name('setting.api.keys.generate');
            Route::get('/setting/api/keys/{apiKey}', [SettingController::class, 'showApiKey'])->name('setting.api.keys.show');
            Route::get('/setting/api/keys/{apiKey}/edit', [SettingController::class, 'editApiKey'])->name('setting.api.keys.edit');
            Route::put('/setting/api/keys/{apiKey}', [SettingController::class, 'updateApiKey'])->name('setting.api.keys.update');
            Route::post('/setting/api/keys/{apiKey}/revoke', [SettingController::class, 'revokeApiKey'])->name('setting.api.keys.revoke');
            Route::delete('/setting/api/keys/{apiKey}', [SettingController::class, 'deleteApiKey'])->name('setting.api.keys.delete');
            Route::post('/setting/cbt-sso', [SettingController::class, 'updateCbtSso'])->name('setting.cbt-sso.update');
            Route::get('/setting/kata-terlarang', [KataTerlarangController::class, 'index'])->name('setting.kata_terlarang');
            Route::post('/setting/kata-terlarang', [KataTerlarangController::class, 'store'])->name('setting.kata_terlarang.store');
            Route::delete('/setting/kata-terlarang/{kataTerlarang}', [KataTerlarangController::class, 'destroy'])->name('setting.kata_terlarang.destroy');
        });
        Route::get('/setting/tahun-ajaran', [SettingController::class, 'tahunAjaran'])->name('setting.tahun_ajaran');
        Route::get('/setting/tahun-ajaran/create', [SettingController::class, 'createTahunAjaran'])->name('setting.tahun_ajaran.create');
        Route::post('/setting/tahun-ajaran', [SettingController::class, 'storeTahunAjaran'])->name('setting.tahun_ajaran.store');
        Route::get('/setting/tahun-ajaran/{tahunAjaran}', [SettingController::class, 'showTahunAjaran'])->name('setting.tahun_ajaran.show');
        Route::get('/setting/tahun-ajaran/{tahunAjaran}/edit', [SettingController::class, 'editTahunAjaran'])->name('setting.tahun_ajaran.edit');
        Route::put('/setting/tahun-ajaran/{tahunAjaran}', [SettingController::class, 'updateTahunAjaran'])->name('setting.tahun_ajaran.update');
        Route::delete('/setting/tahun-ajaran/{tahunAjaran}', [SettingController::class, 'destroyTahunAjaran'])->name('setting.tahun_ajaran.destroy');
        Route::post('/setting/tahun-ajaran/{tahunAjaran}/activate', [SettingController::class, 'activateTahunAjaran'])->name('setting.tahun_ajaran.activate');
        Route::post('/setting/tahun-ajaran/{tahunAjaran}/deactivate', [SettingController::class, 'deactivateTahunAjaran'])->name('setting.tahun_ajaran.deactivate');

        Route::get('/setting/semester', [SettingController::class, 'semester'])->name('setting.semester');
        Route::get('/setting/semester/create', [SettingController::class, 'createSemester'])->name('setting.semester.create');
        Route::post('/setting/semester', [SettingController::class, 'storeSemester'])->name('setting.semester.store');
        Route::get('/setting/semester/{semester}', [SettingController::class, 'showSemester'])->name('setting.semester.show');
        Route::get('/setting/semester/{semester}/edit', [SettingController::class, 'editSemester'])->name('setting.semester.edit');
        Route::put('/setting/semester/{semester}', [SettingController::class, 'updateSemester'])->name('setting.semester.update');
        Route::delete('/setting/semester/{semester}', [SettingController::class, 'destroySemester'])->name('setting.semester.destroy');
        Route::post('/setting/semester/{semester}/activate', [SettingController::class, 'activateSemester'])->name('setting.semester.activate');
        Route::post('/setting/semester/{semester}/deactivate', [SettingController::class, 'deactivateSemester'])->name('setting.semester.deactivate');
        
        Route::get('/setting/header', [SettingController::class, 'header'])->name('setting.header');
        Route::put('/setting/header', [SettingController::class, 'updateHeader'])->name('setting.header.update');
        Route::get('/setting/absensi', [SettingController::class, 'absensi'])->name('setting.absensi');
        Route::put('/setting/absensi', [SettingController::class, 'updateAbsensi'])->name('setting.absensi.update');
        Route::middleware('role:Admin')->put('/setting/absensi/guru-piket', [SettingController::class, 'updateGuruPiketAttendance'])->name('setting.absensi.guru_piket.update');
        Route::get('/setting/agenda', [SettingController::class, 'agenda'])->name('setting.agenda');
        Route::put('/setting/agenda', [SettingController::class, 'updateAgenda'])->name('setting.agenda.update');
        Route::middleware('role:Admin')->group(function () {
            Route::get('/setting/guru-piket-popup', [SettingController::class, 'guruPiketPopup'])->name('setting.guru_piket_popup');
            Route::put('/setting/guru-piket-popup', [SettingController::class, 'updateGuruPiketPopup'])->name('setting.guru_piket_popup.update');
        });
        Route::get('/setting/menu', [SettingController::class, 'menu'])->name('setting.menu');
        Route::post('/setting/menu', [SettingController::class, 'updateMenu'])->name('setting.menu.update');
        Route::get('/setting/editor', [SettingController::class, 'editor'])->name('setting.editor');
        Route::middleware('role:Admin')->group(function () {
            Route::get('/setting/link-publik', fn () => view('setting.public_links'))->name('setting.public-links');
        });
        Route::put('/setting/editor', [SettingController::class, 'updateEditor'])->name('setting.editor.update');
        Route::get('/setting/integrasi', [IntegrationSettingsController::class, 'edit'])->middleware('role:Admin')->name('setting.integrations');
        Route::put('/setting/integrasi', [IntegrationSettingsController::class, 'update'])->middleware('role:Admin')->name('setting.integrations.update');
        Route::put('/setting/jadwal-visibility', [SettingController::class, 'updateJadwalVisibility'])->name('setting.jadwal_visibility.update');
        // Database backup settings and actions
        Route::get('/setting/backup', [SettingController::class, 'backupIndex'])->name('setting.backup');
        Route::post('/setting/backup/manual', [SettingController::class, 'backupManual'])->name('setting.backup.manual');
        Route::post('/setting/backup/settings', [SettingController::class, 'backupUpdateSettings'])->name('setting.backup.settings');
        Route::get('/setting/backup/download/{name}', [SettingController::class, 'backupDownload'])->name('setting.backup.download');
        Route::delete('/setting/backup/{name}', [SettingController::class, 'backupDelete'])->name('setting.backup.delete');
        Route::post('/setting/backup/profile/export', [SettingController::class, 'backupProfileExport'])->name('setting.backup.profile.export');
        Route::get('/setting/backup/profile/download/{name}', [SettingController::class, 'backupProfileDownload'])->name('setting.backup.profile.download');
        Route::delete('/setting/backup/profile/{name}', [SettingController::class, 'backupProfileDelete'])->name('setting.backup.profile.delete');
        Route::post('/setting/backup/profile/import', [SettingController::class, 'backupProfileImport'])->name('setting.backup.profile.import');
        Route::post('/setting/backup/database/import', [SettingController::class, 'backupDatabaseImport'])->name('setting.backup.database.import');
        // About: server specs & library/plugin status
        Route::get('/setting/about', [SettingController::class, 'about'])->name('setting.about');
        Route::post('/setting/about/check-update', [SettingController::class, 'checkForUpdates'])->name('setting.about.check_update');
        Route::post('/setting/about/update', [SettingController::class, 'applyUpdate'])->name('setting.about.update');
        Route::post('/setting/about/bump-from-git', [SettingController::class, 'bumpVersionFromGit'])->name('setting.about.bump_from_git');
        Route::post('/setting/about/install/{type}', [SettingController::class, 'installLibrary'])->name('setting.about.install')->where('type', 'composer|npm');
        // Admin Help page management (list/create/edit/delete)
        Route::get('/help/admin', [App\Http\Controllers\HelpController::class, 'adminIndex'])->name('help.admin.index');
        Route::get('/help/admin/create', [App\Http\Controllers\HelpController::class, 'create'])->name('help.admin.create');
        Route::post('/help/admin', [App\Http\Controllers\HelpController::class, 'storeAdmin'])->name('help.admin.store');
        Route::get('/help/admin/{slug}/edit', [App\Http\Controllers\HelpController::class, 'edit'])->name('help.admin.edit');
        Route::put('/help/admin/{slug}', [App\Http\Controllers\HelpController::class, 'update'])->name('help.admin.update');
        Route::delete('/help/admin/{slug}', [App\Http\Controllers\HelpController::class, 'destroy'])->name('help.admin.destroy');
        
        // Admin Absensi Guru
        Route::prefix('admin/absensi-guru')->name('admin.absensi_guru.')->group(function () {
            Route::get('/log-perubahan', [App\Http\Controllers\AttendanceAuditController::class, 'index'])
                ->middleware('role:Admin')
                ->name('audit');
            Route::get('/log-perubahan/data', [App\Http\Controllers\AttendanceAuditController::class, 'feed'])
                ->middleware('role:Admin')
                ->name('audit.feed');
            Route::get('/', [App\Http\Controllers\AdminAbsensiGuruController::class, 'index'])->name('index');
            Route::post('/store', [App\Http\Controllers\AdminAbsensiGuruController::class, 'store'])->name('store');
            Route::post('/bulk-store', [App\Http\Controllers\AdminAbsensiGuruController::class, 'bulkStore'])->name('bulk_store');
            Route::post('/hadir-semua', [App\Http\Controllers\AdminAbsensiGuruController::class, 'hadirSemua'])->name('hadir_semua');
            Route::delete('/delete', [App\Http\Controllers\AdminAbsensiGuruController::class, 'delete'])->name('delete');
            Route::post('/lock', [App\Http\Controllers\AdminAbsensiGuruController::class, 'toggleLock'])->name('lock');
            Route::post('/lock-all', [App\Http\Controllers\AdminAbsensiGuruController::class, 'toggleAllLocks'])->name('lock_all');
            Route::get('/laporan', [App\Http\Controllers\AdminAbsensiGuruController::class, 'laporan'])->name('laporan');
            Route::post('/pengajuan/{pengajuan}/verifikasi', [App\Http\Controllers\AdminAbsensiGuruController::class, 'verifikasiPengajuan'])
                ->middleware('role:Admin')
                ->name('pengajuan.verifikasi');
            Route::get('/pengajuan/{pengajuan}/bukti', [App\Http\Controllers\AdminAbsensiGuruController::class, 'buktiPengajuan'])
                ->middleware('role:Admin')
                ->name('pengajuan.bukti');
        });
    });

    Route::prefix('piket/absensi-guru')->name('piket.absensi_guru.')->group(function () {
        Route::get('/', [App\Http\Controllers\AdminAbsensiGuruController::class, 'index'])->name('index');
        Route::post('/store', [App\Http\Controllers\AdminAbsensiGuruController::class, 'store'])->name('store');
        Route::post('/bulk-store', [App\Http\Controllers\AdminAbsensiGuruController::class, 'bulkStore'])->name('bulk_store');
        Route::post('/hadir-semua', [App\Http\Controllers\AdminAbsensiGuruController::class, 'hadirSemua'])->name('hadir_semua');
        Route::delete('/delete', [App\Http\Controllers\AdminAbsensiGuruController::class, 'delete'])->name('delete');
        Route::get('/laporan', [App\Http\Controllers\AdminAbsensiGuruController::class, 'laporan'])->name('laporan');
    });

    Route::get('guru/absensi/laporan', [App\Http\Controllers\AdminAbsensiGuruController::class, 'laporan'])
        ->middleware(['auth', 'role:Guru|Guru Mapel|Guru Kelas|Wali Kelas|Guru BK|Guru Piket|Pembina'])
        ->name('guru.absensi_guru.laporan');
    
    // Profile routes
    Route::middleware(['auth', 'tenaga_pendidikan.access'])->group(function () {
        Route::get('integrations/erapor/sso', [EraporSsoController::class, 'redirect'])->name('integrations.erapor.sso');
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::get('/panduan', [ProfileController::class, 'panduan'])->name('profile.panduan');
        Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.updatePassword');
    });
});

// Collabora Online WOPI routes (no auth required for Collabora server calls)
Route::prefix('collabora')->name('collabora.')->group(function () {
    Route::get('wopi/files/{tempKey}', [App\Http\Controllers\CollaboraController::class, 'checkFileInfo'])->name('check_file_info');
    Route::get('wopi/files/{tempKey}/contents', [App\Http\Controllers\CollaboraController::class, 'getFile'])->name('get_file');
    Route::post('wopi/files/{tempKey}', [App\Http\Controllers\CollaboraController::class, 'putFile'])->name('put_file_base');
    Route::post('wopi/files/{tempKey}/contents', [App\Http\Controllers\CollaboraController::class, 'putFile'])->name('put_file');
    Route::post('wopi/files/{tempKey}/lock', [App\Http\Controllers\CollaboraController::class, 'lock'])->name('lock');
    Route::post('wopi/files/{tempKey}/unlock', [App\Http\Controllers\CollaboraController::class, 'unlock'])->name('unlock');
    Route::post('wopi/files/{tempKey}/refreshLock', [App\Http\Controllers\CollaboraController::class, 'refreshLock'])->name('refresh_lock');
});

// Public Help pages (no auth required)
Route::get('/help', [App\Http\Controllers\HelpController::class, 'publicIndex'])->name('help.public.index');
Route::get('/help/{slug}', [App\Http\Controllers\HelpController::class, 'show'])->name('help.show');

// File serving route - serve storage files via controller instead of direct symlink
Route::get('/storage/{path}', [App\Http\Controllers\FileServeController::class, 'serve'])->where('path', '.*');

// Theme demo route (preview Material Dashboard assets)
Route::get('/theme-demo', function(){
    return view('material_home');
});
