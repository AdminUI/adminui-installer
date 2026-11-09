<?php

// Router for `php -S`, used by DownloadTest.
//   /big      40MB sent in 1MB chunks
//   /slow     sends headers, then stalls
//   /missing  404 with an HTML error page
//   /empty    200 with no body
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($path === '/big') {
    header('Content-Type: application/octet-stream');
    header('Content-Length: '.(40 * 1024 * 1024));
    for ($i = 0; $i < 40; $i++) {
        echo str_repeat('x', 1024 * 1024);
        flush();
    }

    return;
}

if ($path === '/slow') {
    header('Content-Length: 1000');
    echo 'start';
    flush();
    sleep(4);

    return;
}

if ($path === '/empty') {
    header('Content-Length: 0');

    return;
}

http_response_code(404);
echo '<html>Not found</html>';
