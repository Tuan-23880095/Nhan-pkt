<?php
// Ghi chú và công việc hành chính (UC-04, BR-04).
declare(strict_types=1);

function trinh_bay_ghi_chu(array $g): array
{
    $g['loai'] = 'GHI_CHU';
    $g['moc'] = $g['han_chot_hoan_thanh'] ?? $g['ngay_thuc_hien'] . ' ' . ($g['gio_bat_dau'] ?? '23:59:59');
    $g['nhan'] = nhan_han($g['moc'], $g['trang_thai_cong_viec'], $g['trang_thai_thong_tin'] === 'DA_HUY');
    return $g;
}
const CHON_GHI_CHU = 'SELECT g.*, b.ma_can_bo, b.ho_ten FROM ghi_chu_hanh_chinh g LEFT JOIN can_bo b ON b.id=g.can_bo_lien_quan_id';

function lay_ghi_chu(string $id): array
{
    return trinh_bay_ghi_chu(mot(CHON_GHI_CHU . ' WHERE g.id=?', [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy ghi chú.', 404));
}
/** Kiểm tra dữ liệu ghi chú; $cu là bản hiện tại khi sửa. */
function doc_ghi_chu(array $d, ?array $cu = null): array
{
    $tieu_de = chu($d['tieu_de'] ?? null, 200);
    if ($tieu_de === null || mb_strlen($tieu_de) < 5) {
        throw new Loi('TIEU_DE', 'Tiêu đề ghi chú phải có ít nhất 5 ký tự');
    }
    $r = ['tieu_de' => $tieu_de, 'noi_dung_chi_tiet' => chu($d['noi_dung_chi_tiet'] ?? null, 10000),
        'can_bo_lien_quan_id' => chu($d['can_bo_lien_quan_id'] ?? null, 36),
        'ngay_thuc_hien' => ngay_hop_le($d['ngay_thuc_hien'] ?? null, 'Ngày thực hiện'),
        'gio_bat_dau' => empty($d['gio_bat_dau']) ? null : gio_hop_le($d['gio_bat_dau'], 'Giờ bắt đầu'),
        'gio_ket_thuc' => empty($d['gio_ket_thuc']) ? null : gio_hop_le($d['gio_ket_thuc'], 'Giờ kết thúc'),
        'han_chot_hoan_thanh' => empty($d['han_chot_hoan_thanh']) ? null : thoi_diem_hop_le($d['han_chot_hoan_thanh'], 'Hạn chót'),
        'nhom_cong_viec' => chu($d['nhom_cong_viec'] ?? null, 50) ?? 'Khác'];
    if ($r['gio_ket_thuc'] && (!$r['gio_bat_dau'] || $r['gio_ket_thuc'] <= $r['gio_bat_dau'])) {
        throw new Loi('GIO', 'Giờ kết thúc phải sau giờ bắt đầu.');
    }
    if ($r['han_chot_hoan_thanh'] && $r['han_chot_hoan_thanh'] !== ($cu['han_chot_hoan_thanh'] ?? null) && $r['han_chot_hoan_thanh'] < nay()) {
        throw new Loi('HAN_CHOT', 'Hạn chót hoàn thành không được nhỏ hơn thời điểm hiện tại');
    }
    if ($r['can_bo_lien_quan_id'] && !isset(kho_can_bo()['id'][$r['can_bo_lien_quan_id']])) {
        throw new Loi('CAN_BO', 'Không tìm thấy cán bộ liên quan.');
    }
    return $r;
}
function tao_ghi_chu(array $d, ?string $inbox_id = null): array
{
    $r = doc_ghi_chu($d);
    return giao_dich(function () use ($r, $inbox_id) {
        $r = ['id' => uuid(), 'inbox_id' => $inbox_id] + $r + ['trang_thai_thong_tin' => 'DA_XAC_MINH', 'trang_thai_cong_viec' => 'CHUA_LAM', 'created_at' => nay(), 'updated_at' => nay()];
        chen('ghi_chu_hanh_chinh', $r);
        ghi_log('ghi_chu_hanh_chinh', $r['id'], 'INSERT', null, $r, $inbox_id ? 'Tạo từ tin nhắn Inbox' : 'Tạo ghi chú', $inbox_id);
        return lay_ghi_chu($r['id']);
    });
}
function sua_ghi_chu(string $id, array $d): array
{
    $ly_do = can_ly_do($d['ly_do'] ?? null);
    return giao_dich(function () use ($id, $d, $ly_do) {
        $cu = mot('SELECT * FROM ghi_chu_hanh_chinh WHERE id=? FOR UPDATE', [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy ghi chú.', 404);
        if ($cu['trang_thai_thong_tin'] === 'DA_HUY') {
            throw new Loi('DA_HUY', 'Ghi chú này đã hủy.', 409);
        }
        $r = !empty($d['huy']) ? ['trang_thai_thong_tin' => 'DA_HUY'] : doc_ghi_chu($d, $cu);
        sua('ghi_chu_hanh_chinh', $id, $r + ['updated_at' => nay()]);
        ghi_log('ghi_chu_hanh_chinh', $id, !empty($d['huy']) ? 'SOFT_DELETE' : 'UPDATE', $cu, $r + $cu, $ly_do);
        return lay_ghi_chu($id);
    });
}
function ds_ghi_chu(array $q): array
{
    $dk = ["g.trang_thai_thong_tin<>'DA_HUY'"];
    $ts = [];
    foreach (['trang_thai' => 'g.trang_thai_cong_viec', 'nhom' => 'g.nhom_cong_viec', 'can_bo_id' => 'g.can_bo_lien_quan_id'] as $k => $cot) {
        if (!empty($q[$k])) {
            $dk[] = "$cot=?";
            $ts[] = $q[$k];
        }
    }
    if (!empty($q['tu'])) {
        $dk[] = 'g.ngay_thuc_hien>=?';
        $ts[] = ngay_hop_le($q['tu'], 'Từ ngày');
    }
    if (!empty($q['den'])) {
        $dk[] = 'g.ngay_thuc_hien<=?';
        $ts[] = ngay_hop_le($q['den'], 'Đến ngày');
    }
    if (!empty($q['chua_xong'])) {
        $dk[] = "g.trang_thai_cong_viec<>'DA_HOAN_THANH'";
    }
    return array_map('trinh_bay_ghi_chu', tat_ca(CHON_GHI_CHU . ' WHERE ' . implode(' AND ', $dk)
        . " ORDER BY COALESCE(g.han_chot_hoan_thanh, TIMESTAMP(g.ngay_thuc_hien, COALESCE(g.gio_bat_dau,'23:59:59'))) LIMIT 2000", $ts));
}
