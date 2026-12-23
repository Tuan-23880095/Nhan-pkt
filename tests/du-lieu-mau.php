<?php
// Nạp dữ liệu bịa để xem thử giao diện: XÓA SẠCH CSDL thử rồi tạo lại. Dùng: php tests/du-lieu-mau.php
// Quản lý: quanly / mat-khau-thu-1. Cán bộ: an@hcmus.edu.vn hoặc email bất kỳ đuôi @hcmus.edu.vn, mã nằm trong file thu-thu.jsonl. Đồng hồ giả đứng ở 09:00 ngày 23/12/2026.
declare(strict_types=1);
require __DIR__ . '/ho-tro.php';

gio('2026-11-09 08:00:00');
$a = lam_moi();
$chay = function (string $pt, string $d, mixed $x = null) use (&$a): mixed {
    $r = $a->goi($pt, $d, $x);
    if ($a->ma >= 400) {
        exit("$pt $d: $a->ma $a->tho\n");
    }
    return $r;
};
$vao = function () use (&$a, $chay) {
    $a = new Khach();
    $chay('POST', 'auth/login', ['ten_dang_nhap' => 'quanly', 'mat_khau' => 'mat-khau-thu-1']);
};
$cb = [];
foreach (['An' => 'Nguyễn Văn An', 'Bình' => 'Trần Thị Bình', 'Cường' => 'Lê Văn Cường', 'Dung' => 'Phạm Thị Dung', 'Giang' => 'Hoàng Giang', 'Hà' => 'Vũ Thu Hà', 'Khoa' => 'Đặng Minh Khoa', 'Lan' => 'Bùi Ngọc Lan', 'Minh' => 'Đỗ Quang Minh', 'Nga' => 'Hồ Thị Nga', 'Phúc' => 'Ngô Hữu Phúc', 'Quyên' => 'Dương Lệ Quyên'] as $k => $ten) {
    $i = count($cb) + 1;
    $cb[$k] = $chay('POST', 'staff', ['ma_can_bo' => sprintf('MAU%02d', $i), 'ho_ten' => $ten, 'so_dien_thoai' => sprintf('09000000%02d', $i), 'don_vi_khoa' => ['Khoa Mẫu A', 'Khoa Mẫu B', 'Khoa Mẫu C'][$i % 3], 'email' => $k === 'An' ? 'an@hcmus.edu.vn' : null])['id'];
}
$nhap = function (string $dot, string $ky, string $he, array $ds, int $nguoi) use (&$a, $chay) {
    $l = nhap_lich_thu($a, $dot, $ky, $he, $ds);
    $r = $chay('POST', "imports/{$l['id']}/confirm");
    $d = array_values(array_filter($chay('GET', 'exam-periods'), fn($x) => $x['id'] === $r['dot_thi_id']))[0];
    $chay('PUT', "exam-periods/{$d['id']}", ['so_nguoi_moi_ca' => $nguoi, 'ly_do' => 'Dữ liệu mẫu'] + $d);
};
$giao = fn(string $k, string $ngay, string $ca, string $he, string $ky = 'CUOI_KY', string $vai = 'CHINH') => $chay('POST', 'assignments', ['can_bo_id' => $cb[$k], 'ngay_thi' => $ngay, 'ca_thi_ma' => $ca, 'he' => $he, 'loai_ky_thi' => $ky, 'vai_tro' => $vai])['id'];

// Đợt giữa kỳ đã xong, để có thống kê.
$ngay_gk = ['16', '17', '18', '19', '20'];
$nhap('MAU-GK1', 'GIUA_KY', 'CT_KHAC', array_map(fn($n) => ["MON$n", 'A', "$n/11/2026", '1', '7g45', "60'"], $ngay_gk), 3);
$pc = [];
foreach ($ngay_gk as $n) {
    foreach (['An', 'Bình', 'Cường'] as $k) {
        $pc[$k][] = $giao($k, "2026-11-$n", '1', 'CT_KHAC', 'GIUA_KY');
    }
}
foreach ([3, 4] as $i) {
    $chay('PUT', "assignments/{$pc['Cường'][$i]}/cancel", ['ly_do' => 'Cán bộ báo bận', 'do_can_bo' => true]);
}
gio('2026-11-21 09:00:00');
$vao();
$chay('POST', 'attendance', ['ds' => array_map(fn($id, $i) => ['phan_cong_id' => $id, 'loai' => $i < 2 ? 'DI_TRE' : 'DUNG_GIO', 'so_phut_tre' => $i < 2 ? 12 : null], $pc['Bình'], array_keys($pc['Bình']))]);
foreach ($ngay_gk as $n) {
    $chay('POST', 'attendance/all-on-time', ['ngay_thi' => "2026-11-$n", 'ca_thi_ma' => '1', 'loai_ky_thi' => 'GIUA_KY', 'he' => 'CT_KHAC', 'ky_hieu_phu' => '']);
}

// Đợt cuối kỳ đang diễn ra của hai hệ.
gio('2026-12-21 09:00:00');
$vao();
$nhap('MAU-CK1', 'CUOI_KY', 'CT_KHAC', [['TOAN1', 'A1', '22/12/2026', '1', '7g45', "90'"], ['LY1', 'A1', '23/12/2026', '3', '13g30', "90'"], ['HOA1', 'A1', '24/12/2026', '1', '7g45', "90'"], ['HOA1', 'A2', '24/12/2026', '1', '7g45', "60'"], ['SINH1', 'B1', '24/12/2026', '2', '9g55', "90'"], ['TIN1', 'A1', '25/12/2026', '2', '9g55', "120'"], ['TIN1', 'A2', '25/12/2026', '2', '9g55', "90'"], ['SU1', 'C1', '26/12/2026', '3', '13g30', "90'"], ['DIA1', 'C1', '28/12/2026', '4', '15g40', "60'"]], 2);
$nhap('MAU-DT1', 'CUOI_KY', 'CHINH_QUY', [['DTA', 'K1', '25/12/2026', '2', '10g30', "90'"], ['DTB', 'K1', '28/12/2026', '1', '7g30', "90'"], ['DTC', 'K2', '28/12/2026', '3', '13g00', "120'"]], 3);
foreach ([['An', '22', '1', 'CT_KHAC'], ['Bình', '22', '1', 'CT_KHAC'], ['Cường', '23', '3', 'CT_KHAC'], ['Dung', '23', '3', 'CT_KHAC'], ['An', '24', '1', 'CT_KHAC'], ['Giang', '24', '1', 'CT_KHAC'], ['Cường', '24', '2', 'CT_KHAC'], ['Bình', '25', '2', 'CT_KHAC'], ['Khoa', '25', '2', 'CT_KHAC'], ['An', '25', '2', 'CHINH_QUY'], ['Lan', '25', '2', 'CHINH_QUY'], ['Minh', '26', '3', 'CT_KHAC'], ['An', '28', '1', 'CHINH_QUY'], ['Nga', '28', '1', 'CHINH_QUY']] as [$k, $n, $ca, $he]) {
    $id["$k$n"] = $giao($k, "2026-12-$n", $ca, $he);
}
$giao('Hà', '2026-12-24', '1', 'CT_KHAC', 'CUOI_KY', 'DU_PHONG');

$chay('POST', 'tasks', ['tieu_de' => 'Nộp báo cáo coi thi giữa kỳ', 'nhom_cong_viec' => 'Báo cáo', 'ngay_thuc_hien' => '2026-12-22', 'han_chot_hoan_thanh' => '2026-12-22T17:00']);
$chay('POST', 'tasks', ['tieu_de' => 'Họp phân công coi thi', 'nhom_cong_viec' => 'Họp', 'ngay_thuc_hien' => '2026-12-24', 'gio_bat_dau' => '14:00', 'gio_ket_thuc' => '15:00']);

gio('2026-12-23 08:30:00');
$chay('PUT', "assignments/{$id['Giang24']}/cancel", ['tim_nguoi_thay' => true, 'ly_do' => 'Cán bộ báo ốm']);
foreach ([['24', '1', 'CT_KHAC', ['E101' => 2, 'E102' => 1]], ['24', '2', 'CT_KHAC', ['E201' => 2, 'E202' => 3]], ['25', '2', 'CT_KHAC', ['E101' => 2, 'E102' => 2, 'E103' => null]], ['26', '3', 'CT_KHAC', ['F101' => 2, 'F102' => 3]],
    ['25', '2', 'CHINH_QUY', ['B1' => 3, 'B2' => 2]], ['28', '1', 'CHINH_QUY', ['B1' => 2, 'B2' => 1, 'B3' => 3]]] as [$n, $ca, $he, $phong]) {
    khai_phong($a, "2026-12-$n", $ca, $he, $phong);
}
foreach ([['Cường24', 'E201'], ['Bình25', 'E101'], ['Khoa25', 'E101'], ['An25', 'B1'], ['Lan25', 'B1'], ['Minh26', 'F101'], ['An28', 'B1'], ['Nga28', 'B2']] as [$ai, $p]) {
    $chay('PUT', "assignments/{$id[$ai]}", ['phong_thi' => $p, 'ly_do' => 'Dữ liệu mẫu']);
}
$an = vao_can_bo('an@hcmus.edu.vn');
$an->post('me/requests', ['loai' => 'HUY_CA', 'phan_cong_id' => $id['An28'], 'ly_do' => 'Trùng lịch công tác']);
$an->post('me/requests', ['loai' => 'DANG_KY', 'ngay_thi' => '2026-12-26', 'ca_thi_ma' => '3', 'he' => 'CT_KHAC', 'loai_ky_thi' => 'CUOI_KY', 'ky_hieu_phu' => '', 'phong' => 'F102', 'so_dien_thoai' => '0900000001']);
if ($an->ma >= 400) {
    exit("Yêu cầu của cán bộ: $an->tho\n");
}
$phuc = vao_can_bo('mau.phuc@hcmus.edu.vn');
$phuc->post('me/requests', ['loai' => 'DANG_KY', 'ngay_thi' => '2026-12-28', 'ca_thi_ma' => '1', 'he' => 'CHINH_QUY', 'loai_ky_thi' => 'CUOI_KY', 'ky_hieu_phu' => '', 'phong' => 'B3', 'ma_can_bo' => 'MAU11', 'ho_ten' => 'Ngô Hữu Phúc', 'so_dien_thoai' => '0911111111']);
$chay('POST', 'inbox/parse', ['noi_dung' => 'Dạ em Lê Văn Cường (MAU03) xin hủy ca 2 ngày 24/12/2026 cuối kỳ hệ chương trình khác ạ', 'nguon_tin' => 'Zalo', 'gui_luc' => '2026-12-23T08:20']);
$chay('POST', 'inbox/parse', ['noi_dung' => 'Thầy Minh xin đổi ca 3 ngày 26/12 sang ca 4 ngày 28/12', 'nguon_tin' => 'SMS', 'gui_luc' => '2026-12-22T21:10']);
$chay('POST', 'system/backup');
gio('2026-12-23 09:00:00');
echo "Đã nạp dữ liệu mẫu.\n";
