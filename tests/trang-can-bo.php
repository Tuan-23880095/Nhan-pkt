<?php
// Kiểm thử phân quyền, trang cán bộ, thông báo, thư và nhãn ca (TC-35, 37, 39–41, 43–48). Dữ liệu đều là giả.
declare(strict_types=1);
require __DIR__ . '/ho-tro.php';

gio('2026-12-21 10:00:00'); // thứ Hai
$a = lam_moi();
$cb = ['CB01' => them_cb($a, 'CB01', 'Nguyễn Văn An', 'an@hcmus.edu.vn'), 'CB02' => them_cb($a, 'CB02', 'Trần Thị Bình'), 'CB03' => them_cb($a, 'CB03', 'Lê Văn Cường', 'cuong@hcmus.edu.vn')];
$nhap = function (string $dot, string $he, array $ds) use ($a) {
    $l = nhap_lich_thu($a, $dot, 'CUOI_KY', $he, $ds);
    $a->post("imports/{$l['id']}/confirm");
    return $l;
};
$nhap('THU-CK1', 'CT_KHAC', [['TOAN', 'A', '25/12/2026', '2', '9g55', "90'"], ['LY', 'A', '24/12/2026', '1', '7g45', "90'"], ['SU', 'A', '20/12/2026', '1', '7g45', "90'"]]);
$nhap('THU-DT1', 'CHINH_QUY', [['DT1', 'A', '25/12/2026', '2', '10g30', "90'"], ['DT2', 'A', '28/12/2026', '3', '13g30', "90'"]]);
$giao = fn($m, $ngay, $ca, $he) => $a->post('assignments', ['can_bo_id' => $cb[$m], 'ngay_thi' => $ngay, 'ca_thi_ma' => $ca, 'he' => $he, 'loai_ky_thi' => 'CUOI_KY']);

// ---------- Đăng ký tài khoản ----------
$k = new Khach();
foreach (['a@gmail.com', 'a@hcmus.edu.vn.evil.com', "a@hcmus.edu.vn\nBcc: x@y.z", 'a b@hcmus.edu.vn', 'a@sub.hcmus.edu.vn'] as $e) {
    $k->post('auth/email-code', ['email' => $e]);
    kiem('TC-39 email sai đuôi bị chặn', $k->ma === 422, $e);
}
$k->post('auth/email-code', ['email' => 'an@hcmus.edu.vn']);
kiem('Gửi mã', $k->ma === 200, $k->tho);
$k->post('auth/email-code', ['email' => 'an@hcmus.edu.vn']);
kiem('Xin mã lại ngay thì phải đợi', $k->ma === 429);
$ma = ma_trong_thu('an@hcmus.edu.vn');
kiem('API không trả mã ra ngoài', !str_contains($k->tho, $ma));
$sai = $ma === '000000' ? '111111' : '000000';
for ($i = 0; $i < 5; $i++) {
    $r = $k->post('auth/verify-email', ['email' => 'an@hcmus.edu.vn', 'ma' => $sai]);
}
$k->post('auth/verify-email', ['email' => 'an@hcmus.edu.vn', 'ma' => $ma]);
kiem('Sai 5 lần thì mã đúng cũng hết hiệu lực', $k->ma === 422 && $r['ma'] === 'MA_HET', $r);
gio('2026-12-21 10:02:00');
$k->post('auth/email-code', ['email' => 'an@hcmus.edu.vn']);
$ma = ma_trong_thu('an@hcmus.edu.vn');
gio('2026-12-21 10:13:00');
$k->post('auth/verify-email', ['email' => 'an@hcmus.edu.vn', 'ma' => $ma]);
kiem('Mã hết hạn sau 10 phút', $k->ma === 422);
$k->post('auth/complete', ['email' => 'an@hcmus.edu.vn', 've' => 'gia', 'mat_khau_moi' => 'mat-khau-cb-1']);
kiem('Không có vé thì không đặt được mật khẩu', $k->ma === 403);
[$an, $r] = dang_ky('an@hcmus.edu.vn');
kiem('Email có trong danh mục dùng được ngay', $r['trang_thai'] === 'HOAT_DONG' && $an->get('me')['can_bo']['ma_can_bo'] === 'CB01', $r);
[$binh, $r] = dang_ky('binh@hcmus.edu.vn', ['ma_can_bo' => 'CB02', 'ho_ten' => 'Trần Thị Bình']);
$binh->get('me');
kiem('Email lạ phải chờ duyệt', $r['trang_thai'] === 'CHO_DUYET' && $binh->ma === 401, $r);
$binh->post('auth/login', ['ten_dang_nhap' => 'binh@hcmus.edu.vn', 'mat_khau' => 'mat-khau-cb-1']);
kiem('Chưa duyệt thì không đăng nhập được', $binh->ma >= 400);
$tk = array_values(array_filter($a->get('accounts'), fn($t) => $t['trang_thai'] === 'CHO_DUYET'))[0];
$a->post("accounts/{$tk['id']}/approve", ['can_bo_id' => $cb['CB02']]);
kiem('Duyệt tài khoản', $a->ma === 200, $a->tho);
$binh->post('auth/login', ['ten_dang_nhap' => 'binh@hcmus.edu.vn', 'mat_khau' => 'mat-khau-cb-1']);
kiem('Duyệt xong đăng nhập được', $binh->ma === 200, $binh->tho);

// ---------- TC-35 phân quyền ----------
$qly = (function () {
    preg_match_all("#\\['(GET|POST|PUT|DELETE)', '([^']+)'#", explode('function duong_dan_api', file_get_contents(dirname(__DIR__) . '/index.php'))[1], $m, PREG_SET_ORDER);
    return array_filter($m, fn($x) => !str_starts_with($x[2], 'auth/'));
})();
$lot = [];
foreach ($qly as [, $pt, $mau]) {
    $duong = preg_replace('#\([^)]*\)#', $cb['CB02'], $mau);
    $an->goi($pt, $duong);
    if ($an->ma !== 403) {
        $lot[] = "$pt $duong {$an->ma}";
    }
}
kiem('TC-35 cán bộ bị 403 ở cả ' . count($qly) . ' địa chỉ quản lý', count($qly) > 60 && !$lot, $lot);
$a->get('me');
kiem('Quản lý không dùng địa chỉ của cán bộ', $a->ma === 404);

// ---------- TC-43 xem lịch hai hệ ----------
$pc = $giao('CB01', '2026-12-24', '1', 'CT_KHAC');
$giao('CB02', '2026-12-25', '2', 'CHINH_QUY');
$l = $an->get('me/exam-slots');
$nhan = array_column($l['ca'], 'nhan_ca');
kiem('TC-43 thấy đủ ca hai hệ', count($l['ca']) === 5 && in_array('DT-CK-25.12-C2', $nhan, true) && in_array('CT-CK-25.12-C2', $nhan, true), $nhan);
kiem('TC-43 không lộ người coi, giảng viên, số người', !preg_match('/CB02|Bình|giang_day|can_thay|so_nguoi/u', $an->tho), $an->tho);
kiem('TC-43 không lộ email, điện thoại', !str_contains($an->tho, '@'));

// ---------- TC-44, 45 yêu cầu và thông báo ----------
$dk = ['loai' => 'DANG_KY', 'ngay_thi' => '2026-12-25', 'ca_thi_ma' => '2', 'loai_ky_thi' => 'CUOI_KY', 'he' => 'CHINH_QUY', 'ky_hieu_phu' => ''];
gio('2026-12-21 10:15:00');
$y = $an->post('me/requests', $dk + ['can_bo_id' => $cb['CB03']]);
kiem('Đăng ký thêm ca', $an->ma === 200 && $y['trang_thai'] === 'CHO' && $y['nhan_ca'] === 'DT-CK-25.12-C2', $y);
$an->post('me/requests', $dk);
kiem('Không gửi trùng', $an->ma === 409);
kiem('Chưa duyệt thì chưa có ca', count($an->get('me')['phan_cong']) === 1);
$tb = $a->get('notifications');
$m = end($tb['CHO']);
kiem('TC-44 thông báo nằm ở nhóm chờ', $m['loai'] === 'DANG_KY' && str_contains($m['noi_dung'], 'CB01') && str_contains($m['noi_dung'], 'DT-CK-25.12-C2'), $m);
$tb = $a->put("notifications/{$m['id']}", ['da_xem' => true]);
kiem('Tích đã xem không phải là duyệt', in_array($m['id'], array_column($tb['DA_XEM'], 'id'), true) && $an->get('me')['yeu_cau'][0]['trang_thai'] === 'CHO');
$n_thu = count(thu_da_gui());
xac_nhan($a, ['id' => $m['inbox_id']], ['du_lieu' => ['can_bo_id' => $cb['CB03']]]);
kiem('Duyệt đăng ký', $a->ma === 200, $a->tho);
$t = $an->get('me');
kiem('Duyệt đúng người đã gửi', count($t['phan_cong']) === 2 && $t['yeu_cau'][0]['trang_thai'] === 'CHAP_NHAN', $t);
usleep(300000);
$thu = thu_da_gui();
kiem('TC-45 gửi đúng một thư cho đúng người', count($thu) === $n_thu + 1 && end($thu)['den'] === 'an@hcmus.edu.vn' && str_contains(end($thu)['noi_dung'], 'DT-CK-25.12-C2'), end($thu));
kiem('TC-47 thư gửi từ địa chỉ trong cấu hình', end($thu)['tu'] === cau_hinh('thu')['dia_chi']);
$binh->post("me/requests/{$y['id']}/withdraw");
kiem('Không rút được yêu cầu của người khác', $binh->ma === 404);
$binh->post('me/requests', ['loai' => 'HUY_CA', 'phan_cong_id' => $pc['id'], 'ly_do' => 'x']);
kiem('Không xin hủy được ca của người khác', $binh->ma === 404);

// ---------- Hủy ca, giờ hành chính, từ chối ----------
$a->put('settings/office-hours', ['ly_do' => 'Thử', 'khung' => [['thu_trong_tuan' => 1, 'gio_bat_dau' => '07:30', 'gio_ket_thuc' => '16:30']], 'ngay_nghi' => []]);
gio('2026-12-21 20:00:00');
$y = $an->post('me/requests', ['loai' => 'HUY_CA', 'phan_cong_id' => $pc['id'], 'ly_do' => 'Bận việc gia đình']);
kiem('TC-37 hủy ngoài giờ vẫn gửi được và có nhãn', $an->ma === 200 && $y['ngoai_gio'] === true, $y);
$tin = $a->get("inbox/{$y['id']}");
xac_nhan($a, $tin);
kiem('TC-37 admin phải quyết định trước', $a->ma === 422, $a->tho);
$a->post('inbox/confirm', ['id' => $y['id'], 'ma' => 'n1', 'bo_qua' => true]);
kiem('Từ chối phải có lý do', $a->ma === 422);
$n_thu = count(thu_da_gui());
$a->post('inbox/confirm', ['id' => $y['id'], 'ma' => 'n1', 'bo_qua' => true, 'ly_do' => 'Gửi ngoài giờ hành chính']);
$t = $an->get('me')['yeu_cau'][0];
kiem('Từ chối: cán bộ thấy lý do, không gửi thư', $t['trang_thai'] === 'KHONG_NHAN' && $t['phan_hoi'] === 'Gửi ngoài giờ hành chính' && count(thu_da_gui()) === $n_thu, $t);
gio('2026-12-21 10:30:00');
$y = $an->post('me/requests', ['loai' => 'HUY_CA', 'phan_cong_id' => $pc['id'], 'ly_do' => 'Bận việc gia đình']);
$an->post("me/requests/{$y['id']}/withdraw");
kiem('Rút yêu cầu', $an->ma === 200 && $an->get('me')['yeu_cau'][0]['trang_thai'] !== 'CHO');

// ---------- Thư lỗi ----------
touch(cau_hinh('thu_muc') . '/thu-hong');
$y = $an->post('me/requests', ['loai' => 'HUY_CA', 'phan_cong_id' => $pc['id'], 'ly_do' => 'Bận']);
xac_nhan($a, $a->get("inbox/{$y['id']}"));
kiem('Gửi lại sau khi bị từ chối không bị coi là trùng; duyệt vẫn lưu khi thư lỗi', $a->ma === 200, $a->tho);
foreach (['10:40', '11:00', '12:00', '14:00'] as $g) {
    gio("2026-12-21 $g:00");
    passthru('php ' . escapeshellarg(dirname(__DIR__) . '/bin/gui-thu.php') . ' >/dev/null');
}
$loi = array_values(array_filter($a->get('notifications')['CHO'], fn($t) => $t['loai'] === 'THU_LOI'));
kiem('TC-46 thư lỗi 3 lần thì báo admin', count($loi) === 1 && $loi[0]['thu']['trang_thai'] === 'LOI', $loi);
unlink(cau_hinh('thu_muc') . '/thu-hong');
$n_thu = count(thu_da_gui());
$a->post("mails/{$loi[0]['thu']['id']}/resend");
usleep(300000);
kiem('TC-46 gửi lại', $a->ma === 200 && count(thu_da_gui()) === $n_thu + 1, $a->tho);
kiem('TC-46 mục đã xong sau khi gửi lại', !array_filter($a->get('notifications')['CHO'], fn($t) => $t['loai'] === 'THU_LOI'));

// ---------- TC-48 nhãn ca ----------
$t = dan($a, 'CB02 đăng ký CT-CK-25.12-C2');
kiem('TC-48 nhãn trong tin xác định đúng ca, không hỏi hệ', $t['noi_dung'][0]['he'] === 'CT_KHAC' && $t['noi_dung'][0]['ngay_thi'] === '2026-12-25' && !str_contains(json($t['noi_dung'][0]['loi']), 'chọn đúng ca'), $t['noi_dung'][0]);
kiem('TC-48 trích nguyên văn', str_contains($t['noi_dung'][0]['trich'], 'CT-CK-25.12-C2'), $t['noi_dung'][0]['trich']);
$t = dan($a, 'CB03 đăng ký dt-ck-25.12-c2');
kiem('TC-48 nhãn chữ thường', $t['trang_thai_thong_tin'] === 'MOI_TIEP_NHAN' && $t['noi_dung'][0]['he'] === 'CHINH_QUY', $t);
$t = dan($a, 'CB03 đăng ký DT-CK-27.12-C2');
kiem('TC-48 nhãn không có trong lịch thì chờ xác minh', $t['trang_thai_thong_tin'] === 'CHO_XAC_MINH', $t);
$t = dan($a, 'CB03 đăng ký CT-CK-24.12-C1, DT-CK-28.12-C3');
kiem('TC-48 hai nhãn trong một tin', array_map(fn($n) => [$n['he'], $n['ngay_thi'], $n['ca_thi_ma']], $t['noi_dung']) === [['CT_KHAC', '2026-12-24', '1'], ['CHINH_QUY', '2026-12-28', '3']], $t['noi_dung']);
$t = dan($a, 'CB02 đổi từ DT-CK-25.12-C2 sang DT-CK-28.12-C3');
kiem('TC-48 đổi ca bằng nhãn', $t['noi_dung'][0]['den_ngay'] === '2026-12-28' && $t['noi_dung'][0]['den_ca'] === '3' && !$t['noi_dung'][0]['loi'], $t['noi_dung'][0]);
$r = $a->get('search?q=dt-ck-25.12');
kiem('TC-48 tìm theo một phần nhãn', $r['tong'] === 2 && array_column($r['ca'], 'nhan_ca') === ['DT-CK-25.12-C2'] && !array_filter($r['ds'], fn($x) => $x['nhan_ca'] !== 'DT-CK-25.12-C2'), $r);
$l = nhap_lich_thu($a, 'THU-DT2', 'CUOI_KY', 'CHINH_QUY', [['ANH', 'A', '25/12/2026', '2', '10g30', "90'"]]);
kiem('TC-48 đợt trùng nhãn bị chặn', $l['xem_truoc']['xac_nhan_duoc'] === false && str_contains((string)$l['xem_truoc']['tong']['trung_nhan'], 'DT-CK-25.12-C2'), $l['xem_truoc']['tong']);
$l = $a->put("imports/{$l['id']}", ['dot' => ['ky_hieu_phu' => 'b'] + $l['dot']]);
kiem('TC-48 có ký hiệu phụ thì nhập được', $l['xem_truoc']['xac_nhan_duoc'] ?? false, $l);
$a->post("imports/{$l['id']}/confirm");
$tl = array_column($a->get('timeline?tu=2026-12-25&den=2026-12-25')['ca'], null, 'nhan_ca');
kiem('TC-48 hai đợt là hai ca riêng', isset($tl['DT-CK-25.12-C2'], $tl['DT-CK-25.12-C2-B'], $tl['CT-CK-25.12-C2']) && count($tl['DT-CK-25.12-C2']['nguoi']) === 2 && !$tl['DT-CK-25.12-C2-B']['nguoi'], array_keys($tl));
$t = dan($a, 'CB03 đăng ký DT-CK-25.12-C2-B');
$r = xac_nhan($a, $t);
kiem('TC-48 đăng ký bằng nhãn có ký hiệu phụ', $a->ma === 200 && str_contains($r['ket_qua']['tom_tat'], 'DT-CK-25.12-C2-B'), $r);
$dot = array_values(array_filter($a->get('exam-periods'), fn($d) => $d['ma_dot'] === 'THU-DT2'))[0];
$a->put("exam-periods/{$dot['id']}", ['ky_hieu_phu' => null, 'ly_do' => 'x'] + $dot);
kiem('TC-48 không bỏ được ký hiệu phụ khi còn trùng', $a->ma === 409, $a->tho);
$lop = $a->get('exam-schedules?tu=2026-12-28&den=2026-12-28')[0];
$a->put("exam-schedules/{$lop['id']}", ['ngay_thi' => '2026-12-29', 'ly_do' => 'Dời ngày']);
$nk = $a->get('activity-log?q=DT-CK-28.12-C3');
kiem('TC-48 nhật ký tìm được theo nhãn cũ', (bool)array_filter($nk, fn($x) => str_contains((string)$x['doi_tuong'], 'DT-CK-28.12-C3, DT-CK-29.12-C3')), $nk);

// ---------- Nhật ký, khóa tài khoản ----------
$nk = json($a->get('activity-log'));
kiem('Nhật ký có trình duyệt, không có mật khẩu và mã', str_contains($nk, 'KiemThu/1.0') && !str_contains($nk, 'mat-khau') && !preg_match('/"\d{6}"/', $nk));
$tk = array_values(array_filter($a->get('accounts'), fn($t) => $t['email'] === 'binh@hcmus.edu.vn'))[0];
$a->put("accounts/{$tk['id']}/status", ['trang_thai' => 'KHOA', 'ly_do' => 'Thử']);
$binh->get('me');
kiem('Khóa tài khoản thì phiên đang mở bị đóng', $binh->ma === 401);
$a->get('accounts');
kiem('Danh sách tài khoản không có mật khẩu băm', !str_contains($a->tho, 'mat_khau') && !str_contains($a->tho, '$2y$'));

// ---------- TC-49 hạn mức thư ----------
$xin = function (string $email): Khach {
    $k = new Khach();
    $k->post('auth/email-code', ['email' => $email]);
    return $k;
};
$den = function (int $n) {
    for ($i = han_muc_thu()['da_gui']; $i < $n; $i++) {
        chen('nhat_ky_thao_tac', ['luc' => nay(), 'hanh_dong' => 'Gửi thư: thử', 'ket_qua' => 'OK', 'ip' => '', 'trinh_duyet' => '']);
    }
};
gio('2027-02-01 09:00:00');
$a = new Khach();
$a->post('auth/login', ['ten_dang_nhap' => 'quanly', 'mat_khau' => 'mat-khau-thu-1']);
$den(79);
kiem('TC-49 79 thư chưa cảnh báo', !$a->get('dashboard/metrics')['han_muc_thu']['sap_het']);
$xin('h1@hcmus.edu.vn');
kiem('TC-49 80 thư thì cảnh báo', $a->get('dashboard/metrics')['han_muc_thu'] === ['da_gui' => 80, 'toi_da' => 100, 'sap_het' => true], $a->tho);
$den(99);
xep_thu('cho@hcmus.edu.vn', 'Thư chờ hạn mức', 'x');
gui_thu_cho();
$t = fn() => mot("SELECT trang_thai, so_lan FROM thu_cho_gui WHERE den='cho@hcmus.edu.vn'");
kiem('TC-49 gần hết thì thư báo nằm chờ, không tính lỗi', $t() == ['trang_thai' => 'CHO', 'so_lan' => 0], $t());
kiem('TC-49 mã vẫn gửi được ở thư thứ 100', $xin('h2@hcmus.edu.vn')->ma === 200);
$k = $xin('h3@hcmus.edu.vn');
kiem('TC-49 hết hạn mức thì báo thử lại sau', $k->ma === 429 && str_contains($k->tho, 'HET_HAN_MUC') && !ma_trong_thu('h3@hcmus.edu.vn'), $k->tho);
gio('2027-02-02 09:01:00');
gui_thu_cho();
gui_thu_cho();
kiem('TC-49 hôm sau thư chờ được gửi đúng một lần', $t()['trang_thai'] === 'DA_GUI' && count(array_filter(thu_da_gui(), fn($x) => $x['den'] === 'cho@hcmus.edu.vn')) === 1);
tong_ket();
