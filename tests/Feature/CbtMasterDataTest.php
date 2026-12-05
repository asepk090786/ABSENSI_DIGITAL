<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Ekstrakurikuler;
use App\Models\Guru;
use App\Models\JadwalKbm;
use App\Models\JamBelajar;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Sekolah;
use App\Models\KepalaSekolah;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\TugasGuru;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CbtMasterDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_master_data_export_includes_school_profile(): void
    {
        $apiKey = $this->createApiKey();
        Sekolah::create([
            'nama_sekolah' => 'SMA Negeri 1 Pontang',
            'npsn' => '20605092',
            'alamat' => 'Jl. Raya Pontang',
            'kelurahan' => 'Carenang',
            'kecamatan' => 'Pontang',
            'kota' => 'Serang',
            'provinsi' => 'Banten',
            'kode_pos' => '42192',
            'jenjang' => 'SMA',
            'status' => 'Negeri',
        ]);
        KepalaSekolah::create([
            'nama' => 'EDI KOCOWAHONO',
            'nip' => '196807211995121003',
            'tanggal_mulai_jabatan' => '2025-01-01',
            'status' => 'Aktif',
        ]);

        $this->getJson('/api/cbt/master-data', ['X-API-Key' => $apiKey])
            ->assertOk()
            ->assertJsonPath('sekolah.nama_sekolah', 'SMA Negeri 1 Pontang')
            ->assertJsonPath('sekolah.npsn', '20605092')
            ->assertJsonPath('sekolah.kelurahan', 'Carenang')
            ->assertJsonPath('kepala_sekolah.nama', 'EDI KOCOWAHONO')
            ->assertJsonPath('kepala_sekolah.nip', '196807211995121003');
    }

    public function test_master_data_export_includes_minimal_extracurricular_data(): void
    {
        $apiKey = $this->createApiKey();
        $teacher = Guru::create([
            'nip' => '198001012005011001',
            'nama' => 'Guru Pembina',
            'is_active' => true,
        ]);
        Ekstrakurikuler::create([
            'nama' => 'Pramuka',
            'deskripsi' => 'Deskripsi internal',
            'status' => 'aktif',
            'guru_id' => $teacher->id,
        ]);

        $this->getJson('/api/master-data', ['X-API-Key' => $apiKey])
            ->assertOk()
            ->assertJsonPath('ekstrakurikuler.0.nama', 'Pramuka')
            ->assertJsonPath('ekstrakurikuler.0.status', 'aktif')
            ->assertJsonPath('ekstrakurikuler.0.guru.nip', '198001012005011001')
            ->assertJsonMissingPath('ekstrakurikuler.0.deskripsi');
    }

    public function test_master_data_export_requires_api_key(): void
    {
        $this->getJson('/api/cbt/master-data')->assertUnauthorized();
    }

    public function test_academic_and_teaching_exports_require_api_key(): void
    {
        $this->getJson('/api/cbt/academic-data')->assertUnauthorized();
        $this->getJson('/api/cbt/teaching-data')->assertUnauthorized();
    }

    public function test_api_key_rotation_allows_overlap_then_rejects_revoked_key(): void
    {
        $oldKey = $this->createApiKey();
        $newKey = $this->createApiKey();

        $this->getJson('/api/cbt/master-data', ['X-API-Key' => $oldKey])->assertOk();
        $this->getJson('/api/cbt/master-data', ['X-API-Key' => $newKey])->assertOk();

        ApiKey::query()
            ->where('key_hash', hash('sha256', $oldKey))
            ->update(['revoked_at' => now()]);

        $this->getJson('/api/cbt/master-data', ['X-API-Key' => $oldKey])->assertUnauthorized();
        $this->getJson('/api/cbt/master-data', ['X-API-Key' => $newKey])->assertOk();
    }

    public function test_export_contains_minimal_teacher_and_student_identity_without_passwords(): void
    {
        $apiKey = $this->createApiKey();

        $teacher = Guru::create([
            'nip' => '198001012005011001',
            'nama' => 'Guru Uji',
            'is_active' => true,
        ]);
        $teacherUser = User::factory()->create([
            'name' => 'Guru Uji',
            'username' => 'guru.sso',
            'guru_id' => $teacher->id,
            'password' => 'secret-password',
            'is_active' => true,
        ]);

        $class = Kelas::create([
            'nama_kelas' => 'Kelas Uji',
            'kode_kelas' => 'KU-1',
            'tingkat_kelas' => '10',
            'jurusan' => 'RPL',
            'wali_kelas_id' => $teacher->id,
        ]);
        $student = Siswa::create([
            'nis' => '12345',
            'nisn' => '0012345678',
            'nama' => 'Siswa Uji',
            'kelas_id' => $class->id,
            'status_aktif' => true,
        ]);
        $studentUser = User::factory()->create([
            'name' => 'Siswa Uji',
            'username' => 'siswa.sso',
            'siswa_id' => $student->id,
            'password' => 'another-secret',
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/cbt/master-data?per_page=10', [
            'X-API-Key' => $apiKey,
        ])->assertOk()
            ->assertJsonPath('source', 'simadis')
            ->assertJsonPath('schema_version', 1)
            ->assertJsonPath('password_included', false)
            ->assertJsonPath('users.data.0.simadis_user_id', (string) $teacherUser->id)
            ->assertJsonPath('users.data.0.username', $teacherUser->username)
            ->assertJsonPath('users.data.0.guru.simadis_id', (string) $teacher->id)
            ->assertJsonPath('users.data.0.guru.nip', $teacher->nip)
            ->assertJsonPath('guru.data.0.simadis_id', (string) $teacher->id)
            ->assertJsonPath('guru.data.0.simadis_user_id', (string) $teacherUser->id)
            ->assertJsonPath('guru.data.0.nip', '198001012005011001')
            ->assertJsonPath('guru.data.0.username', $teacherUser->username)
            ->assertJsonPath('siswa.data.0.simadis_id', (string) $student->id)
            ->assertJsonPath('siswa.data.0.simadis_user_id', (string) $studentUser->id)
            ->assertJsonPath('siswa.data.0.nis', '12345')
            ->assertJsonPath('siswa.data.0.nisn', '0012345678')
            ->assertJsonPath('siswa.data.0.foto_available', false)
            ->assertJsonPath('siswa.data.0.current_class_id', (string) $class->id)
            ->assertJsonPath('siswa.data.0.current_class.nama_kelas', 'Kelas Uji')
            ->assertJsonPath('siswa.data.0.current_class.kode_kelas', 'KU-1')
            ->assertJsonPath('siswa.data.0.username', $studentUser->username)
            ->assertJsonPath('guru.pagination.per_page', 10);

        $response->assertJsonMissingPath('guru.data.0.password');
        $response->assertJsonMissingPath('siswa.data.0.password');
        $response->assertJsonMissingPath('guru.data.0.email');
        $response->assertJsonMissingPath('siswa.data.0.email');
        $response->assertJsonMissingPath('users.data.0.password');
        $response->assertJsonMissingPath('users.data.0.email');
    }

    public function test_user_account_export_includes_all_roles_and_does_not_export_credentials(): void
    {
        $apiKey = $this->createApiKey();
        $primaryRole = Role::create(['role_name' => 'Guru']);
        $additionalRole = Role::create(['role_name' => 'Wali Kelas']);
        $user = User::factory()->create([
            'name' => 'Guru Sinkronisasi',
            'username' => 'guru.sync',
            'role_id' => $primaryRole->id,
            'password' => 'must-not-be-exported',
            'is_active' => true,
        ]);
        $user->roles()->attach($additionalRole->id);

        $this->getJson('/api/cbt/master-data?per_page=10', [
            'X-API-Key' => $apiKey,
        ])->assertOk()
            ->assertJsonPath('users.data.0.simadis_user_id', (string) $user->id)
            ->assertJsonPath('users.data.0.username', 'guru.sync')
            ->assertJsonPath('users.data.0.roles.0', 'Guru')
            ->assertJsonPath('users.data.0.roles.1', 'Wali Kelas')
            ->assertJsonMissingPath('users.data.0.password')
            ->assertJsonMissingPath('users.data.0.email');
    }

    public function test_student_photo_export_is_api_key_protected_and_returns_the_current_profile_photo(): void
    {
        Storage::fake('public');
        $apiKey = $this->createApiKey();
        $student = Siswa::create([
            'nis' => '12345',
            'nisn' => '0012345678',
            'nama' => 'Siswa Foto',
            'status_aktif' => true,
        ]);
        $photo = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/pU8AAAAASUVORK5CYII=',
            true
        );
        Storage::disk('public')->put('user_photos/siswa.png', $photo);
        User::factory()->create([
            'name' => 'Siswa Foto',
            'username' => 'siswa.foto',
            'siswa_id' => $student->id,
            'foto' => 'user_photos/siswa.png',
            'status_foto' => 'layak',
            'is_active' => true,
        ]);

        $this->getJson('/api/cbt/master-data', ['X-API-Key' => $apiKey])
            ->assertOk()
            ->assertJsonPath('siswa.data.0.status_foto', 'layak')
            ->assertJsonPath('siswa.data.0.foto_available', true);

        $this->get('/api/cbt/students/' . $student->id . '/photo')
            ->assertUnauthorized();

        $this->get('/api/cbt/students/' . $student->id . '/photo', ['X-API-Key' => $apiKey])
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertStreamedContent($photo);

        $student->user->update(['status_foto' => 'tidak_layak']);
        $this->getJson('/api/cbt/master-data', ['X-API-Key' => $apiKey])
            ->assertOk()
            ->assertJsonPath('siswa.data.0.status_foto', 'tidak_layak')
            ->assertJsonPath('siswa.data.0.foto_available', false);
        $this->get('/api/cbt/students/' . $student->id . '/photo', ['X-API-Key' => $apiKey])
            ->assertNotFound();
    }

    public function test_student_photo_export_only_exposes_a_photo_after_it_is_approved(): void
    {
        Storage::fake('public');
        $apiKey = $this->createApiKey();
        $student = Siswa::create([
            'nis' => '54321',
            'nisn' => '0098765432',
            'nama' => 'Siswa Menunggu',
            'status_aktif' => true,
        ]);
        Storage::disk('public')->put('user_photos/menunggu.png', 'image');
        User::factory()->create([
            'siswa_id' => $student->id,
            'foto' => 'user_photos/menunggu.png',
            'status_foto' => 'menunggu',
        ]);

        $this->getJson('/api/cbt/master-data', ['X-API-Key' => $apiKey])
            ->assertOk()
            ->assertJsonPath('siswa.data.0.status_foto', 'menunggu')
            ->assertJsonPath('siswa.data.0.foto_available', false);
        $this->get('/api/cbt/students/' . $student->id . '/photo', ['X-API-Key' => $apiKey])
            ->assertNotFound();
    }

    public function test_student_photo_export_marks_a_missing_source_file_as_unavailable(): void
    {
        Storage::fake('public');
        $apiKey = $this->createApiKey();
        $student = Siswa::create([
            'nis' => '12345',
            'nisn' => '0012345678',
            'nama' => 'Siswa Foto',
            'status_aktif' => true,
        ]);
        User::factory()->create([
            'name' => 'Siswa Foto',
            'username' => 'siswa.foto',
            'siswa_id' => $student->id,
            'foto' => 'user_photos/missing.png',
            'is_active' => true,
        ]);

        $this->getJson('/api/cbt/master-data', ['X-API-Key' => $apiKey])
            ->assertOk()
            ->assertJsonPath('siswa.data.0.foto_available', false);
    }

    public function test_student_photo_export_supports_a_full_class_sync_without_the_default_api_throttle(): void
    {
        Storage::fake('public');
        $apiKey = $this->createApiKey();
        $student = Siswa::create([
            'nis' => '12345',
            'nisn' => '0012345678',
            'nama' => 'Siswa Foto',
            'status_aktif' => true,
        ]);
        Storage::disk('public')->put('user_photos/siswa.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/pU8AAAAASUVORK5CYII=',
            true
        ));
        User::factory()->create([
            'name' => 'Siswa Foto',
            'username' => 'siswa.foto',
            'siswa_id' => $student->id,
            'foto' => 'user_photos/siswa.png',
            'status_foto' => 'layak',
            'is_active' => true,
        ]);

        for ($request = 0; $request < 65; $request++) {
            $this->get('/api/cbt/students/' . $student->id . '/photo', ['X-API-Key' => $apiKey])
                ->assertOk();
        }
    }

    public function test_export_rejects_page_sizes_above_the_limit(): void
    {
        $this->getJson('/api/cbt/master-data?per_page=501', [
            'X-API-Key' => $this->createApiKey(),
        ])->assertUnprocessable();
    }

    public function test_academic_export_provides_period_classes_and_explicit_membership_limitations(): void
    {
        $apiKey = $this->createApiKey();
        $teacher = Guru::create([
            'nip' => '198001012005011001',
            'nama' => 'Guru Wali',
            'is_active' => true,
        ]);
        $teacherUser = User::factory()->create([
            'name' => 'Guru Wali',
            'username' => 'guru.wali',
            'guru_id' => $teacher->id,
            'is_active' => true,
        ]);
        $year = TahunAjaran::create(['nama_tahun' => '2026/2027', 'is_active' => true]);
        $semester = Semester::create([
            'tahun_ajaran_id' => $year->id,
            'nama_semester' => 'Ganjil',
            'is_active' => true,
        ]);
        $class = Kelas::create([
            'nama_kelas' => 'X RPL 1',
            'kode_kelas' => 'X-RPL-1',
            'tingkat_kelas' => '10',
            'jurusan' => 'RPL',
            'wali_kelas_id' => $teacher->id,
        ]);
        $student = Siswa::create([
            'nis' => '22222',
            'nama' => 'Siswa Uji',
            'kelas_id' => $class->id,
            'status_aktif' => true,
        ]);

        $this->getJson('/api/cbt/academic-data?per_page=10', [
            'X-API-Key' => $apiKey,
        ])->assertOk()
            ->assertJsonPath('source', 'simadis')
            ->assertJsonPath('schema_version', 1)
            ->assertJsonPath('password_included', false)
            ->assertJsonPath('class_membership_scope', 'current_only')
            ->assertJsonPath('period_membership_available', false)
            ->assertJsonPath('tahun_ajaran.data.0.label', '2026/2027')
            ->assertJsonPath('semester.data.0.label', 'Ganjil')
            ->assertJsonPath('semester.data.0.tahun_ajaran_label', '2026/2027')
            ->assertJsonPath('kelas.data.0.simadis_id', (string) $class->id)
            ->assertJsonPath('kelas.data.0.kode_kelas', 'X-RPL-1')
            ->assertJsonMissingPath('kelas.data.0.is_active')
            ->assertJsonPath('kelas.data.0.current_student_count', 1)
            ->assertJsonPath('kelas.data.0.wali_kelas.nip', '198001012005011001')
            ->assertJsonPath('kelas.data.0.wali_kelas.username', $teacherUser->username)
            ->assertJsonPath('limitations.class_period', 'SIMADIS class records are not linked to a specific academic year or semester.');
    }

    public function test_teaching_export_includes_subjects_assignments_and_limitations(): void
    {
        $apiKey = $this->createApiKey();
        $teacher = Guru::create([
            'nip' => '198001012005011001',
            'nama' => 'Guru Uji',
            'is_active' => true,
        ]);
        $subject = MataPelajaran::create([
            'kode_mapel' => 'MTK',
            'nama_mapel' => 'Matematika',
            'kategori' => 'Umum',
        ]);
        $class = Kelas::create([
            'nama_kelas' => 'X RPL 1',
            'kode_kelas' => 'X-RPL-1',
            'tingkat_kelas' => '10',
            'jurusan' => 'RPL',
        ]);
        $year = TahunAjaran::create(['nama_tahun' => '2026/2027', 'is_active' => true]);
        $semester = Semester::create([
            'tahun_ajaran_id' => $year->id,
            'nama_semester' => 'Ganjil',
            'is_active' => true,
        ]);
        $jam = JamBelajar::create([
            'hari' => 'Senin',
            'urutan' => 1,
            'jam_mulai' => '07:00:00',
            'jam_selesai' => '07:45:00',
            'jenis' => 'KBM',
        ]);
        // Tugas_guru tanpa jadwal KBM tidak boleh ikut diekspor ke CBT.
        TugasGuru::create([
            'guru_id' => $teacher->id,
            'mata_pelajaran_id' => $subject->id,
            'tingkat_kelas' => '10',
            'kelas_id' => $class->id,
            'is_active' => true,
        ]);
        JadwalKbm::create([
            'kelas_id' => $class->id,
            'guru_id' => $teacher->id,
            'mata_pelajaran_id' => $subject->id,
            'jam_belajar_id' => $jam->id,
            'hari' => 'Senin',
            'jam_ke' => 1,
            'tahun_ajaran_id' => $year->id,
            'semester_id' => $semester->id,
        ]);
        $simadisId = $teacher->id . '-' . $subject->id . '-' . $class->id;

        $this->getJson('/api/cbt/teaching-data?per_page=10', [
            'X-API-Key' => $apiKey,
        ])->assertOk()
            ->assertJsonPath('source', 'simadis')
            ->assertJsonPath('password_included', false)
            ->assertJsonPath('assignment_period_available', false)
            ->assertJsonPath('mata_pelajaran.data.0.kode_mapel', 'MTK')
            ->assertJsonPath('mata_pelajaran.data.0.nama_mapel', 'Matematika')
            ->assertJsonPath('penugasan.pagination.total', 1)
            ->assertJsonPath('penugasan.data.0.simadis_id', $simadisId)
            ->assertJsonPath('penugasan.data.0.tingkat_kelas', '10')
            ->assertJsonPath('penugasan.data.0.guru.nip', '198001012005011001')
            ->assertJsonPath('penugasan.data.0.mata_pelajaran.kode_mapel', 'MTK')
            ->assertJsonPath('penugasan.data.0.kelas.kode_kelas', 'X-RPL-1')
            ->assertJsonPath('limitations.assignment_period', 'Penugasan diambil dari jadwal KBM SIMADIS pada tahun ajaran dan semester aktif.')
            ->assertJsonPath('limitations.cbt_assignment_structure', 'Garuda CBT stores teacher subject assignments in serialized jabatan_guru fields; normalized mapping requires manual review.');
    }

    private function createApiKey(): string
    {
        $apiKey = Str::random(48);
        ApiKey::create([
            'name' => 'Garuda CBT master data test',
            'key_prefix' => substr($apiKey, 0, 12),
            'key_hash' => hash('sha256', $apiKey),
        ]);

        return $apiKey;
    }
}
