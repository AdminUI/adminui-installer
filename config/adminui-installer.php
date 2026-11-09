<?php

return [
    'version_endpoint' => env('ADMINUI_INSTALLER_VERSION_ENDPOINT', 'https://management.adminui.co.uk/api/update'),
    'packagist_token_endpoint' => env('ADMINUI_INSTALLER_PACKAGIST_TOKEN_ENDPOINT', 'https://management.adminui.co.uk/api/packagist/token'),
    'packagist_host' => env('ADMINUI_INSTALLER_PACKAGIST_HOST', 'packagist.evomark.co.uk'),
    // Seconds `composer update` may run for during install and update. 0 means no limit.
    'composer_timeout' => (int) env('ADMINUI_INSTALLER_COMPOSER_TIMEOUT', 1800),
    // Seconds a release download may take in total, and to connect. Sized for large releases on slow connections.
    'download_timeout' => (int) env('ADMINUI_INSTALLER_DOWNLOAD_TIMEOUT', 900),
    'download_connect_timeout' => (int) env('ADMINUI_INSTALLER_DOWNLOAD_CONNECT_TIMEOUT', 15),
    // Servers a package download may come from, as host names (add a port for a dev server, e.g. 127.0.0.1:8099).
    // Comma separated in the environment. An empty list blocks every download.
    'allowed_update_hosts' => array_values(array_filter(array_map(
        'trim',
        explode(',', env('ADMINUI_INSTALLER_ALLOWED_UPDATE_HOSTS', 'management.adminui.co.uk'))
    ))),
    'test_key' => env('INSTALL_TEST_KEY'),
    'root' => null,
    'licence' => env('ADMINUI_LICENCE_KEY'),
];
