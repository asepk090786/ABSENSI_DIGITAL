<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Role;
use App\Models\Semester;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SemesterStartDateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
    }

    public function test_start_dates_can_be_saved_and_edited_independently_for_both_semesters(): void
    {
        $role = Role::firstOrCreate(['role_name' => 'Admin']);
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'is_active' => true]));
        $tahun = TahunAjaran::create(['nama_tahun' => '2026/2027', 'is_active' => true]);

        $this->get(route('setting.semester.create'))
            ->assertOk()
            ->assertSee('name="tanggal_mulai"', false);

        foreach ([
            ['Semester 1 (Ganjil)', '2026-07-13'],
            ['Semester 2 (Genap)', '2027-01-04'],
        ] as [$nama, $tanggal]) {
            $this->post(route('setting.semester.store'), [
                'tahun_ajaran_id' => $tahun->id,
                'nama_semester' => $nama,
                'tanggal_mulai' => $tanggal,
            ])->assertRedirect(route('setting.semester'))->assertSessionHasNoErrors();
        }

        $ganjil = Semester::where('tahun_ajaran_id', $tahun->id)->where('nama_semester', 'Semester 1 (Ganjil)')->firstOrFail();
        $genap = Semester::where('tahun_ajaran_id', $tahun->id)->where('nama_semester', 'Semester 2 (Genap)')->firstOrFail();
        $this->assertSame('2026-07-13', $ganjil->tanggal_mulai->toDateString());
        $this->assertSame('2027-01-04', $genap->tanggal_mulai->toDateString());

        $this->get(route('setting.semester'))
            ->assertOk()
            ->assertSee('13/07/2026')
            ->assertSee('04/01/2027');
        $this->get(route('setting.semester.edit', $ganjil))
            ->assertOk()
            ->assertSee('value="2026-07-13"', false);
        $this->get(route('setting.semester.show', $genap))
            ->assertOk()
            ->assertSee('04/01/2027');

        $this->put(route('setting.semester.update', $ganjil), [
            'nama_semester' => 'Semester 1 (Ganjil)',
            'tanggal_mulai' => '2026-07-20',
        ])->assertRedirect(route('setting.semester'))->assertSessionHasNoErrors();
        $this->assertSame('2026-07-20', $ganjil->fresh()->tanggal_mulai->toDateString());
        $this->assertSame('2027-01-04', $genap->fresh()->tanggal_mulai->toDateString());

        $this->put(route('setting.semester.update', $ganjil), [
            'nama_semester' => 'Semester 1 (Ganjil)',
        ])->assertRedirect(route('setting.semester'))->assertSessionHasNoErrors();
        $this->assertSame('2026-07-20', $ganjil->fresh()->tanggal_mulai->toDateString());

        $this->put(route('setting.semester.update', $ganjil), [
            'nama_semester' => 'Semester 1 (Ganjil)',
            'tanggal_mulai' => '',
        ])->assertRedirect(route('setting.semester'))->assertSessionHasNoErrors();
        $this->assertNull($ganjil->fresh()->tanggal_mulai);
    }

    public function test_invalid_date_is_rejected_without_changing_the_existing_date(): void
    {
        $role = Role::firstOrCreate(['role_name' => 'Admin']);
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'is_active' => true]));
        $tahun = TahunAjaran::create(['nama_tahun' => '2026/2027', 'is_active' => true]);
        $semester = Semester::create([
            'tahun_ajaran_id' => $tahun->id,
            'nama_semester' => 'Semester 1 (Ganjil)',
            'tanggal_mulai' => '2026-07-13',
        ]);

        $this->from(route('setting.semester.edit', $semester))
            ->put(route('setting.semester.update', $semester), [
                'nama_semester' => 'Semester 1 (Ganjil)',
                'tanggal_mulai' => '2026-02-30',
            ])->assertRedirect(route('setting.semester.edit', $semester))
            ->assertSessionHasErrors('tanggal_mulai');

        $this->assertSame('2026-07-13', $semester->fresh()->tanggal_mulai->toDateString());

        $this->from(route('setting.semester.create'))
            ->post(route('setting.semester.store'), [
                'tahun_ajaran_id' => $tahun->id,
                'nama_semester' => 'Semester 2 (Genap)',
                'tanggal_mulai' => 'bukan tanggal',
            ])->assertRedirect(route('setting.semester.create'))
            ->assertSessionHasErrors('tanggal_mulai');
        $this->assertDatabaseMissing('semester', ['nama_semester' => 'Semester 2 (Genap)']);
    }
}
