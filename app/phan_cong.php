<?php
// Phân công coi thi: đăng ký, đổi, thay, hủy (BR-03, BR-05, BR-08, BR-10).
declare(strict_types=1);

const CACH_TOI_THIEU_PHUT = 15;
const VAI_TRO = ['CHINH' => 'Coi thi', 'DU_PHONG' => 'Dự phòng'];
const CHON_PC = 'SELECT p.id, p.inbox_id, p.dot_thi_id, p.lich_thi_id, p.can_bo_id, p.can_bo_ban_dau_id, p.ngay_thi, p.ca_thi_ma, p.gio_bat_dau, p.gio_ket_thuc,
    p.phong_thi, p.ghi_chu, p.loai_ky_thi, p.he, p.yeu_cau_gan_nhat, p.vai_tro, p.can_xem_lai, p.ly_do_xem_lai, p.nguon_tao, p.co_bo_tri_khan_cap, p.trang_thai_thong_tin, p.trang_thai_cong_viec,
    p.ket_qua_xu_ly, p.ngay_hoan_thanh_thuc_te, p.created_at, p.updated_at, b.ma_can_bo, b.ho_ten, b.so_dien_thoai, b0.ma_can_bo ma_ban_dau, b0.ho_ten ten_ban_dau, d.ten_dot, d.ky_hieu_phu,
    l.ma_mon, l.ten_mon, l.ma_lop
    FROM ca_thi_phan_cong p JOIN can_bo b ON b.id=p.can_bo_id JOIN can_bo b0 ON b0.id=p.can_bo_ban_dau_id LEFT JOIN dot_thi d ON d.id=p.dot_thi_id LEFT JOIN lich_thi l ON l.id=p.lich_thi_id';

function cho_thay_nguoi(array $p): bool
{
    return $p['yeu_cau_gan_nhat'] === 'HUY_CA' && $p['trang_thai_thong_tin'] !== 'DA_HUY';
}
/** Nhãn hạn chót chỉ tính khi hiển thị, không lưu (BR-06). */
function nhan_han(string $moc, string $tt_viec, bool $da_huy = false): ?string
{
    if ($da_huy || $tt_viec === 'DA_HOAN_THANH') {
        return null;
    }
    $con = strtotime($moc) - bay_gio()->getTimestamp();
    return $con < 0 ? ($tt_viec === 'TAM_HOAN' ? null : 'QUA_HAN') : ($con < 86400 ? 'SAP_DEN_HAN' : null);
}
function trinh_bay_pc(array $p): array
{
    return ['loai' => 'PHAN_CONG', 'nhan_ca' => nhan_ca($p), 'cho_thay_nguoi' => cho_thay_nguoi($p),
        'nhan' => nhan_han("{$p['ngay_thi']} {$p['gio_bat_dau']}", $p['trang_thai_cong_viec'], $p['trang_thai_thong_tin'] === 'DA_HUY')] + $p;
}
function lay_pc(string $id): array
{
    return trinh_bay_pc(mot(CHON_PC . ' WHERE p.id=?', [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy phân công.', 404));
}

/** Phân công của cán bộ bị trùng hoặc cách dưới 15 phút với khoảng giờ cho trước (BR-03). $ca_dp: dự phòng của chính ca này không tính là trùng. */
function tim_xung_dot(string $can_bo_id, string $ngay, string $bd, string $kt, array $bo_qua = [], ?string $ca_dp = null): array
{
    $noi = fn($g, $p) => (new DateTimeImmutable("$ngay $g"))->modify("$p minutes")->format('Y-m-d H:i:s');
    $sql = CHON_PC . " WHERE p.can_bo_id=? AND p.ngay_thi=? AND p.trang_thai_thong_tin<>'DA_HUY' AND p.yeu_cau_gan_nhat<>'HUY_CA'
        AND TIMESTAMP(p.ngay_thi,p.gio_bat_dau) < ? AND TIMESTAMP(p.ngay_thi,p.gio_ket_thuc) > ?";
    $ts = [$can_bo_id, $ngay, $noi($kt, '+' . CACH_TOI_THIEU_PHUT), $noi($bd, '-' . CACH_TOI_THIEU_PHUT)];
    if ($ca_dp !== null) {
        $sql .= " AND NOT (p.vai_tro='DU_PHONG' AND CONCAT(p.he,'|',p.loai_ky_thi,'|',p.ngay_thi,'|',p.ca_thi_ma,'|',COALESCE(d.ky_hieu_phu,''))=?)";
        $ts[] = $ca_dp;
    }
    if ($bo_qua) {
        $sql .= ' AND p.id NOT IN (' . implode(',', array_fill(0, count($bo_qua), '?')) . ')';
        array_push($ts, ...$bo_qua);
    }
    return tat_ca("$sql ORDER BY p.gio_bat_dau", $ts);
}
function cau_xung_dot(string $ten, array $ds): string
{
    return "$ten đã có " . implode(', ', array_map('ten_ca', $ds)) . ', trùng giờ hoặc cách dưới ' . CACH_TOI_THIEU_PHUT . ' phút.';
}
/** Khóa hàng cán bộ rồi kiểm tra xung đột. Trả về câu cảnh báo nếu được bố trí khẩn cấp, null nếu không vướng. */
function kiem_xung_dot(string $can_bo_id, array $c, array $bo_qua, bool $khan_cap): ?string
{
    $cb = mot('SELECT ho_ten, ma_can_bo, trang_thai_hoat_dong FROM can_bo WHERE id=? FOR UPDATE', [$can_bo_id])
        ?? throw new Loi('CAN_BO', 'Cần chọn cán bộ trong danh mục.');
    if (!$cb['trang_thai_hoat_dong']) {
        throw new Loi('CAN_BO_NGHI', "{$cb['ho_ten']} ({$cb['ma_can_bo']}) đang ngừng hoạt động trong danh mục.");
    }
    $ds = tim_xung_dot($can_bo_id, $c['ngay_thi'], $c['gio_bat_dau'], $c['gio_ket_thuc'], $bo_qua, ($c['vai_tro'] ?? 'CHINH') === 'CHINH' ? khoa_ca($c) : null);
    if (!$ds) {
        return null;
    }
    $cau = cau_xung_dot("{$cb['ho_ten']} ({$cb['ma_can_bo']})", $ds);
    if (!$khan_cap) {
        throw new Loi('XUNG_DOT', $cau . ' Đổi người, đổi ca hoặc chọn "Bố trí khẩn cấp".', 409);
    }
    return $cau;
}

/** Tìm ca trong lịch thi và lấy giờ của ca, hoặc của lớp được gán. Báo lỗi nếu ca không có trong lịch thi (BR-10). */
function ca_trong_lich(string $ngay, string $ma_ca, ?string $ky, ?string $he = null, ?string $lich_id = null, ?string $phu = null): array
{
    if ($lich_id) {
        $l = lay_lich($lich_id);
        if ($l['trang_thai'] === 'DA_HUY' || $l['ngay_thi'] !== $ngay || $l['ca_thi_ma'] !== $ma_ca) {
            throw new Loi('LOP', 'Lớp đã chọn không thi trong ca này.');
        }
        return array_intersect_key($l, array_flip(['ngay_thi', 'ca_thi_ma', 'loai_ky_thi', 'he', 'gio_bat_dau', 'gio_ket_thuc', 'dot_thi_id', 'ky_hieu_phu']));
    }
    $ds = cac_ca(['ngay' => $ngay, 'ca' => $ma_ca, 'ky' => $ky, 'he' => $he, 'phu' => $phu]);
    if (!$ds) {
        throw new Loi('KHONG_CO_CA', "Lịch thi không có ca $ma_ca ngày " . ngay_vn($ngay) . ($ky ? ' ' . mb_strtolower(KY_THI[$ky]) : '') . '.');
    }
    if (count($ds) > 1) {
        throw new Loi('LOAI_KY', "Ca $ma_ca ngày " . ngay_vn($ngay) . ' có ở nhiều kỳ thi hoặc đợt khác nhau (' . implode(', ', array_column($ds, 'nhan_ca')) . '), hãy chọn rõ.');
    }
    return array_intersect_key($ds[0], array_flip(['ngay_thi', 'ca_thi_ma', 'loai_ky_thi', 'he', 'gio_bat_dau', 'gio_ket_thuc', 'dot_thi_id', 'ky_hieu_phu']));
}

/** Người dự phòng của ca đã vào coi chính ca đó thì vị trí dự phòng của họ khép lại. */
function khep_du_phong(array $pc): void
{
    foreach (tat_ca("SELECT * FROM ca_thi_phan_cong WHERE can_bo_id=? AND ngay_thi=? AND vai_tro='DU_PHONG' AND trang_thai_thong_tin<>'DA_HUY'", [$pc['can_bo_id'], $pc['ngay_thi']]) as $dp) {
        if (khoa_ca($dp) === khoa_ca($pc)) {
            huy_pc($dp['id'], ['ly_do' => 'Chuyển từ dự phòng sang coi thi']);
        }
    }
}

function tao_pc(array $d, string $ly_do_mac_dinh = 'Phân công bằng tay', ?string $inbox_id = null, string $su_kien = 'DUOC_GIAO'): array
{
    $khan = !empty($d['bo_tri_khan_cap']);
    $ly_do = $khan ? can_ly_do($d['ly_do'] ?? null) : (chu($d['ly_do'] ?? null, 1000) ?? $ly_do_mac_dinh);
    $ngay = ngay_hop_le($d['ngay_thi'] ?? null, 'Ngày thi');
    $ma = ma_ca_chuan($d['ca_thi_ma'] ?? null) ?? throw new Loi('MA_CA', 'Cần chọn ca thi.');
    $ky = empty($d['loai_ky_thi']) ? null : trong_ds($d['loai_ky_thi'], KY_THI, 'Loại kỳ thi');
    $he = empty($d['he']) ? null : trong_ds($d['he'], HE, 'Hệ');
    $lich_id = chu($d['lich_thi_id'] ?? null, 36);
    $vai = trong_ds($d['vai_tro'] ?? 'CHINH', VAI_TRO, 'Vai trò');
    return giao_dich(function () use ($d, $khan, $ly_do, $ngay, $ma, $ky, $he, $lich_id, $inbox_id, $vai, $su_kien) {
        $c = ca_trong_lich($ngay, $ma, $ky, $he, $lich_id, isset($d['ky_hieu_phu']) ? (string)$d['ky_hieu_phu'] : null);
        $cb = (string)($d['can_bo_id'] ?? '');
        $canh_bao = kiem_xung_dot($cb, $c + ['vai_tro' => $vai], [], $khan);
        $c = ['id' => uuid(), 'inbox_id' => $inbox_id, 'lich_thi_id' => $lich_id, 'nguon_tao' => !$inbox_id ? 'TAO_TAY' : (gia_tri('SELECT nguoi_gui_id FROM tin_nhan_inbox WHERE id=?', [$inbox_id]) ? 'TRANG_CAN_BO' : 'TIN_NHAN'), 'can_bo_id' => $cb, 'can_bo_ban_dau_id' => $cb,
            'phong_thi' => chu($d['phong_thi'] ?? null, 50), 'ghi_chu' => chu($d['ghi_chu'] ?? null, 2000), 'yeu_cau_gan_nhat' => 'DANG_KY', 'vai_tro' => $vai, 'co_bo_tri_khan_cap' => $canh_bao ? 1 : 0,
            'trang_thai_thong_tin' => 'DA_XAC_MINH', 'trang_thai_cong_viec' => 'CHUA_LAM', 'created_at' => nay(), 'updated_at' => nay()] + $c;
        unset($c['ky_hieu_phu']);
        if ($vai === 'CHINH') {
            kiem_phong($c, $c['phong_thi']);
        }
        chen('ca_thi_phan_cong', $c);
        ghi_log('ca_thi_phan_cong', $c['id'], 'INSERT', null, $c + ($canh_bao ? ['canh_bao' => $canh_bao] : []), $ly_do, $inbox_id);
        if ($vai === 'CHINH') {
            khep_du_phong($c);
            them_su_kien($c, $cb, $su_kien);
        }
        return lay_pc($c['id']);
    });
}

/**
 * Cập nhật chính phân công đã có. $moi chỉ gồm các cột cần đổi.
 * Đổi người, ngày hoặc giờ thì kiểm tra xung đột và đưa công việc về "Chưa làm".
 * $nguon: CAN_BO (cán bộ xin hủy, đổi: tính vào thống kê), SUA_SAI (admin sửa dữ liệu: không tính), CHEO (hai người đổi ca cho nhau).
 */
function cap_nhat_pc(string $id, array $moi, string $ly_do, bool $khan_cap = false, ?string $inbox_id = null, array $bo_qua = [], string $nguon = 'CAN_BO'): array
{
    return giao_dich(function () use ($id, $moi, $ly_do, $khan_cap, $inbox_id, $bo_qua, $nguon) {
        $cu = mot('SELECT * FROM ca_thi_phan_cong WHERE id=? FOR UPDATE', [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy phân công.', 404);
        if ($cu['trang_thai_thong_tin'] === 'DA_HUY') {
            throw new Loi('DA_HUY', 'Phân công này đã hủy nên không sửa được nữa.', 409);
        }
        unset($moi['ky_hieu_phu']);
        $sau = $moi + $cu;
        $canh_bao = null;
        $doi = false;
        foreach (['can_bo_id', 'he', 'dot_thi_id', 'ngay_thi', 'ca_thi_ma', 'gio_bat_dau', 'gio_ket_thuc'] as $k) {
            $doi = $doi || $sau[$k] !== $cu[$k];
        }
        $sap_huy = $sau['trang_thai_thong_tin'] === 'DA_HUY' || $sau['yeu_cau_gan_nhat'] === 'HUY_CA';
        if (!$sap_huy && ($doi || cho_thay_nguoi($cu))) {
            $canh_bao = kiem_xung_dot($sau['can_bo_id'], $sau, [$id, ...$bo_qua], $khan_cap);
            $moi['co_bo_tri_khan_cap'] = $canh_bao ? 1 : 0;
        }
        if (!$sap_huy && $sau['vai_tro'] === 'CHINH' && ($doi || cho_thay_nguoi($cu) || khoa_phong($sau['phong_thi']) !== khoa_phong($cu['phong_thi']))) {
            kiem_phong($sau, $sau['phong_thi'], [$id]);
        }
        if ($doi && !$sap_huy) {
            $moi += ['trang_thai_cong_viec' => 'CHUA_LAM', 'trang_thai_thong_tin' => 'DA_CAP_NHAT', 'can_xem_lai' => 0, 'ly_do_xem_lai' => null];
        }
        if (isset($moi['trang_thai_cong_viec']) && $moi['trang_thai_cong_viec'] !== 'DA_HOAN_THANH') {
            $moi['ngay_hoan_thanh_thuc_te'] = null;
        }
        if ($inbox_id) {
            $moi['inbox_id'] = $inbox_id;
        }
        if (!$inbox_id && !array_filter($moi, fn($v, $k) => (string)$v !== (string)$cu[$k], ARRAY_FILTER_USE_BOTH)) {
            throw new Loi('KHONG_DOI', 'Không có gì thay đổi so với hiện tại.');
        }
        sua('ca_thi_phan_cong', $id, $moi + ['updated_at' => nay()]);
        ghi_log('ca_thi_phan_cong', $id, ($moi['trang_thai_thong_tin'] ?? '') === 'DA_HUY' ? 'SOFT_DELETE' : 'UPDATE',
            $cu, $moi + $cu + ($canh_bao ? ['canh_bao' => $canh_bao] : []), $ly_do, $inbox_id);
        if ($doi && !$sap_huy && $cu['vai_tro'] === 'CHINH') {
            khep_du_phong($sau);
        }
        dong_bo_vi_tri($cu, $moi + $cu, $ly_do, $inbox_id, $nguon);
        dong_bo_su_kien($cu, $moi + $cu, $nguon, $inbox_id);
        return lay_pc($id);
    });
}

/** Đổi người, đổi ca, gán lớp hoặc phòng, giữ lại ca xin hủy, xác nhận đã xem lại (UC-03, UC-12). */
function sua_pc(string $id, array $d): array
{
    $ly_do = can_ly_do($d['ly_do'] ?? null);
    $cu = lay_pc($id);
    $moi = [];
    foreach (['phong_thi' => 50, 'ghi_chu' => 2000] as $k => $n) {
        if (array_key_exists($k, $d)) {
            $moi[$k] = chu($d[$k], $n);
        }
    }
    if (!empty($d['can_bo_id']) && $d['can_bo_id'] !== $cu['can_bo_id']) {
        $moi['can_bo_id'] = (string)$d['can_bo_id'];
        $moi['yeu_cau_gan_nhat'] = 'THAY_THE';
    }
    $ngay = empty($d['ngay_thi']) ? $cu['ngay_thi'] : ngay_hop_le($d['ngay_thi'], 'Ngày thi');
    $ma = empty($d['ca_thi_ma']) ? $cu['ca_thi_ma'] : ma_ca_chuan($d['ca_thi_ma']);
    $doi_ca = $ngay !== $cu['ngay_thi'] || $ma !== $cu['ca_thi_ma'] || !empty($d['he']) && $d['he'] !== $cu['he'] || isset($d['ky_hieu_phu']) && (string)$d['ky_hieu_phu'] !== (string)$cu['ky_hieu_phu'];
    $lop = array_key_exists('lich_thi_id', $d) ? chu($d['lich_thi_id'], 36) : ($doi_ca ? null : $cu['lich_thi_id']);
    if ($doi_ca || $lop !== $cu['lich_thi_id'] || !empty($d['cap_nhat_gio'])) {
        $moi += ca_trong_lich($ngay, $ma, empty($d['loai_ky_thi']) ? $cu['loai_ky_thi'] : trong_ds($d['loai_ky_thi'], KY_THI, 'Loại kỳ thi'), empty($d['he']) ? $cu['he'] : trong_ds($d['he'], HE, 'Hệ'), $lop, isset($d['ky_hieu_phu']) ? (string)$d['ky_hieu_phu'] : ($doi_ca ? null : (string)$cu['ky_hieu_phu'])) + ['lich_thi_id' => $lop];
        if ($doi_ca) {
            $moi += ['yeu_cau_gan_nhat' => 'DOI_CA'];
        }
    }
    if (!empty($d['giu_lai'])) {
        if (!$cu['cho_thay_nguoi']) {
            throw new Loi('KHONG_CHO_HUY', 'Ca này không có yêu cầu hủy.');
        }
        $moi += ['yeu_cau_gan_nhat' => 'DANG_KY'];
    }
    if (!empty($d['da_xem_lai'])) {
        $moi += ['can_xem_lai' => 0, 'ly_do_xem_lai' => null];
    }
    return cap_nhat_pc($id, $moi, $ly_do, !empty($d['bo_tri_khan_cap']), null, [], empty($d['do_can_bo']) ? 'SUA_SAI' : 'CAN_BO');
}
/** Hủy hẳn, hoặc chỉ ghi nhận xin hủy để tìm người thay khi có tim_nguoi_thay. */
function huy_pc(string $id, array $d): array
{
    if (!empty($d['tim_nguoi_thay'])) {
        return cap_nhat_pc($id, ['yeu_cau_gan_nhat' => 'HUY_CA', 'trang_thai_cong_viec' => 'CHUA_LAM'], can_ly_do($d['ly_do'] ?? null));
    }
    return cap_nhat_pc($id, ['trang_thai_thong_tin' => 'DA_HUY', 'can_xem_lai' => 0, 'ly_do_xem_lai' => null], can_ly_do($d['ly_do'] ?? null), false, null, [], empty($d['do_can_bo']) ? 'SUA_SAI' : 'CAN_BO');
}
/** Hai cán bộ đổi ca cho nhau trong cùng một giao dịch (BR-10). */
function doi_cheo(string $id1, string $id2, string $ly_do, bool $khan, ?string $inbox_id = null): void
{
    giao_dich(function () use ($id1, $id2, $ly_do, $khan, $inbox_id) {
        [$a, $b] = [lay_pc($id1), lay_pc($id2)];
        if ($a['can_bo_id'] === $b['can_bo_id']) {
            throw new Loi('DOI_CHEO', 'Hai ca này đang do cùng một người coi.');
        }
        $ts = ['yeu_cau_gan_nhat' => 'DOI_CA', 'trang_thai_cong_viec' => 'CHUA_LAM'];
        cap_nhat_pc($id1, ['can_bo_id' => $b['can_bo_id']] + $ts, $ly_do, $khan, $inbox_id, [$id2], 'CHEO');
        cap_nhat_pc($id2, ['can_bo_id' => $a['can_bo_id']] + $ts, $ly_do, $khan, $inbox_id, [$id1], 'CHEO');
    });
}

/** Trạng thái công việc, dùng chung cho phân công và ghi chú. Không đụng tới trạng thái thông tin (BR-05). */
function cap_nhat_trang_thai(string $bang, string $id, array $d): void
{
    $ly_do = can_ly_do($d['ly_do'] ?? null);
    $tt = trong_ds($d['trang_thai_cong_viec'] ?? null, TT_VIEC, 'Trạng thái công việc');
    $moi = ['trang_thai_cong_viec' => $tt, 'ngay_hoan_thanh_thuc_te' => null];
    if (array_key_exists('ket_qua_xu_ly', $d)) {
        $moi['ket_qua_xu_ly'] = chu($d['ket_qua_xu_ly'], 5000);
    }
    if ($tt === 'DA_HOAN_THANH') {
        $moi['ngay_hoan_thanh_thuc_te'] = empty($d['ngay_hoan_thanh_thuc_te']) ? nay() : thoi_diem_hop_le($d['ngay_hoan_thanh_thuc_te'], 'Thời điểm hoàn thành');
        if ($moi['ngay_hoan_thanh_thuc_te'] > nay()) {
            throw new Loi('THOI_DIEM', 'Thời điểm hoàn thành không được ở tương lai.');
        }
    }
    giao_dich(function () use ($bang, $id, $moi, $ly_do) {
        $cu = mot("SELECT * FROM $bang WHERE id=? FOR UPDATE", [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy bản ghi.', 404);
        if ($cu['trang_thai_thong_tin'] === 'DA_HUY') {
            throw new Loi('DA_HUY', 'Bản ghi này đã hủy nên không cập nhật tiến độ được.', 409);
        }
        sua($bang, $id, $moi + ['updated_at' => nay()]);
        ghi_log($bang, $id, 'UPDATE', $cu, $moi + $cu, $ly_do);
    });
}
function trang_thai_nhieu(array $d): int
{
    $ids = array_values(array_unique(array_filter((array)($d['ids'] ?? []), 'is_string')));
    if (!$ids || count($ids) > 1000) {
        throw new Loi('DANH_SACH', 'Chọn từ 1 đến 1.000 phân công.');
    }
    return giao_dich(function () use ($ids, $d) {
        foreach ($ids as $id) {
            cap_nhat_trang_thai('ca_thi_phan_cong', $id, $d);
        }
        return count($ids);
    });
}

/** Phân công theo khoảng ngày hoặc theo một cán bộ, gồm cả ca họ từng coi rồi được thay. */
function ds_pc(array $q): array
{
    $dk = ['1=1'];
    $ts = [];
    foreach (['tu' => 'p.ngay_thi>=?', 'den' => 'p.ngay_thi<=?'] as $k => $sql) {
        if (!empty($q[$k])) {
            $dk[] = $sql;
            $ts[] = ngay_hop_le($q[$k], 'Khoảng ngày');
        }
    }
    if (!empty($q['can_bo_id'])) {
        $dk[] = "(p.can_bo_id=? OR p.can_bo_ban_dau_id=? OR p.id IN (SELECT ban_ghi_id FROM audit_log WHERE can_bo_cu_id=? AND bang_ap_dung='ca_thi_phan_cong'))";
        array_push($ts, ...array_fill(0, 3, (string)$q['can_bo_id']));
    }
    if (!empty($q['he'])) {
        $dk[] = 'p.he=?';
        $ts[] = (string)$q['he'];
    }
    if (!empty($q['dot_thi_id'])) {
        $dk[] = 'p.dot_thi_id=?';
        $ts[] = (string)$q['dot_thi_id'];
    }
    if (!empty($q['can_xem_lai'])) {
        $dk[] = 'p.can_xem_lai=1';
    }
    if (!empty($q['cho_thay_nguoi'])) {
        $dk[] = "p.yeu_cau_gan_nhat='HUY_CA' AND p.trang_thai_thong_tin<>'DA_HUY'";
    }
    if (empty($q['da_huy'])) {
        $dk[] = "p.trang_thai_thong_tin<>'DA_HUY'";
    }
    return array_map('trinh_bay_pc', tat_ca(CHON_PC . ' WHERE ' . implode(' AND ', $dk) . ' ORDER BY p.ngay_thi, p.gio_bat_dau, b.ho_ten LIMIT 10000', $ts));
}
