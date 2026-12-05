<?php

namespace Tests\Feature;

use App\Http\Controllers\TugasGuruController;
use App\Models\Semester;
use Barryvdh\DomPDF\Facade\Pdf;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class TugasGuruPrintTest extends TestCase
{
    public function test_print_previews_the_same_legal_pdf_as_the_download(): void
    {
        $guru = (object) [
            'id' => 1,
            'nama' => 'Guru Uji',
            'nip' => '198001012006041001',
            'golongan' => null,
            'ruang' => null,
            'tugasGuru' => collect([
                (object) ['mata_pelajaran_id' => 1, 'kelas_id' => null, 'mataPelajaran' => (object) ['id' => 1, 'nama_mapel' => 'Matematika']],
                (object) ['mata_pelajaran_id' => 2, 'kelas_id' => null, 'mataPelajaran' => (object) ['id' => 2, 'nama_mapel' => 'Fisika']],
            ]),
        ];
        $data = [
            'guruBebanKerja' => collect([$guru]),
            'kelasList' => collect([(object) ['id' => 1, 'nama_kelas' => '10.A'], (object) ['id' => 2, 'nama_kelas' => '10.B']]),
            'jadwalKbmJumlah' => ['1_1_1' => 3],
            'profilSekolah' => (object) ['kota' => 'Kota Uji', 'nama_sekolah' => 'SMA Uji'],
            'kepalaSekolah' => (object) ['nama' => 'Kepala Uji', 'nip' => '123456'],
            'semesterAktif' => new Semester(['tanggal_mulai' => '2026-07-13']),
        ];

        $html = view('tugas_guru.pdf_beban_kerja', $data)->render();
        $document = new DOMDocument();
        $document->loadHTML($html);
        $xpath = new DOMXPath($document);
        $this->assertSame(1, $xpath->query('//tbody/tr/td[@rowspan="2" and strong[text()="Guru Uji"] and br and contains(text(), "198001012006041001")]')->length);
        $this->assertSame('3', trim($xpath->query('//tbody/tr[1]/td[5]')->item(0)->textContent));
        $this->assertSame('', trim($xpath->query('//tbody/tr[1]/td[6]')->item(0)->textContent));
        $this->assertSame('0', trim($xpath->query('//tbody/tr[2]/td[last()]')->item(0)->textContent));
        $this->assertStringContainsString('Kota Uji', $html);
        $this->assertStringContainsString('Pada Tanggal</span>: 13 Juli 2026', $html);
        $this->assertStringContainsString('Kepala SMA Uji', $html);
        $this->assertStringContainsString('Kepala Uji', $html);
        $this->assertStringContainsString('NIP. 123456', $html);

        $pdf = Pdf::loadView('tugas_guru.pdf_beban_kerja', $data)->setPaper('legal', 'landscape');
        $download = $pdf->download('beban_kerja_guru.pdf');
        $canvas = $pdf->getDomPDF()->getCanvas();
        $this->assertEqualsWithDelta(1008, $canvas->get_width(), 0.1);
        $this->assertEqualsWithDelta(612, $canvas->get_height(), 0.1);
        $this->assertStringStartsWith('attachment', $download->headers->get('Content-Disposition'));

        $controller = Mockery::mock(TugasGuruController::class)->makePartial();
        $controller->shouldReceive('exportBebanKerjaPdf')->once()->andReturn($download);
        $contents = $download->getContent();
        $preview = $controller->printBebanKerja();

        $this->assertSame($contents, $preview->getContent());
        $this->assertSame('application/pdf', $preview->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline', $preview->headers->get('Content-Disposition'));
    }

    public function test_signature_stays_together_on_the_last_page(): void
    {
        $gurus = collect(range(1, 100))->map(function ($id) {
            return (object) [
                'id' => $id,
                'nama' => 'Guru ' . $id,
                'tugasGuru' => collect([(object) [
                    'mata_pelajaran_id' => 1,
                    'kelas_id' => null,
                    'mataPelajaran' => (object) ['id' => 1, 'nama_mapel' => 'Matematika'],
                ]]),
            ];
        });
        $pdf = Pdf::loadView('tugas_guru.pdf_beban_kerja', [
            'guruBebanKerja' => $gurus,
            'kelasList' => collect(),
            'jadwalKbmJumlah' => [],
            'profilSekolah' => null,
            'kepalaSekolah' => null,
            'semesterAktif' => null,
        ])->setPaper('legal', 'landscape');
        $pages = [];
        $pdf->getDomPDF()->setCallbacks([[
            'event' => 'begin_frame',
            'f' => function ($frame, $canvas) use (&$pages) {
                $node = $frame->get_node();
                if ($node instanceof \DOMElement && in_array($node->getAttribute('class'), ['signature-city', 'signature-date', 'signature-position', 'signature-name', 'signature-nip'], true)) {
                    $pages[$node->getAttribute('class')] = $canvas->get_page_number();
                }
            },
        ]]);
        $pdf->output();
        $lastPage = $pdf->getDomPDF()->getCanvas()->get_page_count();

        $this->assertGreaterThan(1, $lastPage);
        $this->assertSame([
            'signature-city' => $lastPage,
            'signature-date' => $lastPage,
            'signature-position' => $lastPage,
            'signature-name' => $lastPage,
            'signature-nip' => $lastPage,
        ], $pages);
    }

    public function test_teacher_nip_fits_the_table_and_missing_nip_does_not_add_a_line(): void
    {
        $task = (object) [
            'mata_pelajaran_id' => 1,
            'kelas_id' => null,
            'mataPelajaran' => (object) ['id' => 1, 'nama_mapel' => 'Matematika Tingkat Lanjut'],
        ];
        $data = [
            'guruBebanKerja' => collect([
                (object) ['id' => 1, 'nama' => 'Guru Uji', 'nip' => '123456789012345678901234567890', 'tugasGuru' => collect([$task])],
                (object) ['id' => 2, 'nama' => 'Guru Tanpa NIP', 'nip' => null, 'tugasGuru' => collect([$task])],
            ]),
            'kelasList' => collect(range(1, 32))->map(fn ($id) => (object) ['id' => $id, 'nama_kelas' => '10.' . $id]),
            'jadwalKbmJumlah' => [],
            'profilSekolah' => null,
            'kepalaSekolah' => null,
            'semesterAktif' => null,
        ];
        $document = new DOMDocument();
        $document->loadHTML(view('tugas_guru.pdf_beban_kerja', $data)->render());
        $xpath = new DOMXPath($document);
        $this->assertSame(1, $xpath->query('//tbody/tr/td[strong[text()="Guru Uji"] and br and contains(text(), "123456789012345678901234567890")]')->length);
        $this->assertSame(1, $xpath->query('//tbody/tr/td[strong[text()="Guru Tanpa NIP"] and not(br)]')->length);

        $pdf = Pdf::loadView('tugas_guru.pdf_beban_kerja', $data)->setPaper('legal', 'landscape');
        $tableRight = null;
        $pdf->getDomPDF()->setCallbacks([[
            'event' => 'end_frame',
            'f' => function ($frame) use (&$tableRight) {
                $node = $frame->get_node();
                if ($node instanceof \DOMElement && $node->tagName === 'table') {
                    $box = $frame->get_border_box();
                    $tableRight = $box['x'] + $box['w'];
                }
            },
        ]]);
        $pdf->output();
        $this->assertNotNull($tableRight);
        $this->assertLessThanOrEqual($pdf->getDomPDF()->getCanvas()->get_width() - 11.25, $tableRight);
    }

    public function test_last_row_totals_displayed_hours_by_class_and_overall(): void
    {
        $math = (object) ['id' => 1, 'nama_mapel' => 'Matematika'];
        $physics = (object) ['id' => 2, 'nama_mapel' => 'Fisika'];
        $data = [
            'guruBebanKerja' => collect([
                (object) [
                    'id' => 1,
                    'nama' => 'Guru Pertama',
                    'tugasGuru' => collect([
                        (object) ['mata_pelajaran_id' => 1, 'kelas_id' => 1, 'mataPelajaran' => $math],
                        (object) ['mata_pelajaran_id' => 2, 'kelas_id' => null, 'mataPelajaran' => $physics],
                    ]),
                ],
                (object) [
                    'id' => 2,
                    'nama' => 'Guru Kedua',
                    'tugasGuru' => collect([
                        (object) ['mata_pelajaran_id' => 1, 'kelas_id' => null, 'mataPelajaran' => $math],
                    ]),
                ],
            ]),
            'kelasList' => collect([
                (object) ['id' => 1, 'nama_kelas' => '10.A'],
                (object) ['id' => 2, 'nama_kelas' => '10.B'],
                (object) ['id' => 3, 'nama_kelas' => '10.C'],
            ]),
            'jadwalKbmJumlah' => ['1_1_1' => 3, '1_1_2' => 999, '1_2_1' => 2, '1_2_2' => 4, '2_1_2' => 1],
            'profilSekolah' => null,
            'kepalaSekolah' => null,
            'semesterAktif' => null,
        ];
        $document = new DOMDocument();
        $document->loadHTML(view('tugas_guru.pdf_beban_kerja', $data)->render());
        $xpath = new DOMXPath($document);
        $cells = $xpath->query('//tbody/tr[last()]/td');

        $this->assertCount(5, $cells);
        $this->assertSame('4', $cells->item(0)->getAttribute('colspan'));
        $this->assertSame(['5', '5', '0', '10'], array_map(
            fn ($cell) => trim($cell->textContent),
            array_slice(iterator_to_array($cells, false), 1)
        ));
        $this->assertSame('3', trim($xpath->query('//tbody/tr[1]/td[last()]')->item(0)->textContent));
        $this->assertSame('6', trim($xpath->query('//tbody/tr[2]/td[last()]')->item(0)->textContent));
        $this->assertSame('1', trim($xpath->query('//tbody/tr[3]/td[last()]')->item(0)->textContent));
    }

    public function test_signature_date_remains_blank_when_the_active_semester_or_date_is_missing(): void
    {
        foreach ([null, new Semester()] as $semester) {
            $html = view('tugas_guru.pdf_beban_kerja', [
                'guruBebanKerja' => collect(),
                'kelasList' => collect(),
                'jadwalKbmJumlah' => [],
                'profilSekolah' => null,
                'kepalaSekolah' => null,
                'semesterAktif' => $semester,
            ])->render();

            $this->assertStringContainsString('Pada Tanggal</span>: ................................', $html);
        }
    }

    public function test_export_uses_active_principal_and_school_profile(): void
    {
        Schema::create('guru', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
        });
        Schema::create('tugas_guru', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('guru_id');
            $table->boolean('is_active');
        });
        Schema::create('tahun_ajaran', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active');
        });
        Schema::create('semester', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tahun_ajaran_id');
            $table->date('tanggal_mulai')->nullable();
            $table->boolean('is_active');
        });
        Schema::create('jadwal_kbm', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('kelas_id')->nullable();
            $table->unsignedBigInteger('tahun_ajaran_id')->nullable();
            $table->unsignedBigInteger('semester_id')->nullable();
        });
        Schema::create('kelas', function (Blueprint $table) {
            $table->id();
            $table->string('tingkat_kelas');
            $table->string('nama_kelas');
        });
        Schema::create('sekolah', function (Blueprint $table) {
            $table->id();
            $table->string('nama_sekolah');
            $table->string('kota');
        });
        Schema::create('kepala_sekolah', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('nip')->nullable();
            $table->string('status');
            $table->date('tanggal_mulai_jabatan');
        });
        DB::table('sekolah')->insert(['nama_sekolah' => 'SMA Uji', 'kota' => 'Kota Uji']);
        DB::table('tahun_ajaran')->insert([
            ['id' => 1, 'is_active' => false],
            ['id' => 2, 'is_active' => true],
        ]);
        DB::table('semester')->insert([
            ['id' => 1, 'tahun_ajaran_id' => 1, 'tanggal_mulai' => '2025-07-14', 'is_active' => true],
            ['id' => 2, 'tahun_ajaran_id' => 2, 'tanggal_mulai' => '2026-07-13', 'is_active' => true],
            ['id' => 3, 'tahun_ajaran_id' => 2, 'tanggal_mulai' => '2027-01-04', 'is_active' => false],
        ]);
        DB::table('kepala_sekolah')->insert([
            ['nama' => 'Kepala Aktif', 'nip' => '123456', 'status' => 'Aktif', 'tanggal_mulai_jabatan' => '2025-01-01'],
            ['nama' => 'Kepala Tidak Aktif', 'nip' => '654321', 'status' => 'Tidak Aktif', 'tanggal_mulai_jabatan' => '2026-01-01'],
        ]);

        $pdf = Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $expectedDate = '2026-07-13';
        Pdf::shouldReceive('loadView')->times(3)->withArgs(function ($view, $data) use (&$expectedDate) {
            return $view === 'tugas_guru.pdf_beban_kerja'
                && $data['profilSekolah']->nama_sekolah === 'SMA Uji'
                && $data['profilSekolah']->kota === 'Kota Uji'
                && $data['kepalaSekolah']->nama === 'Kepala Aktif'
                && $data['kepalaSekolah']->nip === '123456'
                && $data['semesterAktif']?->tanggal_mulai?->toDateString() === $expectedDate;
        })->andReturn($pdf);
        $pdf->shouldReceive('setPaper')->times(3)->with('legal', 'landscape')->andReturnSelf();
        $pdf->shouldReceive('download')->times(3)->with('beban_kerja_guru.pdf')->andReturn(response('pdf'));

        $this->assertSame('pdf', (new TugasGuruController())->exportBebanKerjaPdf()->getContent());
        DB::table('semester')->where('id', 2)->update(['is_active' => false]);
        DB::table('semester')->where('id', 3)->update(['is_active' => true]);
        $expectedDate = '2027-01-04';
        $this->assertSame('pdf', (new TugasGuruController())->exportBebanKerjaPdf()->getContent());
        DB::table('semester')->where('id', 3)->update(['is_active' => false]);
        $expectedDate = null;
        $this->assertSame('pdf', (new TugasGuruController())->exportBebanKerjaPdf()->getContent());
    }
}
