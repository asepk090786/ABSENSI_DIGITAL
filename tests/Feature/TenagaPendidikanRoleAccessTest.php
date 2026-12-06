<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Semester;
use App\Models\TenagaPendidikan;
use App\Models\TahunAjaran;
use App\Models\TugasTambahan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Http\Middleware\VerifyCsrfToken;
use Tests\TestCase;

class TenagaPendidikanRoleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
    }

    public function test_tenaga_pendidikan_dashboard_and_access_are_limited_to_own_data_and_selected_modules(): void
    {
        [$user, $tenagaPendidikan] = $this->createTenagaPendidikanUser('Staf Sendiri');
        [, $otherTenagaPendidikan] = $this->createTenagaPendidikanUser('Staf Lain');
        $ownTask = $this->createTask($tenagaPendidikan, 'Menangani perpustakaan');
        $otherTask = $this->createTask($otherTenagaPendidikan, 'Mengelola laboratorium');

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Dashboard Tenaga Pendidikan')
            ->assertSee('Menangani perpustakaan')
            ->assertSee(route('tenaga_pendidikan.my_data'), false)
            ->assertDontSee('Mengelola laboratorium');

        $this->get(route('tenaga_pendidikan.my_data'))
            ->assertOk()
            ->assertSee('Staf Sendiri')
            ->assertDontSee('Staf Lain');

        $this->put(route('tenaga_pendidikan.my_data.update'), [
            'nama' => 'Staf Sendiri Baru',
            'nip' => 'TP-001',
            'jabatan' => 'Petugas Perpustakaan',
            'email' => 'sendiri@example.test',
            'telepon' => '08123456789',
            'alamat' => 'Alamat sendiri',
            'jenis_kelamin' => 'P',
        ])->assertRedirect(route('tenaga_pendidikan.my_data'));

        $this->assertDatabaseHas('tenaga_pendidikan', [
            'id' => $tenagaPendidikan->id,
            'nama' => 'Staf Sendiri Baru',
            'jabatan' => 'Petugas Perpustakaan',
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Staf Sendiri Baru',
            'email' => 'sendiri@example.test',
        ]);

        $this->put(route('profile.update'), [
            'name' => 'Staf Diperbarui dari Profil',
            'nip' => 'TP-002',
        ])->assertRedirect(route('profile.edit'));

        $this->assertDatabaseHas('tenaga_pendidikan', [
            'id' => $tenagaPendidikan->id,
            'nama' => 'Staf Diperbarui dari Profil',
            'nip' => 'TP-002',
        ]);

        $this->get(route('tugas_tambahan.index'))
            ->assertOk()
            ->assertSee('Menangani perpustakaan')
            ->assertDontSee('Mengelola laboratorium')
            ->assertDontSee(route('tugas_tambahan.edit', $ownTask), false);

        $this->get(route('tugas_tambahan.show', $ownTask))
            ->assertOk()
            ->assertSee('Menangani perpustakaan');
        $this->get(route('tugas_tambahan.show', $otherTask))->assertForbidden();
        $this->get(route('tugas_tambahan.create'))->assertForbidden();
        $this->get(route('tenaga_pendidikan.index'))->assertForbidden();
        $this->get(route('users.index'))->assertForbidden();

        $this->get(route('administrasi_ptk.index'))->assertOk();
        $this->get(route('dokumen_kepegawaian.index'))->assertOk();
        $this->get(route('pengajuan.index'))->assertOk();
    }

    public function test_admin_retains_full_tenaga_pendidikan_and_task_management_access(): void
    {
        $admin = $this->createUserWithRole('Admin');
        [, $tenagaPendidikan] = $this->createTenagaPendidikanUser('Staf Admin');
        $task = $this->createTask($tenagaPendidikan, 'Tugas Admin');

        $this->actingAs($admin)
            ->get(route('tenaga_pendidikan.index'))
            ->assertOk()
            ->assertSee('Staf Admin');

        $this->get(route('tugas_tambahan.show', $task))->assertOk()->assertSee('Tugas Admin');
        $this->get(route('tugas_tambahan.create'))->assertOk();
    }

    public function test_tenaga_pendidikan_role_is_shown_in_staff_user_list(): void
    {
        $admin = $this->createUserWithRole('Admin');
        [$tenagaPendidikanUser] = $this->createTenagaPendidikanUser('Staf Terdaftar');

        $this->actingAs($admin)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('Staf Terdaftar')
            ->assertSee('Tenaga Pendidikan');
    }

    public function test_kepala_tata_usaha_uses_admin_scope_and_syncs_its_personnel_profile(): void
    {
        $role = Role::firstOrCreate(['role_name' => 'Kepala Tata Usaha']);
        $record = TenagaPendidikan::create([
            'nama' => 'Kepala TU Sendiri',
            'email' => 'kepala.tu@example.test',
            'jenis_kelamin' => 'P',
        ]);
        $user = User::factory()->create([
            'name' => $record->nama,
            'role_id' => $role->id,
            'tenaga_pendidikan_id' => $record->id,
            'is_active' => true,
        ]);
        [, $otherRecord] = $this->createTenagaPendidikanUser('Staf Lain');
        $ownTask = $this->createTask($record, 'Tugas Kepala TU');
        $this->createTask($otherRecord, 'Tugas Staf Lain');

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertViewIs('dashboard.admin');

        $this->get(route('tugas_tambahan.index'))
            ->assertOk()
            ->assertSee('Tugas Kepala TU')
            ->assertSee('Tugas Staf Lain');
        $this->get(route('tugas_tambahan.show', $ownTask))->assertOk();
        $this->get(route('tenaga_pendidikan.my_data'))->assertOk();
        $this->get(route('users.index'))->assertOk();
        $this->get(route('tugas_tambahan.create'))->assertOk();

        $this->put(route('profile.update'), [
            'name' => 'Kepala TU Diperbarui',
            'nip' => 'KTU-001',
        ])->assertRedirect(route('profile.edit'));

        $this->assertDatabaseHas('tenaga_pendidikan', [
            'id' => $record->id,
            'nama' => 'Kepala TU Diperbarui',
            'nip' => 'KTU-001',
        ]);
    }

    public function test_admin_can_create_a_kepala_tata_usaha_account_linked_to_personnel_data(): void
    {
        $admin = $this->createUserWithRole('Admin');
        $role = Role::firstOrCreate(['role_name' => 'Kepala Tata Usaha']);
        $record = TenagaPendidikan::create([
            'nama' => 'Kepala TU Baru',
            'email' => 'kepala.tu.baru@example.test',
            'jenis_kelamin' => 'P',
        ]);

        $this->actingAs($admin)
            ->get(route('users.create'))
            ->assertOk()
            ->assertSee('Kepala Tata Usaha')
            ->assertSee('Tenaga Pendidikan');

        $this->post(route('users.store'), [
            'name' => $record->nama,
            'jenis_kelamin' => 'P',
            'role_id' => $role->id,
            'tenaga_pendidikan_id' => $record->id,
            'username' => 'kepala-tu-baru',
            'email' => $record->email,
            'password' => 'password123',
        ])->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'name' => $record->nama,
            'role_id' => $role->id,
            'tenaga_pendidikan_id' => $record->id,
        ]);

        $user = User::where('username', 'kepala-tu-baru')->firstOrFail();
        $this->get(route('users.edit', $user))
            ->assertOk()
            ->assertSee('Kepala Tata Usaha')
            ->assertSee('Tenaga Pendidikan');
    }

    public function test_tenaga_pendidikan_form_can_create_a_kepala_tata_usaha_account(): void
    {
        $admin = $this->createUserWithRole('Admin');
        $role = Role::firstOrCreate(['role_name' => 'Kepala Tata Usaha']);

        $this->actingAs($admin)
            ->get(route('tenaga_pendidikan.create'))
            ->assertOk()
            ->assertSee('Kepala Tata Usaha');

        $this->post(route('tenaga_pendidikan.store'), [
            'nama' => 'Kepala TU Form',
            'jenis_kelamin' => 'P',
            'email' => 'kepala.tu.form@example.test',
            'username' => 'kepala-tu-form',
            'role_id' => $role->id,
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('tenaga_pendidikan.index'));

        $this->assertDatabaseHas('users', [
            'name' => 'Kepala TU Form',
            'role_id' => $role->id,
        ]);
    }

    public function test_kepala_tata_usaha_has_admin_access_without_attendance_audit_and_can_lock_attendance(): void
    {
        $tahunAjaran = TahunAjaran::create(['nama_tahun' => '2026/2027', 'is_active' => true]);
        Semester::create([
            'tahun_ajaran_id' => $tahunAjaran->id,
            'nama_semester' => 'Ganjil',
            'is_active' => true,
        ]);

        $role = Role::firstOrCreate(['role_name' => 'Kepala Tata Usaha']);
        $record = TenagaPendidikan::create([
            'nama' => 'Kepala TU Absensi',
            'email' => 'kepala.tu.absensi@example.test',
            'jenis_kelamin' => 'P',
        ]);
        $kepalaTu = User::factory()->create([
            'name' => $record->nama,
            'role_id' => $role->id,
            'tenaga_pendidikan_id' => $record->id,
            'is_active' => true,
        ]);
        $guru = \App\Models\Guru::create(['nama' => 'Guru Target Absensi']);
        $tanggal = '2026-10-24';

        $this->actingAs($kepalaTu)
            ->get(route('users.index'))
            ->assertOk();

        $this->get(route('admin.absensi_guru.index', ['tanggal' => $tanggal]))
            ->assertOk()
            ->assertSee('Kunci')
            ->assertSee('Kunci Semua')
            ->assertDontSee('Log Perubahan')
            ->assertDontSee('Log Absensi');

        $this->post(route('admin.absensi_guru.store'), [
            'tanggal' => $tanggal,
            'guru_id' => $guru->id,
            'status' => 'hadir',
        ])->assertSessionHas('success', 'Absensi guru berhasil disimpan.');

        $this->assertNotNull(
            \App\Models\AbsensiGuru::where('guru_id', $guru->id)
                ->whereDate('tanggal', $tanggal)
                ->value('kepegawaian_verified_at')
        );

        $this->post(route('admin.absensi_guru.lock'), [
            'tanggal' => $tanggal,
            'guru_id' => $guru->id,
            'locked' => 1,
        ])->assertRedirect();
        $this->assertDatabaseHas('absensi_guru_locks', [
            'tanggal' => $tanggal,
            'guru_id' => $guru->id,
            'locked_by_user_id' => $kepalaTu->id,
        ]);

        $this->post(route('admin.absensi_guru.lock'), [
            'tanggal' => $tanggal,
            'guru_id' => $guru->id,
            'locked' => 0,
        ])->assertRedirect();
        $this->assertDatabaseMissing('absensi_guru_locks', [
            'tanggal' => $tanggal,
            'guru_id' => $guru->id,
        ]);

        $this->post(route('admin.absensi_guru.lock_all'), [
            'tanggal' => $tanggal,
            'locked' => 1,
        ])->assertRedirect();
        $this->assertDatabaseHas('absensi_guru_locks', [
            'tanggal' => $tanggal,
            'guru_id' => $guru->id,
            'locked_by_user_id' => $kepalaTu->id,
        ]);
        $this->post(route('admin.absensi_guru.lock_all'), [
            'tanggal' => $tanggal,
            'locked' => 0,
        ])->assertRedirect();
        $this->assertDatabaseMissing('absensi_guru_locks', [
            'tanggal' => $tanggal,
            'guru_id' => $guru->id,
        ]);

        $this->get(route('admin.absensi_guru.audit'))->assertForbidden();
        $this->get(route('admin.absensi_guru.audit.feed'))->assertForbidden();

        $guruPiket = $this->createUserWithRole('Guru Piket');
        $this->actingAs($guruPiket)
            ->get(route('piket.absensi_guru.index', ['tanggal' => $tanggal]))
            ->assertOk()
            ->assertSee('Terverifikasi Bagian Kepegawaian')
            ->assertDontSee('Kepala TU Absensi');
    }

    public function test_additional_roles_keep_their_existing_access_and_gain_tenaga_pendidikan_menu(): void
    {
        [$user, $tenagaPendidikan] = $this->createTenagaPendidikanUser('Staf Multi Role');
        $guruRole = Role::firstOrCreate(['role_name' => 'Guru Mapel']);
        $user->roles()->attach($guruRole->id);
        $this->createTask($tenagaPendidikan, 'Tugas Multi Role');
        [, $otherTenagaPendidikan] = $this->createTenagaPendidikanUser('Staf Kedua');
        $this->createTask($otherTenagaPendidikan, 'Tugas Kedua');

        $this->actingAs($user)
            ->get(route('tugas_tambahan.index'))
            ->assertOk()
            ->assertSee('Tugas Multi Role')
            ->assertSee('Tugas Kedua');
    }

    private function createTenagaPendidikanUser(string $name): array
    {
        $role = Role::firstOrCreate(['role_name' => 'Tenaga Pendidikan']);
        $record = TenagaPendidikan::create([
            'nama' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)) . '@example.test',
            'jenis_kelamin' => 'L',
        ]);
        $user = User::factory()->create([
            'name' => $name,
            'email' => $record->email,
            'role_id' => $role->id,
            'tenaga_pendidikan_id' => $record->id,
            'is_active' => true,
        ]);

        return [$user, $record];
    }

    private function createTask(TenagaPendidikan $tenagaPendidikan, string $task): TugasTambahan
    {
        return TugasTambahan::create([
            'tenaga_pendidikan_id' => $tenagaPendidikan->id,
            'tugas' => $task,
            'is_active' => true,
        ]);
    }

    private function createUserWithRole(string $roleName): User
    {
        $role = Role::firstOrCreate(['role_name' => $roleName]);

        return User::factory()->create([
            'role_id' => $role->id,
            'is_active' => true,
        ]);
    }
}
