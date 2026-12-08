<?php
setcookie('api_cookie', 'from-server', ['path' => '/']);
header('Content-Type: text/plain');
echo 'ok';
