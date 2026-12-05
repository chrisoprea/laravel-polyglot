<?php

$dir = getenv('CAPTURE_DIR') ?: sys_get_temp_dir();
$name = $dir.'/'.sprintf('%.6f', microtime(true)).'-'.bin2hex(random_bytes(4));

file_put_contents($name.'.body', file_get_contents('php://input'));
file_put_contents($name.'.json', json_encode([
    'uri' => $_SERVER['REQUEST_URI'],
    'type' => $_SERVER['CONTENT_TYPE'] ?? null,
    'auth' => $_SERVER['HTTP_AUTHORIZATION'] ?? null,
]));

http_response_code(202);
header('Content-Type: application/json');
echo '{}';
