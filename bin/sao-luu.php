<?php
// Sao lưu tự động, chạy bằng cron lúc 02:00 giờ Việt Nam.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/app/tai.php';
$m = tao_sao_luu('TU_DONG');
echo "{$m['luc']} {$m['id']} {$m['so_dong']} dòng\n";
