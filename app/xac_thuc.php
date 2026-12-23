<?php
// Đăng nhập, phiên, đổi mật khẩu (UC-09, NFR-03).
declare(strict_types=1);

const TEN_COOKIE = 'nhankt_phien';
const PHIEN_NGAY = 7;
const PHIEN_NGAY_CAN_BO = 60; // cán bộ vào bằng mã qua thư, giữ lâu để đỡ tốn hạn mức thư
const LIEN_KET_NGAY = 7;
// Cán bộ ngừng hoạt động trong danh mục thì mất quyền vào ngay, kể cả phiên đang mở. Email chưa nhận diện được chỉ xem lịch và gửi đăng ký.
const DUOC_VAO = "(u.trang_thai='HOAT_DONG' AND (u.vai_tro='QUAN_LY' OR EXISTS (SELECT 1 FROM can_bo b WHERE b.id=u.can_bo_id AND b.trang_thai_hoat_dong=1)) OR u.trang_thai='CHO_DUYET' AND u.vai_tro='CAN_BO')";

function dat_cookie(string $gia_tri, int $het): void
{
    setcookie(TEN_COOKIE, $gia_tri, ['expires' => $het, 'path' => duong_dan_goc(), 'secure' => !cau_hinh('kiem_thu'),
        'httponly' => true, 'samesite' => 'Strict']);
}

function phien_tu_luc(string $vai_tro): string
{
    return bay_gio()->modify('-' . ($vai_tro === 'CAN_BO' ? PHIEN_NGAY_CAN_BO : PHIEN_NGAY) . ' days')->format('Y-m-d H:i:s');
}
function phien_hien_tai(): ?array
{
    $ma = $_COOKIE[TEN_COOKIE] ?? '';
    if (!is_string($ma) || $ma === '') {
        return null;
    }
    $bam = hash('sha256', $ma);
    $u = mot('SELECT u.id, u.ten_dang_nhap, u.ho_ten, u.vai_tro, p.hoat_dong_cuoi FROM phien p JOIN nguoi_dung u ON u.id=p.nguoi_dung_id
        WHERE ' . DUOC_VAO . ' AND p.ma_bam=? AND p.hoat_dong_cuoi > IF(u.vai_tro=\'CAN_BO\', ?, ?)',
        [$bam, phien_tu_luc('CAN_BO'), phien_tu_luc('QUAN_LY')]);
    if (!$u) {
        return null;
    }
    if (strtotime($u['hoat_dong_cuoi']) < bay_gio()->getTimestamp() - 600) {
        truy_van('UPDATE phien SET hoat_dong_cuoi=? WHERE ma_bam=?', [nay(), $bam]);
        dat_cookie($ma, time() + ($u['vai_tro'] === 'CAN_BO' ? PHIEN_NGAY_CAN_BO : PHIEN_NGAY) * 86400);
    }
    unset($u['hoat_dong_cuoi']);
    nguoi_dung_id($u['id']);
    return $u;
}

function tao_phien(string $nguoi_dung_id, string $vai_tro = 'QUAN_LY'): void
{
    $ma = bin2hex(random_bytes(32));
    truy_van('DELETE FROM phien WHERE hoat_dong_cuoi < ?', [phien_tu_luc('CAN_BO')]);
    chen('phien', ['ma_bam' => hash('sha256', $ma), 'nguoi_dung_id' => $nguoi_dung_id, 'hoat_dong_cuoi' => nay(), 'created_at' => nay()]);
    dat_cookie($ma, time() + ($vai_tro === 'CAN_BO' ? PHIEN_NGAY_CAN_BO : PHIEN_NGAY) * 86400);
}

/** Đăng nhập bằng mật khẩu, chỉ dành cho quản lý. */
function dang_nhap(array $d): array
{
    $ten = is_string($d['ten_dang_nhap'] ?? null) ? mb_strtolower(trim($d['ten_dang_nhap'])) : '';
    $mk = is_string($d['mat_khau'] ?? null) ? $d['mat_khau'] : '';
    $sai = new Loi('SAI_DANG_NHAP', 'Thông tin đăng nhập không đúng', 401);
    $kq = giao_dich(function () use ($ten, $mk) {
        $u = mot('SELECT u.*, ' . DUOC_VAO . ' duoc_vao FROM nguoi_dung u WHERE u.ten_dang_nhap=? AND u.vai_tro=\'QUAN_LY\' FOR UPDATE', [$ten]);
        if (!$u) {
            password_verify($mk, '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG'); // giữ thời gian trả lời như nhau
            return null;
        }
        if ($u['khoa_den'] && $u['khoa_den'] > nay()) {
            return 'KHOA';
        }
        if (!password_verify($mk, $u['mat_khau_bam'])) {
            $n = $u['so_lan_sai'] + 1;
            sua('nguoi_dung', $u['id'], $n >= 5
                ? ['so_lan_sai' => 0, 'khoa_den' => bay_gio()->modify('+15 minutes')->format('Y-m-d H:i:s')]
                : ['so_lan_sai' => $n, 'khoa_den' => null]);
            return $n >= 5 ? 'KHOA' : null;
        }
        if (!$u['duoc_vao']) {
            return 'NGUNG'; // chỉ nói ra sau khi mật khẩu đã đúng
        }
        sua('nguoi_dung', $u['id'], ['so_lan_sai' => 0, 'khoa_den' => null, 'lan_dang_nhap_cuoi' => nay()]);
        tao_phien($u['id']);
        return $u;
    });
    if ($kq === 'KHOA') {
        throw new Loi('TAM_KHOA', 'Đăng nhập sai nhiều lần. Tài khoản tạm khóa 15 phút.', 429);
    }
    if ($kq === 'NGUNG') {
        throw new Loi('NGUNG', 'Tài khoản này đang bị khóa. Hãy liên hệ người quản lý.', 403);
    }
    return $kq ? ['ten_dang_nhap' => $kq['ten_dang_nhap'], 'ho_ten' => $kq['ho_ten'], 'vai_tro' => $kq['vai_tro']] : throw $sai;
}

function dang_xuat(): void
{
    truy_van('DELETE FROM phien WHERE ma_bam=?', [hash('sha256', (string)($_COOKIE[TEN_COOKIE] ?? ''))]);
    dat_cookie('', 1);
}

function kiem_mat_khau_moi(mixed $mk): string
{
    if (!is_string($mk) || mb_strlen($mk) < 10) {
        throw new Loi('MAT_KHAU_NGAN', 'Mật khẩu mới phải có ít nhất 10 ký tự.');
    }
    if (strlen($mk) > 72) {
        throw new Loi('MAT_KHAU_DAI', 'Mật khẩu mới quá dài.');
    }
    return password_hash($mk, PASSWORD_DEFAULT);
}
/** Xác nhận lại mật khẩu của người đang đăng nhập trước thao tác nhạy cảm. */
function xac_nhan_mat_khau(mixed $mk): void
{
    $bam = gia_tri('SELECT mat_khau_bam FROM nguoi_dung WHERE id=?', [nguoi_dung_id()]);
    if (!is_string($mk) || !password_verify($mk, (string)$bam)) {
        throw new Loi('SAI_MAT_KHAU', 'Mật khẩu hiện tại không đúng.');
    }
}
function doi_mat_khau(array $d): void
{
    xac_nhan_mat_khau($d['mat_khau_cu'] ?? null);
    $bam = kiem_mat_khau_moi($d['mat_khau_moi'] ?? null);
    giao_dich(function () use ($bam) {
        sua('nguoi_dung', nguoi_dung_id(), ['mat_khau_bam' => $bam]);
        truy_van('DELETE FROM phien WHERE nguoi_dung_id=?', [nguoi_dung_id()]);
        tao_phien(nguoi_dung_id());
    });
}

/** Tạo liên kết dùng một lần để đặt mật khẩu cho tài khoản quản lý (chỉ gọi từ dòng lệnh khi triển khai). */
function tao_lien_ket(string $ten, string $ho_ten): string
{
    return giao_dich(function () use ($ten, $ho_ten) {
        $id = gia_tri('SELECT id FROM nguoi_dung WHERE ten_dang_nhap=?', [$ten]);
        if (!$id) {
            $id = uuid();
            chen('nguoi_dung', ['id' => $id, 'ten_dang_nhap' => $ten, 'mat_khau_bam' => '!', 'ho_ten' => $ho_ten, 'vai_tro' => 'QUAN_LY', 'trang_thai' => 'HOAT_DONG', 'created_at' => nay()]);
        }
        return lien_ket_moi($id);
    });
}
/** Liên kết mới làm mất hiệu lực các liên kết trước của người đó. */
function lien_ket_moi(string $nguoi_dung_id): string
{
    $ma = bin2hex(random_bytes(24));
    truy_van('DELETE FROM lien_ket_mat_khau WHERE nguoi_dung_id=?', [$nguoi_dung_id]);
    chen('lien_ket_mat_khau', ['ma_bam' => hash('sha256', $ma), 'nguoi_dung_id' => $nguoi_dung_id,
        'het_han' => bay_gio()->modify('+' . LIEN_KET_NGAY . ' days')->format('Y-m-d H:i:s')]);
    return $ma;
}
function dat_mat_khau_qua_lien_ket(array $d): array
{
    $bam = kiem_mat_khau_moi($d['mat_khau_moi'] ?? null);
    return giao_dich(function () use ($d, $bam) {
        $lk = mot('SELECT k.*, u.vai_tro FROM lien_ket_mat_khau k JOIN nguoi_dung u ON u.id=k.nguoi_dung_id WHERE k.ma_bam=? AND k.het_han>? AND ' . DUOC_VAO . ' FOR UPDATE', [hash('sha256', (string)($d['ma'] ?? '')), nay()]);
        if (!$lk) {
            throw new Loi('LIEN_KET', 'Liên kết đã dùng hoặc hết hạn.', 403);
        }
        sua('nguoi_dung', $lk['nguoi_dung_id'], ['mat_khau_bam' => $bam, 'so_lan_sai' => 0, 'khoa_den' => null]);
        truy_van('DELETE FROM lien_ket_mat_khau WHERE nguoi_dung_id=?', [$lk['nguoi_dung_id']]);
        truy_van('DELETE FROM phien WHERE nguoi_dung_id=?', [$lk['nguoi_dung_id']]);
        tao_phien($lk['nguoi_dung_id']);
        return ['vai_tro' => $lk['vai_tro']];
    });
}
