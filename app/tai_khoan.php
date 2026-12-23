<?php
// Tài khoản cán bộ: vào bằng email trường và mã gửi qua thư, tự nhận diện theo danh mục, còn vướng thì quản lý xác nhận (UC-17, BR-21).
declare(strict_types=1);

const MA_PHUT = 10;          // mã có hiệu lực
// Mã chỉ có 4 số nên số lần thử được giữ rất thấp, tính cho từng mã, từng email và từng địa chỉ mạng.
const MA_SAI_TOI_DA = 3;     // số lần nhập sai trước khi mã mất hiệu lực
const MA_SAI_NGAY = 10;      // số lần nhập sai tối đa trong 24 giờ cho một email
const MA_IP_SAI_GIO = 30;    // số lần nhập sai tối đa mỗi giờ cho một địa chỉ mạng
const MA_CACH_GIAY = 60;     // khoảng cách giữa hai lần xin mã của một email
const MA_EMAIL_GIO = 5;      // số mã tối đa mỗi giờ cho một email
const MA_IP_GIO = 40;        // số mã tối đa mỗi giờ cho một địa chỉ mạng
const MA_IP_NGAY = 60;       // số mã tối đa trong 24 giờ cho một địa chỉ mạng, để một nơi không dùng hết hạn mức thư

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
function mot_ngay_truoc(): string
{
    return bay_gio()->modify('-24 hours')->format('Y-m-d H:i:s');
}
/** Bước 1: gửi mã 4 số. Câu trả lời không cho biết email đã có tài khoản hay chưa. */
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
    $ma = sprintf('%04d', random_int(0, 9999));
    giao_dich(function () use ($email, $ma) {
        truy_van('INSERT IGNORE INTO ma_xac_nhan (email, gio_dau, gui_luc) VALUES (?,?,?)', [$email, nay(), '2000-01-01 00:00:00']);
        $c = mot('SELECT * FROM ma_xac_nhan WHERE email=? FOR UPDATE', [$email]);
        $cho = strtotime($c['gui_luc']) + MA_CACH_GIAY - bay_gio()->getTimestamp();
        if ($cho > 0) {
            throw new Loi('CHO', "Vừa gửi mã. Hãy đợi $cho giây rồi thử lại.", 429);
        }
        $moi_gio = $c['gio_dau'] < mot_gio_truoc();
        $ip = fn($tu) => gia_tri("SELECT COUNT(*) FROM nhat_ky_thao_tac WHERE hanh_dong='POST auth/email-code' AND ip=? AND ket_qua='OK' AND luc>?", [dia_chi_ip(), $tu]);
        if (!$moi_gio && $c['so_lan_gui'] >= MA_EMAIL_GIO || $ip(mot_gio_truoc()) >= MA_IP_GIO || $ip(mot_ngay_truoc()) >= MA_IP_NGAY) {
            throw new Loi('QUA_NHIEU', 'Đã xin mã quá nhiều lần. Hãy thử lại sau.', 429);
        }
        if ($c['sai_ngay'] >= MA_SAI_NGAY && $c['sai_tu'] > mot_ngay_truoc()) {
            throw new Loi('QUA_NHIEU', 'Email này đã nhập sai mã quá nhiều lần. Hãy thử lại vào ngày mai hoặc liên hệ người quản lý.', 429);
        }
        truy_van('UPDATE ma_xac_nhan SET ma_bam=?, het_han=?, so_lan_sai=0, gui_luc=?, so_lan_gui=?, gio_dau=? WHERE email=?',
            [password_hash($ma, PASSWORD_DEFAULT), bay_gio()->modify('+' . MA_PHUT . ' minutes')->format('Y-m-d H:i:s'), nay(), $moi_gio ? 1 : $c['so_lan_gui'] + 1, $moi_gio ? nay() : $c['gio_dau'], $email]);
    });
    $loi = gui_thu($email, 'Mã vào trang lịch coi thi', "Mã của bạn là: $ma\n\nMã có hiệu lực " . MA_PHUT . " phút. Không đưa mã này cho người khác.\nNếu bạn không yêu cầu mã, hãy bỏ qua thư này.");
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
/**
 * Bước 2: nhập đúng mã là vào thẳng, không có mật khẩu.
 * Email có trong danh mục thì nhận ra cán bộ ngay. Email lạ vẫn vào xem được lịch, và khai mã cán bộ khi đăng ký ca đầu tiên.
 */
function kiem_ma(array $d): array
{
    $email = email_hop_le($d['email'] ?? null);
    $ma = preg_replace('/\s+/', '', is_string($d['ma'] ?? null) ? $d['ma'] : '');
    if (gia_tri("SELECT COUNT(*) FROM nhat_ky_thao_tac WHERE hanh_dong='POST auth/verify-email' AND ip=? AND ket_qua='MA_SAI' AND luc>?", [dia_chi_ip(), mot_gio_truoc()]) >= MA_IP_SAI_GIO) {
        throw new Loi('QUA_NHIEU', 'Nhập sai mã quá nhiều lần. Hãy thử lại sau một giờ.', 429);
    }
    // Lần nhập sai phải được lưu lại, nên lỗi chỉ ném ra sau khi giao dịch đã ghi xong.
    $con = giao_dich(function () use ($email, $ma) {
        $c = mot('SELECT * FROM ma_xac_nhan WHERE email=? FOR UPDATE', [$email]);
        if (!$c || !$c['ma_bam'] || $c['het_han'] <= nay() || $c['so_lan_sai'] >= MA_SAI_TOI_DA) {
            return 0;
        }
        if (!password_verify($ma, $c['ma_bam'])) {
            $moi_ngay = !$c['sai_tu'] || $c['sai_tu'] < mot_ngay_truoc();
            truy_van('UPDATE ma_xac_nhan SET so_lan_sai=so_lan_sai+1, sai_ngay=?, sai_tu=? WHERE email=?', [$moi_ngay ? 1 : $c['sai_ngay'] + 1, $moi_ngay ? nay() : $c['sai_tu'], $email]);
            return MA_SAI_TOI_DA - $c['so_lan_sai'] - 1;
        }
        truy_van('UPDATE ma_xac_nhan SET ma_bam=NULL, sai_ngay=0, sai_tu=NULL WHERE email=?', [$email]);
        vao_bang_email($email);
        return null;
    });
    if ($con !== null) {
        throw new Loi('MA_SAI', $con ? "Mã không đúng. Còn $con lần thử." : 'Mã không đúng hoặc đã hết hiệu lực. Hãy gửi lại mã mới.', 422);
    }
    return ['ok' => true];
}
/** Mở phiên cho một email đã xác nhận; lần đầu thì tạo tài khoản. */
function vao_bang_email(string $email): void
{
    $u = mot('SELECT * FROM nguoi_dung WHERE ten_dang_nhap=? FOR UPDATE', [$email]);
    if ($u && ($u['vai_tro'] !== 'CAN_BO' || $u['trang_thai'] === 'KHOA')) {
        throw new Loi('DANG_KHOA', 'Email này không dùng được trên trang cán bộ. Hãy liên hệ người quản lý.', 403);
    }
    if (!$u) {
        $u = ['id' => uuid(), 'ten_dang_nhap' => $email, 'mat_khau_bam' => '!', 'ho_ten' => $email, 'vai_tro' => 'CAN_BO', 'trang_thai' => 'CHO_DUYET', 'can_bo_id' => null, 'created_at' => nay()];
        chen('nguoi_dung', $u);
        nguoi_dung_id($u['id']);
        ghi_log('nguoi_dung', $u['id'], 'INSERT', null, ['email' => $email], 'Cán bộ vào lần đầu bằng mã gửi qua email');
    }
    nguoi_dung_id($u['id']);
    if ($u['trang_thai'] === 'TU_CHOI') {
        sua('nguoi_dung', $u['id'], ['trang_thai' => 'CHO_DUYET', 'khai_ma_can_bo' => null, 'khai_so_dien_thoai' => null]);
        $u['trang_thai'] = 'CHO_DUYET';
    }
    if ($u['trang_thai'] === 'CHO_DUYET') {
        $cb = mot('SELECT * FROM can_bo b WHERE email=? AND trang_thai_hoat_dong=1 AND NOT EXISTS (SELECT 1 FROM nguoi_dung n WHERE n.can_bo_id=b.id) FOR UPDATE', [$email]);
        if ($cb) {
            gan_tai_khoan($u, $cb, 'Email có trong danh mục cán bộ');
        }
    } elseif (!gia_tri('SELECT trang_thai_hoat_dong FROM can_bo WHERE id=?', [$u['can_bo_id']])) {
        throw new Loi('NGUNG', 'Cán bộ này đang ngừng hoạt động trong danh mục. Hãy liên hệ người quản lý.', 403);
    }
    sua('nguoi_dung', $u['id'], ['lan_dang_nhap_cuoi' => nay()]);
    tao_phien($u['id'], 'CAN_BO');
}

// ---------- Nhận diện cán bộ ----------

function dien_thoai_hop_le(mixed $s): string
{
    $s = preg_replace('/[\s.()-]+/', '', (string)chu(is_scalar($s) ? $s : null, 40));
    $s = preg_replace('/^(\+84|84(?=\d{9}$))/', '0', $s);
    if (!preg_match('/^(0\d{9}|\+\d{8,14})$/D', $s)) {
        throw new Loi('DIEN_THOAI', 'Số điện thoại chưa đúng. Ví dụ: 0901234567.');
    }
    return $s;
}
/**
 * Đối chiếu thông tin tự khai với danh mục. Chỉ tự nhận khi mọi thứ đều khớp; còn vướng gì thì trả về lý do để quản lý xem.
 * @return array{0: ?array, 1: ?string}
 */
function tim_trong_danh_muc(string $email, string $ma, string $ten, string $sdt): array
{
    $cb = mot('SELECT * FROM can_bo WHERE ma_can_bo=? FOR UPDATE', [$ma]);
    if (!$cb) {
        return [null, 'mã này không có trong danh mục'];
    }
    $so_cu = preg_replace('/\D+/', '', (string)$cb['so_dien_thoai']);
    $vuong = match (true) {
        khoa_ten(bo_dau($cb['ho_ten'])) !== khoa_ten(bo_dau($ten)) => 'họ tên không khớp với mã trong danh mục',
        !$cb['trang_thai_hoat_dong'] => 'mã này đang ngừng hoạt động trong danh mục',
        $cb['email'] && $cb['email'] !== $email, (bool)gia_tri('SELECT 1 FROM nguoi_dung WHERE can_bo_id=?', [$cb['id']]) => 'mã này đã gắn với email khác',
        (bool)gia_tri('SELECT 1 FROM can_bo WHERE email=? AND id<>?', [$email, $cb['id']]) => 'email này đang ghi cho mã khác trong danh mục',
        $so_cu !== '' && substr($so_cu, -9) !== substr($sdt, -9) => 'số điện thoại khác với danh mục',
        default => null
    };
    return [$vuong ? null : $cb, $vuong];
}
/** Gắn tài khoản với một cán bộ, ghi email đã xác nhận và số điện thoại tự khai vào danh mục và gắn đúng người cho các đăng ký đang chờ. */
function gan_tai_khoan(array $u, array $cb, string $ly_do): void
{
    $moi = ['email' => $u['ten_dang_nhap']] + (empty($u['khai_so_dien_thoai']) ? [] : ['so_dien_thoai' => $u['khai_so_dien_thoai']]);
    if (array_diff_assoc($moi, $cb)) {
        sua('can_bo', $cb['id'], $moi);
        ghi_log('can_bo', $cb['id'], 'UPDATE', $cb, $moi + $cb, $ly_do);
    }
    sua('nguoi_dung', $u['id'], ['trang_thai' => 'HOAT_DONG', 'can_bo_id' => $cb['id'], 'ho_ten' => $cb['ho_ten']]);
    ghi_log('nguoi_dung', $u['id'], 'UPDATE', ['trang_thai' => $u['trang_thai']], ['trang_thai' => 'HOAT_DONG', 'can_bo' => $cb['ma_can_bo']], $ly_do);
    foreach (tin_cho_cua($u['id']) as $t) {
        $ds = array_map(fn($n) => $n['trang_thai'] === 'CHO' ? gon_noi_dung(['can_bo_id' => $cb['id'], 'ma_tim' => $cb['ma_can_bo'], 'ten_tim' => $cb['ho_ten']] + $n) : $n, json_decode($t['du_lieu_boc_tach'], true));
        sua('tin_nhan_inbox', $t['id'], ['du_lieu_boc_tach' => json($ds), 'ly_do_cho_xac_minh' => null] + ($t['co_nghi_van_trung'] ? [] : ['trang_thai_thong_tin' => 'MOI_TIEP_NHAN']));
    }
}
function tin_cho_cua(string $nguoi_dung_id): array
{
    return tat_ca("SELECT * FROM tin_nhan_inbox WHERE nguoi_gui_id=? AND trang_thai_thong_tin IN ('MOI_TIEP_NHAN','CHO_XAC_MINH') FOR UPDATE", [$nguoi_dung_id]);
}
/**
 * Người đang đăng nhập là ai trong danh mục, dựa vào mã cán bộ, họ tên và số điện thoại vừa điền.
 * Trả về [cán bộ, lý do vướng, tạm]. Cán bộ null: phải chờ quản lý xác nhận.
 * Tạm: mới khớp mã và họ tên vì danh mục chưa có số điện thoại. Đồng nghiệp cũng biết hai thứ này, nên email chỉ được gắn
 * khi quản lý duyệt; trước đó không cho người gửi biết gì về lịch của cán bộ đó.
 */
function nhan_dien(array $d): array
{
    $u = mot('SELECT * FROM nguoi_dung WHERE id=? FOR UPDATE', [nguoi_dung_id()]);
    $sdt = dien_thoai_hop_le($d['so_dien_thoai'] ?? null);
    if ($u['can_bo_id']) {
        $cb = mot('SELECT * FROM can_bo WHERE id=? FOR UPDATE', [$u['can_bo_id']]);
        if (!empty($d['ma_can_bo']) && ma_can_bo_hop_le($d['ma_can_bo']) !== $cb['ma_can_bo']) {
            throw new Loi('MA_KHAC', "Email của bạn đang gắn với mã {$cb['ma_can_bo']}. Nếu chưa đúng, hãy liên hệ người quản lý.", 409);
        }
        if ($cb['so_dien_thoai'] !== $sdt) {
            sua('can_bo', $cb['id'], ['so_dien_thoai' => $sdt]);
            ghi_log('can_bo', $cb['id'], 'UPDATE', $cb, ['so_dien_thoai' => $sdt] + $cb, 'Cán bộ tự cập nhật số điện thoại');
        }
        return [['so_dien_thoai' => $sdt] + $cb, null, false];
    }
    $khai = ['khai_ma_can_bo' => ma_can_bo_hop_le($d['ma_can_bo'] ?? null), 'ho_ten' => chu($d['ho_ten'] ?? null, 150) ?? throw new Loi('HO_TEN', 'Cần nhập họ tên.'), 'khai_so_dien_thoai' => $sdt];
    $doi = array_diff_assoc($khai, $u);
    if ($doi) {
        sua('nguoi_dung', $u['id'], $khai);
        ghi_log('nguoi_dung', $u['id'], 'UPDATE', array_intersect_key($u, $khai), $khai, 'Cán bộ tự khai thông tin');
    }
    [$cb, $vuong] = tim_trong_danh_muc($u['ten_dang_nhap'], $khai['khai_ma_can_bo'], $khai['ho_ten'], $sdt);
    $tam = $cb && !$cb['so_dien_thoai'];
    $cau = "{$khai['ho_ten']} (khai mã {$khai['khai_ma_can_bo']}, điện thoại $sdt) dùng email {$u['ten_dang_nhap']}" . ($cb ? ($tam ? '. Khớp mã và họ tên, danh mục chưa có số điện thoại để đối chiếu nên cần xác nhận email này đúng người' : '. Khớp danh mục nên hệ thống tự nhận diện') : ", cần xác nhận đúng người vì $vuong");
    if ($cb && !$tam) {
        gan_tai_khoan($khai + $u, $cb, 'Tự nhận diện theo mã cán bộ, họ tên và số điện thoại');
    }
    $cu = mot('SELECT id, noi_dung FROM thong_bao WHERE tai_khoan_id=? AND da_xem_luc IS NULL ORDER BY created_at DESC LIMIT 1', [$u['id']]);
    if ($cu) {
        sua('thong_bao', $cu['id'], ['noi_dung' => $cau]);
    } elseif (!$tam && ($cb || $doi)) { // trường hợp tạm: chính đăng ký ca đã nhờ quản lý xác nhận
        tao_thong_bao('TAI_KHOAN', $cau, null, $u['id']);
    }
    return [$cb ? ['so_dien_thoai' => $sdt] + $cb : null, $vuong, $tam];
}
/** Quản lý duyệt đăng ký của người mới khớp mã và họ tên: từ đây email mới được gắn với cán bộ. */
function gan_khi_duyet(string $nguoi_dung_id, array $n): void
{
    $u = mot('SELECT * FROM nguoi_dung WHERE id=? FOR UPDATE', [$nguoi_dung_id]);
    if ($u['can_bo_id']) {
        return;
    }
    [$cb, $vuong] = tim_trong_danh_muc($u['ten_dang_nhap'], $n['ma_tim'], $n['ten_tim'], (string)$u['khai_so_dien_thoai']);
    if ($u['trang_thai'] !== 'CHO_DUYET' || !$cb) {
        throw new Loi('CHUA_KHOP', 'Chưa xác nhận được người gửi' . ($vuong ? ": $vuong" : '') . '. Hãy xác nhận ở mục Tài khoản cán bộ trước.', 409);
    }
    gan_tai_khoan($u, $cb, 'Quản lý duyệt đăng ký coi thi, xác nhận đúng cán bộ');
    tich_thong_bao('tai_khoan_id', $u['id']);
}

// ---------- Phần của quản lý ----------

function ds_tai_khoan(): array
{
    return tat_ca("SELECT u.id, u.ten_dang_nhap email, u.ho_ten, u.khai_ma_can_bo, u.khai_so_dien_thoai, u.trang_thai, u.can_bo_id, u.lan_dang_nhap_cuoi, u.created_at, b.ma_can_bo, b.ho_ten ten_can_bo, b.so_dien_thoai, b.trang_thai_hoat_dong,
        (SELECT id FROM can_bo k WHERE k.ma_can_bo=u.khai_ma_can_bo) goi_y_id
        FROM nguoi_dung u LEFT JOIN can_bo b ON b.id=u.can_bo_id WHERE u.vai_tro='CAN_BO' ORDER BY u.trang_thai<>'CHO_DUYET' OR u.khai_ma_can_bo IS NULL, u.ho_ten");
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
            throw new Loi('DA_XONG', 'Tài khoản này không còn chờ xác nhận.', 409);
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
        gan_tai_khoan($u, $cb, 'Quản lý xác nhận đúng cán bộ');
        $tb = tich_thong_bao('tai_khoan_id', $id);
        xep_thu($u['ten_dang_nhap'], 'Đã xác nhận thông tin cán bộ của bạn', "Chào {$cb['ho_ten']},\n\nThông tin cán bộ của bạn đã được xác nhận. Kết quả từng đăng ký coi thi sẽ được báo riêng. Xem lịch của bạn tại:\n" . dia_chi_trang_can_bo(), $tb[0] ?? null);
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
            foreach (tin_cho_cua($id) as $t) {
                // Người gửi không được xác nhận thì các đăng ký đang chờ của họ cũng khép lại, kèm lý do.
                $ds = array_map(fn($n) => ['trang_thai' => 'BO_QUA', 'phan_hoi' => $ly_do] + $n, json_decode($t['du_lieu_boc_tach'], true));
                sua('tin_nhan_inbox', $t['id'], ['du_lieu_boc_tach' => json($ds), 'trang_thai_thong_tin' => 'DA_XAC_MINH', 'ly_do_cho_xac_minh' => null]);
                ghi_log('tin_nhan_inbox', $t['id'], 'UPDATE', ['trang_thai' => 'CHO'], ['trang_thai' => 'BO_QUA'], $ly_do, $t['id']);
                tich_thong_bao('inbox_id', $t['id']);
            }
        }
    });
    return ds_tai_khoan();
}
function dia_chi_trang_can_bo(): string
{
    return rtrim((string)cau_hinh('ten_mien', 'https://hopviec.diemdanhsv.com'), '/') . duong_dan_goc() . 'can-bo';
}
