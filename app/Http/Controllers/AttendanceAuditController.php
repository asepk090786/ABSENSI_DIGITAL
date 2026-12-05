<?php

namespace App\Http\Controllers;

use App\Services\AttendanceChangeLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class AttendanceAuditController extends Controller
{
    public function index(AttendanceChangeLog $changeLog): Response
    {
        abort_unless(auth()->user()?->hasAssignedRole('Admin'), 403);

        return response()->view('admin.absensi_guru.audit', [
            'logs' => $changeLog->latest(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function feed(AttendanceChangeLog $changeLog): JsonResponse
    {
        abort_unless(auth()->user()?->hasAssignedRole('Admin'), 403);

        return response()->json([
            'logs' => $changeLog->latest(),
            'checked_at' => now()->toIso8601String(),
        ])->header('Cache-Control', 'private, no-store');
    }
}
