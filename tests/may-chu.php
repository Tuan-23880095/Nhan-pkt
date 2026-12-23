<?php
// Kiểm thử phần máy chủ theo các tình huống TC trong đặc tả. Dữ liệu đều là giả.
// Dùng: NHANKT_CONFIG=... NHANKT_URL=http://127.0.0.1:8088/nhan-kt/ php tests/may-chu.php
declare(strict_types=1);
require __DIR__ . '/ho-tro.php';

$D = '25/12/2026';
gio('2026-12-22 10:00:00');
$a = lam_moi();

// ---------- TC-21 đăng nhập ----------
$la = new Khach();
$la->get('staff');
kiem('TC-21 chưa đăng nhập trả 401', $la->ma === 401);
$la->goi('POST', 'auth/login', ['ten_dang_nhap' => 'quanly', 'mat_khau' => 'mat-khau-thu-1'], []);
kiem('Thiếu tiêu đề chống giả mạo bị chặn', $la->ma === 403);
$la->post('auth/login', ['ten_dang_nhap' => 'quanly', 'mat_khau' => 'mat-khau-thu-1']);
kiem('TC-21 đăng nhập đúng', $la->ma === 200);
$la->post('auth/logout');
$la->get('staff');
kiem('TC-21 đăng xuất', $la->ma === 401);
for ($i = 0; $i < 5; $i++) {
    $la->post('auth/login', ['ten_dang_nhap' => 'quanly', 'mat_khau' => 'sai']);
}
$la->post('auth/login', ['ten_dang_nhap' => 'quanly', 'mat_khau' => 'mat-khau-thu-1']);
kiem('TC-21 sai 5 lần thì khóa', $la->ma === 429);
gio('2026-12-22 10:16:00');
$la->post('auth/login', ['ten_dang_nhap' => 'quanly', 'mat_khau' => 'mat-khau-thu-1']);
kiem('TC-21 hết 15 phút vào lại được', $la->ma === 200);

// ---------- TC-02, TC-03 ----------
foreach (['CB1' => 422, 'CB01' => 200, 'CB12345678' => 200, 'CB123456789' => 422] as $m => $mong) {
    $a->post('staff', ['ma_can_bo' => $m, 'ho_ten' => 'Nguyễn Văn A']);
    kiem("TC-02 mã $m", $a->ma === $mong, $a->tho);
}
$r = $a->post('staff', ['ma_can_bo' => 'cb01', 'ho_ten' => 'Trần Văn B']);
kiem('TC-03 mã trùng', $a->ma === 409 && $r['loi'] === 'Mã cán bộ đã tồn tại gắn với cán bộ Nguyễn Văn A', $r);
$cb = ['CB01' => $a->get('staff?q=CB01')[0]['id']];
foreach (['CB02' => 'Trần Thị Bình', 'CB03' => 'Lê Văn Cường', 'CB04' => 'Phạm Thị Dung', 'CB06' => 'Võ Thị Giang', 'CB07' => 'Đặng Văn Hải'] as $m => $t) {
    $cb[$m] = them_cb($a, $m, $t);
}

// ---------- TC-19, TC-27 nhập lịch ----------
$l = nhap_lich_thu($a, 'THU-GK1', 'GIUA_KY', 'CT_KHAC', [['GK1', 'A', '10/11/2026', 'Ca 2', '', "60'"]]);
kiem('TC-19 giữa kỳ xem trước', $l['xem_truoc']['xac_nhan_duoc'] ?? false, $l);
$a->post("imports/{$l['id']}/confirm");
$g = $a->get('exam-schedules?tu=2026-11-10&den=2026-11-10');
kiem('TC-19 ca 2 giữa kỳ 09:00–10:00', ($g[0]['gio_bat_dau'] ?? '') === '09:00:00' && $g[0]['gio_ket_thuc'] === '10:00:00', $g);
$l = nhap_lich_thu($a, 'THU-CK0', 'CUOI_KY', 'CT_KHAC', [['M1', 'A', '01/12/2026', '2', '', "90'"], ['M2', 'A', '01/12/2026', '2', '10g00', "60'"], ['M3', 'A', '01/12/2026', '5', '', "60'"]]);
kiem('TC-19 ca 5 cuối kỳ báo lỗi', ($l['xem_truoc']['tong']['dong_loi'] ?? 0) === 1, $l['xem_truoc']['tong'] ?? $l);
$a->post("imports/{$l['id']}/confirm");
kiem('TC-27 chặn khi còn lỗi', $a->ma === 409);
$a->put("imports/{$l['id']}", ['bo_qua' => ['4' => true]]);
$a->post("imports/{$l['id']}/confirm");
$g = array_column($a->get('exam-schedules?tu=2026-12-01&den=2026-12-01'), null, 'ma_mon');
kiem('TC-19 giờ cuối kỳ', $g['M1']['gio_ket_thuc'] === '11:25:00' && $g['M2']['gio_bat_dau'] === '10:00:00' && $g['M2']['gio_ket_thuc'] === '11:00:00' && !isset($g['M3']), $g);
$l = nhap_lich_thu($a, 'THU-DT0', 'CUOI_KY', 'CHINH_QUY', [['M9', 'A', '02/12/2026', '1', '', "60'"]]);
kiem('BR-23 hệ đại trà không mượn khung giờ của hệ kia', ($l['xem_truoc']['tong']['dong_loi'] ?? 0) === 1, $l['xem_truoc']['tong'] ?? $l);
$l = nhap_lich_thu($a, 'THU-X', 'CUOI_KY', 'CT_KHAC', [['L1', 'A', '', '2', '9g55', "60'"], ['L2', 'A', '03/12/2026', '2', '9g55', 'abc'], ['L3', 'A', '03/12/2026', '2', '9g55', "60'"], ['L3', 'A', '03/12/2026', '3', '13g30', "60'"]]);
$loi = implode('|', array_column($l['xem_truoc']['tong']['loi_gop'], 'thong_diep'));
kiem('TC-27 nêu đủ lỗi', str_contains($loi, 'Thiếu Ngày thi') && str_contains($loi, 'abc') && str_contains($loi, 'Trùng MM/ML'), $loi);

// ---------- Lịch chính của các tình huống sau ----------
$lich = [['TOAN', 'B', $D, '2', '9g55', "90'"], ['LY', 'A', $D, '3', '13g30', "90'"], ['HOA', 'A', $D, '4', '15g40', "90'"], ['SINH', 'A', '26/12/2026', '1', '7g45', "90'"], ['SU', 'A', '28/12/2026', '1', '7g45', "90'"], ['DIA', 'A', '28/12/2026', '2', '9g55', "90'"],
    ['ANH', 'A', '28/12/2026', '3', '13g30', "90'"], ['VAN', 'A', '22/12/2026', '1', '7g30', "120'"], ['TIN', 'A', '22/12/2026', '2', '9g40', "120'"], ['CN', 'A', '22/12/2026', '3', '9g45', "120'"], ['HUY', 'A', $D, '1', '7g45', "90'", 'Hủy lịch thi']];
$l = nhap_lich_thu($a, 'THU-CK1', 'CUOI_KY', 'CT_KHAC', $lich);
kiem('Nhập lịch xem trước', $l['xem_truoc']['xac_nhan_duoc'] ?? false, $l['xem_truoc']['tong'] ?? $l);
kiem('TC-26 chưa xác nhận thì chưa có lịch', !$a->get('exam-schedules?tu=2026-12-25&den=2026-12-25'));
$a->post("imports/{$l['id']}/confirm");
kiem('Nhập lịch xác nhận', $a->ma === 200, $a->tho);
kiem('Lớp ghi hủy không tạo ca', !array_filter($a->get('exam-slots?ngay=2026-12-25'), fn($c) => $c['ca_thi_ma'] === '1'));
$l = nhap_lich_thu($a, 'THU-DT1', 'CUOI_KY', 'CHINH_QUY', [['DT1', 'A', $D, '2', '10g30', "90'"], ['DT2', 'A', $D, '3', '13g30', "90'"], ['DT3', 'A', '30/12/2026', '1', '8g00', "90'"]]);
$a->post("imports/{$l['id']}/confirm");
kiem('Nhập lịch hệ đại trà', $a->ma === 200, $a->tho);
kiem('BR-23 hai hệ có ca 2 riêng', count(array_filter($a->get('exam-slots?ngay=2026-12-25'), fn($c) => $c['ca_thi_ma'] === '2')) === 2);

$CA = fn($ngay, $ca, $he = 'CT_KHAC') => ['ngay_thi' => $ngay, 'ca_thi_ma' => $ca, 'loai_ky_thi' => 'CUOI_KY', 'he' => $he];
$giao = function ($m, $ngay, $ca, $them = [], $he = 'CT_KHAC') use (&$cb, $a, $CA) {
    return $a->post('assignments', ['can_bo_id' => $cb[$m]] + $CA($ngay, $ca, $he) + $them);
};

// ---------- TC-04, 05, 20 ----------
$giao('CB01', '2026-12-22', '1');
$r = $giao('CB01', '2026-12-22', '2');
kiem('TC-04 cách 10 phút bị chặn', $a->ma === 409 && $r['ma'] === 'XUNG_DOT', $r);
$r = $giao('CB01', '2026-12-22', '2', ['bo_tri_khan_cap' => true]);
kiem('TC-05 khẩn cấp phải có lý do', $a->ma === 422);
$r = $giao('CB01', '2026-12-22', '2', ['bo_tri_khan_cap' => true, 'ly_do' => 'Thiếu người đột xuất']);
kiem('TC-05 khẩn cấp có lý do', $a->ma === 200 && $r['co_bo_tri_khan_cap'] === 1, $r);
$a->put("assignments/{$r['id']}/cancel", ['ly_do' => 'Dọn dữ liệu thử']);
$r = $giao('CB01', '2026-12-22', '3');
kiem('TC-20 cách đúng 15 phút lưu được', $a->ma === 200, $r);

// ---------- TC-06, 07, 10, 11, 22 ----------
$a->post('tasks', ['tieu_de' => 'Toán', 'ngay_thuc_hien' => '2026-12-23']);
kiem('TC-06 tiêu đề 4 ký tự', $a->ma === 422);
$a->post('tasks', ['tieu_de' => 'Họp A', 'ngay_thuc_hien' => '2026-12-23']);
kiem('TC-06 tiêu đề 5 ký tự', $a->ma === 200, $a->tho);
$a->post('tasks', ['tieu_de' => 'Gửi báo cáo', 'ngay_thuc_hien' => '2026-12-22', 'han_chot_hoan_thanh' => '2026-12-22T06:00']);
kiem('TC-07 hạn chót quá khứ', $a->ma === 422, $a->tho);
$n1 = $a->post('tasks', ['tieu_de' => 'Nhiệm vụ A', 'ngay_thuc_hien' => '2026-12-22', 'han_chot_hoan_thanh' => '2026-12-22T22:00']);
$n2 = $a->post('tasks', ['tieu_de' => 'Nhiệm vụ B', 'ngay_thuc_hien' => '2026-12-22', 'han_chot_hoan_thanh' => '2026-12-22T10:30']);
$a->put("tasks/{$n2['id']}/status", ['trang_thai_cong_viec' => 'TAM_HOAN', 'ly_do' => 'Chờ']);
gio('2026-12-22 11:00:00');
$t = $a->get('dashboard/metrics');
kiem('TC-10 sắp đến hạn', in_array('Nhiệm vụ A', array_column($t['sap_ghi_chu'], 'tieu_de'), true), $t['sap_ghi_chu'] ?? $t);
kiem('TC-11 tạm hoãn không tính quá hạn', !in_array('Nhiệm vụ B', array_column($t['qua_ghi_chu'], 'tieu_de'), true), $t['qua_ghi_chu']);
$t = dan($a, 'Họp khoa 14:00 ngày 28/12. Nộp báo cáo coi thi trước 17:00 ngày 30/12');
kiem('TC-22 tách 2 ghi chú', array_column($t['noi_dung'], 'loai') === ['GHI_CHU', 'GHI_CHU'], $t);
$r = xac_nhan($a, $t);
kiem('TC-22 xác nhận một nội dung chưa xong tin', $r['tin']['trang_thai_thong_tin'] !== 'DA_XAC_MINH', $r);
$r = xac_nhan($a, $t, [], 'n2');
kiem('TC-22 xác nhận đủ thì xong', $r['tin']['trang_thai_thong_tin'] === 'DA_XAC_MINH', $r);

// ---------- TC-01, 18, 30, 42 ----------
$t = dan($a, 'Thầy CB999 xin đổi ca 2 ngày 25/12');
kiem('TC-01 mã lạ chờ xác minh', $t['trang_thai_thong_tin'] === 'CHO_XAC_MINH' && $t['noi_dung'][0]['loi'], $t);
xac_nhan($a, $t);
kiem('TC-01 không lưu được', $a->ma === 422);
$t = dan($a, 'CB01 xin hủy ca 1 ngày 26/12');
kiem('TC-18 không tìm thấy phân công', $t['trang_thai_thong_tin'] === 'CHO_XAC_MINH', $t);
$t = dan($a, 'CB01 đăng ký ca 2 ngày 27/12');
kiem('TC-30 ca không có trong lịch', $t['trang_thai_thong_tin'] === 'CHO_XAC_MINH', $t);
$t = dan($a, 'CB01 đăng ký ca 2 ngày 25/12');
kiem('TC-42 hai hệ cùng ca 2 phải chọn hệ', $t['trang_thai_thong_tin'] === 'CHO_XAC_MINH' && str_contains(json($t['noi_dung'][0]['loi']), 'DT-CK-25.12-C2'), $t['noi_dung'][0]);
$r = xac_nhan($a, $t, ['du_lieu' => ['he' => 'CT_KHAC']]);
kiem('TC-30 đăng ký qua tin', $a->ma === 200, $r);
$pc1 = $r['ket_qua']['ban_ghi_id'] ?? '';
kiem('TC-30 đúng một phân công', count($a->get('assignments?tu=2026-12-25&den=2026-12-25')) === 1);

// ---------- TC-23 ----------
$t = dan($a, 'CB01 đăng ký ca 2 ngày 25/12');
kiem('TC-23 nghi trùng', $t['co_nghi_van_trung'] === 1);
$a->post("inbox/{$t['id']}/resolve-duplicate", ['cach' => 'GOP']);
kiem('TC-23 gộp thì ẩn', !in_array($t['id'], array_column($a->get('inbox'), 'id'), true));

// ---------- TC-32, 16, 08, 36 ----------
$giao('CB02', '2026-12-25', '2');
$giao('CB03', '2026-12-28', '1');
$giao('CB03', '2026-12-28', '2');
$giao('CB03', '2026-12-28', '3');
$giao('CB04', '2026-12-28', '1');
foreach (['CB06', 'CB07', 'CB12345678'] as $m) {
    $x = $a->get("staff?q=$m")[0];
    $a->put("staff/{$x['id']}", ['trang_thai_hoat_dong' => false, 'ly_do' => 'Tạm nghỉ'] + $x);
}
$so_pc = count($a->get('assignments'));
$t = dan($a, 'CB01 xin hủy ca 2 ngày 25/12');
kiem('TC-42 tin hủy nhận đúng ca đang được phân công', ($t['noi_dung'][0]['phan_cong']['id'] ?? '') === $pc1 && !$t['noi_dung'][0]['loi'], $t['noi_dung'][0]);
kiem('TC-23 tin hủy không bị coi là trùng', $t['co_nghi_van_trung'] === 0);
kiem('TC-16 không cảnh báo trùng với chính ca hủy', !$t['noi_dung'][0]['xung_dot']);
$r = xac_nhan($a, $t);
kiem('TC-16 xác nhận hủy', $a->ma === 200, $r);
$p = $a->get("assignments/$pc1");
kiem('TC-08 TC-16 trạng thái', $p['trang_thai_cong_viec'] === 'CHUA_LAM' && $p['trang_thai_thong_tin'] === 'DA_XAC_MINH' && count($a->get('assignments')) === $so_pc, $p);
$vt = $r['ket_qua']['vi_tri_id'];
$g = $a->get("vacancies/$vt/suggestions");
kiem('TC-32 gợi ý CB04 rồi CB03', array_column($g['goi_y'], 'ma_can_bo') === ['CB04', 'CB03'], $g);
$g = $a->post("vacancies/$vt/decline", ['can_bo_id' => $cb['CB04']]);
kiem('TC-32 không nhận', array_column($g['goi_y'], 'ma_can_bo') === ['CB03'], $g['goi_y'] ?? $g);
$r = $a->post("vacancies/$vt/assign", ['can_bo_id' => $cb['CB03'], 'ly_do' => 'CB03 nhận thay']);
kiem('TC-32 chọn người thay', $a->ma === 200 && $r['phan_cong']['id'] === $pc1 && $r['phan_cong']['ma_can_bo'] === 'CB03' && $r['vi_tri']['trang_thai'] === 'DA_CO_NGUOI', $r);
$tk = array_column($a->get('staff-statistics'), null, 'ma_can_bo');
kiem('TC-36 hủy tính cho CB01, nhận thay cho CB03', $tk['CB01']['huy'] === 1 && $tk['CB03']['nhan_thay'] === 1 && $tk['CB03']['huy'] === 0, [$tk['CB01'], $tk['CB03']]);
kiem('TC-16 dòng thời gian CB01 vẫn có ca cũ', in_array($pc1, array_column($a->get("assignments?can_bo_id={$cb['CB01']}"), 'id'), true));

// ---------- TC-17, 33 ----------
$r = $giao('CB01', '2026-12-25', '2');
$t = dan($a, 'CB01 xin đổi từ ca 2 sang ca 3 ngày 25/12');
$so_lich = count($a->get('exam-schedules'));
$k = xac_nhan($a, $t);
kiem('TC-17 xác nhận đổi ca', $a->ma === 200, $k);
$p = $a->get("assignments/{$r['id']}");
kiem('TC-17 cùng phân công sang ca 3', $p['ca_thi_ma'] === '3' && $p['gio_bat_dau'] === '13:30:00' && $p['he'] === 'CT_KHAC' && count($a->get('exam-schedules')) === $so_lich, $p);
$v = array_values(array_filter($a->get('vacancies'), fn($v) => $v['id'] === $k['ket_qua']['vi_tri_id']))[0] ?? [];
kiem('TC-33 ngày 22/12 không gấp', ($v['gap'] ?? null) === false, $v);
gio('2026-12-23 09:00:00');
$v = array_values(array_filter($a->get('vacancies'), fn($v) => $v['id'] === $k['ket_qua']['vi_tri_id']))[0];
kiem('TC-33 ngày 23/12 gấp', $v['gap'] === true, $v);
$x = $a->post("vacancies/{$v['id']}/assign", ['can_bo_id' => $cb['CB04']]);
kiem('TC-33 CB04 nhận ca trống', $a->ma === 200 && $x['phan_cong']['ma_can_bo'] === 'CB04' && $x['phan_cong']['id'] !== $r['id'], $x);

// ---------- TC-09, 25, 15 ----------
$a->put("assignments/{$r['id']}/status", ['trang_thai_cong_viec' => 'DA_HOAN_THANH']);
kiem('TC-09 thiếu lý do', $a->ma === 422);
$a->put("assignments/{$r['id']}", ['phong_thi' => 'E101']);
kiem('TC-25 thiếu lý do', $a->ma === 422);
$a->put("assignments/{$r['id']}", ['phong_thi' => 'E101', 'ly_do' => 'Đổi phòng theo thông báo']);
kiem('TC-25 có lý do', $a->ma === 200);
$a->put("assignments/{$r['id']}", ['ca_thi_ma' => '4', 'ly_do' => 'Đổi ca']);
kiem('TC-15 đổi ca', $a->ma === 200, $a->tho);
$a->put("assignments/{$r['id']}", ['can_bo_id' => $cb['CB04'], 'ly_do' => 'Đổi người']);
kiem('TC-15 đổi người', $a->ma === 200, $a->tho);
$h = $a->get("audit-logs/{$r['id']}");
kiem('TC-15 đủ lịch sử', count($h) >= 5, $h);

// ---------- TC-28, 29 nhập lại ----------
$a->put("assignments/$pc1", ['can_bo_id' => $cb['CB02'], 'ly_do' => 'x', 'bo_tri_khan_cap' => true]);
$lop = array_column($a->get('exam-schedules?tu=2026-12-20'), null, 'ma_mon');
$a->put("exam-schedules/{$lop['LY']['id']}", ['ca_thi_ma' => '4', 'gio_bat_dau' => '15:40', 'ly_do' => 'Sửa tay'] + $lop['LY']);
kiem('Sửa tay lịch thi', $a->ma === 200, $a->tho);
$moi = array_values(array_filter($lich, fn($x) => $x[0] !== 'SINH'));
$moi[0] = ['TOAN', 'B', $D, '3', '13g30', "90'"];
$moi[1] = ['LY', 'A', $D, '5', '17g30', "90'"];
$moi[] = ['MOI', 'C', $D, '3', '13g30', "90'"];
$l = nhap_lich_thu($a, 'THU-CK1', 'CUOI_KY', 'CT_KHAC', $moi);
$x = $l['xem_truoc'];
kiem('TC-29 một xung đột, một lớp vắng', ($x['tong']['nhom']['XUNG_DOT'] ?? 0) === 1 && count($x['vang']) === 1 && $x['vang'][0]['ma_mon'] === 'SINH', $x['tong']);
$a->post("imports/{$l['id']}/confirm");
kiem('TC-29 chưa chọn thì chặn', $a->ma === 409);
$a->put("imports/{$l['id']}", ['chon' => [$lop['LY']['id'] => 'GIU'], 'vang' => [$lop['SINH']['id'] => 'HUY']]);
$a->post("imports/{$l['id']}/confirm");
kiem('TC-29 xác nhận', $a->ma === 200, $a->tho);
$s = array_column($a->get('exam-schedules?tu=2026-12-20&da_huy=1'), null, 'ma_mon');
kiem('TC-28 TC-29 kết quả', $s['TOAN']['ca_thi_ma'] === '3' && isset($s['MOI']) && $s['LY']['ca_thi_ma'] === '4', [$s['TOAN'], $s['LY']]);
kiem('TC-29 lớp vắng chuyển đã hủy, không xóa', gia_tri('SELECT trang_thai FROM lich_thi WHERE id=?', [$lop['SINH']['id']]) === 'DA_HUY');
kiem('TC-29 đợt khác không đổi', $s['DT1']['trang_thai'] === 'HIEU_LUC');
$p = $a->get("assignments/$pc1");
kiem('TC-28 phân công giữ nguyên, cần xem lại', $p['can_xem_lai'] === 1 && $p['ca_thi_ma'] === '2', $p);

// ---------- TC-31 danh sách đăng ký ----------
$dot = array_column($a->get('exam-periods'), null, 'ma_dot')['THU-CK1'];
$truoc = count($a->get('assignments'));
$l = $a->post("exam-periods/{$dot['id']}/registrations/imports", tep_excel([['Mã CB', 'Họ và tên', 'Ngày thi', 'Ca', 'Phòng'], ['CB01', 'Nguyễn Văn A', '28/12/2026', '1', 'E1'], ['CB05', 'Hoàng Thị Em', $D, '3', 'E2'], ['CB01', 'Nguyễn Văn A', '27/12/2026', '2', '']], 'dang-ky.xlsx'));
if (empty($l['da_ghep'])) {
    $l = $a->put("imports/{$l['id']}", ['anh_xa' => ['0' => 'ma_cb', '1' => 'ho_ten', '2' => 'ngay_thi', '3' => 'ca', '4' => 'phong_thi']]);
}
kiem('TC-31 một dòng lỗi', ($l['xem_truoc']['tong']['dong_loi'] ?? 0) >= 1, $l['xem_truoc']['tong'] ?? $l);
kiem('TC-31 chưa đổi gì', count($a->get('assignments')) === $truoc);
$loi = array_values(array_filter($l['xem_truoc']['dong'] ?? [], fn($d) => ($d['so_dong'] ?? 0) === 4))[0]['id'] ?? '4';
$nguoi = array_values(array_filter($l['xem_truoc']['nguoi'] ?? [], fn($n) => $n['ma'] === 'CB05'))[0]['khoa'] ?? '';
$l = $a->put("imports/{$l['id']}", ['bo_qua' => [$loi => true], 'them_can_bo' => [$nguoi => true]]);
$a->post("imports/{$l['id']}/confirm");
kiem('TC-31 xác nhận', $a->ma === 200, [$a->tho, $l['xem_truoc']['tong'] ?? null]);
kiem('TC-31 thêm đúng 2 phân công và CB05', count($a->get('assignments')) === $truoc + 2 && count($a->get('staff?q=CB05')) === 1);
$cb['CB05'] = $a->get('staff?q=CB05')[0]['id'];

// ---------- TC-38 giờ hành chính ----------
$hc = ['ly_do' => 'Giờ giả lập', 'khung' => array_map(fn($t) => ['thu_trong_tuan' => $t, 'gio_bat_dau' => '08:00', 'gio_ket_thuc' => '17:00'], [1, 2, 3, 4, 5]), 'ngay_nghi' => []];
$a->put('settings/office-hours', $hc);
kiem('TC-38 lưu giờ hành chính', $a->ma === 200, $a->tho);
$giao('CB01', '2026-12-30', '1', [], 'CHINH_QUY');
$giao('CB02', '2026-12-30', '1', [], 'CHINH_QUY');
$giao('CB03', '2026-12-30', '1', [], 'CHINH_QUY');
$p4 = $giao('CB04', '2026-12-30', '1', [], 'CHINH_QUY');
$t = dan($a, "[17:00, 22/12/2026] A: CB01 xin hủy ca 1 ngày 30/12");
kiem('TC-38 đúng 17:00 là trong giờ', $t['gui_luc'] === '2026-12-22 17:00:00' && $t['ngoai_gio_hanh_chinh'] === 0 && !$t['noi_dung'][0]['loi'], $t);
$t = dan($a, 'CB02 xin hủy ca 1 ngày 30/12', ['gui_luc' => '2026-12-22T17:01']);
kiem('TC-38 17:01 là ngoài giờ', $t['ngoai_gio_hanh_chinh'] === 1 && $t['noi_dung'][0]['loi'], $t);
$a->post("inbox/{$t['id']}/office-hours-decision", ['quyet_dinh' => 'CHAP_NHAN']);
kiem('TC-38 chấp nhận phải có lý do', $a->ma === 422);
$a->post("inbox/{$t['id']}/office-hours-decision", ['quyet_dinh' => 'CHAP_NHAN', 'ly_do' => 'Việc gấp']);
xac_nhan($a, $t);
kiem('TC-38 chấp nhận xong lưu được', $a->ma === 200, $a->tho);
$t = dan($a, 'CB03 xin hủy ca 1 ngày 30/12', ['gui_luc' => '2026-12-20T10:00']);
kiem('TC-38 Chủ nhật là ngoài giờ', $t['ngoai_gio_hanh_chinh'] === 1);
$huy3 = array_column($a->get('staff-statistics'), null, 'ma_can_bo')['CB03']['huy'];
$t = $a->post("inbox/{$t['id']}/office-hours-decision", ['quyet_dinh' => 'TU_CHOI']);
kiem('TC-38 từ chối', $t['trang_thai_thong_tin'] === 'DA_XAC_MINH' && array_column($a->get('staff-statistics'), null, 'ma_can_bo')['CB03']['huy'] === $huy3, $t);
$t = dan($a, 'CB04 xin hủy ca 1 ngày 30/12');
kiem('TC-38 thiếu giờ gửi', str_contains(json($t['noi_dung'][0]['loi']), 'giờ gửi'), $t['noi_dung'][0]);
$t = dan($a, 'CB05 xin đổi từ ca 3 sang ca 4 ngày 25/12', ['gui_luc' => '2026-12-22T20:00']);
kiem('TC-38 tin đổi không vướng giờ', !$t['noi_dung'][0]['loi'], $t['noi_dung'][0]);

// ---------- TC-34 ghi nhận sau ca ----------
$c = $CA('2026-12-22', '1');
foreach (['CB02', 'CB03'] as $m) {
    $giao($m, '2026-12-22', '1');
}
kiem('TC-34 có trong mục chưa ghi nhận', (bool)array_filter($a->get('attendance/pending'), fn($x) => $x['ngay_thi'] === '2026-12-22' && $x['ca_thi_ma'] === '1'));
$a->post('attendance/all-on-time', $c);
$ds = array_column($a->get('attendance?' . http_build_query($c)), null, 'ma_can_bo');
kiem('TC-34 tất cả đúng giờ', count($ds) === 3 && array_unique(array_column($ds, 'loai')) === ['DUNG_GIO'], $ds);
$a->put("attendance/{$ds['CB02']['phan_cong_id']}", ['loai' => 'DI_TRE', 'ly_do' => 'x']);
kiem('TC-34 trễ thiếu số phút', $a->ma === 422);
$a->put("attendance/{$ds['CB02']['phan_cong_id']}", ['loai' => 'DI_TRE', 'so_phut_tre' => 10, 'ly_do' => 'x']);
$a->put("attendance/{$ds['CB03']['phan_cong_id']}", ['loai' => 'VANG', 'ly_do' => 'x']);
$ds = array_column($a->get('attendance?' . http_build_query($c)), null, 'ma_can_bo');
kiem('TC-34 mỗi người một ghi nhận', count($ds) === 3 && $ds['CB02']['so_phut_tre'] === 10 && $ds['CB03']['loai'] === 'VANG', $ds);

// ---------- TC-14 ----------
foreach (['audit_log', 'nhat_ky_thao_tac'] as $b) {
    foreach (["DELETE FROM $b LIMIT 1", "UPDATE $b SET nguoi_dung_id=NULL LIMIT 1"] as $sql) {
        try {
            db()->exec($sql);
            kiem("TC-14 TC-46 $sql", false);
        } catch (PDOException) {
            kiem("TC-14 TC-46 $sql", true);
        }
    }
}
$a->goi('DELETE', 'audit-logs/1');
kiem('TC-14 API từ chối xóa', $a->ma === 403);

// ---------- TC-13 ----------
$a->get('export/excel?tu=2026-12-01&den=2026-12-31');
file_put_contents($tep = tempnam(sys_get_temp_dir(), 'xl') . '.xlsx', $a->tho);
$x = PhpOffice\PhpSpreadsheet\IOFactory::load($tep)->getActiveSheet()->toArray();
kiem('TC-13 xuất Excel có cột Hệ và tiếng Việt', str_contains(json($x), 'Trạng thái công việc') && str_contains(json($x), 'Chính quy đại trà') && str_contains(json($x), 'Trần Thị Bình'), array_slice($x, 0, 3));
$a->get('export/excel?bang=thong_ke');
kiem('Xuất thống kê', $a->ma === 200 && str_starts_with($a->tho, 'PK'));

// ---------- TC-24 ----------
$s = $a->post('system/backup');
kiem('TC-24 sao lưu', $a->ma === 200, $s);
$moi = $giao('CB05', '2026-12-28', '3');
$a->post("system/backups/{$s['id']}/restore", ['mat_khau' => 'sai', 'ly_do' => 'x']);
kiem('TC-24 sai mật khẩu', $a->ma === 422);
$a->post("system/backups/{$s['id']}/restore", ['mat_khau' => 'mat-khau-thu-1', 'ly_do' => 'Thử phục hồi']);
kiem('TC-24 phục hồi', $a->ma === 200, $a->tho);
$a->post('auth/login', ['ten_dang_nhap' => 'quanly', 'mat_khau' => 'mat-khau-thu-1']);
$a->get("assignments/{$moi['id']}");
kiem('TC-24 ca thêm sau không còn', $a->ma === 404);
kiem('TC-24 nhật ký phục hồi', (bool)gia_tri("SELECT 1 FROM audit_log WHERE hanh_dong='RESTORE'") && count($a->get('system/backups')['ds']) === 2);

$r = $a->post('staff', ['ma_can_bo' => 'MA90', 'ho_ten' => 'Lý Thử Tên']);
$t = dan($a, 'Lý Thử Tên (MA90) xin hủy ca 2 ngày 24/12/2026 cuối kỳ hệ chương trình khác');
kiem('Ghi cả tên lẫn mã chỉ tính là một người', $t['noi_dung'][0]['can_bo_id'] === $r['id'] && !str_contains(json($t['noi_dung'][0]['can_soat']), 'nhiều người'), $t['noi_dung'][0]);
foreach (['MA91' => 'Vũ Thu Hà', 'MA92' => 'Trần Thị Đa'] as $ma => $ten) {
    $r = $a->post('staff', ['ma_can_bo' => $ma, 'ho_ten' => " $ten\u{A0}"]);
    kiem("Giữ nguyên chữ có dấu ở cuối tên $ten", ($r['ho_ten'] ?? '') === $ten, $a->tho);
}
$r = $a->post('inbox/parse', ['noi_dung' => 'Họp khoa ngày 24/12/2026 lúc 9h với cô Hà • Xem lại phòng máy ở tầng ba nhà â']);
kiem('Tin kết thúc bằng chữ có dấu đọc được', $a->ma < 400, $a->tho);
tong_ket();
