<?php

namespace AdminUI\AdminUIInstaller\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A download URL is only trusted if it points at one of the servers in `adminui-installer.allowed_update_hosts`.
 * The licence key is sent along with the download, so an arbitrary URL would hand it to whoever runs that server.
 */
class AllowedUpdateUrl implements ValidationRule
{
    public static function allows(mixed $url): bool
    {
        if (! is_string($url) || $url === '') {
            return false;
        }

        $parts = parse_url($url);

        // Reject anything odd: no host, credentials in the URL, or a scheme that isn't web traffic
        if ($parts === false || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        // Plain http is only for local development, such as the fake release server
        $schemes = app()->environment('local', 'testing') ? ['https', 'http'] : ['https'];
        if (! in_array(strtolower($parts['scheme'] ?? ''), $schemes, true)) {
            return false;
        }

        $allowed = array_map('strtolower', (array) config('adminui-installer.allowed_update_hosts'));

        // The host as written, and with its port, so a dev server can be allowed as `127.0.0.1:8099`
        $host = strtolower($parts['host']);
        $hostWithPort = isset($parts['port']) ? $host.':'.$parts['port'] : null;

        return in_array($host, $allowed, true) || ($hostWithPort !== null && in_array($hostWithPort, $allowed, true));
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::allows($value)) {
            $fail('The :attribute must be a download link from an approved AdminUI update server.');
        }
    }
}
