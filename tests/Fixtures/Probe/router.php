<?php

declare(strict_types=1);

// The web server of CurlHttpProbeTest (php -S): echoes the request headers it got as answer headers.
header('X-Method: ' . ($_SERVER['REQUEST_METHOD'] ?? ''));
header('X-Dest: ' . ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? 'none'));
header('Content-Security-Policy: a');
header('Content-Security-Policy: b', false);
if (($_SERVER['REQUEST_URI'] ?? '') === '/big') {
    echo str_repeat('.', 4 * 1024 * 1024);

    return;
}
http_response_code(($_SERVER['REQUEST_URI'] ?? '') === '/missing' ? 404 : 200);
echo 'hello';
