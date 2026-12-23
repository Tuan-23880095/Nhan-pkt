<?php
// Tài khoản cán bộ: đăng ký bằng email trường, xác nhận bằng mã gửi qua thư, quản lý duyệt (UC-17, BR-21).
declare(strict_types=1);

const MA_PHUT = 10;          // mã có hiệu lực
const MA_SAI_TOI_DA = 5;     // số lần nhập sai trước khi mã mất hiệu lực
const MA_CACH_GIAY = 60;     // khoảng cách giữa hai lần xin mã của một email
const MA_EMAIL_GIO = 5;      // số mã tối đa mỗi giờ cho một email
const MA_IP_GIO = 40;        // số mã tối đa mỗi giờ cho một địa chỉ mạng
const VE_PHUT = 30;          // thời gian đặt mật khẩu sau khi nhập đúng mã

function duoi_email(): string
{
    return (string)cau_hinh('duoi_email', 'hcmus.edu.vn');
}
function email_hop_le(mixed $s): string
{
    $s = is_string($s) ? mb_strtolower(trim($s)) : '';
    if (strlen($s) > 150 || !preg_match('/^[a-z0-9](?:[a-z0-9._-]*[a-z0-9])?@' . preg_quote(duoi_email(), '/') . '$/D', $s)) {
        throw new Loi('EMAIL', 'Hãy dùng email có đuôi @' . duoi_email() . '.');
    }
    return $s;
}
function mot_gio_truoc(): string
{
    return bay_gio()->modify('-1 hour')->format('Y-m-d H:i:s');
}
/** Bước 1: gửi mã 6 số. Câu trả lời không cho biết email đã có tài khoản hay chưa. */
function xin_ma(array $d): array
{
    $email = email_hop_le($d['email'] ?? null);
    if (!co_thu()) {
        throw new Loi('CHUA_CO_THU', 'Trang chưa được cấu hình hộp thư gửi mã. Hãy liên hệ người quản lý.', 503);
    }
    $het = new Loi('HET_HAN_MUC', 'Hôm nay hệ thống đã gửi hết số thư cho phép. Hãy thử lại sau vài giờ.', 429);
    $m = han_muc_thu();
    if ($m['da_gui'] >= $m['toi_da']) {
        throw $het;
    }
    $ma = sprintf('%06d', random_int(0, 999999));
    giao_dich(function () use ($email, $ma) {
        truy_van('INSERT IGNORE INTO ma_xac_nhan (email, gio_dau, gui_luc) VALUES (?,?,?)', [$email, nay(), '2000-01-01 00:00:00']);
        $c = mot('SELECT * FROM ma_xac_nhan WHERE email=? FOR UPDATE', [$email]);
        $cho = strtotime($c['gui_luc']) + MA_CACH_GIAY - bay_gio()->getTimestamp();
        if ($cho > 0) {
            throw new Loi('CHO', "Vừa gửi mã. Hãy đợi $cho giây rồi thử lại.", 429);
        }
        $moi_gio = $c['gio_dau'] < mot_gio_truoc();
        $ip = gia_tri("SELECT COUNT(*) FROM nhat_ky_thao_tac WHERE hanh_dong='POST auth/email-code' AND ip=? AND ket_qua='OK' AND luc>?", [dia_chi_ip(), mot_gio_truoc()]);
        if (!$moi_gio && $c['so_lan_gui'] >= MA_EMAIL_GIO || $ip >= MA_IP_GIO) {
            throw new Loi('QUA_NHIEU', 'Đã xin mã quá nhiều lần. Hãy thử lại sau một giờ.', 429);
        }
        truy_van('UPDATE ma_xac_nhan SET ma_bam=?, het_han=?, so_lan_sai=0, ve_bam=NULL, ve_het_han=NULL, gui_luc=?, so_lan_gui=?, gio_dau=? WHERE email=?',
            [password_hash($ma, PASSWORD_DEFAULT), bay_gio()->modify('+' . MA_PHUT . ' minutes')->format('Y-m-d H:i:s'), nay(), $moi_gio ? 1 : $c['so_lan_gui'] + 1, $moi_gio ? nay() : $c['gio_dau'], $email]);
    });
    $loi = gui_thu($email, 'Mã xác nhận của trang ca thi', "Mã xác nhận của bạn là: $ma\n\nMã có hiệu lực " . MA_PHUT . " phút. Không đưa mã này cho người khác.\nNếu bạn không yêu cầu mã, hãy bỏ qua thư này.");
    if ($loi) {
        truy_van('UPDATE ma_xac_nhan SET ma_bam=NULL, gui_luc=? WHERE email=?', ['2000-01-01 00:00:00', $email]);
        error_log("nhan-kt thu: $loi");
        if ($loi === HET_HAN_MUC) {
            throw $het;
        }
        throw new Loi('THU', 'Chưa gửi được thư. Hãy thử lại sau ít phút.', 502);
    }
    return ['email' => $email, 'phut' => MA_PHUT];
}
/** Bước 2: nhập mã. Đúng thì nhận một vé dùng một lần để đặt mật khẩu. */
function kiem_ma(array $d): array
{
    $email = email_hop_le($d['email'] ?? null);
    $ma = preg_replace('/\s+/', '', is_string($d['ma'] ?? null) ? $d['ma'] : '');
    // Lần nhập sai phải được lưu lại, nên lỗi chỉ ném ra sau khi giao dịch đã ghi xong.
    $ve = giao_dich(function () use ($email, $ma) {
        $c = mot('SELECT * FROM ma_xac_nhan WHERE email=? FOR UPDATE', [$email]);
        if (!$c || !$c['ma_bam'] || $c['het_han'] <= nay() || $c['so_lan_sai'] >= MA_SAI_TOI_DA) {
            return null;
        }
        if (!password_verify($ma, $c['ma_bam'])) {
            truy_van('UPDATE ma_xac_nhan SET so_lan_sai=so_lan_sai+1 WHERE email=?', [$email]);
            return MA_SAI_TOI_DA - $c['so_lan_sai'] - 1;
        }
        $ve = bin2hex(random_bytes(24));
        truy_van('UPDATE ma_xac_nhan SET ma_bam=NULL, ve_bam=?, ve_het_han=? WHERE email=?', [hash('sha256', $ve), bay_gio()->modify('+' . VE_PHUT . ' minutes')->format('Y-m-d H:i:s'), $email]);
        return $ve;
    });
    if ($ve === null || $ve === 0) {
        throw new Loi('MA_HET', 'Mã đã hết hiệu lực. Hãy xin mã mới.', 422);
    }
    if (is_int($ve)) {
        throw new Loi('MA_SAI', "Mã không đúng. Còn $ve lần thử.", 422);
    }
    $u = mot("SELECT trang_thai FROM nguoi_dung WHERE ten_dang_nhap=? AND vai_tro='CAN_BO'", [$email]);
    $cb = mot('SELECT ho_ten FROM can_bo WHERE email=? AND trang_thai_hoat_dong=1', [$email]);
    return ['ve' => $ve, 'da_co' => $u && $u['trang_thai'] !== 'TU_CHOI', 'ho_ten' => $cb['ho_ten'] ?? null];
}
/**
 * Bước 3: đặt mật khẩu. Email đã có tài khoản thì là đặt lại mật khẩu.
 * Tài khoản mới: email trùng với email quản lý đã ghi trong danh mục thì dùng được ngay, còn lại chờ quản lý gắn với đúng cán bộ.
 */
function hoan_tat_tai_khoan(array $d): array
{
    $bam = kiem_mat_khau_moi($d['mat_khau_moi'] ?? null);
    $email = email_hop_le($d['email'] ?? null);
    return giao_dich(function () use ($d, $bam, $email) {
        $c = mot('SELECT * FROM ma_xac_nhan WHERE email=? AND ve_bam=? AND ve_het_han>? FOR UPDATE', [$email, hash('sha256', is_string($d['ve'] ?? null) ? $d['ve'] : ''), nay()])
            ?? throw new Loi('VE', 'Phiên xác nhận email đã hết hạn. Hãy xin mã mới.', 403);
        $u = mot('SELECT * FROM nguoi_dung WHERE ten_dang_nhap=? FOR UPDATE', [$email]);
        if ($u && ($u['vai_tro'] !== 'CAN_BO' || $u['trang_thai'] === 'KHOA')) {
            throw new Loi('DANG_KHOA', 'Tài khoản này đang khóa. Hãy liên hệ người quản lý.', 403);
        }
        truy_van('UPDATE ma_xac_nhan SET ve_bam=NULL, ve_het_han=NULL WHERE email=?', [$c['email']]);
        $moi = ['mat_khau_bam' => $bam, 'so_lan_sai' => 0, 'khoa_den' => null];
        if ($u && $u['trang_thai'] !== 'TU_CHOI') {
            sua('nguoi_dung', $u['id'], $moi);
            truy_van('DELETE FROM phien WHERE nguoi_dung_id=?', [$u['id']]);
            nguoi_dung_id($u['id']);
            ghi_log('nguoi_dung', $u['id'], 'UPDATE', null, ['email' => $email], 'Đặt lại mật khẩu bằng mã gửi qua email');
            $tt = $u['trang_thai'];
        } else {
            $khop = mot('SELECT id, ma_can_bo, ho_ten FROM can_bo b WHERE email=? AND trang_thai_hoat_dong=1 AND NOT EXISTS (SELECT 1 FROM nguoi_dung n WHERE n.can_bo_id=b.id)', [$email]);
            $khai = $khop ? ['khai_ma_can_bo' => $khop['ma_can_bo'], 'ho_ten' => $khop['ho_ten']]
                : ['khai_ma_can_bo' => ma_can_bo_hop_le($d['ma_can_bo'] ?? null), 'ho_ten' => chu($d['ho_ten'] ?? null, 150) ?? throw new Loi('HO_TEN', 'Cần nhập họ tên.')];
            $tt = $khop ? 'HOAT_DONG' : 'CHO_DUYET';
            $moi += $khai + ['trang_thai' => $tt, 'can_bo_id' => $khop['id'] ?? null];
            $id = $u['id'] ?? uuid();
            $u ? sua('nguoi_dung', $id, $moi) : chen('nguoi_dung', ['id' => $id, 'ten_dang_nhap' => $email, 'vai_tro' => 'CAN_BO', 'created_at' => nay()] + $moi);
            nguoi_dung_id($id);
            ghi_log('nguoi_dung', $id, $u ? 'UPDATE' : 'INSERT', null, ['email' => $email, 'trang_thai' => $tt] + $khai, 'Cán bộ đăng ký tài khoản');
            tao_thong_bao('TAI_KHOAN', "{$khai['ho_ten']} (khai mã {$khai['khai_ma_can_bo']}) đăng ký tài khoản bằng $email" . ($khop ? '. Email có trong danh mục nên tài khoản dùng được ngay' : ', cần xác nhận đúng người'), null, $id);
        }
        if ($tt === 'HOAT_DONG') {
            tao_phien(nguoi_dung_id());
        }
        return ['trang_thai' => $tt];
    });
}

// ---------- Phần của quản lý ----------

function ds_tai_khoan(): array
{
    return tat_ca("SELECT u.id, u.ten_dang_nhap email, u.ho_ten, u.khai_ma_can_bo, u.trang_thai, u.can_bo_id, u.lan_dang_nhap_cuoi, u.created_at, b.ma_can_bo, b.ho_ten ten_can_bo, b.trang_thai_hoat_dong,
        (SELECT id FROM can_bo k WHERE k.ma_can_bo=u.khai_ma_can_bo) goi_y_id
        FROM nguoi_dung u LEFT JOIN can_bo b ON b.id=u.can_bo_id WHERE u.vai_tro='CAN_BO' ORDER BY u.trang_thai<>'CHO_DUYET', u.ho_ten");
}
function khoa_hang_tai_khoan(string $id): array
{
    return mot("SELECT * FROM nguoi_dung WHERE id=? AND vai_tro='CAN_BO' FOR UPDATE", [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy tài khoản cán bộ.', 404);
}
/** Gắn tài khoản với một cán bộ trong danh mục, ghi email vào danh mục và báo thư cho cán bộ. */
function duyet_tai_khoan(string $id, array $d): array
{
    giao_dich(function () use ($id, $d) {
        $u = khoa_hang_tai_khoan($id);
        if ($u['trang_thai'] !== 'CHO_DUYET') {
            throw new Loi('DA_XONG', 'Tài khoản này không còn chờ duyệt.', 409);
        }
        $cb = mot('SELECT * FROM can_bo WHERE id=? FOR UPDATE', [chu($d['can_bo_id'] ?? null, 36) ?? '']) ?? throw new Loi('CAN_BO', 'Cần chọn cán bộ trong danh mục.');
        if (!$cb['trang_thai_hoat_dong']) {
            throw new Loi('CAN_BO_NGHI', "{$cb['ho_ten']} đang ngừng hoạt động trong danh mục.");
        }
        $cu = mot('SELECT id, ten_dang_nhap, trang_thai FROM nguoi_dung WHERE can_bo_id=?', [$cb['id']]);
        if ($cu && $cu['trang_thai'] !== 'KHOA') {
            throw new Loi('DA_CO', "{$cb['ho_ten']} đã có tài khoản {$cu['ten_dang_nhap']}. Khóa tài khoản đó trước nếu muốn thay.", 409);
        }
        if ($cu) {
            sua('nguoi_dung', $cu['id'], ['can_bo_id' => null]);
        }
        $trung = mot('SELECT ho_ten FROM can_bo WHERE email=? AND id<>?', [$u['ten_dang_nhap'], $cb['id']]);
        if ($trung) {
            throw new Loi('TRUNG_EMAIL', "Email này đang ghi cho {$trung['ho_ten']} trong danh mục.", 409);
        }
        if ($cb['email'] !== $u['ten_dang_nhap']) {
            sua('can_bo', $cb['id'], ['email' => $u['ten_dang_nhap']]);
            ghi_log('can_bo', $cb['id'], 'UPDATE', $cb, ['email' => $u['ten_dang_nhap']] + $cb, 'Email đã xác nhận khi duyệt tài khoản');
        }
        sua('nguoi_dung', $id, ['trang_thai' => 'HOAT_DONG', 'can_bo_id' => $cb['id'], 'ho_ten' => $cb['ho_ten']]);
        ghi_log('nguoi_dung', $id, 'UPDATE', ['trang_thai' => $u['trang_thai']], ['trang_thai' => 'HOAT_DONG', 'can_bo' => $cb['ma_can_bo']], 'Duyệt tài khoản cán bộ');
        $tb = tich_thong_bao('tai_khoan_id', $id);
        xep_thu($u['ten_dang_nhap'], 'Tài khoản xem lịch coi thi đã được chấp nhận', "Chào {$cb['ho_ten']},\n\nTài khoản của bạn đã được chấp nhận. Bạn đăng nhập bằng email này tại:\n" . dia_chi_trang_can_bo(), $tb[0] ?? null);
    });
    return ds_tai_khoan();
}
/** Khóa, mở lại hoặc từ chối. Khóa và từ chối đều đóng mọi phiên đang mở. */
function doi_trang_thai_tai_khoan(string $id, array $d): array
{
    $tt = trong_ds($d['trang_thai'] ?? null, ['KHOA' => 1, 'HOAT_DONG' => 1, 'TU_CHOI' => 1], 'Trạng thái tài khoản');
    $ly_do = can_ly_do($d['ly_do'] ?? null);
    giao_dich(function () use ($id, $tt, $ly_do) {
        $u = khoa_hang_tai_khoan($id);
        if ($tt !== (['CHO_DUYET' => 'TU_CHOI', 'HOAT_DONG' => 'KHOA', 'KHOA' => 'HOAT_DONG'][$u['trang_thai']] ?? null)) {
            throw new Loi('TRANG_THAI', 'Không chuyển được tài khoản sang trạng thái này.', 409);
        }
        if ($tt === 'HOAT_DONG' && !$u['can_bo_id']) {
            throw new Loi('MAT_LIEN_KET', 'Cán bộ này đã dùng tài khoản khác nên không mở lại được.', 409);
        }
        sua('nguoi_dung', $id, ['trang_thai' => $tt]);
        truy_van('DELETE FROM phien WHERE nguoi_dung_id=?', [$id]);
        ghi_log('nguoi_dung', $id, 'UPDATE', ['trang_thai' => $u['trang_thai']], ['trang_thai' => $tt], $ly_do);
        if ($u['trang_thai'] === 'CHO_DUYET') {
            tich_thong_bao('tai_khoan_id', $id);
        }
    });
    return ds_tai_khoan();
}
function dia_chi_trang_can_bo(): string
{
    return rtrim((string)cau_hinh('ten_mien', 'https://hopviec.diemdanhsv.com'), '/') . duong_dan_goc() . 'can-bo';
}
