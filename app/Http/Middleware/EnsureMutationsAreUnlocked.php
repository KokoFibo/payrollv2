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
            || in_array((int) $user->role, [7, 8], true)
            || in_array($request->route()?->getName(), self::ALLOWED_ROUTES, true)
        ) {
            return $next($request);
        }

        if (app(MutationLock::class)->locked()) {
            return back()->withErrors([
                'mutation_lock' => 'Semua perubahan sedang dikunci. Super Admin dan Developer tetap dapat melakukan perubahan.',
            ]);
        }

        return $next($request);
    }
}
