<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Role;
use App\Models\Siswa;
use App\Models\User;
use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentPhotoReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
    }

    private function student(?Kelas $class = null): User
    {
        $student = Siswa::create([
            'nama' => 'Siswa Uji',
            'kelas_id' => $class?->id,
            'jenis_kelamin' => 'L',
            'status_aktif' => true,
        ]);

        return User::factory()->create([
            'siswa_id' => $student->id,
            'role_id' => Role::firstOrCreate(['role_name' => 'Siswa'])->id,
            'foto' => 'user_photos/old.png',
        ]);
    }

    private function review(User $reviewer, User $student, string $status, string $oldStatus = 'menunggu')
    {
        return $this->actingAs($reviewer)->patch(route('siswa.status-foto', $student->siswa_id), [
            'foto' => 'user_photos/old.png',
            'status_sebelumnya' => $oldStatus,
            'status_foto' => $status,
        ]);
    }

    private function bulkReview(User $reviewer, array $students, string $status)
    {
        return $this->actingAs($reviewer)->patchJson(route('siswa.status-foto.bulk'), [
            'status_foto' => $status,
            'siswa' => array_map(fn (User $student) => [
                'id' => $student->siswa_id,
                'foto' => $student->getRawOriginal('foto'),
                'status_sebelumnya' => $student->status_foto,
            ], $students),
        ]);
    }

    public function test_admin_can_bulk_review_and_restore_student_photos(): void
    {
        $admin = User::factory()->create(['role_id' => Role::firstOrCreate(['role_name' => 'Admin'])->id]);
        $students = [$this->student()->fresh(), $this->student()->fresh()];

        $this->actingAs($admin)->get(route('siswa.index'))
            ->assertOk()->assertSee('Foto Layak')->assertSee('Tidak memenuhi ketentuan kriteria foto profil di SIMADIS')
            ->assertSee('siswa-grid-checkbox');
        $this->bulkReview($admin, $students, 'tidak_layak')->assertOk();
        foreach ($students as $student) {
            $this->assertSame('tidak_layak', $student->fresh()->status_foto);
            $this->assertNull($student->fresh()->foto);
        }

        $this->bulkReview($admin, array_map(fn ($student) => $student->fresh(), $students), 'layak')->assertOk();
        foreach ($students as $student) {
            $this->assertSame('layak', $student->fresh()->status_foto);
            $this->assertSame('user_photos/old.png', $student->fresh()->foto);
        }
    }

    public function test_bulk_review_rejects_unauthorized_classes_without_partial_changes(): void
    {
        $teacher = Guru::create(['nama' => 'Wali Kelas']);
        $class = Kelas::create(['nama_kelas' => 'Kelas Uji', 'kode_kelas' => 'KU', 'tingkat_kelas' => '10', 'jurusan' => 'RPL', 'wali_kelas_id' => $teacher->id]);
        $ownStudent = $this->student($class)->fresh();
        $otherStudent = $this->student()->fresh();
        $wali = User::factory()->create(['role_id' => Role::firstOrCreate(['role_name' => 'Wali Kelas'])->id, 'guru_id' => $teacher->id]);

        $this->bulkReview($ownStudent, [$ownStudent], 'layak')->assertForbidden();
        $this->bulkReview($wali, [$ownStudent, $otherStudent], 'tidak_layak')->assertForbidden();
        $this->assertSame('menunggu', $ownStudent->fresh()->status_foto);
        $this->assertSame('menunggu', $otherStudent->fresh()->status_foto);
        $this->bulkReview($wali, [$ownStudent], 'tidak_layak')->assertOk();
        $this->assertSame('tidak_layak', $ownStudent->fresh()->status_foto);
    }

    public function test_bulk_review_rejects_stale_or_missing_photo_without_partial_changes(): void
    {
        $admin = User::factory()->create(['role_id' => Role::firstOrCreate(['role_name' => 'Admin'])->id]);
        $first = $this->student()->fresh();
        $second = $this->student()->fresh();
        User::whereKey($second->id)->update(['foto' => 'user_photos/new.png']);

        $this->bulkReview($admin, [$first, $second], 'tidak_layak')->assertStatus(409);
        $this->assertSame('menunggu', $first->fresh()->status_foto);
        $this->assertSame('menunggu', $second->fresh()->status_foto);

        $second->update(['foto' => null]);
        $this->bulkReview($admin, [$first, $second->fresh()], 'layak')->assertUnprocessable();
        $this->assertSame('menunggu', $first->fresh()->status_foto);
    }

    public function test_student_without_photo_displays_default_and_cannot_be_reviewed(): void
    {
        $admin = User::factory()->create(['role_id' => Role::firstOrCreate(['role_name' => 'Admin'])->id]);
        $student = $this->student();
        $student->update(['foto' => null]);

        $this->actingAs($admin)->get(route('siswa.index'))
            ->assertOk()
            ->assertSee('images/default-avatar-male.svg')
            ->assertSee('Belum ada foto')
            ->assertDontSee(route('siswa.status-foto', $student->siswa_id));

        foreach (['layak', 'tidak_layak'] as $status) {
            $this->actingAs($admin)->patch(route('siswa.status-foto', $student->siswa_id), [
                'foto' => 'user_photos/old.png',
                'status_foto' => $status,
                'status_sebelumnya' => 'menunggu',
            ])->assertSessionHas('error');
            $this->bulkReview($admin, [$student->fresh()], $status)->assertUnprocessable();
            $this->assertSame('menunggu', $student->fresh()->status_foto);
            $this->assertNull($student->fresh()->foto);
        }
    }

    public function test_student_list_exposes_filter_data_for_rejected_and_missing_photos(): void
    {
        $admin = User::factory()->create(['role_id' => Role::firstOrCreate(['role_name' => 'Admin'])->id]);
        $class = Kelas::create(['nama_kelas' => 'Kelas Uji', 'kode_kelas' => 'KU', 'tingkat_kelas' => '10', 'jurusan' => 'RPL']);
        $student = $this->student($class);
        $student->update(['status_foto' => 'tidak_layak']);
        $withoutPhoto = $this->student();
        $withoutPhoto->update(['foto' => null]);

        $response = $this->actingAs($admin)->get(route('siswa.index'))
            ->assertOk()
            ->assertSee('Nama (A–Z)')
            ->assertSee('Sudah upload foto')
            ->assertSee('Belum upload foto')
            ->assertSee('Kelas Uji');

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/data-kelas-id="' . $class->id . '"[^>]*data-gender="L"[^>]*data-has-photo="1"/', $html);
        $this->assertMatchesRegularExpression('/data-kelas-id="tanpa_kelas"[^>]*data-gender="L"[^>]*data-has-photo="0"/', $html);
    }

    public function test_verification_watermark_is_only_shown_for_uploaded_pending_student_photos(): void
    {
        $admin = User::factory()->create(['role_id' => Role::firstOrCreate(['role_name' => 'Admin'])->id]);
        $student = $this->student()->fresh();

        $this->actingAs($admin)->get(route('siswa.index'))
            ->assertOk()->assertSee('data-photo-verification-watermark', false)->assertSee('Dalam proses verifikasi');
        $this->actingAs($student)->get(route('profile.edit'))
            ->assertOk()->assertSee('id="photo-verification-watermark"', false);

        foreach (['layak', 'tidak_layak'] as $status) {
            $student->update(['status_foto' => $status]);
            $this->actingAs($admin)->get(route('siswa.index'))
                ->assertOk()->assertDontSee('data-photo-verification-watermark', false);
            $this->actingAs($student->fresh())->get(route('profile.edit'))
                ->assertOk()->assertDontSee('id="photo-verification-watermark"', false);
        }

        $student->update(['status_foto' => 'menunggu', 'foto' => null]);
        $this->actingAs($admin)->get(route('siswa.index'))
            ->assertOk()->assertDontSee('data-photo-verification-watermark', false);
        $this->actingAs($student->fresh())->get(route('profile.edit'))
            ->assertOk()->assertDontSee('id="photo-verification-watermark"', false);

        $this->actingAs($admin)->get(route('profile.edit'))
            ->assertOk()->assertDontSee('id="photo-verification-watermark"', false);
    }

    public function test_rejected_photo_uses_default_and_student_can_replace_it(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('user_photos/old.png', 'old');
        $student = $this->student();
        $admin = User::factory()->create(['role_id' => Role::firstOrCreate(['role_name' => 'Admin'])->id]);

        $this->review($admin, $student, 'tidak_layak')->assertRedirect();
        $student->refresh();
        $this->assertSame('tidak_layak', $student->status_foto);
        $this->assertNull($student->foto);
        $this->assertSame('user_photos/old.png', $student->getRawOriginal('foto'));

        $this->actingAs($admin)->get(route('siswa.index'))
            ->assertOk()->assertSee('Foto default')->assertSee('Tidak memenuhi ketentuan kriteria foto profil di SIMADIS');
        $this->actingAs($student)->get(route('profile.edit'))
            ->assertOk()->assertSee('Anda wajib')->assertSee('images/default-avatar-male.svg')
            ->assertDontSee('storage/user_photos/old.png');

        $this->actingAs($student)->put(route('profile.update'), ['name' => 'Siswa Uji'])->assertRedirect();
        $this->assertSame('tidak_layak', $student->fresh()->status_foto);

        $this->actingAs($student)->put(route('profile.update'), [
            'foto' => UploadedFile::fake()->image('baru.png'),
        ])->assertRedirect();
        $student->refresh();
        $this->assertSame('menunggu', $student->status_foto);
        $this->assertNotNull($student->foto);
        Storage::disk('public')->assertExists($student->foto);
        Storage::disk('public')->assertMissing('user_photos/old.png');
        $this->actingAs($student)->get(route('profile.edit'))
            ->assertOk()->assertSee('id="photo-verification-watermark"', false);
    }

    public function test_only_admin_or_own_class_teacher_can_review_and_stale_review_is_rejected(): void
    {
        $teacher = Guru::create(['nama' => 'Wali Kelas']);
        $class = Kelas::create(['nama_kelas' => 'Kelas Uji', 'kode_kelas' => 'KU', 'tingkat_kelas' => '10', 'jurusan' => 'RPL', 'wali_kelas_id' => $teacher->id]);
        $student = $this->student($class);
        $waliRole = Role::firstOrCreate(['role_name' => 'Wali Kelas']);
        $wali = User::factory()->create(['role_id' => $waliRole->id, 'guru_id' => $teacher->id]);
        $otherWali = User::factory()->create(['role_id' => $waliRole->id]);

        $this->actingAs($wali)->get(route('siswa.index'))
            ->assertOk()->assertSee('name="status_foto" value="layak"', false);
        $this->actingAs($otherWali)->get(route('siswa.index'))
            ->assertOk()->assertDontSee('name="status_foto" value="layak"', false);
        $this->review($student, $student, 'tidak_layak')->assertForbidden();
        $this->review($otherWali, $student, 'tidak_layak')->assertForbidden();
        $this->review($wali, $student, 'layak')->assertRedirect();
        $this->assertSame('layak', $student->fresh()->status_foto);
        $this->assertSame('user_photos/old.png', $student->fresh()->foto);
        $this->review($wali, $student, 'tidak_layak')->assertSessionHas('error');
        $this->assertSame('layak', $student->fresh()->status_foto);
    }

    public function test_empty_or_missing_previous_status_uses_pending_and_still_rejects_stale_reviews(): void
    {
        $admin = User::factory()->create(['role_id' => Role::firstOrCreate(['role_name' => 'Admin'])->id]);
        $student = $this->student();
        $data = ['foto' => 'user_photos/old.png', 'status_foto' => 'layak'];

        $this->actingAs($admin)->patch(route('siswa.status-foto', $student->siswa_id), $data + [
            'status_sebelumnya' => '',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('layak', $student->fresh()->status_foto);

        $data['status_foto'] = 'tidak_layak';
        $this->actingAs($admin)->patch(route('siswa.status-foto', $student->siswa_id), $data)
            ->assertSessionHas('error');
        $this->assertSame('layak', $student->fresh()->status_foto);

        $otherStudent = $this->student();
        $this->actingAs($admin)->patch(route('siswa.status-foto', $otherStudent->siswa_id), $data)
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('tidak_layak', $otherStudent->fresh()->status_foto);
    }

    public function test_student_list_query_count_does_not_grow_with_each_student(): void
    {
        $admin = User::factory()->create(['role_id' => Role::firstOrCreate(['role_name' => 'Admin'])->id]);
        $this->student();
        DB::enableQueryLog();

        $this->actingAs($admin->fresh())->get(route('siswa.index'))->assertOk();
        $firstCount = count(DB::getQueryLog());

        for ($i = 0; $i < 6; $i++) {
            $this->student();
        }

        $admin = $admin->fresh();
        DB::flushQueryLog();
        $this->actingAs($admin)->get(route('siswa.index'))->assertOk();
        $this->assertLessThanOrEqual($firstCount + 2, count(DB::getQueryLog()));
        DB::disableQueryLog();
    }

    public function test_invalid_camera_data_does_not_clear_rejection(): void
    {
        $student = $this->student();
        $student->status_foto = 'tidak_layak';
        $student->save();

        $this->actingAs($student)->put(route('profile.update'), [
            'foto_data' => 'data:image/png;base64,' . base64_encode('not an image'),
        ])->assertSessionHasErrors('foto');
        $this->assertSame('tidak_layak', $student->fresh()->status_foto);
    }

    public function test_valid_camera_photo_replaces_rejected_photo(): void
    {
        Storage::fake('public');
        $student = $this->student();
        $student->status_foto = 'tidak_layak';
        $student->save();
        $photo = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/pU8AAAAASUVORK5CYII=');

        $this->actingAs($student)->put(route('profile.update'), [
            'foto_data' => 'data:image/png;base64,' . base64_encode($photo),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $student->refresh();
        $this->assertSame('menunggu', $student->status_foto);
        $this->assertSame($photo, Storage::disk('public')->get($student->foto));
    }

    public function test_attendance_uses_default_image_for_rejected_photo(): void
    {
        $class = Kelas::create(['nama_kelas' => 'Kelas Uji', 'kode_kelas' => 'KU', 'tingkat_kelas' => '10', 'jurusan' => 'RPL']);
        $student = $this->student($class);
        $student->status_foto = 'tidak_layak';
        $student->save();
        $admin = User::factory()->create(['role_id' => Role::firstOrCreate(['role_name' => 'Admin'])->id]);

        $this->actingAs($admin)->getJson(route('absensi.get-siswa', ['kelas_id' => $class->id, 'tanggal' => '2026-11-13']))
            ->assertOk()
            ->assertJsonPath('siswa.0.foto', null)
            ->assertJsonPath('siswa.0.foto_url', asset('images/default-avatar-male.svg'));
    }

    public function test_mobile_upload_clears_rejection_and_exposes_pending_status(): void
    {
        Storage::fake('public');
        $student = $this->student();
        $student->status_foto = 'tidak_layak';
        $student->save();

        $this->actingAs($student, 'sanctum')->getJson('/api/profile')
            ->assertOk()->assertJsonPath('user.foto', null)->assertJsonPath('user.status_foto', 'tidak_layak');
        $this->actingAs($student, 'sanctum')->putJson('/api/mobile/profile', [
            'foto' => UploadedFile::fake()->image('baru.png'),
        ])->assertOk()->assertJsonPath('user.status_foto', 'menunggu');

        $this->assertSame('menunggu', $student->fresh()->status_foto);
        $this->assertNotNull($student->fresh()->foto);
    }
}
