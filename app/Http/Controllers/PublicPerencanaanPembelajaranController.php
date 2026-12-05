<?php

namespace App\Http\Controllers;

use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\RencanaPembelajaran;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mews\Purifier\Facades\Purifier;

class PublicPerencanaanPembelajaranController extends Controller
{
    private const PUBLIC_RICH_TEXT_CONFIG = [
        'HTML.Allowed' => 'p[class|style],div[class|style],span[class|style],br,strong,b,em,i,u,ul,ol,li,table[style|width|border],thead,tbody,tfoot,tr[style],th[style|colspan|rowspan],td[style|colspan|rowspan],h1[style],h2[style],h3[style],h4[style],h5[style],h6[style],img[width|height|alt|src]',
        'CSS.AllowedProperties' => 'font,font-size,font-weight,font-style,font-family,text-decoration,padding-left,margin-top,margin-right,margin-bottom,margin-left,text-indent,color,background-color,text-align,vertical-align,border,border-collapse,width,height,line-height',
        'AutoFormat.AutoParagraph' => true,
        'AutoFormat.RemoveEmpty' => true,
    ];

    public function index(Request $request)
    {
        $validated = $request->validate([
            'kelas_id' => ['nullable', 'integer', 'exists:kelas,id'],
            'mata_pelajaran_id' => ['nullable', 'integer', 'exists:mata_pelajaran,id'],
        ]);

        $publishedModules = RencanaPembelajaran::query()
            ->where('status', 'published')
            ->select(['kelas_id', 'mata_pelajaran_id']);

        $kelas = Kelas::query()
            ->whereIn('id', (clone $publishedModules)->select('kelas_id'))
            ->orderBy('nama_kelas')
            ->get();

        $mataPelajaran = MataPelajaran::query()
            ->whereIn('id', (clone $publishedModules)->select('mata_pelajaran_id'))
            ->orderBy('nama_mapel')
            ->get();

        $publishedPairs = DB::table('rencana_pembelajarans as rencana')
            ->join('kelas', 'kelas.id', '=', 'rencana.kelas_id')
            ->join('mata_pelajaran', 'mata_pelajaran.id', '=', 'rencana.mata_pelajaran_id')
            ->where('rencana.status', 'published')
            ->select('kelas.id as kelas_id', 'kelas.nama_kelas', 'mata_pelajaran.id as mata_pelajaran_id', 'mata_pelajaran.nama_mapel')
            ->distinct()
            ->orderBy('kelas.nama_kelas')
            ->orderBy('mata_pelajaran.nama_mapel')
            ->get();

        $modules = collect();
        $publicContent = collect();
        $selectedKelas = null;
        $selectedMataPelajaran = null;

        if (!empty($validated['kelas_id']) && !empty($validated['mata_pelajaran_id'])) {
            $selectedKelas = Kelas::findOrFail($validated['kelas_id']);
            $selectedMataPelajaran = MataPelajaran::findOrFail($validated['mata_pelajaran_id']);
            $modules = RencanaPembelajaran::with(['capaianPembelajaran', 'document', 'guru'])
                ->where('kelas_id', $selectedKelas->id)
                ->where('mata_pelajaran_id', $selectedMataPelajaran->id)
                ->where('status', 'published')
                ->orderByDesc('tanggal_mulai')
                ->orderByDesc('created_at')
                ->get();

            $publicContent = $modules->mapWithKeys(function (RencanaPembelajaran $module) {
                $cp = $module->capaianPembelajaran;
                $sections = [
                    'Capaian Pembelajaran (CP)' => $cp?->deskripsi ?: $module->capaian_pembelajaran,
                    'Alur Tujuan Pembelajaran (ATOP)' => $cp?->alur_tujuan_pembelajaran,
                    'Tujuan Pembelajaran' => $module->tujuan ?: $cp?->tujuan_pembelajaran,
                ];
                $planning = [
                    'Alokasi Waktu' => $module->alokasi_waktu,
                    'Dimensi Lulusan' => $module->dimensi_lulusan,
                    'Metode Pembelajaran' => $module->metode,
                    'Media' => $module->media,
                    'Sumber Belajar' => $module->sumber,
                    'Praktik Pedagogis' => $module->praktik_pedagogis,
                    'Lingkungan Pembelajaran' => $module->lingkungan_pembelajaran,
                    'Pemanfaatan Digital' => $module->pemanfaatan_digital,
                    'Pengalaman Pembelajaran' => $module->pengalaman_pembelajaran,
                    'Refleksi Pembelajaran' => $module->refleksi_pembelajaran,
                    'Penilaian' => $module->penilaian,
                ];

                return [$module->id => [
                    'sections' => $this->formatContent($sections),
                    'planning' => $this->formatContent($planning),
                ]];
            });
        }

        return view('public.perencanaan_pembelajaran', compact(
            'kelas',
            'mataPelajaran',
            'publishedPairs',
            'modules',
            'publicContent',
            'selectedKelas',
            'selectedMataPelajaran'
        ));
    }

    private function formatContent(array $values): array
    {
        return collect($values)->map(function ($value) {
            if (!is_string($value) || trim($value) === '') {
                return null;
            }

            $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (!preg_match('/<\s*[a-z][^>]*>/i', $decoded)) {
                return nl2br(e($value));
            }

            return Purifier::clean($decoded, self::PUBLIC_RICH_TEXT_CONFIG);
        })->all();
    }

    public function download(int $id)
    {
        $module = RencanaPembelajaran::with('document')
            ->where('status', 'published')
            ->findOrFail($id);

        $document = $module->document;
        $filepath = $document?->filepath;
        $filename = $document?->original_filename;

        if (!$filepath && Str::startsWith((string) $module->original_docx_path, 'storage/')) {
            $filepath = Str::after($module->original_docx_path, 'storage/');
            $filename = basename($module->original_docx_path);
        }

        abort_unless($filepath && Storage::disk('public')->exists($filepath), 404);

        return Storage::disk('public')->download($filepath, $filename ?: basename($filepath));
    }
}
