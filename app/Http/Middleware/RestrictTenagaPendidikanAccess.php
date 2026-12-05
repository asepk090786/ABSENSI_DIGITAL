<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RestrictTenagaPendidikanAccess
{
    private const ALLOWED_ROUTES = [
        'home',
        'profile.edit',
        'profile.update',
        'profile.updatePassword',
        'tenaga_pendidikan.my_data',
        'tenaga_pendidikan.my_data.update',
        'administrasi_ptk.index',
        'dokumen_kepegawaian.index',
        'pengajuan.index',
        'tugas_tambahan.index',
        'tugas_tambahan.show',
    ];

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (
            $user
            && $user->hasOnlyTenagaPendidikanRole()
            && ! in_array($request->route()?->getName(), self::ALLOWED_ROUTES, true)
        ) {
            abort(403, 'Unauthorized');
        }

        return $next($request);
    }
}
