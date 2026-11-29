<?php

namespace App\Http\Middleware;

use App\Support\Payroll\MutationLock;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMutationsAreUnlocked
{
    private const ALLOWED_ROUTES = [
        'admin.super-admin-dashboard.mutation-lock.update',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            $request->isMethodSafe()
            || $user === null
            || (int) $user->role === 8
            || in_array($request->route()?->getName(), self::ALLOWED_ROUTES, true)
        ) {
            return $next($request);
        }

        if (app(MutationLock::class)->locked()) {
            return back()->withErrors([
                'mutation_lock' => 'Semua perubahan sedang dikunci oleh Super Admin. Hanya Developer yang dapat melakukan perubahan.',
            ]);
        }

        return $next($request);
    }
}
