@php
    $maxNama = 9; $maxMapel = 14;
    foreach ($guruBebanKerja as $g) {
        $maxNama = max($maxNama, mb_strlen($g->nama), mb_strlen($g->nip ?? ''));
        foreach ($g->tugasGuru as $t) { $maxMapel = max($maxMapel, mb_strlen($t->mataPelajaran->nama_mapel ?? '')); }
    }
    $totalChars = 3 + $maxNama + 8 + $maxMapel + 7 + ($kelasList->count() * 4);
    $paddingPt = ($kelasList->count() + 6) * 7;
    $fontSize = max(4.5, min(9, round((950 - $paddingPt) / ($totalChars * 0.6), 1)));
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Beban Kerja Guru</title>
    <style>
        @page { margin: 15px; }
        body { font-family: DejaVu Sans, sans-serif; }
        h3 { margin: 0 0 6px 0; font-size: 12px; }
        table { border-collapse: collapse; width: 100%; font-size: {{ $fontSize }}pt; }
        th, td { border: 1px solid #444; padding: 1px 2px; white-space: nowrap; vertical-align: middle; line-height: 1.1; }
        th { background: #eee; text-align: center; }
        .text-center { text-align: center; }
        .total-row { font-weight: bold; }
        .signature { width: 270px; margin: 20px 20px 0 auto; font-size: 10pt; page-break-inside: avoid; }
        .signature-label { display: inline-block; width: 105px; }
        .signature-position { margin-top: 16px; }
        .signature-name { margin-top: 55px; font-weight: bold; text-decoration: underline; }
    </style>
    </head>
<body>
    <h3>Beban Kerja Guru</h3>
    <table>
        <thead>
            <tr>
                <th class="col-no">NO</th>
                <th class="col-nama">NAMA GURU</th>
                <th class="col-gol">GOL/RUANG</th>
                <th class="col-mapel">MATA PELAJARAN</th>
                @foreach($kelasList as $kelas)
                    <th>{{ $kelas->nama_kelas }}</th>
                @endforeach
                <th class="col-jml">JML JAM</th>
            </tr>
        </thead>
        <tbody>
            @php
                $no = 0;
                $jumlahPerKelas = array_fill_keys($kelasList->pluck('id')->all(), 0);
            @endphp
            @foreach($guruBebanKerja as $guru)
                @php $guruMapels = $guru->tugasGuru->groupBy('mata_pelajaran_id'); @endphp
                @php $no++; $firstRow = true; $rowspan = $guruMapels->count(); @endphp
                @foreach($guruMapels as $mapelId => $tugasPerMapel)
                    @php $mapel = $tugasPerMapel->first()->mataPelajaran; @endphp
                    <tr>
                        @if($firstRow)
                            <td class="text-center" rowspan="{{ $rowspan }}">{{ $no }}</td>
                            <td rowspan="{{ $rowspan }}"><strong>{{ $guru->nama }}</strong>@if(filled($guru->nip ?? null))<br>{{ $guru->nip }}@endif</td>
                            <td class="text-center" rowspan="{{ $rowspan }}">{{ $guru->golongan ?? '-' }} / {{ $guru->ruang ?? '-' }}</td>
                            @php $firstRow = false; @endphp
                        @endif
                        <td>{{ $mapel->nama_mapel ?? '-' }}</td>
                        @php $sumJam = 0; @endphp
                        @foreach($kelasList as $kelas)
                            @php
                                $jumlahJam = 0;
                                $hasSpesificTask = $tugasPerMapel->contains(function($task) use ($kelas) {
                                    return $task->kelas_id === $kelas->id;
                                });
                                if ($hasSpesificTask) {
                                    $key = $guru->id . '_' . $mapel->id . '_' . $kelas->id;
                                    $jumlahJam = $jadwalKbmJumlah[$key] ?? 0;
                                } else {
                                    $hasGeneralTask = $tugasPerMapel->contains(function($task) { return $task->kelas_id === null; });
                                    if ($hasGeneralTask) {
                                        $key = $guru->id . '_' . $mapel->id . '_' . $kelas->id;
                                        $jumlahJam = $jadwalKbmJumlah[$key] ?? 0;
                                    }
                                }
                                $sumJam += $jumlahJam;
                                $jumlahPerKelas[$kelas->id] += $jumlahJam;
                            @endphp
                            <td class="text-center">{{ $jumlahJam > 0 ? $jumlahJam : "" }}</td>
                        @endforeach
                        <td class="text-center">{{ $sumJam }}</td>
                    </tr>
                @endforeach
            @endforeach
            <tr class="total-row">
                <td colspan="4">JUMLAH JAM KESELURUHAN</td>
                @foreach($kelasList as $kelas)
                    <td class="text-center">{{ $jumlahPerKelas[$kelas->id] }}</td>
                @endforeach
                <td class="text-center">{{ array_sum($jumlahPerKelas) }}</td>
            </tr>
        </tbody>
    </table>
    <div class="signature">
        <div class="signature-city"><span class="signature-label">Ditetapkan di</span>: <strong>{{ $profilSekolah->kota ?? '-' }}</strong></div>
        <div class="signature-date"><span class="signature-label">Pada Tanggal</span>: {{ $semesterAktif?->tanggal_mulai?->locale('id')->translatedFormat('j F Y') ?? '................................' }}</div>
        <div class="signature-position">Kepala {{ $profilSekolah->nama_sekolah ?? 'Sekolah' }}</div>
        <div class="signature-name">{{ $kepalaSekolah->nama ?? '-' }}</div>
        <div class="signature-nip">NIP. {{ $kepalaSekolah->nip ?? '-' }}</div>
    </div>
</body>
</html>
