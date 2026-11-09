<?php

namespace AdminUI\AdminUIInstaller\Middleware;

use AdminUI\AdminUIInstaller\Actions\CheckRegistrationStatusAction;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Registered as the `aui-not-installed` route middleware, for routes that must only work while setup is unfinished.
 *
 * Blocks the request once AdminUI is installed AND its first admin account exists. Until then it lets requests
 * through, including while an install is part-way (AdminUI is on disk but no admin has been registered yet).
 */
class EnsureAdminUINotInstalled
{
    public function __construct(protected CheckRegistrationStatusAction $status) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->status->execute() !== CheckRegistrationStatusAction::ALREADY_REGISTERED) {
            return $next($request);
        }

        if ($request->expectsJson() || ! Route::has('admin.login')) {
            return response()->json([
                'message' => 'AdminUI is already installed and an admin account has been registered.',
            ], 403);
        }

        return redirect()->route('admin.login');
    }
}
