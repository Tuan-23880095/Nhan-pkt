<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title><?= $trang === 'app' ? 'Quản lý ca thi' : 'Lịch coi thi của tôi' ?></title>
<meta name="theme-color" content="#1F4E79">
<meta name="robots" content="noindex">
<?php if ($trang === 'app'): ?><link rel="manifest" href="<?= $goc ?>manifest.webmanifest"><?php endif ?>
<link rel="icon" type="image/png" href="<?= $goc ?>assets/icons/icon-192.png">
<link rel="apple-touch-icon" sizes="180x180" href="<?= $goc ?>assets/icons/apple-touch-icon.png">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&family=Source+Serif+4:opsz,wght@8..60,600&display=swap">
<link rel="stylesheet" href="<?= $goc ?>assets/app.css?v=<?= $pb ?>">
<script src="<?= $goc ?>assets/chung.js?v=<?= $pb ?>" defer></script>
<script src="<?= $goc ?>assets/<?= $trang ?>.js?v=<?= $pb ?>" defer></script>
</head>
<body data-goc="<?= $goc ?>" data-thu="<?= htmlspecialchars((string)dia_chi_gui()) ?>" data-duoi="<?= htmlspecialchars(duoi_email()) ?>" data-don-vi="<?= htmlspecialchars((string)cau_hinh('don_vi')) ?>">
<?php if (ban_thu()): ?><p class="ban-thu">BẢN CHẠY THỬ NGHIỆM. Dữ liệu trên trang này chưa phải lịch chính thức.</p><?php endif ?>
<div id="app"><p class="dang-tai">Đang tải…</p></div>
<div id="lop"></div>
<div id="bao" role="status" aria-live="polite"></div>
<noscript>Trang này cần bật JavaScript.</noscript>
</body>
</html>
