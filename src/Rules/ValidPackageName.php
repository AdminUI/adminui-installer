<?php

namespace AdminUI\AdminUIInstaller\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A package name becomes a folder under `packages/`, so it has to be a plain folder name: no slashes, dots or
 * other path characters. Two names are kept back for the installer itself.
 */
class ValidPackageName implements ValidationRule
{
    public static function allows(mixed $name): bool
    {
        if (! is_string($name) || strlen($name) > 64) {
            return false;
        }

        // Letters, numbers, hyphens and underscores, starting with a letter or number
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/D', $name) !== 1) {
            return false;
        }

        $lower = strtolower($name);

        // `adminui` is the base application (updated through its own route), and a `-test` suffix is how the
        // installer sets aside a package folder that is under version control
        return $lower !== 'adminui' && ! str_ends_with($lower, '-test');
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::allows($value)) {
            $fail('The :attribute is not a valid package name.');
        }
    }
}
