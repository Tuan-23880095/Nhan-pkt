<?php
// Sự kiện coi thi theo từng người, ghi nhận sau ca, thống kê và ý kiến tham khảo (BR-18, BR-19, UC-15, UC-16).
declare(strict_types=1);

const GHI_NHAN = ['DUNG_GIO' => 'Có mặt đúng giờ', 'DI_TRE' => 'Đi trễ', 'VANG' => 'Vắng'];
const NGUONG = ['TY_LE_HUY' => 20, 'SO_LAN_HUY' => 2, 'TY_LE_TRE' => 20, 'SO_LAN_TRE' => 2, 'SO_LAN_VANG' => 1, 'SO_CA_TOI_THIEU' => 5];

function them_su_kien(array $pc, string $can_bo_id, string $loai, array $them = [], ?string $inbox_id = null): void
{
    if (in_array($loai, ['HUY', 'DOI'], true)) {
        // Gấp hay không tính theo lúc cán bộ gửi tin; không có giờ gửi thì theo lúc xử lý.
        $luc = ($inbox_id ? gia_tri('SELECT gui_luc FROM tin_nhan_inbox WHERE id=?', [$inbox_id]) : null) ?: nay();
        $gap = $pc['dot_thi_id'] ? (int)gia_tri('SELECT so_ngay_gap FROM dot_thi WHERE id=?', [$pc['dot_thi_id']]) : 2;
        $them['luc_gap'] = strtotime($pc['ngay_thi']) - strtotime(substr($luc, 0, 10)) <= $gap * 86400 ? 1 : 0;
    }
    chen('su_kien_coi_thi', ['id' => uuid(), 'can_bo_id' => $can_bo_id, 'phan_cong_id' => $pc['id'], 'dot_thi_id' => $pc['dot_thi_id'], 'ngay_thi' => $pc['ngay_thi'],
        'ca_thi_ma' => $pc['ca_thi_ma'], 'loai' => $loai, 'created_at' => nay(), 'updated_at' => nay()] + $them);
}
/** Ghi sự kiện theo thay đổi vừa lưu của phân công. Hủy tính cho người cũ, nhận thay tính cho người mới. */
function dong_bo_su_kien(array $cu, array $sau, string $nguon, ?string $inbox_id): void
{
    if ($cu['vai_tro'] === 'DU_PHONG') {
        return;
    }
    $xoa = fn(string $loai) => truy_van("DELETE FROM su_kien_coi_thi WHERE phan_cong_id=? AND can_bo_id=? AND loai IN ($loai)", [$cu['id'], $cu['can_bo_id']]);
    $dang_xin = $cu['yeu_cau_gan_nhat'] === 'HUY_CA';
    $doi_nguoi = $sau['can_bo_id'] !== $cu['can_bo_id'];
    if ($sau['trang_thai_thong_tin'] === 'DA_HUY') {
        if (!$dang_xin && $nguon === 'CAN_BO') {
            them_su_kien($cu, $cu['can_bo_id'], 'HUY', [], $inbox_id);
        } elseif (!$dang_xin) {
            $xoa("'DUOC_GIAO','NHAN_THAY'"); // phân công nhập sai
        }
    } elseif ($doi_nguoi && $nguon === 'CHEO') {
        them_su_kien($cu, $cu['can_bo_id'], 'DOI', [], $inbox_id);
    } elseif ($doi_nguoi && !$dang_xin && $nguon === 'SUA_SAI') {
        truy_van("UPDATE su_kien_coi_thi SET can_bo_id=?, updated_at=? WHERE phan_cong_id=? AND can_bo_id=? AND loai IN ('DUOC_GIAO','NHAN_THAY')", [$sau['can_bo_id'], nay(), $cu['id'], $cu['can_bo_id']]);
    } elseif ($doi_nguoi) {
        if (!$dang_xin) {
            them_su_kien($cu, $cu['can_bo_id'], 'HUY', [], $inbox_id);
        }
        them_su_kien($sau, $sau['can_bo_id'], 'NHAN_THAY');
    } elseif (khoa_ca($sau) !== khoa_ca($cu)) {
        if ($nguon === 'CAN_BO') {
            if ($dang_xin) {
                $xoa("'HUY'"); // xin hủy rồi chuyển thành đổi ca thì chỉ tính một lần đổi
            }
            them_su_kien($cu, $cu['can_bo_id'], 'DOI', [], $inbox_id);
        }
    } elseif ($sau['yeu_cau_gan_nhat'] === 'HUY_CA' && !$dang_xin) {
        them_su_kien($cu, $cu['can_bo_id'], 'HUY', [], $inbox_id);
    } elseif ($dang_xin && $sau['yeu_cau_gan_nhat'] !== 'HUY_CA') {
        truy_van("DELETE FROM su_kien_coi_thi WHERE phan_cong_id=? AND can_bo_id=? AND loai='HUY' ORDER BY created_at DESC LIMIT 1", [$cu['id'], $cu['can_bo_id']]);
    }
}

// ---------- Ghi nhận sau ca ----------

const DK_CAN_GHI_NHAN = "p.trang_thai_thong_tin<>'DA_HUY' AND p.yeu_cau_gan_nhat<>'HUY_CA' AND p.vai_tro='CHINH'";
const NOI_GHI_NHAN = "LEFT JOIN su_kien_coi_thi s ON s.phan_cong_id=p.id AND s.can_bo_id=p.can_bo_id AND s.loai IN ('DUNG_GIO','DI_TRE','VANG')";

function ca_chua_ghi_nhan(): array
{
    return array_map(fn($c) => ['nhan_ca' => nhan_ca($c)] + $c, tat_ca('SELECT p.ngay_thi, p.ca_thi_ma, p.loai_ky_thi, p.he, d.ky_hieu_phu, MIN(p.gio_bat_dau) gio_bat_dau, MAX(p.gio_ket_thuc) gio_ket_thuc, COUNT(*) so_nguoi, SUM(s.id IS NULL) chua_ghi
        FROM ca_thi_phan_cong p LEFT JOIN dot_thi d ON d.id=p.dot_thi_id ' . NOI_GHI_NHAN . ' WHERE ' . DK_CAN_GHI_NHAN . ' AND TIMESTAMP(p.ngay_thi,p.gio_ket_thuc)<=?
        GROUP BY p.ngay_thi, p.ca_thi_ma, p.loai_ky_thi, p.he, d.ky_hieu_phu HAVING chua_ghi>0 ORDER BY p.ngay_thi DESC, gio_bat_dau DESC LIMIT 200', [nay()]));
}
function ghi_nhan_cua_ca(array $q): array
{
    $ngay = ngay_hop_le($q['ngay_thi'] ?? null, 'Ngày thi');
    $ky = trong_ds($q['loai_ky_thi'] ?? null, KY_THI, 'Loại kỳ thi');
    return tat_ca('SELECT p.id phan_cong_id, p.ngay_thi, p.ca_thi_ma, p.gio_bat_dau, p.gio_ket_thuc, p.phong_thi, b.ma_can_bo, b.ho_ten, s.id su_kien_id, s.loai, s.so_phut_tre, s.ly_do_chinh_dang, s.ghi_chu
        FROM ca_thi_phan_cong p JOIN can_bo b ON b.id=p.can_bo_id LEFT JOIN dot_thi d ON d.id=p.dot_thi_id ' . NOI_GHI_NHAN . ' WHERE ' . DK_CAN_GHI_NHAN . " AND p.ngay_thi=? AND p.ca_thi_ma=? AND p.loai_ky_thi=? AND p.he=? AND COALESCE(d.ky_hieu_phu,'')=? ORDER BY b.ho_ten",
        [$ngay, (string)ma_ca_chuan($q['ca_thi_ma'] ?? null), $ky, trong_ds($q['he'] ?? null, HE, 'Hệ'), chu($q['ky_hieu_phu'] ?? null, 10) ?? '']);
}
function ghi_nhan(string $pc_id, array $d): void
{
    $loai = trong_ds($d['loai'] ?? null, GHI_NHAN, 'Ghi nhận');
    $phut = $loai === 'DI_TRE' ? (int)($d['so_phut_tre'] ?? 0) : null;
    if ($phut !== null && ($phut < 1 || $phut > 300)) {
        throw new Loi('SO_PHUT', 'Hãy nhập số phút đi trễ, lớn hơn 0.');
    }
    $moi = ['loai' => $loai, 'so_phut_tre' => $phut, 'ly_do_chinh_dang' => $loai !== 'DUNG_GIO' && !empty($d['ly_do_chinh_dang']) ? 1 : 0, 'ghi_chu' => chu($d['ghi_chu'] ?? null, 2000)];
    giao_dich(function () use ($pc_id, $moi, $d) {
        $p = mot('SELECT * FROM ca_thi_phan_cong WHERE id=? FOR UPDATE', [$pc_id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy phân công.', 404);
        cham_ca($p);
        if ($p['trang_thai_thong_tin'] === 'DA_HUY' || cho_thay_nguoi($p)) {
            throw new Loi('DA_HUY', 'Phân công này đã hủy hoặc đang chờ người thay.', 409);
        }
        if ("{$p['ngay_thi']} {$p['gio_ket_thuc']}" > nay()) {
            throw new Loi('CHUA_XONG', 'Ca thi chưa kết thúc.', 409);
        }
        $cu = mot("SELECT * FROM su_kien_coi_thi WHERE phan_cong_id=? AND can_bo_id=? AND loai IN ('DUNG_GIO','DI_TRE','VANG') FOR UPDATE", [$pc_id, $p['can_bo_id']]);
        if ($cu) {
            if (!array_filter($moi, fn($v, $k) => (string)$v !== (string)$cu[$k], ARRAY_FILTER_USE_BOTH)) {
                return;
            }
            $ly_do = can_ly_do($d['ly_do'] ?? null);
            sua('su_kien_coi_thi', $cu['id'], $moi + ['updated_at' => nay()]);
        } else {
            $ly_do = 'Ghi nhận sau ca thi';
            them_su_kien($p, $p['can_bo_id'], $moi['loai'], $moi);
        }
        ghi_log('su_kien_coi_thi', $pc_id, $cu ? 'UPDATE' : 'INSERT', $cu, $moi + ['can_bo_id' => $p['can_bo_id']], $ly_do);
        // Ghi nhận là việc admin chủ động xác nhận ca đã xong, nên công việc của ca khép lại cùng lúc.
        if ($p['trang_thai_cong_viec'] !== 'DA_HOAN_THANH') {
            $xong = ['trang_thai_cong_viec' => 'DA_HOAN_THANH', 'ngay_hoan_thanh_thuc_te' => nay(), 'ket_qua_xu_ly' => GHI_NHAN[$moi['loai']]];
            sua('ca_thi_phan_cong', $pc_id, $xong + ['updated_at' => nay()]);
            ghi_log('ca_thi_phan_cong', $pc_id, 'UPDATE', $p, $xong + $p, $ly_do);
        }
    });
}
/** Lưu một lượt nhiều người của cùng ca. */
function ghi_nhan_nhieu(array $d): int
{
    $ds = (array)($d['ds'] ?? []);
    if (!$ds || count($ds) > 1000) {
        throw new Loi('DANH_SACH', 'Chưa có người nào để ghi nhận.');
    }
    giao_dich(function () use ($ds, $d) {
        foreach ($ds as $x) {
            ghi_nhan((string)($x['phan_cong_id'] ?? ''), (array)$x + ['ly_do' => $d['ly_do'] ?? null]);
        }
    });
    return count($ds);
}
function tat_ca_dung_gio(array $d): array
{
    return giao_dich(function () use ($d) {
        $n = 0;
        foreach (ghi_nhan_cua_ca($d) as $p) {
            if (!$p['su_kien_id']) {
                ghi_nhan($p['phan_cong_id'], ['loai' => 'DUNG_GIO']);
                $n++;
            }
        }
        return ['da_ghi' => $n];
    });
}
function sua_su_kien(string $id, array $d): void
{
    $ly_do = can_ly_do($d['ly_do'] ?? null);
    giao_dich(function () use ($id, $d, $ly_do) {
        $cu = mot('SELECT * FROM su_kien_coi_thi WHERE id=? FOR UPDATE', [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy sự kiện.', 404);
        if (!in_array($cu['loai'], ['HUY', 'DOI', 'DI_TRE', 'VANG'], true)) {
            throw new Loi('SU_KIEN', 'Sự kiện này không cần đánh dấu lý do.');
        }
        $moi = ['ly_do_chinh_dang' => empty($d['ly_do_chinh_dang']) ? 0 : 1];
        sua('su_kien_coi_thi', $id, $moi + ['updated_at' => nay()]);
        ghi_log('su_kien_coi_thi', $cu['phan_cong_id'], 'UPDATE', $cu, $moi + $cu, $ly_do);
    });
}

// ---------- Thống kê và ý kiến ----------

function nguong(): array
{
    return array_map('floatval', truy_van('SELECT ma, gia_tri FROM nguong_canh_bao')->fetchAll(PDO::FETCH_KEY_PAIR)) + NGUONG;
}
function luu_nguong(array $d): array
{
    $ly_do = can_ly_do($d['ly_do'] ?? null);
    $moi = [];
    foreach (NGUONG as $k => $_) {
        $v = $d[$k] ?? null;
        if (!is_numeric($v) || $v < 1 || $v > (str_starts_with($k, 'TY_LE') ? 100 : 1000)) {
            throw new Loi('NGUONG', 'Ngưỡng phải là số từ 1 trở lên, tỷ lệ không quá 100%.');
        }
        $moi[$k] = (float)$v;
    }
    return giao_dich(function () use ($moi, $ly_do) {
        $cu = nguong();
        foreach ($moi as $k => $v) {
            truy_van('INSERT INTO nguong_canh_bao (id, ma, gia_tri, updated_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE gia_tri=VALUES(gia_tri), updated_at=VALUES(updated_at)', [uuid(), $k, $v, nay()]);
        }
        ghi_log('nguong_canh_bao', null, 'UPDATE', $cu, $moi, $ly_do);
        return nguong();
    });
}
function thong_ke_can_bo(array $q = []): array
{
    $dk = '1=1';
    $ts = [];
    foreach (['dot_thi_id' => 's.dot_thi_id=?', 'can_bo_id' => 's.can_bo_id=?'] as $k => $sql) {
        if (!empty($q[$k])) {
            $dk .= " AND $sql";
            $ts[] = (string)$q[$k];
        }
    }
    $n = nguong();
    $an = [];
    foreach (tat_ca('SELECT * FROM y_kien_da_an') as $a) {
        $an[$a['can_bo_id']][$a['ma']] = $a;
    }
    $kq = [];
    foreach (tat_ca("SELECT b.id, b.ma_can_bo, b.ho_ten, b.don_vi_khoa, b.trang_thai_hoat_dong, COUNT(DISTINCT s.dot_thi_id) so_dot,
        SUM(s.loai IN ('DUOC_GIAO','NHAN_THAY')) duoc_giao, SUM(s.loai IN ('DUNG_GIO','DI_TRE')) da_coi, SUM(s.loai='HUY') huy, SUM(s.loai='DOI') doi, SUM(s.loai IN ('HUY','DOI') AND s.luc_gap) luc_gap,
        SUM(s.loai='NHAN_THAY') nhan_thay, SUM(s.loai='DI_TRE') di_tre, SUM(s.loai='VANG') vang, SUM(s.loai IN ('DUNG_GIO','DI_TRE','VANG')) da_ghi_nhan,
        SUM(s.loai IN ('HUY','DOI') AND NOT s.ly_do_chinh_dang) huy_doi_tinh, SUM(s.loai='HUY' AND NOT s.ly_do_chinh_dang) huy_tinh, SUM(s.loai='DI_TRE' AND NOT s.ly_do_chinh_dang) tre_tinh, SUM(s.loai='VANG' AND NOT s.ly_do_chinh_dang) vang_tinh
        FROM su_kien_coi_thi s JOIN can_bo b ON b.id=s.can_bo_id WHERE $dk GROUP BY b.id, b.ma_can_bo, b.ho_ten, b.don_vi_khoa, b.trang_thai_hoat_dong ORDER BY b.ho_ten", $ts) as $r) {
        foreach ($r as $k => $v) {
            if (!in_array($k, ['id', 'ma_can_bo', 'ho_ten', 'don_vi_khoa'], true)) {
                $r[$k] = (int)$v;
            }
        }
        $r['ty_le_huy'] = $r['duoc_giao'] ? round($r['huy_doi_tinh'] * 100 / $r['duoc_giao'], 1) : 0;
        $r['ty_le_tre'] = $r['da_ghi_nhan'] ? round($r['tre_tinh'] * 100 / $r['da_ghi_nhan'], 1) : 0;
        $r['du_du_lieu'] = $r['duoc_giao'] >= $n['SO_CA_TOI_THIEU'];
        $dot = $r['so_dot'] > 1 ? " trong {$r['so_dot']} đợt thi" : '';
        $pt = fn($x) => rtrim(rtrim(number_format($x, 1, ',', ''), '0'), ',') . '%';
        $yk = [];
        // So sánh bằng phép nhân để đúng tại ngưỡng, không phụ thuộc làm tròn.
        if ($r['du_du_lieu'] && $r['huy_doi_tinh'] >= $n['SO_LAN_HUY'] && $r['huy_doi_tinh'] * 100 >= $n['TY_LE_HUY'] * $r['duoc_giao']) {
            $doi = $r['huy_doi_tinh'] - $r['huy_tinh'];
            $viec = implode(' và ', array_filter([$r['huy_tinh'] ? "hủy {$r['huy_tinh']}" : '', $doi ? "đổi $doi" : '']));
            $yk[] = ['ma' => 'HAY_HUY', 'ten' => 'Hay hủy, đổi ca', 'so_lan' => $r['huy_doi_tinh'], 'cau' => mb_strtoupper(mb_substr($viec, 0, 1)) . mb_substr($viec, 1) . " trên {$r['duoc_giao']} ca$dot (" . $pt($r['ty_le_huy']) . '), nên bố trí thêm 1 người dự phòng'];
        }
        if ($r['du_du_lieu'] && $r['tre_tinh'] >= $n['SO_LAN_TRE'] && $r['tre_tinh'] * 100 >= $n['TY_LE_TRE'] * $r['da_ghi_nhan']) {
            $yk[] = ['ma' => 'HAY_TRE', 'ten' => 'Hay đi trễ', 'so_lan' => $r['tre_tinh'], 'cau' => "Đi trễ {$r['tre_tinh']} trên {$r['da_ghi_nhan']} ca đã ghi nhận$dot (" . $pt($r['ty_le_tre']) . '), nên nhắc giờ và bố trí thêm 1 người dự phòng'];
        }
        if ($r['vang_tinh'] >= $n['SO_LAN_VANG']) {
            $yk[] = ['ma' => 'TUNG_VANG', 'ten' => 'Từng vắng', 'so_lan' => $r['vang_tinh'], 'cau' => "Vắng {$r['vang_tinh']} lần không có lý do chính đáng$dot, nên bố trí thêm 1 người dự phòng"];
        }
        $da_an = fn($y) => isset($an[$r['id']][$y['ma']]) && $y['so_lan'] <= $an[$r['id']][$y['ma']]['so_lan'];
        $r['y_kien'] = array_values(array_filter($yk, fn($y) => !$da_an($y)));
        $r['y_kien_an'] = array_values(array_filter($yk, $da_an));
        if (empty($q['canh_bao']) || in_array($q['canh_bao'], array_column($r['y_kien'], 'ma'), true)) {
            $kq[] = $r;
        }
    }
    return $kq;
}
/** Ý kiến đang hiện của mọi cán bộ, tính trên mọi đợt: [can_bo_id => [ý kiến, ...]]. */
function y_kien_can_bo(): array
{
    return array_filter(array_column(thong_ke_can_bo(), 'y_kien', 'id'));
}
function an_y_kien(string $can_bo_id, array $d): void
{
    $ly_do = can_ly_do($d['ly_do'] ?? null);
    $ma = trong_ds($d['ma'] ?? null, ['HAY_HUY' => 1, 'HAY_TRE' => 1, 'TUNG_VANG' => 1], 'Ý kiến');
    giao_dich(function () use ($can_bo_id, $ma, $ly_do, $d) {
        $r = thong_ke_can_bo(['can_bo_id' => $can_bo_id])[0] ?? throw new Loi('KHONG_CO', 'Cán bộ này chưa có thống kê.', 404);
        $y = array_column([...$r['y_kien'], ...$r['y_kien_an']], 'so_lan', 'ma')[$ma] ?? throw new Loi('KHONG_CO', 'Cán bộ này không có ý kiến đó.', 404);
        truy_van('DELETE FROM y_kien_da_an WHERE can_bo_id=? AND ma=?', [$can_bo_id, $ma]);
        if (empty($d['hien_lai'])) {
            chen('y_kien_da_an', ['can_bo_id' => $can_bo_id, 'ma' => $ma, 'so_lan' => $y, 'ly_do' => $ly_do, 'created_at' => nay()]);
        }
        ghi_log('can_bo', $can_bo_id, 'UPDATE', null, [empty($d['hien_lai']) ? 'an_y_kien' : 'hien_y_kien' => $ma], $ly_do);
    });
}
function lich_su_can_bo(string $id): array
{
    $cb = mot('SELECT * FROM can_bo WHERE id=?', [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy cán bộ.', 404);
    return ['can_bo' => $cb, 'thong_ke' => thong_ke_can_bo(['can_bo_id' => $id])[0] ?? null,
        'su_kien' => tat_ca('SELECT s.*, d.ten_dot FROM su_kien_coi_thi s LEFT JOIN dot_thi d ON d.id=s.dot_thi_id WHERE s.can_bo_id=? ORDER BY s.ngay_thi DESC, s.created_at DESC LIMIT 1000', [$id])];
}
/** Ca sắp tới có người bị cảnh báo mà chưa có ai dự phòng (BR-19.5). */
function ca_nen_du_phong(): array
{
    $yk = y_kien_can_bo();
    if (!$yk) {
        return [];
    }
    $ca = [];
    foreach (tat_ca("SELECT p.*, b.ho_ten, b.ma_can_bo FROM ca_thi_phan_cong p JOIN can_bo b ON b.id=p.can_bo_id WHERE p.trang_thai_thong_tin<>'DA_HUY' AND p.yeu_cau_gan_nhat<>'HUY_CA' AND TIMESTAMP(p.ngay_thi,p.gio_bat_dau)>? ORDER BY p.ngay_thi, p.gio_bat_dau", [nay()]) as $p) {
        $k = khoa_ca($p);
        $ca[$k] ??= array_intersect_key($p, array_flip(['loai_ky_thi', 'he', 'ngay_thi', 'ca_thi_ma', 'gio_bat_dau', 'gio_ket_thuc'])) + ['nhan_ca' => nhan_ca($p), 'ky_hieu_phu' => phu_cua($p), 'du_phong' => false, 'so_nguoi' => 0, 'vi' => []];
        $ca[$k]['gio_ket_thuc'] = max($ca[$k]['gio_ket_thuc'], $p['gio_ket_thuc']);
        if ($p['vai_tro'] === 'DU_PHONG') {
            $ca[$k]['du_phong'] = true;
        } else {
            $ca[$k]['so_nguoi']++;
            foreach ($yk[$p['can_bo_id']] ?? [] as $y) {
                $ca[$k]['vi'][] = "{$p['ho_ten']} ({$p['ma_can_bo']}): {$y['cau']}";
            }
        }
    }
    return array_values(array_filter($ca, fn($c) => $c['vi'] && !$c['du_phong']));
}
