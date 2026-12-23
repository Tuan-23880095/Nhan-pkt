<?php
// Nạp toàn bộ mã nguồn phía máy chủ.
declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';
foreach (['nen', 'xac_thuc', 'doc_chu', 'danh_muc', 'lich_thi', 'phan_cong', 'su_kien', 'vi_tri', 'ghi_chu', 'doc_excel', 'nhap_excel', 'nhap_lich', 'nhap_dang_ky',
    'boc_tach', 'gio_hanh_chinh', 'inbox', 'thu', 'thong_bao', 'tai_khoan', 'phong', 'trang_can_bo', 'bao_cao', 'sao_luu'] as $f) {
    require_once __DIR__ . "/$f.php";
}
