<?php

namespace Tests\Feature;

use App\Imports\TenagaPendidikanImport;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class TenagaPendidikanImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_detects_headers_after_the_template_instruction_row(): void
    {
        Role::create(['role_name' => 'Tenaga Pendidikan']);

        $import = $this->importRows([
            ['Petunjuk: Isi data di bawah header.'],
            $this->headers(),
            $this->row('Staf Contoh', '199001012020011001', 'staf.contoh'),
        ]);

        $this->assertSame(1, $import->getCreatedCount());
        $this->assertSame([], $import->getErrors());
        $this->assertDatabaseHas('tenaga_pendidikan', [
            'nama' => 'Staf Contoh',
            'nip' => '199001012020011001',
        ]);
    }

    public function test_import_still_accepts_headers_on_the_first_row(): void
    {
        Role::create(['role_name' => 'Tenaga Pendidikan']);

        $import = $this->importRows([
            $this->headers(),
            $this->row('Staf Lain', '199101012020011001', 'staf.lain'),
        ]);

        $this->assertSame(1, $import->getCreatedCount());
        $this->assertSame([], $import->getErrors());
    }

    private function importRows(array $rows): TenagaPendidikanImport
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($rows);

        $path = sys_get_temp_dir().'/tenaga-pendidikan-import-'.uniqid('', true).'.xlsx';

        try {
            (new Xlsx($spreadsheet))->save($path);

            $import = new TenagaPendidikanImport;
            Excel::import($import, $path);

            return $import;
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    private function headers(): array
    {
        return ['no_id', 'id_tenaga_pendidikan', 'nama', 'nip', 'jabatan', 'email', 'telepon', 'tanggal_lahir', 'jenis_kelamin', 'alamat', 'username', 'password'];
    }

    private function row(string $name, string $nip, string $username): array
    {
        return [1, null, $name, $nip, 'Administrasi', $username.'@example.test', '081234567890', '1990-01-01', 'L', 'Alamat contoh', $username, 'password123'];
    }
}
