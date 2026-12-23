<?php
// Tạo bảng, trigger chống sửa nhật ký và khung giờ ban đầu. Chạy lại nhiều lần được.
// Dùng: php bin/cai-dat.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/app/tai.php';

foreach (array_filter(array_map('trim', explode(";\n", preg_replace('/^--.*$/m', '', file_get_contents(dirname(__DIR__) . '/sql/schema.sql'))))) as $l) {
    db()->exec(rtrim($l, ';'));
}
// Cột thêm sau khi bảng đã có trên máy chủ.
foreach ([['nguoi_dung', 'khai_so_dien_thoai', 'VARCHAR(20) NULL AFTER khai_ma_can_bo'], ['ma_xac_nhan', 'sai_ngay', 'SMALLINT NOT NULL DEFAULT 0'], ['ma_xac_nhan', 'sai_tu', 'DATETIME NULL']] as [$b, $cot, $kieu]) {
    if (!gia_tri('SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?', [$b, $cot])) {
        db()->exec("ALTER TABLE $b ADD COLUMN $cot $kieu");
    }
}
foreach ([['audit_log', 'UPDATE'], ['audit_log', 'DELETE'], ['nhat_ky_thao_tac', 'UPDATE'], ['nhat_ky_thao_tac', 'DELETE']] as [$b, $h]) {
    $ten = "{$b}_cam_" . strtolower($h);
    if (!gia_tri('SELECT 1 FROM information_schema.triggers WHERE trigger_schema=DATABASE() AND trigger_name=?', [$ten])) {
        db()->exec("CREATE TRIGGER $ten BEFORE $h ON $b FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='$b la bat bien'");
    }
}
// Giờ bắt đầu các ca do người dùng cung cấp ngày 23/12/2026, ghi cho hệ chương trình khác vì khớp với file lịch thi của hệ này.
// Giờ của hệ chính quy đại trà chưa có, quản lý tự nhập ở mục Thiết lập, không chép từ hệ kia sang.
// Giờ kết thúc tính theo thời lượng của từng lớp.
$gio = ['GIUA_KY' => ['07:45', '09:00', '10:15', '13:30', '14:45', '16:00'], 'CUOI_KY' => ['07:45', '09:55', '13:30', '15:40']];
if (!gia_tri('SELECT 1 FROM danh_muc_ca_thi LIMIT 1')) {
    foreach ($gio as $ky => $ds) {
        foreach ($ds as $i => $g) {
            chen('danh_muc_ca_thi', ['id' => uuid(), 'loai_ky_thi' => $ky, 'he' => 'CT_KHAC', 'ma_ca' => (string)($i + 1), 'ten_ca' => 'Ca ' . ($i + 1), 'gio_bat_dau' => "$g:00", 'hieu_luc_tu' => '2026-01-01', 'created_at' => nay()]);
        }
    }
}
foreach (NGUONG as $k => $v) {
    truy_van('INSERT IGNORE INTO nguong_canh_bao (id, ma, gia_tri, updated_at) VALUES (?,?,?,?)', [uuid(), $k, $v, nay()]);
}
echo 'Xong: ' . count(tat_ca('SHOW TABLES')) . " bảng.\n";
