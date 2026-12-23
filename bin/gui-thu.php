<?php
// Gửi lại các thư còn trong hàng chờ. Chạy từ cron mỗi 5 phút.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/app/tai.php';
gui_thu_cho(50);
