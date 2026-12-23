<?php
// Vị trí cần thay và gợi ý người thay khi hủy, đổi ca (BR-17, UC-12).
declare(strict_types=1);

const SO_GOI_Y = 5;
const CHON_VT = 'SELECT v.*, r.ma_can_bo ma_roi, r.ho_ten ten_roi, r.so_dien_thoai sdt_roi, t.ma_can_bo ma_thay, t.ho_ten ten_thay, d.ten_dot, d.ky_hieu_phu, COALESCE(d.so_ngay_gap, 2) so_ngay_gap
    FROM vi_tri_can_thay v JOIN can_bo r ON r.id=v.nguoi_roi_id LEFT JOIN can_bo t ON t.id=v.can_bo_thay_id LEFT JOIN dot_thi d ON d.id=v.dot_thi_id';

function mo_vi_tri(array $pc, string $ly_do, string $ghi, ?string $inbox_id): void
{
    $v = ['id' => uuid(), 'phan_cong_goc_id' => $pc['id'], 'nguoi_roi_id' => $pc['can_bo_id'], 'ly_do' => $ly_do]
        + array_intersect_key($pc, array_flip(['dot_thi_id', 'loai_ky_thi', 'he', 'ngay_thi', 'ca_thi_ma', 'gio_bat_dau', 'gio_ket_thuc']))
        + ['trang_thai' => 'CAN_TIM', 'da_tu_choi' => '[]', 'created_at' => nay(), 'updated_at' => nay()];
    chen('vi_tri_can_thay', $v);
    ghi_log('vi_tri_can_thay', $v['id'], 'INSERT', null, $v, $ghi, $inbox_id);
}
function doi_vi_tri(array $v, array $moi, string $ghi, ?string $inbox_id = null): void
{
    sua('vi_tri_can_thay', $v['id'], $moi + ['updated_at' => nay()]);
    ghi_log('vi_tri_can_thay', $v['id'], 'UPDATE', $v, $moi + $v, $ghi, $inbox_id);
}
/** Mở hoặc đóng vị trí cần thay theo thay đổi vừa lưu của một phân công. Gọi trong cùng giao dịch. */
function dong_bo_vi_tri(array $cu, array $sau, string $ghi, ?string $inbox_id, string $nguon): void
{
    if ($cu['vai_tro'] === 'DU_PHONG') {
        return;
    }
    $dang_mo = tat_ca("SELECT * FROM vi_tri_can_thay WHERE phan_cong_goc_id=? AND trang_thai='CAN_TIM' FOR UPDATE", [$cu['id']]);
    $xin_huy = array_values(array_filter($dang_mo, fn($v) => $v['ly_do'] === 'HUY_CA'))[0] ?? null;
    $doi_ca = khoa_ca($sau) !== khoa_ca($cu);
    if ($sau['trang_thai_thong_tin'] === 'DA_HUY') {
        if ($xin_huy) {
            doi_vi_tri($xin_huy, ['trang_thai' => 'KHONG_CAN'], $ghi, $inbox_id);
        }
        return;
    }
    if ($doi_ca) {
        foreach ($dang_mo as $v) {
            if ($v['ly_do'] === 'DOI_CA' && khoa_ca($v) === khoa_ca($sau) && $v['nguoi_roi_id'] === $sau['can_bo_id']) {
                doi_vi_tri($v, ['trang_thai' => 'KHONG_CAN'], $ghi, $inbox_id); // người đó đã quay lại ca cũ
            }
        }
        if ($xin_huy) {
            doi_vi_tri($xin_huy, ['ly_do' => 'DOI_CA'], $ghi, $inbox_id);
        } elseif ($nguon === 'CAN_BO' && cac_ca(['ngay' => $cu['ngay_thi'], 'ca' => $cu['ca_thi_ma'], 'ky' => $cu['loai_ky_thi'], 'he' => $cu['he'], 'phu' => phu_cua($cu)])) {
            mo_vi_tri($cu, 'DOI_CA', $ghi, $inbox_id); // ca cũ không còn lớp nào thì không cần người thay
        }
        return;
    }
    if ($sau['yeu_cau_gan_nhat'] === 'HUY_CA') {
        if (!$xin_huy) {
            mo_vi_tri($cu, 'HUY_CA', $ghi, $inbox_id);
        }
        return;
    }
    if ($xin_huy) {
        doi_vi_tri($xin_huy, $sau['can_bo_id'] !== $cu['can_bo_id'] ? ['trang_thai' => 'DA_CO_NGUOI', 'can_bo_thay_id' => $sau['can_bo_id']] : ['trang_thai' => 'KHONG_CAN'], $ghi, $inbox_id);
    }
}

/** "Gấp" khi còn không quá so_ngay_gap ngày theo lịch; chỉ là nhãn, không chặn thao tác nào. */
function trinh_bay_vt(array $v): array
{
    $con = (int)(new DateTimeImmutable(substr(nay(), 0, 10)))->diff(new DateTimeImmutable($v['ngay_thi']))->format('%r%a');
    $v['nhan_ca'] = nhan_ca($v);
    $v['da_qua'] = "{$v['ngay_thi']} {$v['gio_ket_thuc']}" < nay();
    $v['gap'] = $v['trang_thai'] === 'CAN_TIM' && !$v['da_qua'] && $con <= $v['so_ngay_gap'];
    $v['con_ngay'] = $con;
    $v['da_tu_choi'] = json_decode($v['da_tu_choi'], true) ?: [];
    return $v;
}
function ds_vi_tri(array $q = []): array
{
    $tt = trong_ds($q['trang_thai'] ?? 'CAN_TIM', ['CAN_TIM' => 1, 'DA_CO_NGUOI' => 1, 'KHONG_CAN' => 1], 'Trạng thái');
    $ds = array_map('trinh_bay_vt', tat_ca(CHON_VT . ' WHERE v.trang_thai=? ORDER BY v.ngay_thi ' . ($tt === 'CAN_TIM' ? '' : 'DESC') . ', v.gio_bat_dau, v.created_at LIMIT 500', [$tt]));
    usort($ds, fn($a, $b) => [$a['da_qua'], !$a['gap']] <=> [$b['da_qua'], !$b['gap']]); // usort giữ thứ tự giờ thi khi bằng nhau
    return $ds;
}
function lay_vi_tri(string $id): array
{
    return trinh_bay_vt(mot(CHON_VT . ' WHERE v.id=?', [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy vị trí cần thay.', 404));
}

/**
 * Gợi ý người coi một ca: đang hoạt động, không trùng giờ, đủ 15 phút nghỉ, chưa từ chối và chưa rời chính ca này.
 * Thứ tự: dự phòng của chính ca đó, người không có cảnh báo, ít ca hơn trong đợt, mã cán bộ. Người bị loại được trả về kèm lý do.
 */
function goi_y_nguoi(array $ca, array $tu_choi = []): array
{
    $canh_bao = y_kien_can_bo();
    $du_phong = [];
    $dk = $ca['dot_thi_id'] ? 'dot_thi_id=?' : 'loai_ky_thi=? AND ngay_thi BETWEEN ? AND ?';
    $ts = $ca['dot_thi_id'] ? [$ca['dot_thi_id']] : [$ca['loai_ky_thi'], date('Y-m-d', strtotime("{$ca['ngay_thi']} -45 days")), date('Y-m-d', strtotime("{$ca['ngay_thi']} +45 days"))];
    $so_ca = truy_van("SELECT can_bo_id, COUNT(*) FROM ca_thi_phan_cong WHERE $dk AND vai_tro='CHINH' AND trang_thai_thong_tin<>'DA_HUY' AND yeu_cau_gan_nhat<>'HUY_CA' GROUP BY can_bo_id", $ts)->fetchAll(PDO::FETCH_KEY_PAIR);
    $loai = [];
    $cach = CACH_TOI_THIEU_PHUT * 60;
    [$bd, $kt] = [strtotime("{$ca['ngay_thi']} {$ca['gio_bat_dau']}"), strtotime("{$ca['ngay_thi']} {$ca['gio_ket_thuc']}")];
    foreach (tat_ca("SELECT can_bo_id, dot_thi_id, loai_ky_thi, he, ngay_thi, ca_thi_ma, gio_bat_dau, gio_ket_thuc, yeu_cau_gan_nhat, vai_tro FROM ca_thi_phan_cong WHERE ngay_thi=? AND trang_thai_thong_tin<>'DA_HUY'", [$ca['ngay_thi']]) as $p) {
        if ($p['vai_tro'] === 'DU_PHONG' && khoa_ca($p) === khoa_ca($ca)) {
            $du_phong[$p['can_bo_id']] = true;
            continue;
        }
        [$b, $k] = [strtotime("{$p['ngay_thi']} {$p['gio_bat_dau']}"), strtotime("{$p['ngay_thi']} {$p['gio_ket_thuc']}")];
        $khoang = gio_ngan($p['gio_bat_dau']) . '–' . gio_ngan($p['gio_ket_thuc']);
        if ($b < $kt && $bd < $k) {
            $loai[$p['can_bo_id']] = $p['yeu_cau_gan_nhat'] === 'HUY_CA' ? "Đang xin hủy ca {$p['ca_thi_ma']} cùng giờ" : "Trùng ca {$p['ca_thi_ma']} ($khoang)";
        } elseif ($p['yeu_cau_gan_nhat'] !== 'HUY_CA' && $b < $kt + $cach && $bd < $k + $cach) {
            $loai[$p['can_bo_id']] ??= 'Thiếu khoảng nghỉ ' . CACH_TOI_THIEU_PHUT . " phút với ca {$p['ca_thi_ma']} ($khoang)";
        }
    }
    foreach (tat_ca('SELECT nguoi_roi_id, dot_thi_id, loai_ky_thi, he, ngay_thi, ca_thi_ma FROM vi_tri_can_thay WHERE ngay_thi=?', [$ca['ngay_thi']]) as $v) {
        if (khoa_ca($v) === khoa_ca($ca)) {
            $loai[$v['nguoi_roi_id']] ??= 'Đã xin rời ca này';
        }
    }
    foreach ($tu_choi as $id) {
        $loai[$id] ??= 'Đã từ chối';
    }
    $duoc = $bi_loai = [];
    foreach (kho_can_bo()['id'] as $id => $cb) {
        if (!$cb['trang_thai_hoat_dong']) {
            continue;
        }
        $n = (int)($so_ca[$id] ?? 0);
        $x = array_intersect_key($cb, array_flip(['id', 'ma_can_bo', 'ho_ten', 'so_dien_thoai', 'don_vi_khoa'])) + ['so_ca' => $n];
        if (isset($loai[$id])) {
            $bi_loai[] = $x + ['ly_do' => $loai[$id]];
        } else {
            $cb_ = array_column($canh_bao[$id] ?? [], 'ten');
            $duoc[] = $x + ['du_phong' => isset($du_phong[$id]), 'canh_bao' => $cb_, 'ly_do' => (isset($du_phong[$id]) ? 'Là dự phòng của ca này, ' : 'Không trùng ca, ') . ($n ? "đang có $n ca trong đợt" : 'chưa có ca nào trong đợt')];
        }
    }
    usort($duoc, fn($a, $b) => [!$a['du_phong'], (bool)$a['canh_bao'], $a['so_ca'], $a['ma_can_bo']] <=> [!$b['du_phong'], (bool)$b['canh_bao'], $b['so_ca'], $b['ma_can_bo']]);
    usort($bi_loai, fn($a, $b) => strcmp($a['ma_can_bo'], $b['ma_can_bo']));
    return ['goi_y' => array_slice($duoc, 0, SO_GOI_Y), 'con_lai' => max(0, count($duoc) - SO_GOI_Y), 'bi_loai' => $bi_loai];
}
function goi_y_vi_tri(string $id): array
{
    $v = lay_vi_tri($id);
    return ['vi_tri' => $v] + ($v['trang_thai'] === 'CAN_TIM' ? goi_y_nguoi($v, $v['da_tu_choi']) : ['goi_y' => [], 'con_lai' => 0, 'bi_loai' => []]);
}
/** Gợi ý khi thêm người vào một ca, hoặc thay người của một phân công chưa có yêu cầu hủy. */
function goi_y_cho_ca(array $q): array
{
    $c = ca_trong_lich(ngay_hop_le($q['ngay_thi'] ?? null, 'Ngày thi'), (string)ma_ca_chuan($q['ca_thi_ma'] ?? ''),
        empty($q['loai_ky_thi']) ? null : trong_ds($q['loai_ky_thi'], KY_THI, 'Loại kỳ thi'), empty($q['he']) ? null : trong_ds($q['he'], HE, 'Hệ'), null, isset($q['ky_hieu_phu']) ? (string)$q['ky_hieu_phu'] : null);
    return ['ca' => $c] + goi_y_nguoi($c);
}

function khoa_vi_tri(string $id): array
{
    $v = mot('SELECT * FROM vi_tri_can_thay WHERE id=? FOR UPDATE', [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy vị trí cần thay.', 404);
    if ($v['trang_thai'] !== 'CAN_TIM') {
        throw new Loi('DA_XONG', $v['trang_thai'] === 'DA_CO_NGUOI' ? 'Vị trí này đã có người thay.' : 'Vị trí này đã đánh dấu không cần thay.', 409);
    }
    return $v;
}
function tu_choi_vi_tri(string $id, array $d): array
{
    giao_dich(function () use ($id, $d) {
        $v = khoa_vi_tri($id);
        $cb = kho_can_bo()['id'][(string)($d['can_bo_id'] ?? '')] ?? throw new Loi('CAN_BO', 'Không tìm thấy cán bộ.');
        $ds = json_decode($v['da_tu_choi'], true) ?: [];
        $ds = empty($d['bo_tu_choi']) ? array_values(array_unique([...$ds, $cb['id']])) : array_values(array_diff($ds, [$cb['id']]));
        doi_vi_tri($v, ['da_tu_choi' => json($ds)], "{$cb['ho_ten']} ({$cb['ma_can_bo']}) " . (empty($d['bo_tu_choi']) ? 'không nhận ca' : 'có thể nhận ca lại'));
    });
    return goi_y_vi_tri($id);
}
/** Chọn người thay. Ca bị hủy: chính phân công cũ chuyển sang người mới. Ca trống do đổi ca: người mới nhận một phân công. */
function chon_nguoi_thay(string $id, array $d): array
{
    return giao_dich(function () use ($id, $d) {
        $v = khoa_vi_tri($id);
        $khan = !empty($d['bo_tri_khan_cap']);
        $cb = kho_can_bo()['id'][(string)($d['can_bo_id'] ?? '')] ?? throw new Loi('CAN_BO', 'Cần chọn người thay.');
        $ly_do = $khan ? can_ly_do($d['ly_do'] ?? null) : (chu($d['ly_do'] ?? null, 1000) ?? "{$cb['ho_ten']} ({$cb['ma_can_bo']}) nhận thay");
        if ($cb['id'] === $v['nguoi_roi_id']) {
            throw new Loi('NGUOI_CU', 'Đây là người vừa xin rời ca này. Nếu họ nhận lại, hãy chọn "Giữ lại" ở phân công.');
        }
        if ($v['ly_do'] === 'HUY_CA') {
            $pc = cap_nhat_pc($v['phan_cong_goc_id'], ['can_bo_id' => $cb['id'], 'yeu_cau_gan_nhat' => 'THAY_THE'], $ly_do, $khan);
        } else {
            $pc = tao_pc(['ngay_thi' => $v['ngay_thi'], 'ca_thi_ma' => $v['ca_thi_ma'], 'loai_ky_thi' => $v['loai_ky_thi'], 'he' => $v['he'], 'ky_hieu_phu' => phu_cua($v), 'can_bo_id' => $cb['id'], 'bo_tri_khan_cap' => $khan, 'ly_do' => $ly_do], '', null, 'NHAN_THAY');
            doi_vi_tri($v, ['trang_thai' => 'DA_CO_NGUOI', 'can_bo_thay_id' => $cb['id']], $ly_do);
        }
        return ['vi_tri' => lay_vi_tri($id), 'phan_cong' => $pc];
    });
}
/** Không cần thay. Với tin hủy, việc này hủy hẳn phân công. */
function dong_vi_tri(string $id, array $d): array
{
    $ly_do = can_ly_do($d['ly_do'] ?? null);
    return giao_dich(function () use ($id, $ly_do) {
        $v = khoa_vi_tri($id);
        if ($v['ly_do'] === 'HUY_CA') {
            huy_pc($v['phan_cong_goc_id'], ['ly_do' => $ly_do]);
        } else {
            doi_vi_tri($v, ['trang_thai' => 'KHONG_CAN'], $ly_do);
        }
        return lay_vi_tri($id);
    });
}
