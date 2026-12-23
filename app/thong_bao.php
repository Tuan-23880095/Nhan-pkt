<?php
// Trang thông báo của admin và nhật ký thao tác (BR-24).
declare(strict_types=1);

/** Mỗi yêu cầu hoặc đăng ký tài khoản tạo một mục, nằm chờ cho đến khi admin tích đã xem hoặc xử lý xong. */
function tao_thong_bao(string $loai, string $noi_dung, ?string $inbox_id, ?string $tai_khoan_id, ?string $thu_id = null): void
{
    chen('thong_bao', ['id' => uuid(), 'thu_id' => $thu_id, 'loai' => $loai, 'noi_dung' => $noi_dung, 'inbox_id' => $inbox_id, 'tai_khoan_id' => $tai_khoan_id, 'created_at' => nay()]);
}
/** Đánh dấu đã xem. Chỉ là dấu của admin: yêu cầu chưa duyệt thì ca vẫn chưa đổi. Trả về id các thông báo của đối tượng. */
function tich_thong_bao(string $cot, string $id): array
{
    truy_van("UPDATE thong_bao SET da_xem_luc=?, da_xem_boi_id=? WHERE $cot=? AND da_xem_luc IS NULL", [nay(), nguoi_dung_id(), $id]);
    return array_column(tat_ca("SELECT id FROM thong_bao WHERE $cot=? ORDER BY created_at DESC", [$id]), 'id');
}
/** Ba nhóm: CHO (chưa tích), DA_XEM (đã tích, yêu cầu chưa quyết định), XONG (đã tích và đã có kết quả). */
function ds_thong_bao(array $q = []): array
{
    $thu = $cua_tb = [];
    kho_can_bo(true);
    foreach (tat_ca('SELECT id, thong_bao_id, den, trang_thai, loi, gui_luc FROM thu_cho_gui ORDER BY created_at') as $x) {
        $thu[$x['id']] = $x;
        $cua_tb[$x['thong_bao_id'] ?? ''] = $x;
    }
    $nhom = ['CHO' => [], 'DA_XEM' => [], 'XONG' => []];
    foreach (tat_ca('SELECT t.*, u.ho_ten nguoi_xem, i.trang_thai_thong_tin, i.du_lieu_boc_tach, i.ly_do_cho_xac_minh, i.xu_ly_trung, i.ngoai_gio_hanh_chinh, i.quyet_dinh_ngoai_gio, i.gui_luc, i.nguoi_gui_id, k.trang_thai trang_thai_tai_khoan
        FROM thong_bao t LEFT JOIN nguoi_dung u ON u.id=t.da_xem_boi_id LEFT JOIN tin_nhan_inbox i ON i.id=t.inbox_id LEFT JOIN nguoi_dung k ON k.id=t.tai_khoan_id ORDER BY t.created_at DESC, t.id LIMIT 5000') as $t) {
        if ($t['loai'] === 'THU_LOI') {
            $tt = ($thu[$t['thu_id']]['trang_thai'] ?? '') === 'LOI' ? 'THU_LOI' : 'XONG';
        } elseif ($t['inbox_id']) {
            $yc = toi_trinh_bay_yc($t);
            $tt = $yc['trang_thai'];
        } else {
            $tt = ['CHO_DUYET' => 'CHO', 'HOAT_DONG' => 'CHAP_NHAN', 'KHOA' => 'KHOA', 'TU_CHOI' => 'KHONG_NHAN'][$t['trang_thai_tai_khoan']] ?? 'XONG';
        }
        $n = !$t['da_xem_luc'] ? 'CHO' : ($tt === 'CHO' ? 'DA_XEM' : 'XONG');
        if (count($nhom[$n]) < 300) {
            $nhom[$n][] = ['tinh_trang' => $tt, 'phan_hoi' => $t['inbox_id'] ? $yc['phan_hoi'] : null, 'tu_ra' => $t['inbox_id'] && $tt === 'CHO' ? tu_ra($t) : [], 'chua_khop' => $t['inbox_id'] && $tt === 'CHO' && !json_decode($t['du_lieu_boc_tach'], true)[0]['can_bo_id'], 'thu' => $t['thu_id'] ? $thu[$t['thu_id']] ?? null : $cua_tb[$t['id']] ?? null]
                + array_intersect_key($t, array_flip(['id', 'loai', 'noi_dung', 'inbox_id', 'tai_khoan_id', 'created_at', 'da_xem_luc', 'nguoi_xem', 'ngoai_gio_hanh_chinh', 'quyet_dinh_ngoai_gio']));
        }
    }
    // Mục chờ lâu nhất nằm trên cùng.
    return ['CHO' => array_reverse($nhom['CHO']), 'DA_XEM' => array_reverse($nhom['DA_XEM']), 'XONG' => $nhom['XONG'], 'co_thu' => co_thu()];
}
function xem_thong_bao(string $id, array $d): array
{
    $xem = !empty($d['da_xem']);
    truy_van('UPDATE thong_bao SET da_xem_luc=?, da_xem_boi_id=? WHERE id=? AND da_xem_luc IS ' . ($xem ? 'NULL' : 'NOT NULL'), $xem ? [nay(), nguoi_dung_id(), $id] : [null, null, $id]);
    return ds_thong_bao();
}

// ---------- Nhật ký thao tác ----------

function dia_chi_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}
/**
 * Ghi một thao tác: ai, lúc nào, làm gì, kết quả, bằng trình duyệt nào.
 * Không bao giờ nhận nội dung gửi lên, vì trong đó có thể có mật khẩu hoặc mã xác nhận.
 */
function ghi_nhat_ky(string $hanh_dong, string $ket_qua, ?string $email = null, bool $bat_buoc = false): void
{
    try {
        $id = nguoi_dung_id_neu_co();
        $ca = $ket_qua === 'OK' ? cham_ca() : [];
        chen('nhat_ky_thao_tac', ['nguoi_dung_id' => $id, 'ten' => mb_substr($email ?? (string)($id ? gia_tri('SELECT ten_dang_nhap FROM nguoi_dung WHERE id=?', [$id]) : ''), 0, 150) ?: null, 'hanh_dong' => mb_substr($hanh_dong, 0, 200), 'ket_qua' => mb_substr($ket_qua, 0, 50),
            'doi_tuong' => $ca ? implode(', ', array_slice($ca, 0, 6)) . (count($ca) > 6 ? ' và ' . count($ca) - 6 . ' ca khác' : '') : null,
            'ip' => dia_chi_ip(), 'trinh_duyet' => mb_substr(mb_scrub((string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 300), 'luc' => nay()]);
    } catch (Throwable $e) {
        if ($bat_buoc) {
            throw $e;
        }
        error_log('nhat_ky: ' . $e->getMessage());
    }
}
function ds_nhat_ky(array $q): array
{
    $dk = ['1=1'];
    $ts = [];
    if ($s = chu($q['q'] ?? null, 100)) {
        $dk[] = '(n.ten LIKE ? OR u.ho_ten LIKE ? OR n.doi_tuong LIKE ?)';
        array_push($ts, ...array_fill(0, 3, '%' . addcslashes($s, '%_\\') . '%'));
    }
    foreach (['tu' => 'n.luc>=?', 'den' => 'n.luc<DATE_ADD(?, INTERVAL 1 DAY)'] as $k => $sql) {
        if (!empty($q[$k])) {
            $dk[] = $sql;
            $ts[] = ngay_hop_le($q[$k], 'Khoảng ngày');
        }
    }
    if (!empty($q['truoc'])) {
        $dk[] = 'n.id<?';
        $ts[] = (int)$q['truoc'];
    }
    return tat_ca('SELECT n.id, n.luc, n.ten, u.ho_ten, u.vai_tro, n.hanh_dong, n.doi_tuong, n.ket_qua, n.ip, n.trinh_duyet FROM nhat_ky_thao_tac n LEFT JOIN nguoi_dung u ON u.id=n.nguoi_dung_id
        WHERE ' . implode(' AND ', $dk) . ' ORDER BY n.id DESC LIMIT 200', $ts);
}
