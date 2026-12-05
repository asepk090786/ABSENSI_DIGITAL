<?php

namespace App\Observers;

use App\Models\AbsensiGuru;
use App\Models\AbsensiSiswa;
use App\Services\AttendanceChangeLog;

class AttendanceChangeObserver
{
    public function created(AbsensiGuru|AbsensiSiswa $model): void
    {
        app(AttendanceChangeLog::class)->recordModelChange(
            $model,
            'input',
            [],
            $model->getAttributes()
        );
    }

    public function updated(AbsensiGuru|AbsensiSiswa $model): void
    {
        app(AttendanceChangeLog::class)->recordModelChange(
            $model,
            'edit',
            $model->getOriginal(),
            $model->getAttributes()
        );
    }

    public function deleted(AbsensiGuru|AbsensiSiswa $model): void
    {
        app(AttendanceChangeLog::class)->recordModelChange(
            $model,
            'hapus',
            $model->getOriginal(),
            []
        );
    }
}
