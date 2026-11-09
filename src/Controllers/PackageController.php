<?php

namespace AdminUI\AdminUIInstaller\Controllers;

use AdminUI\AdminUIInstaller\Actions\GetLatestReleaseDetailsAction;
use AdminUI\AdminUIInstaller\Actions\UpdatePackageFromUrlAction;
use AdminUI\AdminUIInstaller\Rules\ValidPackageName;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

class PackageController extends Controller
{
    /**
     * Only the package's name comes from the request. Its version, download link and checksum are taken from the
     * AdminUI server's own release details, so a request can't point the update at a different file.
     */
    public function __invoke(Request $request, GetLatestReleaseDetailsAction $releases, UpdatePackageFromUrlAction $action)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', new ValidPackageName],
        ]);

        $latest = collect($releases->execute()['packages'] ?? [])
            ->firstWhere('repo', $validated['name'])['latest'] ?? null;

        if (empty($latest['version']) || empty($latest['downloadUrl']) || empty($latest['shasum'])) {
            throw ValidationException::withMessages([
                'name' => 'The AdminUI server has no downloadable release of that package.',
            ]);
        }

        $action->execute($validated['name'], $latest['downloadUrl'], $latest['shasum'], $latest['version']);

        return response()->json([
            'name' => $validated['name'],
            'version' => $latest['version'],
            'url' => $latest['downloadUrl'],
            'shasum' => $latest['shasum'],
        ]);
    }
}
