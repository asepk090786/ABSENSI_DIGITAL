<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\AbsensiGuru;
use App\Models\AbsensiGuruLog;
use App\Models\Guru;
use App\Models\PengajuanAbsensiGuru;
use App\Models\Role;
use App\Models\Semester;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PengajuanAbsensiGuruTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        Storage::fake('local');
    }

    public function test_guru_can_submit_approval_is_written_to_daily_attendance_and_rejection_does_not_change_it(): void
    {
        $tahunAjaran = TahunAjaran::create(['nama_tahun' => '2026/2027', 'is_active' => true]);
        Semester::create([
            'tahun_ajaran_id' => $tahunAjaran->id,
            'nama_semester' => 'Ganjil',
            'is_active' => true,
        ]);

        $guru = Guru::create(['nama' => 'Guru Pengaju', 'is_active' => true]);
        $guruUser = $this->createUserWithRole('Guru', $guru);
        $adminGuru = Guru::create(['nama' => 'Admin Absensi']);
        $admin = $this->createUserWithRole('Admin', $adminGuru);
        $tanggal = '2026-11-04';

        $this->actingAs($guruUser)
            ->get(route('guru.absensi_guru.pengajuan'))
            ->assertOk()
            ->assertSee('Buat Pengajuan')
            ->assertSee('Dinas Luar');

        $this->actingAs($guruUser)
            ->post(route('guru.absensi_guru.pengajuan.store'), [
                'tanggal' => $tanggal,
                'status_absensi' => 'izin',
                'keterangan' => 'Keperluan keluarga',
                'bukti' => UploadedFile::fake()->create('surat-izin.pdf', 20, 'application/pdf'),
            ])
            ->assertRedirect(route('guru.absensi_guru.pengajuan'))
            ->assertSessionHas('success');

        $pengajuan = PengajuanAbsensiGuru::firstOrFail();
        $this->assertSame($guru->id, $pengajuan->guru_id);
        $this->assertSame(PengajuanAbsensiGuru::STATUS_MENUNGGU, $pengajuan->status_verifikasi);
        $this->assertSame('surat-izin.pdf', $pengajuan->bukti_nama);
        Storage::disk('local')->assertExists($pengajuan->bukti_path);
        $this->assertDatabaseMissing('absensi_guru', [
            'guru_id' => $guru->id,
            'tanggal' => $tanggal,
        ]);

        $this->actingAs($guruUser)
            ->post(route('guru.absensi_guru.pengajuan.store'), [
                'tanggal' => $tanggal,
                'status_absensi' => 'sakit',
                'keterangan' => 'Pengajuan ganda',
            ])
            ->assertSessionHasErrors('tanggal');

        $this->actingAs($admin)
            ->get(route('admin.absensi_guru.index', ['tanggal' => $tanggal]))
            ->assertOk()
            ->assertSee('Keperluan keluarga')
            ->assertSee('Setujui')
            ->assertSee(route('admin.absensi_guru.pengajuan.bukti', $pengajuan), false);

        $this->actingAs($admin)
            ->get(route('admin.absensi_guru.pengajuan.bukti', $pengajuan))
            ->assertDownload('surat-izin.pdf');

        $this->actingAs($guruUser)
            ->get(route('guru.absensi_guru.pengajuan'))
            ->assertOk()
            ->assertSee(route('guru.absensi_guru.pengajuan.bukti', $pengajuan), false);

        $guruLain = Guru::create(['nama' => 'Guru Lain', 'is_active' => true]);
        $guruLainUser = $this->createUserWithRole('Guru', $guruLain);
        $this->actingAs($guruLainUser)
            ->get(route('guru.absensi_guru.pengajuan.bukti', $pengajuan))
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('admin.absensi_guru.pengajuan.verifikasi', $pengajuan), [
                'keputusan' => PengajuanAbsensiGuru::STATUS_DISETUJUI,
            ])
            ->assertRedirect(route('admin.absensi_guru.index', ['tanggal' => $tanggal]))
            ->assertSessionHas('success');

        $this->assertSame(PengajuanAbsensiGuru::STATUS_DISETUJUI, $pengajuan->fresh()->status_verifikasi);
        $absensi = AbsensiGuru::where('guru_id', $guru->id)->whereDate('tanggal', $tanggal)->firstOrFail();
        $this->assertSame('izin', $absensi->status);
        $this->assertSame('Keperluan keluarga', $absensi->keterangan);
        $this->assertSame(1, AbsensiGuruLog::where('absensi_guru_id', $absensi->id)->count());
        $this->actingAs($admin)
            ->get(route('admin.absensi_guru.index', ['tanggal' => $tanggal]))
            ->assertOk()
            ->assertSee('status-izin', false)
            ->assertSee('Keperluan keluarga');

        $pengajuanDitolak = PengajuanAbsensiGuru::create([
            'user_id' => $guruUser->id,
            'guru_id' => $guru->id,
            'tanggal' => '2026-11-05',
            'status_absensi' => 'dinas_luar',
            'keterangan' => 'Tugas luar sekolah',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.absensi_guru.pengajuan.verifikasi', $pengajuanDitolak), [
                'keputusan' => PengajuanAbsensiGuru::STATUS_DITOLAK,
            ])
            ->assertSessionHas('success');

        $this->assertSame(PengajuanAbsensiGuru::STATUS_DITOLAK, $pengajuanDitolak->fresh()->status_verifikasi);
        $this->assertDatabaseMissing('absensi_guru', [
            'guru_id' => $guru->id,
            'tanggal' => '2026-11-05',
        ]);
    }

    public function test_non_admin_cannot_verify_teacher_attendance_requests(): void
    {
        $guru = Guru::create(['nama' => 'Guru Pengaju', 'is_active' => true]);
        $guruUser = $this->createUserWithRole('Guru', $guru);
        $pengajuan = PengajuanAbsensiGuru::create([
            'user_id' => $guruUser->id,
            'guru_id' => $guru->id,
            'tanggal' => '2026-11-04',
            'status_absensi' => 'sakit',
            'keterangan' => 'Sakit',
        ]);

        $this->actingAs($guruUser)
            ->post(route('admin.absensi_guru.pengajuan.verifikasi', $pengajuan), [
                'keputusan' => PengajuanAbsensiGuru::STATUS_DISETUJUI,
            ])
            ->assertForbidden();

        $this->assertSame(PengajuanAbsensiGuru::STATUS_MENUNGGU, $pengajuan->fresh()->status_verifikasi);
    }

    private function createUserWithRole(string $roleName, Guru $guru): User
    {
        $role = Role::firstOrCreate(['role_name' => $roleName]);

        return User::factory()->create([
            'role_id' => $role->id,
            'guru_id' => $guru->id,
            'is_active' => true,
        ]);
    }
}
