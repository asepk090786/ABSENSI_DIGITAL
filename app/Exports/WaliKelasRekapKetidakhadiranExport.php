<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class WaliKelasRekapKetidakhadiranExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping
{
    public function __construct(private readonly Collection $rows) {}

    public function collection(): Collection
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return ['siswa_id', 'nis', 'nama', 'sakit', 'izin', 'tk'];
    }

    public function map($row): array
    {
        return [
            $row->siswa_id,
            $row->nis,
            $row->nama_siswa,
            (int) $row->sakit,
            (int) $row->izin,
            (int) $row->alpa,
        ];
    }
}
