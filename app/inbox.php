<?php
// Inbox: tiếp nhận tin, đối chiếu với lịch thi và phân công, xác nhận từng nội dung (UC-01, UC-12, BR-01, BR-10, BR-11, BR-13).
declare(strict_types=1);

const YEU_CAU_TIN = YEU_CAU + ['DOI_CHEO' => 'Đổi ca cho nhau'];
const TRUONG_SUA_TIN = ['loai', 'yeu_cau', 'can_bo_id', 'ngay_thi', 'ca_thi_ma', 'loai_ky_thi', 'he', 'ky_hieu_phu', 'phong_thi', 'den_ngay', 'den_ca', 'nguoi_thay_id', 'phan_cong_id', 'phan_cong_2_id',
    'tieu_de', 'noi_dung_chi_tiet', 'ngay_thuc_hien', 'gio_bat_dau', 'gio_ket_thuc', 'han_chot_hoan_thanh', 'nhom_cong_viec', 'can_bo_lien_quan_id'];

/** Phân công còn hiệu lực khớp với những gì tin nhắn nêu; không nêu ngày thì chỉ xét các ca từ hôm nay. */
function pc_khop(?string $can_bo_id, ?string $ngay, ?string $ca, ?string $ky, ?string $he = null, ?string $gio = null, ?string $phu = null): array
{
    $dk = ["p.trang_thai_thong_tin<>'DA_HUY'", $ngay ? 'p.ngay_thi=?' : 'p.ngay_thi>=?'];
    $ts = [$ngay ?? substr(nay(), 0, 10)];
    foreach (['p.can_bo_id=?' => $can_bo_id, 'p.ca_thi_ma=?' => $ca, 'p.loai_ky_thi=?' => $ky, 'p.he=?' => $he, 'p.gio_bat_dau=?' => $ca ? null : $gio] as $sql => $v) {
        if ($v) {
            $dk[] = $sql;
            $ts[] = $v;
        }
    }
    if ($phu !== null) {
        $dk[] = "COALESCE(d.ky_hieu_phu,'')=?";
        $ts[] = $phu;
    }
    return array_map('trinh_bay_pc', tat_ca(CHON_PC . ' WHERE ' . implode(' AND ', $dk) . ' ORDER BY p.ngay_thi, p.gio_bat_dau LIMIT 50', $ts));
}
/** Đối chiếu một nội dung của tin $t: tìm phân công, ca đích, lỗi chặn lưu (loi), điều cần admin nhìn lại (can_soat) và xung đột lịch. */
function doi_chieu(array $n, array $t): array
{
    $n = array_diff_key($n, ['loi' => 1, 'xung_dot' => 1, 'ung_vien' => 1, 'phan_cong' => 1]) + noi_dung_trong();
    $loi = [];
    $n['ung_vien'] = [];
    $n['xung_dot'] = $n['phan_cong'] = null;
    if ($n['loai'] === null) {
        $loi[] = 'Chưa rõ đây là ca thi hay ghi chú, hãy chọn loại nội dung';
    } elseif ($n['loai'] === 'GHI_CHU') {
        if (mb_strlen($n['tieu_de'] ?? '') < 5) {
            $loi[] = 'Tiêu đề ghi chú phải có ít nhất 5 ký tự';
        }
        if (!$n['ngay_thuc_hien']) {
            $loi[] = 'Chưa có ngày thực hiện';
        }
        if ($n['han_chot_hoan_thanh'] && $n['han_chot_hoan_thanh'] < nay()) {
            $loi[] = 'Hạn chót hoàn thành không được nhỏ hơn thời điểm hiện tại';
        }
    } else {
        doi_chieu_ca($n, $loi);
        if ($n['yeu_cau'] === 'HUY_CA' && ($x = loi_gio_gui($t))) {
            $loi[] = $x;
        }
    }
    $n['loi'] = $loi;
    return $n;
}
function doi_chieu_ca(array &$n, array &$loi): void
{
    $kho = kho_can_bo()['id'];
    $yc = $n['yeu_cau'];
    if (!$yc) {
        $loi[] = 'Chưa rõ loại yêu cầu (đăng ký, hủy, đổi hay thay)';
    }
    $chon = $n['phan_cong_id'] ? mot(CHON_PC . ' WHERE p.id=?', [$n['phan_cong_id']]) : null;
    if ($chon) {
        [$n['can_bo_id'], $n['ngay_thi'], $n['ca_thi_ma'], $n['loai_ky_thi'], $n['he'], $n['ky_hieu_phu']] = [$chon['can_bo_id'], $chon['ngay_thi'], $chon['ca_thi_ma'], $chon['loai_ky_thi'], $chon['he'], (string)$chon['ky_hieu_phu']];
    }
    if ($n['can_bo_id'] && !isset($kho[$n['can_bo_id']])) {
        $n['can_bo_id'] = null;
    }
    // "CB02 coi thay" mà CB02 không có ca đó nhưng người kia có: hai vai bị đảo.
    if ($yc === 'THAY_THE' && !$chon && $n['can_bo_id'] && $n['nguoi_thay_id'] && !pc_khop($n['can_bo_id'], $n['ngay_thi'], $n['ca_thi_ma'], $n['loai_ky_thi'], $n['he'], null, $n['ky_hieu_phu'])
        && pc_khop($n['nguoi_thay_id'], $n['ngay_thi'], $n['ca_thi_ma'], $n['loai_ky_thi'], $n['he'], null, $n['ky_hieu_phu'])) {
        [$n['can_bo_id'], $n['nguoi_thay_id']] = [$n['nguoi_thay_id'], $n['can_bo_id']];
        [$n['ma_tim'], $n['thay_tim']] = [$n['thay_tim'], $n['ma_tim']];
    }
    if (!$n['can_bo_id']) {
        $loi[] = $n['ma_tim'] ? "Mã cán bộ {$n['ma_tim']} không có trong danh mục, hãy chọn đúng người" : ($n['ten_tim'] ? "Tin chỉ ghi tên \"{$n['ten_tim']}\", hãy chọn đúng mã cán bộ" : 'Tin không ghi mã cán bộ, hãy chọn người');
        if ($n['ngay_thi'] && $n['ca_thi_ma'] && $yc !== 'DANG_KY') {
            $n['ung_vien'] = pc_khop(null, $n['ngay_thi'], $n['ca_thi_ma'], $n['loai_ky_thi'], $n['he'], null, $n['ky_hieu_phu']);
        }
    } elseif ($yc === 'DANG_KY' && !$kho[$n['can_bo_id']]['trang_thai_hoat_dong']) {
        $loi[] = "{$kho[$n['can_bo_id']]['ho_ten']} đang ngừng hoạt động trong danh mục";
    }
    if (!$yc) {
        return;
    }
    if ($yc === 'DANG_KY') {
        if (!$n['ngay_thi'] || (!$n['ca_thi_ma'] && !$n['gio'])) {
            $loi[] = 'Tin thiếu ' . (!$n['ngay_thi'] ? 'ngày thi' : 'ca thi');
            return;
        }
        $ca = ca_dich($n['ngay_thi'], $n['ca_thi_ma'], $n['loai_ky_thi'], $n['he'], $n['gio'], $loi, $n['ky_hieu_phu']);
        if ($ca) {
            [$n['ca_thi_ma'], $n['loai_ky_thi'], $n['he'], $n['ky_hieu_phu'], $n['nhan_ca'], $n['gio_ca']] = [$ca['ca_thi_ma'], $ca['loai_ky_thi'], $ca['he'], (string)$ca['ky_hieu_phu'], $ca['nhan_ca'], [$ca['gio_bat_dau'], $ca['gio_ket_thuc']]];
            soat_gio($n, $ca);
            if ($n['can_bo_id'] && pc_khop($n['can_bo_id'], $n['ngay_thi'], $n['ca_thi_ma'], $n['loai_ky_thi'], $n['he'], null, $n['ky_hieu_phu'])) {
                $loi[] = 'Cán bộ này đã được phân công ở ca này';
            } elseif ($n['can_bo_id']) {
                $n['xung_dot'] = xung_dot_cua($n['can_bo_id'], $ca, []);
            }
        }
        return;
    }
    // Hủy, đổi, thay: phải tìm được đúng một phân công đã có (BR-10).
    $pc = $chon ? trinh_bay_pc($chon) : null;
    if ($pc && $pc['trang_thai_thong_tin'] === 'DA_HUY') {
        $loi[] = 'Phân công đã chọn đã bị hủy';
        $pc = null;
    } elseif (!$pc && $n['can_bo_id']) {
        $khop = pc_khop($n['can_bo_id'], $n['ngay_thi'], $n['ca_thi_ma'], $n['loai_ky_thi'], $n['he'], $n['gio'], $n['ky_hieu_phu']);
        if (count($khop) === 1) {
            $pc = $khop[0];
        } else {
            $n['ung_vien'] = $khop ?: pc_khop($n['can_bo_id'], null, null, null);
            $mo_ta = trim(($n['ca_thi_ma'] ? "ca {$n['ca_thi_ma']} " : '') . ($n['ngay_thi'] ? 'ngày ' . ngay_vn($n['ngay_thi']) : ''));
            $loi[] = $khop ? 'Có ' . count($khop) . ' phân công phù hợp, hãy chọn đúng ca cần sửa' : 'Không tìm thấy phân công' . ($mo_ta ? " $mo_ta" : '') . ' của cán bộ này';
        }
    }
    if ($pc) {
        $n['phan_cong'] = $pc;
        [$n['ngay_thi'], $n['ca_thi_ma'], $n['loai_ky_thi'], $n['he'], $n['ky_hieu_phu'], $n['nhan_ca']] = [$pc['ngay_thi'], $pc['ca_thi_ma'], $pc['loai_ky_thi'], $pc['he'], (string)$pc['ky_hieu_phu'], $pc['nhan_ca']];
        soat_gio($n, $pc);
        if ($yc === 'HUY_CA' && $pc['cho_thay_nguoi']) {
            $loi[] = 'Ca này đã có yêu cầu hủy đang chờ người thay';
        }
    }
    if ($yc === 'DOI_CA') {
        if (!$n['den_ca'] && !$n['den_ngay']) {
            $loi[] = 'Tin chưa ghi ca muốn đổi sang';
        } else {
            $n['den_ngay'] ??= $n['ngay_thi'];
            $n['den_ca'] ??= $n['ca_thi_ma'];
            $ca = $n['den_ngay'] && $n['den_ca'] ? ca_dich($n['den_ngay'], $n['den_ca'], $pc['loai_ky_thi'] ?? $n['loai_ky_thi'], $pc['he'] ?? $n['he'], null, $loi, $pc ? (string)$pc['ky_hieu_phu'] : null) : null;
            if ($pc && $ca && $ca['ngay_thi'] === $pc['ngay_thi'] && $ca['ca_thi_ma'] === $pc['ca_thi_ma'] && $ca['he'] === $pc['he']) {
                $loi[] = 'Ca muốn đổi sang trùng với ca hiện tại';
            } elseif ($pc && $ca) {
                $n['xung_dot'] = xung_dot_cua($pc['can_bo_id'], $ca, [$pc['id']]);
            }
        }
    } elseif ($yc === 'THAY_THE' || $yc === 'DOI_CHEO') {
        $thay = $kho[$n['nguoi_thay_id'] ?? ''] ?? null;
        $pc2 = $yc === 'DOI_CHEO' && $n['phan_cong_2_id'] ? mot(CHON_PC . " WHERE p.id=? AND p.trang_thai_thong_tin<>'DA_HUY'", [$n['phan_cong_2_id']]) : null;
        if ($pc2) {
            $thay = $kho[$pc2['can_bo_id']];
            $n['nguoi_thay_id'] = $thay['id'];
        }
        if (!$thay) {
            $loi[] = $n['thay_tim'] ? "Chưa xác định được người thay \"{$n['thay_tim']}\"" : ($yc === 'DOI_CHEO' ? 'Chưa rõ người đổi ca cùng' : 'Tin chưa ghi người thay');
        } elseif ($thay['id'] === $n['can_bo_id']) {
            $loi[] = 'Người thay trùng với người đang coi';
        } elseif ($yc === 'THAY_THE') {
            if (!$thay['trang_thai_hoat_dong']) {
                $loi[] = "{$thay['ho_ten']} đang ngừng hoạt động trong danh mục";
            }
            $n['xung_dot'] = $pc ? xung_dot_cua($thay['id'], $pc, [$pc['id']]) : null;
        } else {
            $khop = $pc2 ? [$pc2] : pc_khop($thay['id'], $n['den_ngay'], $n['den_ca'], $n['loai_ky_thi']);
            if (count($khop) !== 1) {
                $loi[] = $khop ? "Có nhiều phân công phù hợp của {$thay['ho_ten']}, hãy chọn một" : "Không tìm thấy phân công của {$thay['ho_ten']} để đổi";
                $n['ung_vien_2'] = $khop ?: pc_khop($thay['id'], null, null, null);
            } else {
                $n['phan_cong_2'] = trinh_bay_pc($khop[0]);
                [$n['den_ngay'], $n['den_ca']] = [$khop[0]['ngay_thi'], $khop[0]['ca_thi_ma']];
                if ($pc) {
                    $n['xung_dot'] = trim(xung_dot_cua($thay['id'], $pc, [$pc['id'], $khop[0]['id']]) . ' ' . xung_dot_cua($pc['can_bo_id'], $khop[0], [$pc['id'], $khop[0]['id']])) ?: null;
                }
            }
        }
    }
}
function ca_dich(string $ngay, ?string $ma, ?string $ky, ?string $he, ?string $gio, array &$loi, ?string $phu = null): ?array
{
    $ds = array_values(array_filter(cac_ca(['ngay' => $ngay, 'ca' => $ma, 'ky' => $ky, 'he' => $he, 'phu' => $phu]), fn($c) => $ma || $c['gio_bat_dau'] === $gio));
    if (count($ds) === 1) {
        return $ds[0];
    }
    $loi[] = $ds ? 'Có nhiều ca phù hợp (' . implode(', ', array_column($ds, 'nhan_ca')) . '), hãy chọn đúng ca' : 'Lịch thi không có ' . ($ma ? "ca $ma" : 'ca bắt đầu lúc ' . gio_ngan($gio)) . ' ngày ' . ngay_vn($ngay);
    return null;
}
function soat_gio(array &$n, array $ca): void
{
    $cau = 'Giờ trong tin (' . gio_ngan($n['gio']) . ') khác giờ của ca (' . gio_ngan($ca['gio_bat_dau']) . ')';
    if ($n['gio'] && $n['gio'] !== $ca['gio_bat_dau'] && !in_array($cau, $n['can_soat'], true)) {
        $n['can_soat'][] = $cau;
    }
}
function xung_dot_cua(string $can_bo_id, array $c, array $bo_qua): ?string
{
    $ds = tim_xung_dot($can_bo_id, $c['ngay_thi'], $c['gio_bat_dau'], $c['gio_ket_thuc'], $bo_qua, khoa_ca($c));
    return $ds ? cau_xung_dot(kho_can_bo()['id'][$can_bo_id]['ho_ten'], $ds) : null;
}

function chu_ky_noi_dung(array $n): ?string
{
    $kho = kho_can_bo()['id'];
    $ma = $kho[$n['can_bo_id'] ?? '']['ma_can_bo'] ?? $n['ma_tim'] ?? null;
    return $n['loai'] === 'CA_THI' && $ma && $n['ngay_thi'] && $n['ca_thi_ma'] && $n['yeu_cau'] ? implode('|', [$ma, $n['ngay_thi'], $n['ca_thi_ma'], $n['yeu_cau'], empty($n['he']) ? '' : "{$n['he']}/{$n['ky_hieu_phu']}"]) : null;
}
/** Hai chữ ký trùng nhau khi cùng người, ngày, ca, yêu cầu và không biết rõ là hai hệ hoặc hai đợt khác nhau. */
function chu_ky_trung(array $a, array $b): bool
{
    foreach ($a as $x) {
        foreach ($b as $y) {
            [$tx, $ty] = [strrpos($x, '|'), strrpos($y, '|')];
            [$hx, $hy] = [substr($x, $tx + 1), substr($y, $ty + 1)];
            if (substr($x, 0, $tx) === substr($y, 0, $ty) && ($hx === '' || $hy === '' || $hx === $hy)) {
                return true;
            }
        }
    }
    return false;
}
/** Tin đã nhận trong 7 ngày gần nhất có cùng người, ca và loại yêu cầu, hoặc cùng nguyên văn (BR-11). */
function tim_tin_trung(string $tin, array $ds): ?string
{
    $ck = array_filter(array_map('chu_ky_noi_dung', $ds));
    $goc = khoa_ten($tin);
    foreach (tat_ca("SELECT id, noi_dung_goc, nguoi_gui_id, du_lieu_boc_tach FROM tin_nhan_inbox WHERE created_at>=? AND trang_thai_thong_tin<>'DA_HUY' ORDER BY created_at DESC", [bay_gio()->modify('-7 days')->format('Y-m-d H:i:s')]) as $c) {
        // Yêu cầu đã bị từ chối thì gửi lại không phải là tin trùng.
        $con = array_filter(json_decode($c['du_lieu_boc_tach'], true) ?: [], fn($n) => $n['trang_thai'] !== 'BO_QUA');
        if (khoa_ten($c['noi_dung_goc']) === $goc && (!$c['nguoi_gui_id'] || $con) || chu_ky_trung($ck, array_filter(array_column($con, 'chu_ky')))) {
            return $c['id'];
        }
    }
    return null;
}
/** Phần lưu vào CSDL: bỏ các kết quả đối chiếu vì chúng được tính lại mỗi lần mở. */
function gon_noi_dung(array $n): array
{
    return ['chu_ky' => chu_ky_noi_dung($n)] + array_diff_key($n, array_flip(['loi', 'xung_dot', 'ung_vien', 'ung_vien_2', 'phan_cong', 'phan_cong_2', 'gio_ca', 'chu_ky']));
}
function phan_tich_tin(array $d): array
{
    $tin = chu($d['noi_dung'] ?? null, 10000) ?? throw new Loi('TRONG', 'Hãy dán nội dung tin nhắn.');
    [$gui, $than] = tach_gio_gui($tin);
    $gui = empty($d['gui_luc']) ? $gui : thoi_diem_hop_le($d['gui_luc'], 'Giờ gửi tin');
    $gio = kiem_gio_gui($gui) + ['quyet_dinh_ngoai_gio' => null];
    $ds = array_map(fn($n) => doi_chieu($n, $gio), boc_tach($than));
    $loi = array_unique(array_merge(...array_map(fn($n) => [...$n['loi'], ...$n['can_soat'], ...($n['xung_dot'] ? [$n['xung_dot']] : [])], $ds)));
    return giao_dich(function () use ($d, $tin, $ds, $loi, $gio) {
        $trung = tim_tin_trung($tin, $ds);
        $id = uuid();
        chen('tin_nhan_inbox', $gio + ['id' => $id, 'noi_dung_goc' => $tin, 'nguon_tin' => chu($d['nguon_tin'] ?? null, 50) ?? 'Zalo', 'du_lieu_boc_tach' => json(array_map('gon_noi_dung', $ds)),
            'trang_thai_thong_tin' => $loi || $trung ? 'CHO_XAC_MINH' : 'MOI_TIEP_NHAN', 'ly_do_cho_xac_minh' => $loi ? implode('; ', $loi) : null, 'co_nghi_van_trung' => $trung ? 1 : 0, 'trung_voi_inbox_id' => $trung,
            'nguoi_tiep_nhan_id' => nguoi_dung_id(), 'created_at' => nay()]);
        return lay_tin($id);
    });
}
function lay_tin(string $id): array
{
    $t = mot('SELECT * FROM tin_nhan_inbox WHERE id=?', [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy tin nhắn.', 404);
    $t['noi_dung'] = array_map(fn($n) => $n['trang_thai'] === 'CHO' ? kem_goi_y(doi_chieu($n, $t)) : $n, json_decode($t['du_lieu_boc_tach'] ?? '[]', true));
    unset($t['du_lieu_boc_tach']);
    $t['tin_cu'] = $t['trung_voi_inbox_id'] ? mot('SELECT id, noi_dung_goc, nguon_tin, trang_thai_thong_tin, created_at FROM tin_nhan_inbox WHERE id=?', [$t['trung_voi_inbox_id']]) : null;
    return $t;
}
function kem_goi_y(array $n): array
{
    $kho = kho_can_bo()['id'];
    $ten = fn($ds) => array_values(array_filter(array_map(fn($id) => isset($kho[$id]) ? array_intersect_key($kho[$id], ['id' => 1, 'ma_can_bo' => 1, 'ho_ten' => 1, 'don_vi_khoa' => 1]) : null, $ds)));
    return ['goi_y_nguoi' => $ten($n['goi_y']), 'goi_y_nguoi_thay' => $ten($n['goi_y_thay'])] + $n;
}
function ds_tin(array $q): array
{
    $dk = empty($q['trang_thai']) ? "trang_thai_thong_tin<>'DA_HUY'" : 'trang_thai_thong_tin=?';
    $ts = empty($q['trang_thai']) ? [] : [trong_ds($q['trang_thai'], TT_TIN, 'Trạng thái')];
    if (!empty($q['can_xu_ly'])) {
        [$dk, $ts] = ["trang_thai_thong_tin IN ('MOI_TIEP_NHAN','CHO_XAC_MINH')", []];
    }
    $ds = tat_ca("SELECT id, noi_dung_goc, nguon_tin, nguoi_gui_id IS NOT NULL tu_trang_can_bo, trang_thai_thong_tin, ly_do_cho_xac_minh, gui_luc, ngoai_gio_hanh_chinh, quyet_dinh_ngoai_gio, co_nghi_van_trung, xu_ly_trung, created_at FROM tin_nhan_inbox WHERE $dk ORDER BY created_at DESC LIMIT 300", $ts);
    foreach ($ds as &$t) {
        $t['noi_dung_goc'] = mb_strimwidth($t['noi_dung_goc'], 0, 300, '…');
    }
    return $ds;
}
/** Ghép phần admin sửa trên màn hình vào nội dung đã bóc tách. */
function ghep_sua(array $n, array $d): array
{
    foreach (array_intersect_key($d, array_flip(TRUONG_SUA_TIN)) as $k => $v) {
        if ($k === 'ky_hieu_phu') {
            $n[$k] = is_string($v) ? mb_substr($v, 0, 10) : null; // chuỗi rỗng nghĩa là ca không có ký hiệu phụ
            continue;
        }
        $v = is_scalar($v) ? chu($v, $k === 'noi_dung_chi_tiet' ? 10000 : 200) : null;
        $n[$k] = $v === null ? null : match ($k) {
            'loai' => trong_ds($v, ['CA_THI' => 1, 'GHI_CHU' => 1], 'Loại nội dung'), 'yeu_cau' => trong_ds($v, YEU_CAU_TIN, 'Loại yêu cầu'), 'loai_ky_thi' => trong_ds($v, KY_THI, 'Loại kỳ thi'), 'he' => trong_ds($v, HE, 'Hệ'),
            'ngay_thi', 'den_ngay', 'ngay_thuc_hien' => ngay_hop_le($v), 'ca_thi_ma', 'den_ca' => ma_ca_chuan($v), 'gio_bat_dau', 'gio_ket_thuc' => gio_hop_le($v),
            'han_chot_hoan_thanh' => thoi_diem_hop_le($v, 'Hạn chót'), default => $v
        };
    }
    return $n;
}
function lay_noi_dung(array $t, mixed $ma): array
{
    $ds = json_decode($t['du_lieu_boc_tach'], true);
    foreach ($ds as $i => $n) {
        if ($n['ma'] === $ma) {
            return [$ds, $i];
        }
    }
    throw new Loi('NOI_DUNG', 'Không tìm thấy nội dung này trong tin.', 404);
}
/** Tính lại đối chiếu theo phần admin vừa sửa, không lưu. */
function thu_noi_dung(string $id, array $d): array
{
    $t = mot('SELECT * FROM tin_nhan_inbox WHERE id=?', [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy tin nhắn.', 404);
    [$ds, $i] = lay_noi_dung($t, $d['ma'] ?? null);
    return kem_goi_y(doi_chieu(ghep_sua($ds[$i], (array)($d['du_lieu'] ?? [])), $t));
}
function xac_nhan_tin(array $d): array
{
    $kq = giao_dich(function () use ($d) {
        $id = (string)($d['id'] ?? '');
        $t = mot('SELECT * FROM tin_nhan_inbox WHERE id=? FOR UPDATE', [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy tin nhắn.', 404);
        if ($t['trang_thai_thong_tin'] === 'DA_HUY') {
            throw new Loi('DA_HUY', 'Tin nhắn này đã được gộp hoặc xóa.', 409);
        }
        if ($t['co_nghi_van_trung'] && !$t['xu_ly_trung']) {
            throw new Loi('NGHI_TRUNG', 'Tin nghi vấn trùng. Hãy chọn gộp, xóa hoặc giữ lại trước.', 409);
        }
        [$ds, $i] = lay_noi_dung($t, $d['ma'] ?? null);
        if ($ds[$i]['trang_thai'] !== 'CHO') {
            throw new Loi('DA_XONG', 'Nội dung này đã được xử lý.', 409);
        }
        if ($t['nguoi_gui_id']) {
            // Yêu cầu từ trang riêng được duyệt đúng như cán bộ đã gửi.
            $d['du_lieu'] = [];
            if (empty($d['bo_qua']) && da_bat_dau(['gio_bat_dau' => $ds[$i]['gio_cua_ca'][0]] + $ds[$i])) {
                throw new Loi('DA_QUA', 'Ca này đã bắt đầu hoặc đã qua nên không duyệt được nữa.', 409);
            }
            if (empty($d['bo_qua']) && !$ds[$i]['can_bo_id']) {
                throw new Loi('CHUA_KHOP', 'Người gửi chưa được xác nhận là ai. Hãy xác nhận ở mục Tài khoản cán bộ trước.', 409);
            }
            if (empty($d['bo_qua'])) {
                gan_khi_duyet($t['nguoi_gui_id'], $ds[$i]);
            }
        }
        $kq = [];
        if (!empty($d['bo_qua'])) {
            $ds[$i] = ['trang_thai' => 'BO_QUA', 'phan_hoi' => $t['nguoi_gui_id'] ? can_ly_do($d['ly_do'] ?? null) : chu($d['ly_do'] ?? null, 500)] + $ds[$i];
        } else {
            $n = doi_chieu(ghep_sua($ds[$i], (array)($d['du_lieu'] ?? [])), $t);
            if ($n['loi']) {
                throw new Loi('CHO_XAC_MINH', implode('. ', $n['loi']) . '.', 422, ['noi_dung' => kem_goi_y($n)]);
            }
            if ($n['can_soat'] && empty($d['da_soat'])) {
                throw new Loi('CAN_SOAT', implode('. ', $n['can_soat']) . '. Hãy đánh dấu "Đã kiểm tra" nếu đúng.', 422);
            }
            $kq = luu_noi_dung($n, $d, $t);
            $ds[$i] = ['trang_thai' => 'DA_XAC_NHAN', 'ban_ghi_id' => $kq['ban_ghi_id'] ?? null, 'tom_tat' => $kq['tom_tat'] ?? null] + gon_noi_dung($n);
        }
        if ($t['nguoi_gui_id']) {
            $tb = tich_thong_bao('inbox_id', $id);
            if ($ds[$i]['trang_thai'] === 'DA_XAC_NHAN') {
                bao_chap_nhan($t, $ds[$i], $tb[0] ?? null);
            }
            ghi_log('tin_nhan_inbox', $id, 'UPDATE', ['trang_thai' => 'CHO'], ['trang_thai' => $ds[$i]['trang_thai']], $ds[$i]['trang_thai'] === 'BO_QUA' ? $ds[$i]['phan_hoi'] : 'Chấp nhận yêu cầu của cán bộ', $id);
        }
        $con = array_filter($ds, fn($n) => $n['trang_thai'] === 'CHO');
        sua('tin_nhan_inbox', $id, ['du_lieu_boc_tach' => json($ds)] + ($con ? [] : ['trang_thai_thong_tin' => 'DA_XAC_MINH', 'ly_do_cho_xac_minh' => null]));
        return $kq;
    });
    return ['ket_qua' => $kq, 'tin' => lay_tin((string)$d['id'])];
}
function luu_noi_dung(array $n, array $d, array $t): array
{
    if ($n['loai'] === 'GHI_CHU') {
        $g = tao_ghi_chu(['noi_dung_chi_tiet' => $n['noi_dung_chi_tiet'] ?? $n['trich']] + $n, $t['id']);
        return ['ban_ghi_id' => $g['id'], 'loai' => 'GHI_CHU', 'tom_tat' => "Đã tạo ghi chú: {$g['tieu_de']}"];
    }
    $khan = !empty($d['bo_tri_khan_cap']);
    $them = chu($d['ly_do'] ?? null, 900);
    if ($khan) {
        can_ly_do($them);
    }
    $ly_do = 'Tin nhắn ' . ($t['nguon_tin'] ?? '') . ': ' . mb_strtolower(YEU_CAU_TIN[$n['yeu_cau']]) . ($them ? ". $them" : '');
    if ($n['yeu_cau'] === 'DANG_KY') {
        if ($t['nguoi_gui_id']) {
            kiem_phong(ca_trong_lich($n['ngay_thi'], $n['ca_thi_ma'], $n['loai_ky_thi'], $n['he'], null, (string)$n['ky_hieu_phu']), $n['phong_thi'], [], true);
        }
        $p = tao_pc(array_intersect_key($n, array_flip(['ngay_thi', 'ca_thi_ma', 'loai_ky_thi', 'he', 'ky_hieu_phu', 'can_bo_id', 'phong_thi'])) + ['bo_tri_khan_cap' => $khan, 'ly_do' => $ly_do], '', $t['id']);
        return ['ban_ghi_id' => $p['id'], 'loai' => 'PHAN_CONG', 'tom_tat' => "Đã phân công {$p['ho_ten']} coi " . ten_ca($p)];
    }
    $pc = $n['phan_cong'];
    $moi = match ($n['yeu_cau']) {
        'HUY_CA' => ['yeu_cau_gan_nhat' => 'HUY_CA', 'trang_thai_thong_tin' => 'DA_XAC_MINH', 'trang_thai_cong_viec' => 'CHUA_LAM'],
        'DOI_CA' => ca_trong_lich($n['den_ngay'], $n['den_ca'], $pc['loai_ky_thi'], $pc['he'], null, (string)$pc['ky_hieu_phu']) + ['lich_thi_id' => null, 'phong_thi' => null, 'yeu_cau_gan_nhat' => 'DOI_CA'],
        'THAY_THE' => ['can_bo_id' => $n['nguoi_thay_id'], 'yeu_cau_gan_nhat' => 'THAY_THE'],
        'DOI_CHEO' => null
    };
    if ($moi === null) {
        doi_cheo($pc['id'], $n['phan_cong_2']['id'], $ly_do, $khan, $t['id']);
        return ['ban_ghi_id' => $pc['id'], 'loai' => 'PHAN_CONG', 'tom_tat' => "Đã đổi ca cho nhau: {$pc['ho_ten']} và {$n['phan_cong_2']['ho_ten']}"];
    }
    $p = cap_nhat_pc($pc['id'], $moi, $ly_do, $khan, $t['id']);
    $vt = in_array($n['yeu_cau'], ['HUY_CA', 'DOI_CA'], true) ? gia_tri("SELECT id FROM vi_tri_can_thay WHERE phan_cong_goc_id=? AND trang_thai='CAN_TIM' ORDER BY updated_at DESC, created_at DESC LIMIT 1", [$pc['id']]) : null;
    $cau = match ($n['yeu_cau']) {
        'HUY_CA' => "{$pc['ho_ten']} xin hủy " . ten_ca($pc), 'DOI_CA' => "{$pc['ho_ten']} đổi từ " . ten_ca($pc) . ' sang ' . ten_ca($p), default => "{$p['ho_ten']} thay {$pc['ho_ten']} coi " . ten_ca($p)
    };
    return ['ban_ghi_id' => $pc['id'], 'loai' => 'PHAN_CONG', 'tom_tat' => $cau, 'vi_tri_id' => $vt ?: null];
}
function xu_ly_tin_trung(string $id, array $d): array
{
    $cach = trong_ds($d['cach'] ?? null, ['GOP' => 1, 'XOA' => 1, 'GIU_LAI' => 1], 'Cách xử lý');
    giao_dich(function () use ($id, $cach) {
        $t = mot('SELECT * FROM tin_nhan_inbox WHERE id=? FOR UPDATE', [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy tin nhắn.', 404);
        if ($cach !== 'XOA' && (!$t['co_nghi_van_trung'] || $t['xu_ly_trung'])) {
            throw new Loi('DA_XONG', 'Tin này không còn cờ nghi vấn trùng.', 409);
        }
        if ($cach !== 'GIU_LAI' && array_filter(json_decode($t['du_lieu_boc_tach'], true), fn($n) => $n['trang_thai'] === 'DA_XAC_NHAN')) {
            throw new Loi('DA_DUNG', 'Tin này đã có nội dung được xác nhận nên không xóa được.', 409);
        }
        if ($t['nguoi_gui_id'] && $cach !== 'GIU_LAI') {
            tich_thong_bao('inbox_id', $id);
        }
        $moi = ['xu_ly_trung' => $cach] + ($cach === 'GIU_LAI' ? [] : ['trang_thai_thong_tin' => 'DA_HUY']);
        sua('tin_nhan_inbox', $id, $moi);
        ghi_log('tin_nhan_inbox', $id, $cach === 'GIU_LAI' ? 'UPDATE' : 'SOFT_DELETE', ['trang_thai_thong_tin' => $t['trang_thai_thong_tin']], $moi,
            ['GOP' => 'Gộp vào tin đã nhận', 'XOA' => 'Xóa khỏi danh sách', 'GIU_LAI' => 'Giữ lại cả hai tin'][$cach], $id);
    });
    return lay_tin($id);
}
