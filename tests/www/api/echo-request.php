<?php
// Echoes the request back as JSON (used by the APIRequestContext tests).
ob_start('ob_gzhandler');
$headers = [];
foreach ($_SERVER as $k => $v) {
    if (str_starts_with($k, 'HTTP_')) {
        $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = $v;
    }
}
if (isset($_SERVER['CONTENT_TYPE'])) {
    $headers['content-type'] = $_SERVER['CONTENT_TYPE'];
}
header('Content-Type: application/json');
header('X-Echo: yes');
$files = [];
foreach ($_FILES as $name => $f) {
    $files[$name] = ['name' => $f['name'], 'type' => $f['type'], 'content' => file_get_contents($f['tmp_name'])];
}
echo json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'query' => $_GET,
    'headers' => $headers,
    'cookies' => $_COOKIE,
    'post' => $_POST,
    'files' => $files,
    'body' => file_get_contents('php://input'),
]);
