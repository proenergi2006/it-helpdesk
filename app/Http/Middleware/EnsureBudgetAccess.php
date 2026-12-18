<?php

namespace App\Http\Middleware;

use App\Http\Controllers\BudgetController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Menu IT Budgeting hanya untuk email yang terdaftar di helpdesk.budget_viewers
class EnsureBudgetAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(BudgetController::allows($request->user()), 403, 'Anda tidak memiliki akses ke halaman ini.');

        return $next($request);
    }
}
