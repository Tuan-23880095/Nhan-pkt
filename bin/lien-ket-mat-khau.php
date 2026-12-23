<?php
// Tạo liên kết dùng một lần (hiệu lực 7 ngày) để admin tự đặt mật khẩu.
// Dùng: php bin/lien-ket-mat-khau.php <tên đăng nhập> "<họ tên>" <https://tên-miền>
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/app/tai.php';
if ($argc !== 4) {
    fwrite(STDERR, "Cần: tên đăng nhập, họ tên, địa chỉ trang.\n");
    exit(1);
}
echo rtrim($argv[3], '/') . duong_dan_goc() . '#/dat-mat-khau/' . tao_lien_ket($argv[1], $argv[2]) . "\n";
