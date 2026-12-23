<?php
// Danh mục cán bộ (BR-02), khung giờ thi và đợt thi (BR-09).
declare(strict_types=1);

function ma_can_bo_hop_le(mixed $s): string
{
    $s = mb_strtoupper((string)chu($s));
    if (!preg_match('/^[A-Z0-9]{4,10}$/', $s)) {
        throw new Loi('MA_CAN_BO', 'Mã cán bộ phải từ 4 đến 10 ký tự, chỉ gồm chữ không dấu và số.');
    }
    return $s;
}
function doc_can_bo(array $d): array
{
    $r = ['ma_can_bo' => ma_can_bo_hop_le($d['ma_can_bo'] ?? null), 'ho_ten' => chu($d['ho_ten'] ?? null, 150),
        'so_dien_thoai' => chu($d['so_dien_thoai'] ?? null, 20), 'email' => empty($d['email']) ? null : email_hop_le($d['email']), 'don_vi_khoa' => chu($d['don_vi_khoa'] ?? null, 150)];
    if (!$r['ho_ten']) {
        throw new Loi('HO_TEN', 'Cần nhập họ tên cán bộ.');
    }
    return $r;
}
function kiem_trung_ma(string $ma, string $tru = ''): void
{
    $cu = mot('SELECT id, ho_ten FROM can_bo WHERE ma_can_bo=? AND id<>?', [$ma, $tru]);
    if ($cu) {
        throw new Loi('TRUNG_MA', "Mã cán bộ đã tồn tại gắn với cán bộ {$cu['ho_ten']}", 409);
    }
}
function kiem_trung_email(?string $email, string $tru = ''): void
{
    $cu = $email ? mot('SELECT ho_ten FROM can_bo WHERE email=? AND id<>?', [$email, $tru]) : null;
    if ($cu) {
        throw new Loi('TRUNG_EMAIL', "Email này đang ghi cho {$cu['ho_ten']}.", 409);
    }
}
function them_can_bo(array $d, string $ly_do = 'Thêm cán bộ mới'): array
{
    $r = doc_can_bo($d);
    return giao_dich(function () use ($r, $ly_do) {
        kiem_trung_ma($r['ma_can_bo']);
        kiem_trung_email($r['email']);
        $r = ['id' => uuid()] + $r + ['trang_thai_hoat_dong' => 1, 'created_at' => nay()];
        chen('can_bo', $r);
        ghi_log('can_bo', $r['id'], 'INSERT', null, $r, $ly_do);
        return $r;
    });
}
function sua_can_bo(string $id, array $d): array
{
    $ly_do = can_ly_do($d['ly_do'] ?? null);
    $r = doc_can_bo($d) + ['trang_thai_hoat_dong' => empty($d['trang_thai_hoat_dong']) ? 0 : 1];
    return giao_dich(function () use ($id, $r, $ly_do) {
        $cu = mot('SELECT * FROM can_bo WHERE id=? FOR UPDATE', [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy cán bộ.', 404);
        kiem_trung_ma($r['ma_can_bo'], $id);
        kiem_trung_email($r['email'], $id);
        sua('can_bo', $id, $r);
        ghi_log('can_bo', $id, 'UPDATE', $cu, $r + $cu, $ly_do);
        if (!$r['trang_thai_hoat_dong']) {
            truy_van('DELETE FROM phien WHERE nguoi_dung_id IN (SELECT id FROM nguoi_dung WHERE can_bo_id=?)', [$id]);
        }
        return $r + $cu;
    });
}
function ds_can_bo(array $q): array
{
    $dk = '1=1';
    $ts = [];
    if ($s = chu($q['q'] ?? null, 100)) {
        $dk = '(ma_can_bo LIKE ? OR ho_ten LIKE ? OR don_vi_khoa LIKE ?)';
        $ts = array_fill(0, 3, '%' . addcslashes($s, '%_\\') . '%');
    }
    if (!empty($q['dang_hoat_dong'])) {
        $dk .= ' AND trang_thai_hoat_dong=1';
    }
    return tat_ca("SELECT * FROM can_bo WHERE $dk ORDER BY ho_ten, ma_can_bo LIMIT 5000", $ts);
}
/** Toàn bộ danh mục, nạp một lần cho mỗi yêu cầu. */
function kho_can_bo(bool $nap_lai = false): array
{
    static $kho = null;
    if ($kho === null || $nap_lai) {
        $kho = ['id' => [], 'ma' => [], 'ten' => []];
        foreach (tat_ca('SELECT id, ma_can_bo, ho_ten, don_vi_khoa, so_dien_thoai, trang_thai_hoat_dong FROM can_bo') as $c) {
            $kho['id'][$c['id']] = $c;
            $kho['ma'][$c['ma_can_bo']] = $c;
            $kho['ten'][khoa_ten($c['ho_ten'])][] = $c;
        }
    }
    return $kho;
}

// ---------- Khung giờ ----------

function ds_khung_gio(array $q): array
{
    $ky = isset($q['loai_ky_thi']) && $q['loai_ky_thi'] !== '' ? trong_ds($q['loai_ky_thi'], KY_THI, 'Loại kỳ thi') : null;
    return tat_ca('SELECT * FROM danh_muc_ca_thi' . ($ky ? ' WHERE loai_ky_thi=?' : '') . ' ORDER BY loai_ky_thi DESC, he, LENGTH(ma_ca), ma_ca, hieu_luc_tu', $ky ? [$ky] : []);
}
function ma_ca_chuan(mixed $s): ?string
{
    $s = chu($s, 60);
    if ($s === null) {
        return null;
    }
    $s = trim(preg_replace('/^ca(\s+thi)?\s*(số\s*)?/iu', '', $s));
    $s = preg_replace('/^0*(\d+)(\.0+)?$/', '$1', $s);
    if (mb_strlen($s) > 20) {
        throw new Loi('MA_CA', 'Mã ca dài quá 20 ký tự.');
    }
    return $s === '' ? null : $s;
}
function luu_khung_gio(?string $id, array $d): array
{
    $r = ['loai_ky_thi' => trong_ds($d['loai_ky_thi'] ?? null, KY_THI, 'Loại kỳ thi'),
        'he' => empty($d['he']) ? null : trong_ds($d['he'], HE, 'Hệ'),
        'ma_ca' => ma_ca_chuan($d['ma_ca'] ?? null) ?? throw new Loi('MA_CA', 'Cần nhập mã ca.'),
        'gio_bat_dau' => gio_hop_le($d['gio_bat_dau'] ?? null, 'Giờ bắt đầu'),
        'gio_ket_thuc' => empty($d['gio_ket_thuc']) ? null : gio_hop_le($d['gio_ket_thuc'], 'Giờ kết thúc'),
        'hieu_luc_tu' => ngay_hop_le($d['hieu_luc_tu'] ?? null, 'Ngày bắt đầu áp dụng'),
        'hieu_luc_den' => empty($d['hieu_luc_den']) ? null : ngay_hop_le($d['hieu_luc_den'], 'Ngày kết thúc áp dụng')];
    $r['ten_ca'] = chu($d['ten_ca'] ?? null, 100) ?? 'Ca ' . $r['ma_ca'];
    $dong = $r['ten_ca'] . ' ' . mb_strtolower(KY_THI[$r['loai_ky_thi']]) . ($r['he'] ? ' ' . mb_strtolower(HE[$r['he']]) : '');
    if ($r['gio_ket_thuc'] && $r['gio_ket_thuc'] <= $r['gio_bat_dau']) {
        throw new Loi('GIO', "$dong: giờ kết thúc phải sau giờ bắt đầu.");
    }
    if ($r['hieu_luc_den'] && $r['hieu_luc_den'] < $r['hieu_luc_tu']) {
        throw new Loi('NGAY', "$dong: ngày kết thúc áp dụng phải sau ngày bắt đầu áp dụng.");
    }
    $ly_do = $id ? can_ly_do($d['ly_do'] ?? null) : 'Thêm khung giờ thi';
    return giao_dich(function () use ($id, $r, $ly_do, $dong) {
        $cu = $id ? (mot('SELECT * FROM danh_muc_ca_thi WHERE id=? FOR UPDATE', [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy khung giờ.', 404)) : null;
        $chong = mot("SELECT hieu_luc_tu FROM danh_muc_ca_thi WHERE loai_ky_thi=? AND he<=>? AND ma_ca=? AND id<>?
            AND hieu_luc_tu <= ? AND COALESCE(hieu_luc_den,'9999-12-31') >= ? FOR UPDATE",
            [$r['loai_ky_thi'], $r['he'], $r['ma_ca'], $id ?? '', $r['hieu_luc_den'] ?? '9999-12-31', $r['hieu_luc_tu']]);
        if ($chong) {
            throw new Loi('CHONG_HIEU_LUC', "$dong: khoảng áp dụng bị chồng với dòng áp dụng từ " . ngay_vn($chong['hieu_luc_tu']) . '.', 409);
        }
        if ($cu) {
            sua('danh_muc_ca_thi', $id, $r);
        } else {
            $id = uuid();
            chen('danh_muc_ca_thi', ['id' => $id, 'created_at' => nay()] + $r);
        }
        $moi = ['id' => $id] + $r;
        ghi_log('danh_muc_ca_thi', $id, $cu ? 'UPDATE' : 'INSERT', $cu, $moi, $ly_do);
        return $moi;
    });
}
/** Khung giờ đang có hiệu lực cho một ca vào ngày thi: khung riêng của hệ trước, rồi khung dùng chung; null nếu chưa khai báo. */
function khung_gio_cua(string $ky, ?string $he, string $ma_ca, string $ngay): ?array
{
    static $kho = null;
    $kho ??= tat_ca('SELECT * FROM danh_muc_ca_thi ORDER BY he IS NULL');
    foreach ($kho as $k) {
        if ($k['loai_ky_thi'] === $ky && ($k['he'] === null || $k['he'] === $he) && $k['ma_ca'] === $ma_ca && $k['hieu_luc_tu'] <= $ngay && ($k['hieu_luc_den'] ?? '9999-12-31') >= $ngay) {
            return $k;
        }
    }
    return null;
}

// ---------- Đợt thi ----------

function ds_dot_thi(): array
{
    return tat_ca("SELECT d.*, (SELECT COUNT(*) FROM lich_thi c WHERE c.dot_thi_id=d.id AND c.trang_thai='HIEU_LUC') so_lop,
        (SELECT COUNT(DISTINCT c.ngay_thi, c.ca_thi_ma) FROM lich_thi c WHERE c.dot_thi_id=d.id AND c.trang_thai='HIEU_LUC') so_ca,
        (SELECT COUNT(*) FROM ca_thi_phan_cong p WHERE p.dot_thi_id=d.id AND p.trang_thai_thong_tin<>'DA_HUY') so_phan_cong,
        (SELECT MAX(xac_nhan_luc) FROM lan_nhap_excel l WHERE l.dot_thi_id=d.id AND l.trang_thai='DA_XAC_NHAN') nhap_lan_cuoi
        FROM dot_thi d ORDER BY COALESCE(d.ngay_bat_dau, DATE(d.created_at)) DESC, d.created_at DESC");
}
function ky_hieu_phu_hop_le(mixed $v): string
{
    $s = mb_strtoupper(chu($v, 20) ?? '');
    return preg_match('/^[A-Z0-9]{1,10}$/', $s) ? $s : throw new Loi('KY_HIEU_PHU', 'Ký hiệu phụ chỉ gồm chữ không dấu và số, tối đa 10 ký tự, ví dụ B.');
}
function luu_dot_thi(?string $id, array $d): array
{
    $r = ['ten_dot' => chu($d['ten_dot'] ?? null, 150) ?? throw new Loi('TEN_DOT', 'Cần nhập tên đợt thi.'),
        'hoc_ky' => chu($d['hoc_ky'] ?? null, 20) ?? throw new Loi('HOC_KY', 'Cần nhập học kỳ, ví dụ HK1/2026-2027.'),
        'ma_dot' => chu($d['ma_dot'] ?? null, 50),
        'loai_ky_thi' => trong_ds($d['loai_ky_thi'] ?? null, KY_THI, 'Loại kỳ thi'),
        'he' => trong_ds($d['he'] ?? null, HE, 'Hệ'),
        'ngay_bat_dau' => empty($d['ngay_bat_dau']) ? null : ngay_hop_le($d['ngay_bat_dau'], 'Ngày bắt đầu'),
        'ngay_ket_thuc' => empty($d['ngay_ket_thuc']) ? null : ngay_hop_le($d['ngay_ket_thuc'], 'Ngày kết thúc'),
        'ky_hieu_phu' => empty($d['ky_hieu_phu']) ? null : ky_hieu_phu_hop_le($d['ky_hieu_phu']),
        'so_nguoi_moi_ca' => empty($d['so_nguoi_moi_ca']) ? null : max(1, min(99, (int)$d['so_nguoi_moi_ca'])),
        'so_ngay_gap' => max(0, min(30, (int)($d['so_ngay_gap'] ?? 2)))];
    if ($r['ngay_bat_dau'] && $r['ngay_ket_thuc'] && $r['ngay_ket_thuc'] < $r['ngay_bat_dau']) {
        throw new Loi('NGAY', 'Ngày kết thúc đợt thi phải từ ngày bắt đầu trở đi.');
    }
    $ly_do = $id ? can_ly_do($d['ly_do'] ?? null) : 'Thêm đợt thi';
    return giao_dich(function () use ($id, $r, $ly_do) {
        $cu = $id ? (mot('SELECT * FROM dot_thi WHERE id=? FOR UPDATE', [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy đợt thi.', 404)) : null;
        if ($cu && ($cu['loai_ky_thi'] !== $r['loai_ky_thi'] || $cu['he'] !== $r['he']) && gia_tri('SELECT 1 FROM lich_thi WHERE dot_thi_id=? LIMIT 1', [$id])) {
            throw new Loi('DA_CO_CA', 'Đợt thi đã có lịch thi nên không đổi được loại kỳ thi và hệ.', 409);
        }
        if ($r['ma_dot'] && gia_tri('SELECT 1 FROM dot_thi WHERE ma_dot=? AND id<>?', [$r['ma_dot'], $id ?? ''])) {
            throw new Loi('TRUNG_MA', 'Mã đợt thi này đã có.', 409);
        }
        if ($cu) {
            sua('dot_thi', $id, $r);
        } else {
            $id = uuid();
            chen('dot_thi', ['id' => $id, 'created_at' => nay()] + $r);
        }
        $moi = ['id' => $id] + $r;
        can_khong_trung_nhan($moi);
        ghi_log('dot_thi', $id, $cu ? 'UPDATE' : 'INSERT', $cu, $moi, $ly_do);
        return $moi;
    });
}
/** Suy ra loại kỳ thi khi ngày thi chỉ nằm trong đợt của đúng một loại (BR-09). */
function ky_thi_theo_ngay(string $ngay): ?string
{
    $ds = truy_van('SELECT DISTINCT loai_ky_thi FROM dot_thi WHERE ngay_bat_dau<=? AND ngay_ket_thuc>=?', [$ngay, $ngay])->fetchAll(PDO::FETCH_COLUMN);
    return count($ds) === 1 ? $ds[0] : null;
}
