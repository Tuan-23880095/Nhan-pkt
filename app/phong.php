<?php
// Phòng thi của từng ca và số cán bộ coi thi mỗi phòng. Cán bộ đăng ký theo phòng, mỗi phòng không quá 3 người.
declare(strict_types=1);

const TOI_DA_MOI_PHONG = 3;

/** Khóa so sánh tên phòng: "e 101" và "E101" là một. */
function khoa_phong(?string $s): string
{
    return preg_replace('/\s+/u', '', mb_strtoupper((string)$s));
}
/**
 * Phòng của mọi ca từ ngày $tu đến $den: khoa_ca => [khóa phòng => {phong, so_can, so_co, cho_thay}].
 * Gồm phòng quản lý đã khai, phòng ghi trong lịch thi và phòng đang có người coi. so_can null: chưa khai số người.
 */
function phong_theo_ca(string $tu, ?string $den = null): array
{
    $kq = [];
    $den ??= '9999-12-31';
    $them = function (array $r, array $gt = []) use (&$kq) {
        $o = &$kq[khoa_ca($r)][khoa_phong($r['phong'])];
        $o ??= ['phong' => $r['phong'], 'so_can' => null, 'so_co' => 0, 'cho_thay' => 0];
        $o = $gt + $o;
    };
    foreach (tat_ca("SELECT t.phong, t.so_can, t.ngay_thi, t.ca_thi_ma, d.loai_ky_thi, d.he, d.ky_hieu_phu FROM phong_thi_ca t JOIN dot_thi d ON d.id=t.dot_thi_id WHERE t.trang_thai='HIEU_LUC' AND t.ngay_thi BETWEEN ? AND ?", [$tu, $den]) as $r) {
        $them($r, ['so_can' => $r['so_can'] === null ? null : (int)$r['so_can']]);
    }
    foreach (tat_ca("SELECT DISTINCT l.phong_thi phong, l.ngay_thi, l.ca_thi_ma, d.loai_ky_thi, d.he, d.ky_hieu_phu FROM lich_thi l JOIN dot_thi d ON d.id=l.dot_thi_id WHERE l.trang_thai='HIEU_LUC' AND l.phong_thi<>'' AND l.ngay_thi BETWEEN ? AND ?", [$tu, $den]) as $r) {
        $them($r);
    }
    foreach (tat_ca("SELECT p.phong_thi phong, p.ngay_thi, p.ca_thi_ma, p.loai_ky_thi, p.he, d.ky_hieu_phu, SUM(p.yeu_cau_gan_nhat<>'HUY_CA') so_co, SUM(p.yeu_cau_gan_nhat='HUY_CA') cho_thay FROM ca_thi_phan_cong p LEFT JOIN dot_thi d ON d.id=p.dot_thi_id
        WHERE p.phong_thi<>'' AND p.vai_tro='CHINH' AND p.trang_thai_thong_tin<>'DA_HUY' AND p.ngay_thi BETWEEN ? AND ? GROUP BY p.phong_thi, p.ngay_thi, p.ca_thi_ma, p.loai_ky_thi, p.he, d.ky_hieu_phu", [$tu, $den]) as $r) {
        $cu = $kq[khoa_ca($r)][khoa_phong($r['phong'])] ?? ['so_co' => 0, 'cho_thay' => 0];
        $them($r, ['so_co' => $cu['so_co'] + $r['so_co'], 'cho_thay' => $cu['cho_thay'] + $r['cho_thay']]);
    }
    foreach ($kq as &$ds) {
        uasort($ds, fn($a, $b) => strnatcasecmp($a['phong'], $b['phong']));
    }
    return $kq;
}
/** Số chỗ còn trống của một phòng; null khi chưa khai số người. */
function con_trong(?array $p): ?int
{
    return $p === null || $p['so_can'] === null ? null : max(0, $p['so_can'] - $p['so_co']);
}
/**
 * Chặn cứng số người trong một phòng. Khóa đợt thi trước khi đếm, nên hai đăng ký được duyệt cùng lúc không vượt được.
 * $theo_so_can: đăng ký của cán bộ còn phải nằm trong số người cần của phòng.
 */
function kiem_phong(array $c, ?string $phong, array $bo_qua = [], bool $theo_so_can = false): void
{
    if (!$phong || !$c['dot_thi_id']) {
        return;
    }
    truy_van('SELECT id FROM dot_thi WHERE id=? FOR UPDATE', [$c['dot_thi_id']]);
    $so = 0;
    foreach (tat_ca("SELECT id, phong_thi FROM ca_thi_phan_cong WHERE dot_thi_id=? AND ngay_thi=? AND ca_thi_ma=? AND vai_tro='CHINH' AND trang_thai_thong_tin<>'DA_HUY' AND yeu_cau_gan_nhat<>'HUY_CA' FOR UPDATE", [$c['dot_thi_id'], $c['ngay_thi'], $c['ca_thi_ma']]) as $p) {
        $so += khoa_phong($p['phong_thi']) === khoa_phong($phong) && !in_array($p['id'], $bo_qua, true) ? 1 : 0;
    }
    $toi_da = TOI_DA_MOI_PHONG;
    if ($theo_so_can) {
        foreach (tat_ca("SELECT phong, so_can FROM phong_thi_ca WHERE dot_thi_id=? AND ngay_thi=? AND ca_thi_ma=? AND trang_thai='HIEU_LUC'", [$c['dot_thi_id'], $c['ngay_thi'], $c['ca_thi_ma']]) as $r) {
            $toi_da = khoa_phong($r['phong']) === khoa_phong($phong) && $r['so_can'] !== null ? min($toi_da, (int)$r['so_can']) : $toi_da;
        }
    }
    if ($so >= $toi_da) {
        throw new Loi('DU_NGUOI', "Phòng $phong đã đủ $so người trong ca này.", 409);
    }
}
/** Quản lý khai danh sách phòng của một ca: {ngay_thi, ca_thi_ma, loai_ky_thi, he, ky_hieu_phu, phong: [{phong, so_can}], ly_do}. */
function luu_phong(array $d): array
{
    $c = ca_trong_lich(ngay_hop_le($d['ngay_thi'] ?? null, 'Ngày thi'), ma_ca_chuan($d['ca_thi_ma'] ?? null) ?? throw new Loi('MA_CA', 'Cần chọn ca thi.'),
        trong_ds($d['loai_ky_thi'] ?? null, KY_THI, 'Loại kỳ thi'), trong_ds($d['he'] ?? null, HE, 'Hệ'), null, (string)($d['ky_hieu_phu'] ?? ''));
    $moi = [];
    foreach (is_array($d['phong'] ?? null) ? $d['phong'] : [] as $p) {
        $ten = chu(is_array($p) ? $p['phong'] ?? null : null, 50) ?? throw new Loi('PHONG', 'Có dòng chưa ghi tên phòng.');
        $so = $p['so_can'] ?? null;
        $so = $so === '' ? null : $so;
        if ($so !== null && !in_array((string)$so, ['1', '2', '3'], true)) {
            throw new Loi('SO_NGUOI', "Số cán bộ của phòng $ten phải từ 1 đến " . TOI_DA_MOI_PHONG . '.');
        }
        if (isset($moi[khoa_phong($ten)])) {
            throw new Loi('TRUNG_PHONG', "Phòng $ten bị ghi hai lần.");
        }
        $moi[khoa_phong($ten)] = ['phong' => $ten, 'so_can' => $so === null ? null : (int)$so];
    }
    return giao_dich(function () use ($d, $c, $moi) {
        truy_van('SELECT id FROM dot_thi WHERE id=? FOR UPDATE', [$c['dot_thi_id']]);
        $cu = [];
        foreach (tat_ca('SELECT * FROM phong_thi_ca WHERE dot_thi_id=? AND ngay_thi=? AND ca_thi_ma=?', [$c['dot_thi_id'], $c['ngay_thi'], $c['ca_thi_ma']]) as $r) {
            $cu[khoa_phong($r['phong'])] = $r;
        }
        $song = array_filter($cu, fn($r) => $r['trang_thai'] === 'HIEU_LUC');
        $ly_do = $song ? can_ly_do($d['ly_do'] ?? null) : (chu($d['ly_do'] ?? null, 1000) ?? 'Khai phòng thi');
        $dang = phong_theo_ca($c['ngay_thi'], $c['ngay_thi'])[khoa_ca($c)] ?? [];
        foreach ($song as $k => $r) {
            if (!isset($moi[$k]) && ($dang[$k]['so_co'] ?? 0) + ($dang[$k]['cho_thay'] ?? 0) > 0) {
                throw new Loi('CO_NGUOI', "Phòng {$r['phong']} đang có người coi thi. Hãy chuyển người sang phòng khác trước khi bỏ phòng.", 409);
            }
        }
        $gon = fn($ds) => implode(', ', array_map(fn($r) => $r['phong'] . ' (' . ($r['so_can'] ?? 'chưa khai') . ')', $ds)) ?: 'không có';
        foreach ($moi as $k => $r) {
            isset($cu[$k]) ? sua('phong_thi_ca', $cu[$k]['id'], $r + ['trang_thai' => 'HIEU_LUC', 'updated_at' => nay()])
                : chen('phong_thi_ca', ['id' => uuid(), 'dot_thi_id' => $c['dot_thi_id'], 'ngay_thi' => $c['ngay_thi'], 'ca_thi_ma' => $c['ca_thi_ma'], 'created_at' => nay(), 'updated_at' => nay()] + $r);
        }
        foreach (array_diff_key($song, $moi) as $r) {
            sua('phong_thi_ca', $r['id'], ['trang_thai' => 'DA_BO', 'updated_at' => nay()]);
        }
        cham_ca($c);
        ghi_log('phong_thi_ca', $c['dot_thi_id'], 'UPDATE', ['ca' => nhan_ca($c), 'phong' => $gon($song)], ['ca' => nhan_ca($c), 'phong' => $gon($moi)], $ly_do);
        return array_values(phong_theo_ca($c['ngay_thi'], $c['ngay_thi'])[khoa_ca($c)] ?? []);
    });
}
