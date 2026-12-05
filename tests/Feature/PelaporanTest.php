<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Guru;
use App\Models\JadwalKbm;
use App\Models\JamBelajar;
use App\Models\Semester;
use App\Models\TahunAjaran;
use App\Models\Kelas;
use App\Models\LaporanGuruTidakHadir;
use App\Models\LaporanPelanggaranSiswa;
use App\Models\Role;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PelaporanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        Storage::fake('local');
    }

    public function test_ketua_kelas_dapat_melaporkan_siswa_sekelas_dengan_bukti_opsional(): void
    {
        $kelas = $this->createKelas();
        [$pelapor, $siswaPelapor] = $this->createSiswaUser('ketua', $kelas);
        [, $terlapor] = $this->createSiswaUser(null, $kelas, 'Siswa Terlapor');

        $this->actingAs($pelapor)
            ->get(route('siswa.laporan_pelanggaran.create'))
            ->assertOk()
            ->assertSee('Siswa Terlapor');

        $this->actingAs($pelapor)
            ->post(route('siswa.laporan_pelanggaran.store'), [
                'siswa_terlapor_id' => $terlapor->id,
                'jenis_pelanggaran' => 'Terlambat',
                'tanggal' => now()->format('Y-m-d'),
                'status' => LaporanPelanggaranSiswa::STATUS_RAHASIA,
            ])
            ->assertRedirect(route('siswa.laporan_pelanggaran.index'));

        $this->assertDatabaseHas('laporan_pelanggaran_siswa', [
            'user_id' => $pelapor->id,
            'siswa_id' => $siswaPelapor->id,
            'siswa_terlapor_id' => $terlapor->id,
            'nama_siswa_terlapor' => 'Siswa Terlapor',
            'jenis_pelanggaran' => 'Terlambat',
            'status' => LaporanPelanggaranSiswa::STATUS_RAHASIA,
            'bukti_path' => null,
        ]);
    }

    public function test_siswa_beda_kelas_tidak_dapat_dilaporkan(): void
    {
        [$pelapor] = $this->createSiswaUser('sekretaris', $this->createKelas());
        [, $orangLain] = $this->createSiswaUser(null, $this->createKelas());

        $this->actingAs($pelapor)
            ->post(route('siswa.laporan_pelanggaran.store'), [
                'siswa_terlapor_id' => $orangLain->id,
                'jenis_pelanggaran' => 'Membolos',
                'tanggal' => now()->format('Y-m-d'),
                'status' => LaporanPelanggaranSiswa::STATUS_TERBUKA,
            ])
            ->assertSessionHasErrors('siswa_terlapor_id');

        $this->assertDatabaseCount('laporan_pelanggaran_siswa', 0);
    }

    public function test_siswa_tanpa_jabatan_tidak_dapat_membuat_laporan_pelanggaran(): void
    {
        [$user] = $this->createSiswaUser(null, $this->createKelas());

        $this->actingAs($user)->get(route('siswa.laporan_pelanggaran.create'))->assertForbidden();
        $this->actingAs($user)->get(route('siswa.laporan_pelanggaran.index'))->assertForbidden();
    }

    public function test_admin_kepala_dan_guru_bk_dapat_meninjau_laporan(): void
    {
        $kelas = $this->createKelas();
        [$pelapor] = $this->createSiswaUser('ketua', $kelas, 'Pelapor Rahasia');
        [, $terlapor] = $this->createSiswaUser(null, $kelas, 'Terlapor');
        $guru = Guru::create(['nama' => 'Guru Piket Uji']);

        LaporanPelanggaranSiswa::create([
            'user_id' => $pelapor->id,
            'siswa_id' => $pelapor->siswa_id,
            'kelas_id' => $kelas->id,
            'siswa_terlapor_id' => $terlapor->id,
            'nama_siswa_terlapor' => 'Terlapor',
            'tanggal' => now()->format('Y-m-d'),
            'jenis_pelanggaran' => 'Berkelahi',
            'status' => LaporanPelanggaranSiswa::STATUS_RAHASIA,
        ]);
        LaporanGuruTidakHadir::create([
            'user_id' => $pelapor->id,
            'siswa_id' => $pelapor->siswa_id,
            'kelas_id' => $kelas->id,
            'guru_id' => $guru->id,
            'nama_guru' => 'Guru Piket Uji',
            'tanggal' => now()->format('Y-m-d'),
            'status' => LaporanGuruTidakHadir::STATUS_RAHASIA,
        ]);

        [$admin] = $this->createUserWithRole('Admin');
        [$kepala] = $this->createUserWithRole('Kepala Sekolah');
        [$bk] = $this->createUserWithRole('Guru BK');
        [$guruBiasa] = $this->createUserWithRole('Guru Mapel');

        foreach ([$admin, $kepala, $bk] as $peninjau) {
            $this->actingAs($peninjau)->get(route('pelaporan.pelanggaran.index'))->assertOk()->assertSee('Terlapor');
            $this->actingAs($peninjau)->get(route('pelaporan.guru.index'))->assertOk()->assertSee('Guru Piket Uji');
        }

        $this->actingAs($admin)->get(route('pelaporan.pelanggaran.index'))->assertSee('Pelapor Rahasia');
        $this->actingAs($kepala)->get(route('pelaporan.pelanggaran.index'))->assertDontSee('Pelapor Rahasia')->assertSee('Dirahasiakan');
        $this->actingAs($bk)->get(route('pelaporan.guru.index'))->assertDontSee('Pelapor Rahasia');

        $this->actingAs($guruBiasa)->get(route('pelaporan.pelanggaran.index'))->assertForbidden();
        $this->actingAs($guruBiasa)->get(route('pelaporan.guru.index'))->assertForbidden();
    }

    public function test_statistik_laporan_guru_menghitung_per_guru_dan_tautan_memfilter_laporan(): void
    {
        $kelas = $this->createKelas();
        $kelasLain = $this->createKelas();
        [$pelapor] = $this->createSiswaUser('ketua', $kelas);
        $guruA = Guru::create(['nama' => 'Guru Statistik A', 'nip' => '1001']);
        $guruB = Guru::create(['nama' => 'Guru Statistik B', 'nip' => '1002']);

        foreach ([[$guruA, $kelas], [$guruA, $kelas], [$guruB, $kelasLain]] as [$guru, $kelasLaporan]) {
            LaporanGuruTidakHadir::create([
                'user_id' => $pelapor->id,
                'kelas_id' => $kelasLaporan->id,
                'guru_id' => $guru->id,
                'nama_guru' => $guru->nama,
                'tanggal' => now()->format('Y-m-d'),
            ]);
        }

        [$admin] = $this->createUserWithRole('Admin');
        $response = $this->actingAs($admin)
            ->get(route('pelaporan.guru.statistik'))
            ->assertOk()
            ->assertSee('Statistik Laporan Guru Tidak Masuk')
            ->assertSee('Guru Statistik A')
            ->assertSee('Guru Statistik B')
            ->assertSee('1001')
            ->assertSee('Statistik Kelas Pelapor')
            ->assertSee('Rekap Laporan per Kelas Pelapor')
            ->assertSee($kelas->nama_kelas)
            ->assertSee($kelasLain->nama_kelas)
            ->assertSee('laporanKelasChart')
            ->assertSee('>2</span>', false)
            ->assertSee('>1</span>', false)
            ->assertSee('Lihat laporan')
            ->assertSee(route('pelaporan.guru.index', ['guru_id' => $guruA->id]), false);

        $response->assertViewHas('statistikKelas', function ($statistikKelas) use ($kelas, $kelasLain) {
            return $statistikKelas->pluck('jumlah_laporan', 'nama_kelas')->all() === [
                $kelas->nama_kelas => 2,
                $kelasLain->nama_kelas => 1,
            ];
        });

        $this->actingAs($admin)
            ->get(route('pelaporan.guru.index', ['guru_id' => $guruA->id]))
            ->assertOk()
            ->assertSee('Menampilkan laporan guru')
            ->assertSee('Guru Statistik A')
            ->assertDontSee('Guru Statistik B');

        [$guruBiasa] = $this->createUserWithRole('Guru Mapel');
        $this->actingAs($guruBiasa)->get(route('pelaporan.guru.statistik'))->assertForbidden();
    }

    public function test_wali_kelas_tanpa_guru_id_tidak_dapat_meninjau_laporan(): void
    {
        $kelas = $this->createKelas();
        [$pelapor] = $this->createUserWithRole('Siswa');
        $laporan = LaporanPelanggaranSiswa::create([
            'user_id' => $pelapor->id,
            'kelas_id' => $kelas->id,
            'nama_siswa_terlapor' => 'Laporan kelas tanpa wali',
            'tanggal' => now()->format('Y-m-d'),
            'jenis_pelanggaran' => 'Membolos',
            'status' => LaporanPelanggaranSiswa::STATUS_TERBUKA,
        ]);
        [$waliTanpaGuru] = $this->createUserWithRole('Wali Kelas');

        $this->actingAs($waliTanpaGuru)
            ->get(route('pelaporan.pelanggaran.index'))
            ->assertForbidden();

        $this->assertDatabaseHas('laporan_pelanggaran_siswa', ['id' => $laporan->id]);
    }

    public function test_laporan_guru_bukti_opsional_dapat_diunggah_dan_diunduh_peninjau(): void
    {
        [$user] = $this->createSiswaUser('ketua', $this->createKelas());
        [$admin] = $this->createUserWithRole('Admin');
        $guru = Guru::create(['nama' => 'Guru Bukti']);
        $mapel = \App\Models\MataPelajaran::create(['kode_mapel' => 'BKT01', 'nama_mapel' => 'Bukti', 'kategori' => 'umum']);
        \App\Models\TugasGuru::create(['guru_id' => $guru->id, 'mata_pelajaran_id' => $mapel->id, 'tingkat_kelas' => 'X', 'is_active' => true]);

        $this->actingAs($user)->post(route('siswa.laporan_guru.store'), [
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'tanggal' => now()->format('Y-m-d'),
            'status' => LaporanGuruTidakHadir::STATUS_TERBUKA,
            'bukti' => UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf'),
        ])->assertRedirect(route('siswa.laporan_guru.index'));

        $laporan = LaporanGuruTidakHadir::firstOrFail();
        Storage::disk('local')->assertExists($laporan->bukti_path);

        $this->actingAs($admin)->get(route('pelaporan.guru.bukti', $laporan))->assertOk();
    }

    public function test_menu_laporan_di_sidebar_hanya_tampil_untuk_admin_dan_kepala_sekolah(): void
    {
        [$admin] = $this->createUserWithRole('Admin');
        [$kepala] = $this->createUserWithRole('Kepala Sekolah');
        [$guruBk] = $this->createUserWithRole('Guru BK');

        $grupLaporan = 'sidebar-admin-group-label">Laporan</div>';

        $this->actingAs($admin)->get(route('pelaporan.guru.index'))
            ->assertSee($grupLaporan, false)
            ->assertSee('Laporan Pelanggaran Siswa');

        $this->actingAs($kepala)->get(route('pelaporan.guru.index'))
            ->assertSee($grupLaporan, false);

        $this->actingAs($guruBk)->get(route('pelaporan.pelanggaran.index'))
            ->assertDontSee($grupLaporan, false);
    }

    public function test_tindak_lanjut_aksi_mengunci_agenda_guru_pada_jam_yang_dilaporkan(): void
    {
        $kelas = $this->createKelas();
        [$pelapor] = $this->createSiswaUser('ketua', $kelas);
        [$admin] = $this->createUserWithRole('Admin');
        [$bk] = $this->createUserWithRole('Guru BK');

        $guru = Guru::create(['nama' => 'Guru Dilaporkan']);
        $guruUser = User::factory()->create([
            'role_id' => Role::firstOrCreate(['role_name' => 'Guru'])->id,
            'guru_id' => $guru->id,
            'is_active' => true,
        ]);

        $tanggal = now()->format('Y-m-d');
        $hari = ['Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu', 'Sunday' => 'Minggu'][now()->format('l')];
        $tahun = TahunAjaran::create(['nama_tahun' => '2026/2027', 'is_active' => true]);
        $semester = Semester::create(['tahun_ajaran_id' => $tahun->id, 'nama_semester' => 'Ganjil', 'is_active' => true]);
        $mapel = \App\Models\MataPelajaran::create(['kode_mapel' => 'MTK01', 'nama_mapel' => 'Matematika', 'kategori' => 'umum']);
        $jamIds = [];
        foreach ([1, 2] as $jamKe) {
            $jam = JamBelajar::create(['hari' => $hari, 'urutan' => $jamKe, 'jam_mulai' => '0' . (6 + $jamKe) . ':00:00', 'jam_selesai' => '0' . (6 + $jamKe) . ':45:00', 'jenis' => 'KBM']);
            $jamIds[$jamKe] = $jam->id;
            JadwalKbm::create([
                'kelas_id' => $kelas->id, 'guru_id' => $guru->id, 'mata_pelajaran_id' => $mapel->id, 'jam_belajar_id' => $jam->id,
                'hari' => $hari, 'jam_ke' => $jamKe, 'tahun_ajaran_id' => $tahun->id, 'semester_id' => $semester->id,
            ]);
        }

        $laporan = LaporanGuruTidakHadir::create([
            'user_id' => $pelapor->id,
            'kelas_id' => $kelas->id,
            'guru_id' => $guru->id,
            'jam_ke' => [1],
            'nama_guru' => $guru->nama,
            'tanggal' => $tanggal,
            'jenis' => LaporanGuruTidakHadir::JENIS_GURU_TIDAK_MASUK,
            'status' => LaporanGuruTidakHadir::STATUS_TERBUKA,
        ]);

        $payload = fn (int $jamId) => [
            'jenis_kegiatan' => 'kbm', 'kelas_id' => $kelas->id, 'guru_id' => $guru->id,
            'jam_belajar_id' => $jamId, 'tanggal' => $tanggal, 'kegiatan' => 'Materi uji',
        ];

        $this->actingAs($bk)
            ->patch(route('pelaporan.guru.aksi', $laporan), ['tindak_lanjut_aksi' => 'sakit'])
            ->assertForbidden();

        $this->actingAs($admin)
            ->patch(route('pelaporan.guru.aksi', $laporan), ['tindak_lanjut_aksi' => 'bukan-pilihan'])
            ->assertSessionHasErrors('tindak_lanjut_aksi');

        $this->actingAs($admin)
            ->get(route('pelaporan.guru.index'))
            ->assertSee('Tindak Lanjut')
            ->assertSee('Sedang Dinas Luar');

        // Sebelum ada tindak lanjut agenda jam 1 masih bisa diisi guru (logika existing).
        $this->actingAs($guruUser)->post(route('agenda_kelas.store'), $payload($jamIds[1]));
        $this->assertDatabaseCount('agenda_kelas', 1);
        \App\Models\AgendaKelas::query()->delete();

        $this->actingAs($admin)
            ->patch(route('pelaporan.guru.aksi', $laporan), ['tindak_lanjut_aksi' => 'sedang-tidak-valid'])
            ->assertSessionHasErrors();
        $this->actingAs($admin)
            ->patch(route('pelaporan.guru.aksi', $laporan), ['tindak_lanjut_aksi' => 'dinas_luar'])
            ->assertSessionHas('success');
        $this->assertSame('dinas_luar', $laporan->fresh()->tindak_lanjut_aksi);
        $this->assertSame(LaporanGuruTidakHadir::TINDAK_LANJUT_DITERIMA, $laporan->fresh()->status_tindak_lanjut);
        $this->assertSame(LaporanGuruTidakHadir::AKSI_OPTIONS['dinas_luar'], $laporan->fresh()->keterangan_tindak_lanjut);

        // Jam 1 terkunci untuk guru, jam 2 tidak.
        $this->actingAs($guruUser)->post(route('agenda_kelas.store'), $payload($jamIds[1]))->assertSessionHasErrors();
        $this->assertDatabaseCount('agenda_kelas', 0);
        $this->actingAs($guruUser)->post(route('agenda_kelas.store'), $payload($jamIds[2]));
        $this->assertDatabaseCount('agenda_kelas', 1);

        // Admin tetap bisa mengisi jam yang terkunci.
        $this->actingAs($admin)->post(route('agenda_kelas.store'), $payload($jamIds[1]));
        $this->assertDatabaseCount('agenda_kelas', 2);

        // Keterangan wajib untuk pilihan Diterima dan Lainnya.
        $this->actingAs($admin)
            ->patch(route('pelaporan.guru.aksi', $laporan), ['tindak_lanjut_aksi' => 'lainnya'])
            ->assertSessionHasErrors('keterangan_aksi');
        $this->actingAs($admin)
            ->patch(route('pelaporan.guru.aksi', $laporan), ['tindak_lanjut_aksi' => 'diterima_agenda', 'keterangan_aksi' => 'Tugas mandiri dari guru piket'])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('agenda_kelas', [
            'kelas_id' => $kelas->id, 'guru_id' => $guru->id, 'jam_belajar_id' => $jamIds[1], 'kegiatan' => 'Tugas mandiri dari guru piket',
        ]);
        $this->assertSame('Tugas mandiri dari guru piket', $laporan->fresh()->keterangan_aksi);
        $this->assertSame(LaporanGuruTidakHadir::TINDAK_LANJUT_DITERIMA, $laporan->fresh()->status_tindak_lanjut);
        $this->assertSame('Tugas mandiri dari guru piket', $laporan->fresh()->keterangan_tindak_lanjut);

        // Batalkan membuka kunci kembali.
        $this->actingAs($admin)
            ->patch(route('pelaporan.guru.aksi', $laporan), ['tindak_lanjut_aksi' => ''])
            ->assertSessionHas('success');
        $this->assertNull($laporan->fresh()->tindak_lanjut_aksi);
    }

    public function test_status_tindak_lanjut_diatur_sesuai_peran_dan_tampil_di_inbox(): void
    {
        $kelas = $this->createKelas();
        [$pelapor] = $this->createSiswaUser('ketua', $kelas);

        $guruWali = Guru::create(['nama' => 'Wali Kelas Test']);
        $kelas->update(['wali_kelas_id' => $guruWali->id]);
        $waliUser = User::factory()->create([
            'role_id' => Role::firstOrCreate(['role_name' => 'Wali Kelas'])->id,
            'guru_id' => $guruWali->id,
            'is_active' => true,
        ]);

        $laporanGuru = LaporanGuruTidakHadir::create([
            'user_id' => $pelapor->id,
            'kelas_id' => $kelas->id,
            'nama_guru' => 'Guru A',
            'tanggal' => now()->format('Y-m-d'),
            'jenis' => LaporanGuruTidakHadir::JENIS_GURU_TIDAK_MASUK,
            'status' => LaporanGuruTidakHadir::STATUS_TERBUKA,
        ]);
        $laporanPelanggaran = LaporanPelanggaranSiswa::create([
            'user_id' => $pelapor->id,
            'kelas_id' => $kelas->id,
            'nama_siswa_terlapor' => 'Siswa X',
            'tanggal' => now()->format('Y-m-d'),
            'jenis_pelanggaran' => 'Terlambat',
            'status' => LaporanPelanggaranSiswa::STATUS_TERBUKA,
        ]);

        $this->assertSame('menunggu', $laporanGuru->fresh()->status_tindak_lanjut);

        // Wali kelas tidak boleh mengatur status laporan guru.
        $this->actingAs($waliUser)
            ->patch(route('pelaporan.guru.status', $laporanGuru), ['status_tindak_lanjut' => 'diproses'])
            ->assertForbidden();

        // Admin mengatur status laporan guru.
        [$admin] = $this->createUserWithRole('Admin');
        $this->actingAs($admin)
            ->patch(route('pelaporan.guru.status', $laporanGuru), [
                'status_tindak_lanjut' => 'diterima',
                'keterangan_tindak_lanjut' => 'Laporan diterima dan akan ditindaklanjuti.',
            ])
            ->assertRedirect();
        $this->assertSame('diterima', $laporanGuru->fresh()->status_tindak_lanjut);
        $this->assertSame('Laporan diterima dan akan ditindaklanjuti.', $laporanGuru->fresh()->keterangan_tindak_lanjut);

        // Wali kelas kelas binaan boleh mengatur status laporan pelanggaran.
        $this->actingAs($waliUser)
            ->patch(route('pelaporan.pelanggaran.status', $laporanPelanggaran), ['status_tindak_lanjut' => 'ditolak'])
            ->assertRedirect();
        $this->assertSame('ditolak', $laporanPelanggaran->fresh()->status_tindak_lanjut);

        // Wali kelas tidak melihat laporan kelas lain.
        $kelasLain = $this->createKelas();
        $laporanKelasLain = LaporanPelanggaranSiswa::create([
            'user_id' => $pelapor->id,
            'kelas_id' => $kelasLain->id,
            'nama_siswa_terlapor' => 'Siswa Y',
            'tanggal' => now()->format('Y-m-d'),
            'jenis_pelanggaran' => 'Membolos',
            'status' => LaporanPelanggaranSiswa::STATUS_TERBUKA,
        ]);
        $this->actingAs($waliUser)
            ->patch(route('pelaporan.pelanggaran.status', $laporanKelasLain), ['status_tindak_lanjut' => 'diproses'])
            ->assertForbidden();

        // Inbox pelapor menampilkan status tindak lanjut.
        $this->actingAs($pelapor)
            ->get(route('inbox.index'))
            ->assertOk()
            ->assertSee('Ditolak')
            ->assertSee('Diproses');

        // Siswa tanpa jabatan tidak dapat membuka inbox.
        [$siswaBiasa] = $this->createSiswaUser(null, $kelas);
        $this->actingAs($siswaBiasa)->get(route('inbox.index'))->assertForbidden();
    }

    public function test_guru_dapat_melaporkan_pelanggaran_siswa_dari_kelas_manapun(): void
    {
        $kelas = $this->createKelas();
        [, $terlapor] = $this->createSiswaUser(null, $kelas, 'Siswa Dilaporkan Guru');

        $guru = Guru::create(['nama' => 'Guru Pelapor']);
        $guruUser = User::factory()->create([
            'role_id' => Role::firstOrCreate(['role_name' => 'Guru Mapel'])->id,
            'guru_id' => $guru->id,
            'is_active' => true,
        ]);

        $this->actingAs($guruUser)
            ->get(route('siswa.laporan_pelanggaran.create'))
            ->assertOk()
            ->assertSee('Siswa Dilaporkan Guru');

        $this->actingAs($guruUser)
            ->post(route('siswa.laporan_pelanggaran.store'), [
                'siswa_terlapor_id' => $terlapor->id,
                'jenis_pelanggaran' => 'Membolos',
                'tanggal' => now()->format('Y-m-d'),
                'status' => LaporanPelanggaranSiswa::STATUS_TERBUKA,
            ])
            ->assertRedirect(route('siswa.laporan_pelanggaran.index'));

        $this->assertDatabaseHas('laporan_pelanggaran_siswa', [
            'user_id' => $guruUser->id,
            'siswa_id' => null,
            'kelas_id' => $kelas->id,
            'siswa_terlapor_id' => $terlapor->id,
        ]);
    }

    public function test_pemilik_dan_admin_dapat_edit_hapus_laporan_sedangkan_siswa_lain_tidak(): void
    {
        $kelas = $this->createKelas();
        [$pelapor, $siswaPelapor] = $this->createSiswaUser('ketua', $kelas);
        [$orangLain] = $this->createSiswaUser('sekretaris', $kelas);
        [$terlapor] = $this->createSiswaUser(null, $kelas, 'Siswa Terlapor');
        [$admin] = $this->createUserWithRole('Admin');

        $laporan = LaporanPelanggaranSiswa::create([
            'user_id' => $pelapor->id,
            'siswa_id' => $siswaPelapor->id,
            'kelas_id' => $kelas->id,
            'siswa_terlapor_id' => $terlapor->siswa->id,
            'nama_siswa_terlapor' => 'Siswa Terlapor',
            'tanggal' => now()->format('Y-m-d'),
            'jenis_pelanggaran' => 'Membolos',
            'status' => LaporanPelanggaranSiswa::STATUS_TERBUKA,
            'status_tindak_lanjut' => 'diterima',
        ]);

        $this->actingAs($orangLain)->delete(route('siswa.laporan_pelanggaran.destroy', $laporan))->assertForbidden();
        $this->actingAs($orangLain)->get(route('siswa.laporan_pelanggaran.edit', $laporan))->assertForbidden();

        $this->actingAs($pelapor)->get(route('siswa.laporan_pelanggaran.edit', $laporan))->assertOk();
        $this->actingAs($pelapor)->put(route('siswa.laporan_pelanggaran.update', $laporan), [
            'siswa_terlapor_id' => $terlapor->siswa->id,
            'tanggal' => now()->format('Y-m-d'),
            'jenis_pelanggaran' => 'Merokok',
            'status' => LaporanPelanggaranSiswa::STATUS_RAHASIA,
        ])->assertRedirect(route('siswa.laporan_pelanggaran.index'));
        $this->assertDatabaseHas('laporan_pelanggaran_siswa', ['id' => $laporan->id, 'jenis_pelanggaran' => 'Merokok']);

        $this->actingAs($admin)->get(route('siswa.laporan_pelanggaran.edit', $laporan))->assertOk();
        $this->actingAs($admin)->delete(route('siswa.laporan_pelanggaran.destroy', $laporan))
            ->assertRedirect(route('pelaporan.pelanggaran.index'));
        $this->assertDatabaseMissing('laporan_pelanggaran_siswa', ['id' => $laporan->id]);
    }

    public function test_hapus_oleh_siswa_hanya_menyembunyikan_laporan_dari_riwayat_dan_admin_tetap_melihat(): void
    {
        $kelas = $this->createKelas();
        [$pelapor, $siswaPelapor] = $this->createSiswaUser('ketua', $kelas);
        [$terlapor] = $this->createSiswaUser(null, $kelas, 'Siswa Terlapor');
        [$admin] = $this->createUserWithRole('Admin');

        $laporan = LaporanPelanggaranSiswa::create([
            'user_id' => $pelapor->id,
            'siswa_id' => $siswaPelapor->id,
            'kelas_id' => $kelas->id,
            'siswa_terlapor_id' => $terlapor->siswa->id,
            'nama_siswa_terlapor' => 'Siswa Terlapor',
            'tanggal' => now()->format('Y-m-d'),
            'jenis_pelanggaran' => 'Membolos',
            'status' => LaporanPelanggaranSiswa::STATUS_TERBUKA,
            'status_tindak_lanjut' => 'diterima',
        ]);

        $this->actingAs($pelapor)->delete(route('siswa.laporan_pelanggaran.destroy', $laporan))
            ->assertRedirect(route('siswa.laporan_pelanggaran.index'));

        $this->assertDatabaseHas('laporan_pelanggaran_siswa', ['id' => $laporan->id]);
        $this->assertNotNull($laporan->fresh()->dihapus_pelapor_at);

        $this->actingAs($pelapor)->get(route('siswa.laporan_pelanggaran.index'))
            ->assertOk()
            ->assertDontSee('Siswa Terlapor');
        $this->actingAs($pelapor)->get(route('siswa.laporan_pelanggaran.edit', $laporan))->assertNotFound();

        $this->actingAs($admin)->get(route('pelaporan.pelanggaran.index'))
            ->assertOk()
            ->assertSee('Siswa Terlapor')
            ->assertSee('Dihapus pelapor');
    }

    public function test_kata_terlarang_bisa_ditambah_banyak_sekaligus_dan_duplikat_dilewati(): void
    {
        [$admin] = $this->createUserWithRole('Admin');
        \App\Models\KataTerlarang::create(['kata' => 'tolol']);

        $this->actingAs($admin)->post(route('setting.kata_terlarang.store'), [
            'kata' => "Bodoh\ngoblok, Tolol\n\n  pecundang  ",
        ])->assertRedirect(route('setting.kata_terlarang'));

        $this->assertDatabaseHas('kata_terlarang', ['kata' => 'bodoh']);
        $this->assertDatabaseHas('kata_terlarang', ['kata' => 'goblok']);
        $this->assertDatabaseHas('kata_terlarang', ['kata' => 'pecundang']);
        $this->assertDatabaseCount('kata_terlarang', 4);
    }

    public function test_kata_terlarang_ditolak_di_form_laporan_dan_hanya_admin_mengelolanya(): void
    {
        $kelas = $this->createKelas();
        [$pelapor] = $this->createSiswaUser('ketua', $kelas);
        [$terlapor] = $this->createSiswaUser(null, $kelas, 'Siswa Terlapor');
        [$admin] = $this->createUserWithRole('Admin');
        [$siswaBiasa] = $this->createSiswaUser(null, $kelas);

        $this->actingAs($siswaBiasa)->get(route('setting.kata_terlarang'))->assertForbidden();
        $this->actingAs($admin)->post(route('setting.kata_terlarang.store'), ['kata' => 'Bodoh'])
            ->assertRedirect(route('setting.kata_terlarang'));
        $this->assertDatabaseHas('kata_terlarang', ['kata' => 'bodoh']);

        $payload = [
            'siswa_terlapor_id' => $terlapor->siswa->id,
            'tanggal' => now()->format('Y-m-d'),
            'jenis_pelanggaran' => array_values(LaporanPelanggaranSiswa::JENIS_OPTIONS)[0],
            'status' => LaporanPelanggaranSiswa::STATUS_TERBUKA,
        ];

        $this->actingAs($pelapor)
            ->post(route('siswa.laporan_pelanggaran.store'), $payload + ['keterangan' => 'Dia sangat BODOH sekali'])
            ->assertSessionHasErrors('keterangan');
        $this->assertDatabaseMissing('laporan_pelanggaran_siswa', ['keterangan' => 'Dia sangat BODOH sekali']);

        $this->actingAs($pelapor)
            ->post(route('siswa.laporan_pelanggaran.store'), $payload + ['keterangan' => 'Kebodohan itu tidak termasuk kata terlarang'])
            ->assertSessionHasNoErrors();
    }

    private function createKelas(): Kelas
    {
        return Kelas::create([
            'nama_kelas' => 'X-' . uniqid(),
            'tingkat' => 'X',
            'jurusan' => 'IPA',
        ]);
    }

    private function createUserWithRole(string $roleName): array
    {
        $role = Role::firstOrCreate(['role_name' => $roleName]);
        $user = User::factory()->create(['role_id' => $role->id, 'is_active' => true]);

        return [$user];
    }

    private function createSiswaUser(?string $jabatan, Kelas $kelas, ?string $nama = null): array
    {
        $role = Role::firstOrCreate(['role_name' => 'Siswa']);
        $siswa = Siswa::create([
            'nama' => $nama ?? 'Siswa ' . uniqid(),
            'nis' => (string) random_int(100000, 999999),
            'kelas_id' => $kelas->id,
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
