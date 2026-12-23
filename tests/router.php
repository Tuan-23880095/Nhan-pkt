<?php
// Chạy tại chỗ bằng máy chủ có sẵn của PHP: php -S 127.0.0.1:8088 tests/router.php, rồi mở /nhan-kt/.
// Máy chủ thật dùng .htaccess.
$goc = dirname(__DIR__);
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/nhan-kt/(assets/[\w./-]+)$#', $p, $m) && is_file($f = "$goc/$m[1]")) {
    header('Content-Type: ' . ['js'=>'text/javascript','css'=>'text/css','svg'=>'image/svg+xml','png'=>'image/png','ico'=>'image/x-icon'][pathinfo($f, PATHINFO_EXTENSION)]);
    readfile($f); return;
}
require "$goc/index.php";
