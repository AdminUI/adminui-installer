<?php

namespace AdminUI\AdminUIInstaller\Middleware;

use AdminUI\AdminUIInstaller\Actions\CheckRegistrationStatusAction;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Registered as the `aui-installed` route middleware, for routes that belong to a finished install (the admin
 * panel's update and cache tools). Lets a request through only once AdminUI is installed, migrated, and its first
 * admin account exists.
 *
 * Put it before `adminui` and `auth:admin`: before AdminUI is installed those don't exist yet, and this stops the
 * request first. It is the opposite of `aui-not-installed`.
 */
class EnsureAdminUIInstalled
{
    public function __construct(protected CheckRegistrationStatusAction $status) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->status->execute() === CheckRegistrationStatusAction::ALREADY_REGISTERED) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'AdminUI is not installed.'], 403);
        }

        return redirect()->route('adminui.installer.index');
    }
}
