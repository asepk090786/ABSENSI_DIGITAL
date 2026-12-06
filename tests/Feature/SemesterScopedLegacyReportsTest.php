<?php

namespace Tests\Feature;

use App\Models\AbsensiGuru;
use App\Models\AbsensiKelas;
use App\Models\Guru;
use App\Models\JamBelajar;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SemesterScopedLegacyReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_historical_grade_category_and_title_cannot_be_changed(): void
    {
        [$activeYear, $activeSemester] = $this->createSemester('2026/2027', 'Ganjil', true);
        [$oldYear, $oldSemester] = $this->createSemester('2025/2026', 'Genap', false);
        $kelas = Kelas::create(['nama_kelas' => 'Kelas Nilai Lama']);
        $mapel = MataPelajaran::create(['nama_mapel' => 'Mapel Nilai Lama']);
        $siswa = Siswa::create(['nama' => 'Siswa Nilai Lama', 'kelas_id' => $kelas->id]);
        $gradeId = DB::table('nilai_harian')->insertGetId([
            'siswa_id' => $siswa->id,
            'kelas_id' => $kelas->id,
            'mapel_id' => $mapel->id,
            'tanggal' => '2025-09-01',
            'nilai' => 70,
            'kategori_asesmen' => 'formatif',
            'tahun_ajaran_id' => $oldYear->id,
            'semester_id' => $oldSemester->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin = $this->createAdmin();
        $this->actingAs($admin)
            ->post(route('nilai.kategorisasi.update'), [
                'record_id' => $gradeId,
                'kategori_asesmen' => 'sumatif',
            ])
            ->assertStatus(422);

        $this->actingAs($admin)
            ->patch(route('nilai.asesmen.formatif.judul.update'), [
                'tanggal' => '2025-09-01',
                'kelas_id' => $kelas->id,
                'mapel_id' => $mapel->id,
                'judul' => 'Judul Lama',
            ])
            ->assertStatus(422);

        $this->assertSame('formatif', (string) DB::table('nilai_harian')->where('id', $gradeId)->value('kategori_asesmen'));
    }

    public function test_grade_weight_and_attendance_generate_reject_mismatched_active_context(): void
    {
        [$activeYear, $activeSemester] = $this->createSemester('2026/2027', 'Ganjil', true);
        $otherYear = TahunAjaran::create(['nama_tahun' => '2025/2026', 'is_active' => false]);
        $activeSemester->update(['tahun_ajaran_id' => $otherYear->id]);
        $kelas = Kelas::create(['nama_kelas' => 'Kelas Konteks Salah']);
        $mapel = MataPelajaran::create(['nama_mapel' => 'Mapel Konteks Salah']);
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->post(route('nilai.bobot-akhir-asesmen.update'), [
                'kelas_id' => $kelas->id,
                'mapel_id' => $mapel->id,
                'bobot_formatif' => 40,
                'bobot_sumatif' => 60,
            ])
            ->assertStatus(422);

        $this->actingAs($admin)
            ->get(route('absensi.generate.form'))
            ->assertRedirect(route('absensi.index'));

        $this->actingAs($admin)
            ->post(route('absensi.generate.store'), [
                'scope' => 'single',
                'kelas_id' => $kelas->id,
                'guru_id' => Guru::create(['nama' => 'Guru Generate', 'nip' => 'GURU-GENERATE'])->id,
                'tanggal' => now()->toDateString(),
                'jumlah_hadir' => 1,
            ])
            ->assertRedirect(route('absensi.index'));
    }

    public function test_piket_store_rejects_missing_or_mismatched_active_semester(): void
    {
        $guru = Guru::create([
            'nama' => 'Guru Piket Tanpa Konteks',
            'nip' => 'GURU-PIKET-NOKONTEX',
            'hari_piket' => [now()->locale('id')->translatedFormat('l')],
        ]);
        $user = User::factory()->create(['guru_id' => $guru->id]);
        $kelas = Kelas::create(['nama_kelas' => 'Kelas Piket']);
        $siswa = Siswa::create([
            'nama' => 'Siswa Piket',
            'kelas_id' => $kelas->id,
            'status_aktif' => 1,
        ]);

        $this->actingAs($user)
            ->post(route('piket.pelanggaran.store'), [
                'kelas_id' => $kelas->id,
                'tanggal' => now()->toDateString(),
                'status' => [$siswa->id => 'hadir'],
            ])
            ->assertStatus(422);

        [$activeYear, $activeSemester] = $this->createSemester('2026/2027', 'Ganjil', true);
        $otherYear = TahunAjaran::create(['nama_tahun' => '2025/2026', 'is_active' => false]);
        $activeSemester->update(['tahun_ajaran_id' => $otherYear->id]);

        $this->actingAs($user)
            ->post(route('piket.pelanggaran.store'), [
                'kelas_id' => $kelas->id,
                'tanggal' => now()->toDateString(),
                'status' => [$siswa->id => 'hadir'],
            ])
            ->assertStatus(422);

        $this->assertDatabaseCount('absensi_kelas', 0);
    }

    public function test_piket_store_rejects_attendance_from_a_historical_semester(): void
    {
        [$activeYear, $activeSemester] = $this->createSemester('2026/2027', 'Ganjil', true);
        [$oldYear, $oldSemester] = $this->createSemester('2025/2026', 'Genap', false);
        $guru = Guru::create([
            'nama' => 'Guru Piket Lama',
            'nip' => 'GURU-PIKET-LAMA',
            'hari_piket' => [now()->locale('id')->translatedFormat('l')],
        ]);
        $user = User::factory()->create(['guru_id' => $guru->id]);
        $kelas = Kelas::create(['nama_kelas' => 'Kelas Piket Lama']);
        $siswa = Siswa::create([
            'nama' => 'Siswa Piket Lama',
            'kelas_id' => $kelas->id,
            'status_aktif' => 1,
        ]);
        $jamBelajar = JamBelajar::create([
            'hari' => now()->locale('id')->translatedFormat('l'),
            'urutan' => 1,
            'jam_mulai' => '07:00',
            'jam_selesai' => '08:00',
        ]);

        AbsensiKelas::create([
            'kelas_id' => $kelas->id,
            'guru_id' => $guru->id,
            'jam_belajar_id' => $jamBelajar->id,
            'tanggal' => now()->toDateString(),
            'tahun_ajaran_id' => $oldYear->id,
            'semester_id' => $oldSemester->id,
        ]);

        $this->actingAs($user)
            ->post(route('piket.pelanggaran.store'), [
                'kelas_id' => $kelas->id,
                'tanggal' => now()->toDateString(),
                'status' => [$siswa->id => 'hadir'],
            ])
            ->assertStatus(422);

        $this->assertDatabaseCount('absensi_siswa', 0);
    }

    public function test_grade_index_fails_closed_when_active_year_and_semester_do_not_match(): void
    {
        [$activeYear, $activeSemester] = $this->createSemester('2026/2027', 'Ganjil', true);
        $otherYear = TahunAjaran::create(['nama_tahun' => '2025/2026', 'is_active' => false]);
        $activeSemester->update(['tahun_ajaran_id' => $otherYear->id]);

        $kelas = Kelas::create(['nama_kelas' => 'Kelas Tidak Valid']);
        $mapel = MataPelajaran::create(['nama_mapel' => 'Mapel Tidak Valid']);
        $siswa = Siswa::create(['nama' => 'Siswa Tidak Valid', 'kelas_id' => $kelas->id]);
        $this->insertGrade($siswa->id, $kelas->id, $mapel->id, $activeYear->id, $activeSemester->id, '2026-09-01', 90);

        $this->actingAs($this->createAdmin())
            ->get(route('nilai.index', ['kelas_id' => $kelas->id, 'mapel_id' => $mapel->id]))
            ->assertOk()
            ->assertViewHas('items', function ($items) {
                return $items->isEmpty();
            });
    }

    public function test_admin_can_select_historical_attendance_for_read_only_index(): void
    {
            [$activeYear, $activeSemester] = $this->createSemester('2026/2027', 'Ganjil', true);
            [$oldYear, $oldSemester] = $this->createSemester('2025/2026', 'Genap', false);
            $kelas = Kelas::create(['nama_kelas' => 'Kelas Riwayat Absensi']);
            $guru = Guru::create(['nama' => 'Guru Riwayat Absensi']);
            $activeAttendance = AbsensiKelas::create([
                'kelas_id' => $kelas->id,
                'guru_id' => $guru->id,
                'tanggal' => '2026-09-01',
                'tahun_ajaran_id' => $activeYear->id,
                'semester_id' => $activeSemester->id,
            ]);
            $oldAttendance = AbsensiKelas::create([
                'kelas_id' => $kelas->id,
                'guru_id' => $guru->id,
                'tanggal' => '2025-09-01',
                'tahun_ajaran_id' => $oldYear->id,
                'semester_id' => $oldSemester->id,
            ]);
            $admin = $this->createAdmin();

            $this->actingAs($admin)
                ->get(route('absensi.index'))
                ->assertOk()
                ->assertViewHas('items', fn ($items) => $items->total() === 1 && $items->first()->id === $activeAttendance->id)
                ->assertViewHas('canWriteSemester', true);

            $this->from(route('absensi.index'))
                ->post(route('absensi.semester.select'), ['semester_id' => $oldSemester->id])
                ->assertRedirect(route('absensi.index'));

            $this->get(route('absensi.index'))
                ->assertOk()
                ->assertViewHas('items', fn ($items) => $items->total() === 1 && $items->first()->id === $oldAttendance->id)
                ->assertViewHas('canWriteSemester', false)
                ->assertSee('Mode riwayat — hanya dapat dilihat')
                ->assertDontSee('id="btn_print_rekap"')
                ->assertDontSee('id="btn_export_rekap"');
    }

    public function test_admin_absensi_index_stays_renderable_when_no_semester_is_active(): void
    {
        [, $oldSemester] = $this->createSemester('2025/2026', 'Genap', false);

        $this->actingAs($this->createAdmin())
                ->get(route('absensi.index'))
                ->assertOk()
                ->assertViewHas('items', fn ($items) => $items->isEmpty())
                ->assertViewHas('semesterOptions', fn ($options) => $options->contains('id', $oldSemester->id))
                ->assertSee('Belum ada semester aktif');
    }

    public function test_admin_can_select_historical_grades_for_read_only_index(): void
    {
            [$activeYear, $activeSemester] = $this->createSemester('2026/2027', 'Ganjil', true);
            [$oldYear, $oldSemester] = $this->createSemester('2025/2026', 'Genap', false);
            $kelas = Kelas::create(['nama_kelas' => 'Kelas Riwayat Nilai']);
            $mapel = MataPelajaran::create(['nama_mapel' => 'Mapel Riwayat Nilai']);
            $siswa = Siswa::create(['nama' => 'Siswa Riwayat Nilai', 'kelas_id' => $kelas->id]);
            $activeGradeId = DB::table('nilai_harian')->insertGetId([
                'siswa_id' => $siswa->id,
                'kelas_id' => $kelas->id,
                'mapel_id' => $mapel->id,
                'tanggal' => '2026-09-01',
                'nilai' => 80,
                'tahun_ajaran_id' => $activeYear->id,
                'semester_id' => $activeSemester->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $oldGradeId = DB::table('nilai_harian')->insertGetId([
                'siswa_id' => $siswa->id,
                'kelas_id' => $kelas->id,
                'mapel_id' => $mapel->id,
                'tanggal' => '2025-09-01',
                'nilai' => 20,
                'tahun_ajaran_id' => $oldYear->id,
                'semester_id' => $oldSemester->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $admin = $this->createAdmin();

            $this->actingAs($admin)
                ->get(route('nilai.index'))
                ->assertOk()
                ->assertViewHas('items', fn ($items) => $items->pluck('id')->all() === [$activeGradeId])
                ->assertViewHas('canWriteSemester', true);

            $this->from(route('nilai.index'))
                ->post(route('nilai.semester.select'), ['semester_id' => $oldSemester->id])
                ->assertRedirect(route('nilai.index'));

            $this->get(route('nilai.index', [
                'kelas_id' => $kelas->id,
                'mapel_id' => $mapel->id,
                'tanggal_nilai' => '2025-09-01',
                'edit' => 1,
            ]))
                ->assertOk()
                ->assertViewHas('items', fn ($items) => $items->pluck('id')->all() === [$oldGradeId])
                ->assertViewHas('canWriteSemester', false)
                ->assertViewHas('showInputForm', false)
                ->assertSee('Mode riwayat — hanya dapat dilihat')
                ->assertDontSee('data-bs-target="#modalTambahNilai"', false)
                ->assertDontSee('data-bs-target="#modalPilihRekapNilai"', false)
                ->assertDontSee('Kelola Asesmen Formatif');
    }

    public function test_grade_batch_update_cannot_change_record_from_an_old_semester(): void
    {
        [$activeYear, $activeSemester] = $this->createSemester('2026/2027', 'Ganjil', true);
        [$oldYear, $oldSemester] = $this->createSemester('2025/2026', 'Genap', false);
        $kelas = Kelas::create(['nama_kelas' => 'Kelas Lama']);
        $mapel = MataPelajaran::create(['nama_mapel' => 'Mapel Lama']);
        $siswa = Siswa::create(['nama' => 'Siswa Lama', 'kelas_id' => $kelas->id]);
        $gradeId = DB::table('nilai_harian')->insertGetId([
            'siswa_id' => $siswa->id,
            'kelas_id' => $kelas->id,
            'mapel_id' => $mapel->id,
            'tanggal' => '2025-09-01',
            'nilai' => 20,
            'tahun_ajaran_id' => $oldYear->id,
            'semester_id' => $oldSemester->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->createAdmin())
            ->post(route('nilai.update-batch'), [
                'nilai' => [$gradeId => 99],
                'kelas_id' => $kelas->id,
                'mapel_id' => $mapel->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Nilai berhasil diperbarui (0 siswa).');

        $this->assertSame(20, (int) DB::table('nilai_harian')->where('id', $gradeId)->value('nilai'));
    }

    public function test_attendance_edit_is_rejected_for_old_semester_record(): void
    {
        [$activeYear, $activeSemester] = $this->createSemester('2026/2027', 'Ganjil', true);
        [$oldYear, $oldSemester] = $this->createSemester('2025/2026', 'Genap', false);
        $kelas = Kelas::create(['nama_kelas' => 'Kelas Absensi Lama']);
        $teacher = Guru::create(['nama' => 'Guru Absensi Lama', 'nip' => 'GURU-ABS-LAMA']);
        $attendance = AbsensiKelas::create([
            'kelas_id' => $kelas->id,
            'guru_id' => $teacher->id,
            'jam_belajar_id' => null,
            'tanggal' => '2025-12-01',
            'tahun_ajaran_id' => $oldYear->id,
            'semester_id' => $oldSemester->id,
        ]);

        $this->actingAs($this->createAdmin())
            ->get(route('absensi.edit', $attendance->id))
            ->assertStatus(422);
    }

    public function test_teacher_attendance_pdf_excludes_records_without_active_semester_context(): void
    {
        [$activeYear, $activeSemester] = $this->createSemester('2026/2027', 'Ganjil', true);
        [$oldYear, $oldSemester] = $this->createSemester('2025/2026', 'Genap', false);
        $activeTeacher = Guru::create(['nama' => 'Guru Semester Aktif', 'nip' => 'GURU-AKTIF']);
        $oldTeacher = Guru::create(['nama' => 'Guru Semester Lama', 'nip' => 'GURU-LAMA']);
        $unmappedTeacher = Guru::create(['nama' => 'Guru Belum Terpetakan', 'nip' => 'GURU-NULL']);

        AbsensiGuru::create([
            'guru_id' => $activeTeacher->id,
            'tanggal' => '2026-09-10',
            'status' => 'hadir',
            'tahun_ajaran_id' => $activeYear->id,
            'semester_id' => $activeSemester->id,
        ]);
        AbsensiGuru::create([
            'guru_id' => $oldTeacher->id,
            'tanggal' => '2026-09-10',
            'status' => 'izin',
            'tahun_ajaran_id' => $oldYear->id,
            'semester_id' => $oldSemester->id,
        ]);
        AbsensiGuru::create([
            'guru_id' => $unmappedTeacher->id,
            'tanggal' => '2026-09-10',
            'status' => 'sakit',
        ]);

        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->with('a4', 'portrait')->andReturnSelf();
        $pdf->shouldReceive('stream')->once()->andReturn(response('pdf'));

        Pdf::shouldReceive('loadView')
            ->once()
            ->with('absensi.reports.guru_pdf', \Mockery::on(function (array $data) use ($activeTeacher) {
                return $data['laporanRows']->pluck('nama_guru')->all() === [$activeTeacher->nama]
                    && $data['summary']['total'] === 1;
            }))
            ->andReturn($pdf);

        $this->actingAs($this->createAdmin())
            ->get(route('absensi.laporan-guru.print', ['tanggal' => '2026-09-10']))
            ->assertOk();
    }

    public function test_grade_recap_uses_only_the_active_semester_and_fails_closed_without_one(): void
    {
        [$activeYear, $activeSemester] = $this->createSemester('2026/2027', 'Ganjil', true);
        [$oldYear, $oldSemester] = $this->createSemester('2025/2026', 'Genap', false);
        $kelas = Kelas::create(['nama_kelas' => 'Kelas Nilai']);
        $mapel = MataPelajaran::create(['nama_mapel' => 'Mapel Nilai']);
        $siswa = Siswa::create(['nama' => 'Siswa Nilai', 'kelas_id' => $kelas->id]);
        $this->insertGrade($siswa->id, $kelas->id, $mapel->id, $activeYear->id, $activeSemester->id, '2026-09-01', 80);
        $this->insertGrade($siswa->id, $kelas->id, $mapel->id, $oldYear->id, $oldSemester->id, '2025-09-01', 20);
        $admin = $this->createAdmin();
        $filters = ['kelas_id' => $kelas->id, 'mapel_id' => $mapel->id];

        $this->actingAs($admin)
            ->get(route('rekap_nilai.index', $filters))
            ->assertOk()
            ->assertViewHas('rekapData', function ($rekapData) {
                return $rekapData->first()->rata_rata === 80.0;
            });

        $activeYear->update(['is_active' => false]);
        $activeSemester->update(['is_active' => false]);

        $this->get(route('rekap_nilai.index', $filters))
            ->assertOk()
            ->assertViewHas('rekapData', function ($rekapData) {
                return $rekapData->first()->rata_rata === null;
            });
    }

    private function createSemester(string $yearName, string $semesterName, bool $active): array
    {
        $year = TahunAjaran::create([
            'nama_tahun' => $yearName,
            'is_active' => $active,
        ]);

        $semester = Semester::create([
            'tahun_ajaran_id' => $year->id,
            'nama_semester' => $semesterName,
            'tanggal_mulai' => $active ? now()->subMonths(3)->toDateString() : null,
            'is_active' => $active,
        ]);

        return [$year, $semester];
    }

    private function insertGrade(int $studentId, int $classId, int $subjectId, int $yearId, int $semesterId, string $date, int $score): void
    {
        DB::table('nilai_harian')->insert([
            'siswa_id' => $studentId,
            'kelas_id' => $classId,
            'mapel_id' => $subjectId,
            'tanggal' => $date,
            'nilai' => $score,
            'tahun_ajaran_id' => $yearId,
            'semester_id' => $semesterId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createAdmin(): User
    {
        $role = Role::create(['role_name' => 'Admin']);

        return User::factory()->create(['role_id' => $role->id]);
    }
}
