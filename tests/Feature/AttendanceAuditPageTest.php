<?php

namespace Tests\Feature;

use App\Models\AbsensiKelas;
use App\Models\AbsensiSiswa;
use App\Models\Kelas;
use App\Models\Role;
use App\Models\Siswa;
use App\Models\User;
use App\Observers\AttendanceChangeObserver;
use App\Services\AttendanceChangeLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendanceAuditPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_admin_can_open_realtime_attendance_audit_and_read_text_log(): void
    {
        $admin = $this->userWithRole('Admin');
        $entry = [
            'event_id' => 'event-1',
            'timestamp' => '2026-11-06T14:00:00+07:00',
            'entity' => 'siswa',
            'action' => 'edit',
            'actor' => ['name' => 'Admin Sekolah', 'roles' => ['Admin']],
            'ip_address' => '127.0.0.1',
            'subject' => ['name' => 'Siswa Contoh', 'date' => '2026-11-06'],
            'changes' => ['status' => ['before' => 'izin', 'after' => 'hadir']],
        ];
        Storage::disk('local')->put(
            'private/logs/attendance-changes.txt',
            json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).PHP_EOL
        );

        $this->actingAs($admin)
            ->get(route('admin.absensi_guru.audit'))
            ->assertOk()
            ->assertSee('Log Perubahan Absensi')
            ->assertSee('Siswa Contoh')
            ->assertSee('Pembaruan otomatis setiap 3 detik');

        $this->actingAs($admin)
            ->get(route('admin.absensi_guru.audit.feed'))
            ->assertOk()
            ->assertJsonPath('logs.0.event_id', 'event-1')
            ->assertJsonPath('logs.0.changes.status.after', 'hadir');
    }

    public function test_non_admin_cannot_access_attendance_audit_or_feed(): void
    {
        $user = $this->userWithRole('Guru');

        $this->actingAs($user)->get(route('admin.absensi_guru.audit'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.absensi_guru.audit.feed'))->assertForbidden();
    }

    public function test_attendance_observer_appends_new_changes_to_private_text_file(): void
    {
        $attendance = new AbsensiSiswa([
            'absensi_kelas_id' => 4,
            'siswa_id' => 8,
            'status' => 'hadir',
        ]);
        $attendance->setAttribute('id', 12);
        $attendance->setRelation('siswa', new Siswa(['nama' => 'Siswa Audit']));

        $attendanceClass = new AbsensiKelas(['tanggal' => '2026-11-06']);
        $attendanceClass->setRelation('kelas', new Kelas(['nama_kelas' => '7A']));
        $attendance->setRelation('absensiKelas', $attendanceClass);

        $database = DB::getFacadeRoot();
        DB::shouldReceive('transactionLevel')->once()->andReturn(0);
        try {
            app(AttendanceChangeObserver::class)->created($attendance);
        } finally {
            DB::swap($database);
        }

        $log = app(AttendanceChangeLog::class)->latest()[0];

        $this->assertSame('siswa', $log['entity']);
        $this->assertSame('input', $log['action']);
        $this->assertSame('Siswa Audit', $log['subject']['name']);
        $this->assertSame('7A', $log['subject']['class']);
        $this->assertSame('hadir', $log['changes']['status']['after']);
        Storage::disk('local')->assertExists('private/logs/attendance-changes.txt');
    }

    private function userWithRole(string $roleName): User
    {
        $role = Role::firstOrCreate(['role_name' => $roleName]);

        return User::factory()->create([
            'role_id' => $role->id,
            'is_active' => true,
        ]);
    }
}
