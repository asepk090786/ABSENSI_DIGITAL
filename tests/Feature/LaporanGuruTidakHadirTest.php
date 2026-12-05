<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Guru;
use App\Models\JadwalKbm;
use App\Models\LaporanGuruTidakHadir;
use App\Models\JamBelajar;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\TugasGuru;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LaporanGuruTidakHadirTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
    }

    public function test_siswa_dengan_jabatan_dapat_mengirim_laporan_guru_tidak_hadir(): void
    {
        Storage::fake('local');
        [$user] = $this->createSiswaUser('ketua');
        $guru = Guru::create(['nama' => 'Guru Matematika']);
        $mapel = $this->createMapel('Matematika');
        $this->assignMapel($guru, $mapel);

        $this->actingAs($user)
            ->get(route('siswa.laporan_guru.create'))
            ->assertOk()
            ->assertSee('Guru Matematika')
            ->assertSee('Matematika');

        $this->actingAs($user)
            ->post(route('siswa.laporan_guru.store'), [
                'guru_id' => $guru->id,
                'mata_pelajaran_id' => $mapel->id,
                'tanggal' => now()->format('Y-m-d'),
                'status' => LaporanGuruTidakHadir::STATUS_RAHASIA,
                'keterangan' => 'Tidak hadir sampai jam ketiga',
                'bukti' => UploadedFile::fake()->image('bukti.jpg'),
            ])
            ->assertRedirect(route('siswa.laporan_guru.index'));

        $this->assertDatabaseHas('laporan_guru_tidak_hadir', [
            'user_id' => $user->id,
            'guru_id' => $guru->id,
            'nama_guru' => 'Guru Matematika',
            'mata_pelajaran' => 'Matematika',
            'mata_pelajaran_id' => $mapel->id,
            'status' => LaporanGuruTidakHadir::STATUS_RAHASIA,
            'status_tindak_lanjut' => LaporanGuruTidakHadir::TINDAK_LANJUT_MENUNGGU,
        ]);

        $laporan = LaporanGuruTidakHadir::firstOrFail();
        Storage::disk('local')->assertExists($laporan->bukti_path);

        $this->actingAs($user)
            ->get(route('siswa.laporan_guru.index'))
            ->assertOk()
            ->assertSee('Guru Matematika')
            ->assertSee('Rahasia');
    }

    public function test_laporan_yang_diterima_admin_mewajibkan_keterangan_dan_mengunci_perubahan_pelapor(): void
    {
        [$pelapor, $siswa] = $this->createSiswaUser('ketua');
        $guru = Guru::create(['nama' => 'Guru Uji']);
        $adminRole = Role::firstOrCreate(['role_name' => 'Admin']);
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'is_active' => true]);
        $laporan = LaporanGuruTidakHadir::create([
            'user_id' => $pelapor->id,
            'siswa_id' => $siswa->id,
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama,
            'tanggal' => now()->format('Y-m-d'),
            'status' => LaporanGuruTidakHadir::STATUS_TERBUKA,
        ]);

        $this->actingAs($admin)
            ->patch(route('pelaporan.guru.status', $laporan), [
                'status_tindak_lanjut' => LaporanGuruTidakHadir::TINDAK_LANJUT_DITERIMA,
            ])
            ->assertSessionHasErrors('keterangan_tindak_lanjut');
        $this->assertSame(LaporanGuruTidakHadir::TINDAK_LANJUT_MENUNGGU, $laporan->fresh()->status_tindak_lanjut);

        $this->actingAs($admin)
            ->patch(route('pelaporan.guru.status', $laporan), [
                'status_tindak_lanjut' => LaporanGuruTidakHadir::TINDAK_LANJUT_DITERIMA,
                'keterangan_tindak_lanjut' => 'Laporan diterima dan sudah diverifikasi.',
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->get(route('pelaporan.guru.index'))
            ->assertOk()
            ->assertSee('Keterangan Tindak Lanjut')
            ->assertSee('Laporan diterima dan sudah diverifikasi.');

        $this->actingAs($pelapor)
            ->get(route('siswa.laporan_guru.index'))
            ->assertOk()
            ->assertSee('Laporan diterima dan sudah diverifikasi.')
            ->assertSee('Terkunci')
            ->assertDontSee(route('siswa.laporan_guru.edit', $laporan), false)
            ->assertDontSee(route('siswa.laporan_guru.destroy', $laporan), false);

        $this->actingAs($pelapor)->get(route('siswa.laporan_guru.edit', $laporan))->assertForbidden();
        $this->actingAs($pelapor)->put(route('siswa.laporan_guru.update', $laporan), [])->assertForbidden();
        $this->actingAs($pelapor)->delete(route('siswa.laporan_guru.destroy', $laporan))->assertForbidden();
        $this->assertDatabaseHas('laporan_guru_tidak_hadir', [
            'id' => $laporan->id,
            'status_tindak_lanjut' => LaporanGuruTidakHadir::TINDAK_LANJUT_DITERIMA,
            'keterangan_tindak_lanjut' => 'Laporan diterima dan sudah diverifikasi.',
        ]);
    }

    public function test_admin_dapat_memverifikasi_beberapa_laporan_belum_diterima_sekaligus(): void
    {
        [$pelapor, $siswa] = $this->createSiswaUser('ketua');
        $guru = Guru::create(['nama' => 'Guru Uji']);
        $adminRole = Role::firstOrCreate(['role_name' => 'Admin']);
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'is_active' => true]);
        $laporan = collect(range(1, 2))->map(fn () => LaporanGuruTidakHadir::create([
            'user_id' => $pelapor->id,
            'siswa_id' => $siswa->id,
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama,
            'tanggal' => now()->format('Y-m-d'),
            'status' => LaporanGuruTidakHadir::STATUS_TERBUKA,
        ]));

        $guruBkRole = Role::firstOrCreate(['role_name' => 'Guru BK']);
        $guruBk = User::factory()->create(['role_id' => $guruBkRole->id, 'is_active' => true]);
        $this->actingAs($guruBk)
            ->patch(route('pelaporan.guru.bulk-verifikasi'), [
                'laporan_ids' => $laporan->pluck('id')->all(),
                'keterangan_tindak_lanjut' => 'Laporan diverifikasi.',
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->patch(route('pelaporan.guru.bulk-verifikasi'), [
                'laporan_ids' => $laporan->pluck('id')->all(),
                'keterangan_tindak_lanjut' => 'Laporan diverifikasi.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Laporan terpilih berhasil diverifikasi.');

        foreach ($laporan as $item) {
            $this->assertDatabaseHas('laporan_guru_tidak_hadir', [
                'id' => $item->id,
                'status_tindak_lanjut' => LaporanGuruTidakHadir::TINDAK_LANJUT_DITERIMA,
                'keterangan_tindak_lanjut' => 'Laporan diverifikasi.',
            ]);
        }
    }

    public function test_bulk_verifikasi_mewajibkan_keterangan_dan_menolak_laporan_yang_sudah_diterima(): void
    {
        [$pelapor, $siswa] = $this->createSiswaUser('ketua');
        $guru = Guru::create(['nama' => 'Guru Uji']);
        $adminRole = Role::firstOrCreate(['role_name' => 'Admin']);
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'is_active' => true]);
        $laporan = LaporanGuruTidakHadir::create([
            'user_id' => $pelapor->id,
            'siswa_id' => $siswa->id,
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama,
            'tanggal' => now()->format('Y-m-d'),
            'status' => LaporanGuruTidakHadir::STATUS_TERBUKA,
            'status_tindak_lanjut' => LaporanGuruTidakHadir::TINDAK_LANJUT_DITERIMA,
            'keterangan_tindak_lanjut' => 'Keterangan sebelumnya',
        ]);

        $this->actingAs($admin)
            ->patch(route('pelaporan.guru.bulk-verifikasi'), [
                'laporan_ids' => [$laporan->id],
            ])
            ->assertSessionHasErrors('keterangan_tindak_lanjut');

        $this->actingAs($admin)
            ->patch(route('pelaporan.guru.bulk-verifikasi'), [
                'laporan_ids' => [$laporan->id],
                'keterangan_tindak_lanjut' => 'Keterangan pengganti',
            ])
            ->assertSessionHasErrors('laporan_ids');

        $this->assertSame('Keterangan sebelumnya', $laporan->fresh()->keterangan_tindak_lanjut);
    }

    public function test_mata_pelajaran_harus_sesuai_dengan_guru(): void
    {
        Storage::fake('local');
        [$user] = $this->createSiswaUser('ketua');
        $guru = Guru::create(['nama' => 'Guru Biologi']);
        $this->assignMapel($guru, $this->createMapel('Biologi'));
        $mapelLain = $this->createMapel('Sejarah');

        $this->actingAs($user)
            ->post(route('siswa.laporan_guru.store'), [
                'guru_id' => $guru->id,
                'mata_pelajaran_id' => $mapelLain->id,
                'tanggal' => now()->format('Y-m-d'),
                'status' => LaporanGuruTidakHadir::STATUS_TERBUKA,
                'bukti' => UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf'),
            ])
            ->assertSessionHasErrors('mata_pelajaran_id');

        $this->assertDatabaseCount('laporan_guru_tidak_hadir', 0);
    }

    public function test_laporan_menyimpan_jam_kbm_sesuai_jadwal_dan_memuatnya_saat_edit(): void
    {
        [$user, $siswa] = $this->createSiswaUser('ketua');
        $kelas = Kelas::create([
            'nama_kelas' => 'X Uji',
            'tingkat_kelas' => 10,
        ]);
        $siswa->update(['kelas_id' => $kelas->id]);

        $guru = Guru::create(['nama' => 'Guru Matematika']);
        $mapel = $this->createMapel('Matematika');
        $this->assignMapel($guru, $mapel);

        $hari = match (Carbon::today()->format('l')) {
            'Monday' => 'Senin',
            'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu',
            'Thursday' => 'Kamis',
            'Friday' => 'Jumat',
            'Saturday' => 'Sabtu',
            'Sunday' => 'Minggu',
        };
        $tahun = TahunAjaran::create(['nama_tahun' => '2026/2027', 'is_active' => true]);
        $semester = Semester::create([
            'tahun_ajaran_id' => $tahun->id,
            'nama_semester' => 'Ganjil',
            'is_active' => true,
        ]);

        foreach ([2, 4] as $jamKe) {
            $jamBelajar = JamBelajar::create([
                'hari' => $hari,
                'urutan' => $jamKe,
                'jam_mulai' => sprintf('%02d:00:00', 7 + $jamKe),
                'jam_selesai' => sprintf('%02d:45:00', 7 + $jamKe),
                'jenis' => 'KBM',
            ]);
            JadwalKbm::create([
                'kelas_id' => $kelas->id,
                'guru_id' => $guru->id,
                'mata_pelajaran_id' => $mapel->id,
                'jam_belajar_id' => $jamBelajar->id,
                'hari' => $hari,
                'jam_ke' => $jamKe,
                'tahun_ajaran_id' => $tahun->id,
                'semester_id' => $semester->id,
            ]);
        }

        $query = [
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'tanggal' => Carbon::today()->toDateString(),
        ];
        $this->actingAs($user)
            ->getJson(route('siswa.laporan_guru.jam-kbm', $query))
            ->assertOk()
            ->assertJsonPath('jam.0.jam_ke', 2)
            ->assertJsonPath('jam.1.jam_ke', 4);

        $this->actingAs($user)
            ->post(route('siswa.laporan_guru.store'), $query + [
                'status' => LaporanGuruTidakHadir::STATUS_TERBUKA,
                'jam_ke' => [2, 4],
            ])
            ->assertRedirect(route('siswa.laporan_guru.index'));

        $laporan = LaporanGuruTidakHadir::firstOrFail();
        $this->assertSame([2, 4], $laporan->jam_ke);
        $this->actingAs($user)
            ->get(route('siswa.laporan_guru.edit', $laporan))
            ->assertOk()
            ->assertSee('selectedJam = [2,4]');

        $this->actingAs($user)
            ->put(route('siswa.laporan_guru.update', $laporan), $query + [
                'status' => LaporanGuruTidakHadir::STATUS_TERBUKA,
                'jam_ke' => [3],
            ])
            ->assertSessionHasErrors('jam_ke');

        $this->actingAs($user)
            ->put(route('siswa.laporan_guru.update', $laporan), $query + [
                'status' => LaporanGuruTidakHadir::STATUS_TERBUKA,
                'jam_ke' => [4],
            ])
            ->assertRedirect(route('siswa.laporan_guru.index'));

        $this->assertSame([4], $laporan->fresh()->jam_ke);
    }

    public function test_bukti_opsional_dan_status_harus_valid(): void
    {
        Storage::fake('local');
        [$user] = $this->createSiswaUser('sekretaris');
        $guru = Guru::create(['nama' => 'Guru Sejarah']);
        $mapel = $this->createMapel('Sejarah');
        $this->assignMapel($guru, $mapel);

        $this->actingAs($user)
            ->post(route('siswa.laporan_guru.store'), [
                'guru_id' => $guru->id,
                'mata_pelajaran_id' => $mapel->id,
                'tanggal' => now()->format('Y-m-d'),
                'status' => 'lainnya',
            ])
            ->assertSessionHasErrors('status')
            ->assertSessionDoesntHaveErrors('bukti');

        $this->actingAs($user)
            ->post(route('siswa.laporan_guru.store'), [
                'guru_id' => $guru->id,
                'mata_pelajaran_id' => $mapel->id,
                'tanggal' => now()->format('Y-m-d'),
                'status' => LaporanGuruTidakHadir::STATUS_TERBUKA,
            ])
            ->assertRedirect(route('siswa.laporan_guru.index'));

        $this->assertDatabaseHas('laporan_guru_tidak_hadir', ['bukti_path' => null, 'guru_id' => $guru->id]);
    }

    public function test_jenis_laporan_disimpan_dan_lainnya_wajib_diisi(): void
    {
        [$user] = $this->createSiswaUser('ketua');
        $guru = Guru::create(['nama' => 'Guru Fisika']);
        $mapel = $this->createMapel('Fisika');
        $this->assignMapel($guru, $mapel);

        $base = [
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'tanggal' => now()->format('Y-m-d'),
            'status' => LaporanGuruTidakHadir::STATUS_TERBUKA,
        ];

        $this->actingAs($user)
            ->post(route('siswa.laporan_guru.store'), $base + ['jenis' => 'lainnya', 'jenis_lainnya' => ''])
            ->assertSessionHasErrors('jenis_lainnya');

        $this->actingAs($user)
            ->post(route('siswa.laporan_guru.store'), $base + ['jenis' => 'disiplin_guru'])
            ->assertRedirect(route('siswa.laporan_guru.index'));

        $this->actingAs($user)
            ->post(route('siswa.laporan_guru.store'), $base + ['jenis' => 'lainnya', 'jenis_lainnya' => 'Sering terlambat'])
            ->assertRedirect(route('siswa.laporan_guru.index'));

        $this->assertDatabaseHas('laporan_guru_tidak_hadir', ['jenis' => 'disiplin_guru', 'jenis_lainnya' => null]);
        $this->assertDatabaseHas('laporan_guru_tidak_hadir', ['jenis' => 'lainnya', 'jenis_lainnya' => 'Sering terlambat']);

        $this->actingAs($user)
            ->get(route('siswa.laporan_guru.index'))
            ->assertSee('Disiplin guru')
            ->assertSee('Lainnya: Sering terlambat');
    }

    public function test_bukti_hanya_bisa_diunduh_pemilik_laporan(): void
    {
        Storage::fake('local');
        [$owner] = $this->createSiswaUser('ketua');
        [$other] = $this->createSiswaUser('wakil');
        $guru = Guru::create(['nama' => 'Guru Seni']);

        Storage::disk('local')->put('laporan-guru-tidak-hadir/bukti.pdf', 'isi');
        $laporan = LaporanGuruTidakHadir::create([
            'user_id' => $owner->id,
            'siswa_id' => $owner->siswa_id,
            'guru_id' => $guru->id,
            'nama_guru' => 'Guru Seni',
            'tanggal' => now()->format('Y-m-d'),
            'status' => LaporanGuruTidakHadir::STATUS_TERBUKA,
            'bukti_path' => 'laporan-guru-tidak-hadir/bukti.pdf',
            'bukti_nama' => 'bukti.pdf',
        ]);

        $this->actingAs($owner)->get(route('siswa.laporan_guru.bukti', $laporan))->assertOk();
        $this->actingAs($other)->get(route('siswa.laporan_guru.bukti', $laporan))->assertForbidden();
    }

    public function test_dropdown_guru_hanya_menampilkan_mapel_yang_diampu(): void
    {
        [$user] = $this->createSiswaUser('ketua');
        $guru = Guru::create(['nama' => 'Guru Kimia']);
        $this->assignMapel($guru, $this->createMapel('Kimia'));

        $this->actingAs($user)
            ->get(route('siswa.laporan_guru.create'))
            ->assertOk()
            ->assertSee('Kimia');
    }

    public function test_siswa_tanpa_jabatan_tidak_dapat_mengakses_laporan_guru(): void
    {
        [$user] = $this->createSiswaUser(null);
        $guru = Guru::create(['nama' => 'Guru Fisika']);

        $this->actingAs($user)->get(route('siswa.laporan_guru.create'))->assertForbidden();
        $this->actingAs($user)->get(route('siswa.laporan_guru.index'))->assertForbidden();
        $this->actingAs($user)->post(route('siswa.laporan_guru.store'), [
            'guru_id' => $guru->id,
            'tanggal' => now()->format('Y-m-d'),
        ])->assertForbidden();

        $this->assertDatabaseCount('laporan_guru_tidak_hadir', 0);
    }

    public function test_tombol_laporan_hanya_tampil_untuk_siswa_dengan_jabatan(): void
    {
        [$officer] = $this->createSiswaUser('sekretaris');
        [$member] = $this->createSiswaUser(null);

        $this->actingAs($officer)->get(route('home'))
            ->assertOk()
            ->assertSee(route('siswa.laporan_guru.create'), false);

        $this->actingAs($member)->get(route('home'))
            ->assertOk()
            ->assertDontSee(route('siswa.laporan_guru.create'), false);
    }

    public function test_laporan_hanya_menampilkan_milik_siswa_sendiri(): void
    {
        [$user, $siswa] = $this->createSiswaUser('wakil');
        [$other] = $this->createSiswaUser('ketua');
        $guru = Guru::create(['nama' => 'Guru Kimia']);

        LaporanGuruTidakHadir::create([
            'user_id' => $other->id,
            'siswa_id' => $other->siswa_id,
            'guru_id' => $guru->id,
            'nama_guru' => 'Guru Kimia',
            'tanggal' => now()->format('Y-m-d'),
        ]);

        $this->actingAs($user)->get(route('siswa.laporan_guru.index'))
            ->assertOk()
            ->assertDontSee('Guru Kimia');
    }

    private function createMapel(string $nama): MataPelajaran
    {
        return MataPelajaran::create([
            'kode_mapel' => strtoupper(substr(md5($nama . uniqid()), 0, 8)),
            'nama_mapel' => $nama,
            'kategori' => 'umum',
        ]);
    }

    private function assignMapel(Guru $guru, MataPelajaran $mapel): void
    {
        TugasGuru::create([
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'tingkat_kelas' => 'X',
            'is_active' => true,
        ]);
    }

    private function createSiswaUser(?string $jabatan): array
    {
        $role = Role::firstOrCreate(['role_name' => 'Siswa']);
        $siswa = Siswa::create([
            'nama' => 'Siswa ' . uniqid(),
            'nis' => (string) random_int(100000, 999999),
            'jabatan_kelas' => $jabatan,
        ]);
        $user = User::factory()->create([
            'role_id' => $role->id,
            'siswa_id' => $siswa->id,
            'is_active' => true,
        ]);

        return [$user, $siswa];
    }
}
