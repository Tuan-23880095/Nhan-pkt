<?php
// Lịch thi của các lớp học phần (BR-09, BR-14). Tin nhắn không bao giờ sửa bảng này.
declare(strict_types=1);

function them_phut(string $gio, int $phut): string
{
    $t = (new DateTimeImmutable("2000-01-01 $gio"))->modify("+$phut minutes");
    if ($t->format('Y-m-d') !== '2000-01-01') {
        throw new Loi('GIO', 'Ca thi không được kéo dài qua ngày hôm sau.');
    }
    return $t->format('H:i:s');
}
function phut_hop_le(mixed $v): int
{
    $p = is_int($v) ? $v : so_phut((string)$v);
    return $p && $p > 0 && $p <= 600 ? $p : throw new Loi('THOI_LUONG', 'Thời lượng thi không hợp lệ (số phút, từ 1 đến 600).');
}
const NHAN_HE = ['CHINH_QUY' => 'DT', 'CT_KHAC' => 'CT'];
const NHAN_KY = ['GIUA_KY' => 'GK', 'CUOI_KY' => 'CK'];

/** Ký hiệu phụ của đợt thi, dùng khi hai đợt cùng hệ, cùng kỳ có chung ngày và mã ca (BR-28.3). */
function phu_cua(array $c): string
{
    static $kho = [];
    if (array_key_exists('ky_hieu_phu', $c)) {
        return (string)$c['ky_hieu_phu'];
    }
    $id = $c['dot_thi_id'] ?? null;
    return $id === null ? '' : ($kho[$id] ??= (string)gia_tri('SELECT ky_hieu_phu FROM dot_thi WHERE id=?', [$id]));
}
/** Nhãn ca thi HỆ-KỲ-NGÀY-CA, ví dụ DT-CK-25.12-C2 (BR-28). Luôn tính từ dữ liệu hiện tại, không lưu. */
function nhan_ca(array $c): string
{
    $phu = phu_cua($c);
    return NHAN_HE[$c['he']] . '-' . NHAN_KY[$c['loai_ky_thi']] . '-' . substr($c['ngay_thi'], 8, 2) . '.' . substr($c['ngay_thi'], 5, 2) . "-C{$c['ca_thi_ma']}" . ($phu === '' ? '' : "-$phu");
}
/** Tên đầy đủ của một ca: "DT-CK-25.12-C2, ca 2 ngày 25/12/2026 (09:55–11:25)". */
function ten_ca(array $c): string
{
    return nhan_ca($c) . ", ca {$c['ca_thi_ma']} ngày " . ngay_vn($c['ngay_thi']) . ' (' . gio_ngan($c['gio_bat_dau']) . '–' . gio_ngan($c['gio_ket_thuc']) . ')';
}
/** Hai đợt trong cùng học kỳ không được sinh ra nhãn giống nhau. $ca: các cặp [ngày, mã ca] của đợt đang xét. */
function kiem_trung_nhan(?string $dot_id, array $dot, array $ca): ?string
{
    $co = [];
    foreach ($ca as [$ngay, $ma]) {
        $co["$ngay|$ma"] = 1;
    }
    foreach ($co ? tat_ca("SELECT DISTINCT l.ngay_thi, l.ca_thi_ma, d.ten_dot FROM lich_thi l JOIN dot_thi d ON d.id=l.dot_thi_id WHERE l.trang_thai='HIEU_LUC' AND d.id<>? AND d.hoc_ky=? AND d.he=? AND d.loai_ky_thi=?
        AND COALESCE(d.ky_hieu_phu,'')=?", [$dot_id ?? '', $dot['hoc_ky'], $dot['he'], $dot['loai_ky_thi'], $dot['ky_hieu_phu'] ?? '']) : [] as $l) {
        if (isset($co["{$l['ngay_thi']}|{$l['ca_thi_ma']}"])) {
            return 'Nhãn ' . nhan_ca($l + $dot + ['ky_hieu_phu' => null]) . " đã dùng cho đợt \"{$l['ten_dot']}\". Hãy đặt ký hiệu phụ cho đợt này, ví dụ B.";
        }
    }
    return null;
}
function can_khong_trung_nhan(array $dot): void
{
    $loi = kiem_trung_nhan($dot['id'], $dot, array_map(fn($l) => [$l['ngay_thi'], $l['ca_thi_ma']], tat_ca("SELECT DISTINCT ngay_thi, ca_thi_ma FROM lich_thi WHERE dot_thi_id=? AND trang_thai='HIEU_LUC'", [$dot['id']])));
    if ($loi) {
        throw new Loi('TRUNG_NHAN', $loi, 409);
    }
}

/** Hai hệ có lịch riêng nên cùng ngày, cùng mã ca vẫn có thể là hai ca khác nhau. */
function khoa_ca(array $c): string
{
    return "{$c['he']}|{$c['loai_ky_thi']}|{$c['ngay_thi']}|{$c['ca_thi_ma']}|" . phu_cua($c);
}
/** Các ca còn hiệu lực trong lịch thi, gộp từ các lớp cùng ngày và mã ca. */
function cac_ca(array $q = []): array
{
    $dk = ["l.trang_thai='HIEU_LUC'"];
    $ts = [];
    foreach (['ngay' => 'l.ngay_thi=?', 'ca' => 'l.ca_thi_ma=?', 'ky' => 'd.loai_ky_thi=?', 'he' => 'd.he=?', 'tu' => 'l.ngay_thi>=?', 'den' => 'l.ngay_thi<=?', 'dot_thi_id' => 'l.dot_thi_id=?'] as $k => $sql) {
        if (!empty($q[$k])) {
            $dk[] = $sql;
            $ts[] = $q[$k];
        }
    }
    if (isset($q['phu'])) {
        $dk[] = "COALESCE(d.ky_hieu_phu,'')=?";
        $ts[] = (string)$q['phu'];
    }
    return array_map(fn($c) => ['nhan_ca' => nhan_ca($c)] + $c, tat_ca('SELECT l.ngay_thi, l.ca_thi_ma, d.loai_ky_thi, d.he, d.ky_hieu_phu, MIN(d.so_nguoi_moi_ca) so_nguoi_can, MIN(l.gio_bat_dau) gio_bat_dau, MAX(l.gio_ket_thuc) gio_ket_thuc, COUNT(*) so_lop,
        SUM(l.so_sinh_vien) so_sinh_vien, IF(COUNT(DISTINCT l.dot_thi_id)=1, MIN(l.dot_thi_id), NULL) dot_thi_id
        FROM lich_thi l JOIN dot_thi d ON d.id=l.dot_thi_id WHERE ' . implode(' AND ', $dk) . '
        GROUP BY l.ngay_thi, l.ca_thi_ma, d.loai_ky_thi, d.he, d.ky_hieu_phu ORDER BY l.ngay_thi, gio_bat_dau', $ts));
}
/** Khóa so sánh của mọi ca, dùng để biết ca nào biến mất hoặc đổi giờ sau một thay đổi. */
function anh_chup_ca(): array
{
    $kq = [];
    foreach (cac_ca() as $c) {
        $kq[khoa_ca($c)] = $c['gio_bat_dau'] . '-' . $c['gio_ket_thuc'];
    }
    return $kq;
}
/**
 * Phân công sắp tới bị ảnh hưởng khi các ca đổi từ $truoc sang $sau (kết quả của anh_chup_ca), kèm lý do.
 * $lop_doi: id các lớp bị dời hoặc hủy.
 */
function pc_bi_anh_huong(array $truoc, array $sau, array $lop_doi): array
{
    $lop_doi = array_flip($lop_doi);
    $hien = fn($g) => implode('–', array_map('gio_ngan', explode('-', $g)));
    $kq = [];
    foreach (tat_ca("SELECT p.*, b.ho_ten, b.ma_can_bo FROM ca_thi_phan_cong p JOIN can_bo b ON b.id=p.can_bo_id WHERE p.trang_thai_thong_tin<>'DA_HUY' AND p.ngay_thi>=?", [substr(nay(), 0, 10)]) as $p) {
        $k = khoa_ca($p);
        $vi = null;
        if (isset($truoc[$k]) && !isset($sau[$k])) {
            $vi = 'Ca này không còn lớp nào thi';
        } elseif ($p['lich_thi_id'] && isset($lop_doi[$p['lich_thi_id']])) {
            $vi = 'Lớp được phân công đã bị dời hoặc hủy';
        } elseif (!$p['lich_thi_id'] && isset($truoc[$k]) && $truoc[$k] !== $sau[$k]) {
            $vi = 'Giờ của ca đổi từ ' . $hien($truoc[$k]) . ' sang ' . $hien($sau[$k]);
        }
        if ($vi) {
            $kq[] = ['vi_sao' => $vi] + $p;
        }
    }
    return $kq;
}
/** Đánh dấu "Cần xem lại" sau khi lịch thi đổi (BR-15). Không tự sửa phân công. */
function danh_dau_xem_lai(array $truoc, array $lop_doi, string $ly_do): int
{
    $ds = pc_bi_anh_huong($truoc, anh_chup_ca(), $lop_doi);
    foreach ($ds as $p) {
        $moi = ['can_xem_lai' => 1, 'ly_do_xem_lai' => $p['vi_sao']];
        unset($p['vi_sao'], $p['ho_ten'], $p['ma_can_bo']);
        sua('ca_thi_phan_cong', $p['id'], $moi + ['updated_at' => nay()]);
        ghi_log('ca_thi_phan_cong', $p['id'], 'UPDATE', $p, $moi + $p, $ly_do);
    }
    return count($ds);
}

const CHON_LICH = 'SELECT l.id, l.dot_thi_id, l.nguon_tao, l.ma_mon, l.ten_mon, l.ma_lop, l.ngay_thi, l.ca_thi_ma, l.gio_bat_dau, l.thoi_luong_phut, l.gio_ket_thuc,
    l.so_sinh_vien, l.phong_thi, l.ma_cb_giang_day, l.ten_cb_giang_day, l.khoa_tuyen_sinh, l.khoa_quan_ly, l.ghi_chu, l.trang_thai, l.updated_at, d.ten_dot, d.ma_dot, d.loai_ky_thi, d.he, d.ky_hieu_phu
    FROM lich_thi l JOIN dot_thi d ON d.id=l.dot_thi_id';

function lay_lich(string $id): array
{
    return mot(CHON_LICH . ' WHERE l.id=?', [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy lịch thi.', 404);
}
function ds_lich(array $q): array
{
    $dk = ['1=1'];
    $ts = [];
    foreach (['tu' => 'l.ngay_thi>=?', 'den' => 'l.ngay_thi<=?'] as $k => $sql) {
        if (!empty($q[$k])) {
            $dk[] = $sql;
            $ts[] = ngay_hop_le($q[$k], 'Khoảng ngày');
        }
    }
    foreach (['dot_thi_id' => 'l.dot_thi_id=?', 'ca' => 'l.ca_thi_ma=?', 'he' => 'd.he=?'] as $k => $sql) {
        if (!empty($q[$k])) {
            $dk[] = $sql;
            $ts[] = (string)$q[$k];
        }
    }
    if (empty($q['da_huy'])) {
        $dk[] = "l.trang_thai='HIEU_LUC'";
    }
    return tat_ca(CHON_LICH . ' WHERE ' . implode(' AND ', $dk) . ' ORDER BY l.ngay_thi, l.gio_bat_dau, l.ma_mon, l.ma_lop LIMIT 10000', $ts);
}

function doc_lich(array $d, array $dot, ?array $cu = null): array
{
    $lay = fn($k) => array_key_exists($k, $d) ? $d[$k] : ($cu[$k] ?? null);
    $r = [];
    foreach (['ma_mon' => ['Mã môn', 20], 'ten_mon' => ['Tên môn', 255], 'ma_lop' => ['Mã lớp', 50]] as $k => [$ten, $n]) {
        $r[$k] = chu($lay($k), $n) ?? throw new Loi('THIEU', "Cần nhập $ten.");
    }
    foreach (['phong_thi' => 100, 'ma_cb_giang_day' => 20, 'ten_cb_giang_day' => 150, 'khoa_tuyen_sinh' => 20, 'khoa_quan_ly' => 150, 'ghi_chu' => 2000] as $k => $n) {
        $r[$k] = chu($lay($k), $n);
    }
    $r['ngay_thi'] = ngay_hop_le($lay('ngay_thi'), 'Ngày thi');
    $r['ca_thi_ma'] = ma_ca_chuan($lay('ca_thi_ma')) ?? throw new Loi('MA_CA', 'Cần nhập ca thi.');
    $doi_ca = $cu && ($r['ca_thi_ma'] !== $cu['ca_thi_ma']) && empty($d['gio_bat_dau']);
    $bd = $doi_ca ? null : $lay('gio_bat_dau');
    $r['gio_bat_dau'] = empty($bd) ? (khung_gio_cua($dot['loai_ky_thi'], $dot['he'], $r['ca_thi_ma'], $r['ngay_thi'])['gio_bat_dau']
        ?? throw new Loi('THIEU_GIO', "Ca {$r['ca_thi_ma']} " . mb_strtolower(KY_THI[$dot['loai_ky_thi']]) . ' chưa có khung giờ, hãy nhập giờ bắt đầu.')) : gio_hop_le($bd, 'Giờ bắt đầu');
    $r['thoi_luong_phut'] = phut_hop_le($lay('thoi_luong_phut'));
    $r['gio_ket_thuc'] = them_phut($r['gio_bat_dau'], $r['thoi_luong_phut']);
    $sv = chu($lay('so_sinh_vien'));
    $r['so_sinh_vien'] = $sv !== null && ctype_digit($sv) ? (int)$sv : null;
    return $r;
}
function tao_lich(array $d): array
{
    $dot = mot('SELECT * FROM dot_thi WHERE id=?', [$d['dot_thi_id'] ?? '']) ?? throw new Loi('DOT_THI', 'Cần chọn đợt thi.');
    $r = doc_lich($d, $dot);
    return giao_dich(function () use ($d, $dot, $r) {
        $r['khoa_dong_excel'] = mb_strtoupper("{$r['ma_mon']}/{$r['ma_lop']}");
        if (gia_tri('SELECT 1 FROM lich_thi WHERE dot_thi_id=? AND khoa_dong_excel=?', [$dot['id'], $r['khoa_dong_excel']])) {
            throw new Loi('TRUNG', "{$r['khoa_dong_excel']} đã có trong đợt thi này.", 409);
        }
        $truoc = anh_chup_ca();
        $r = ['id' => uuid(), 'dot_thi_id' => $dot['id'], 'nguon_tao' => 'TAO_TAY', 'trang_thai' => 'HIEU_LUC', 'created_at' => nay(), 'updated_at' => nay()] + $r;
        chen('lich_thi', $r);
        ghi_log('lich_thi', $r['id'], 'INSERT', null, $r, chu($d['ly_do'] ?? null, 1000) ?? 'Tạo lịch thi bằng tay');
        can_khong_trung_nhan($dot);
        danh_dau_xem_lai($truoc, [], 'Lịch thi thay đổi');
        return lay_lich($r['id']);
    });
}
/** Sửa hoặc hủy một lịch thi; phân công bị ảnh hưởng được đánh dấu cần xem lại. */
function sua_lich(string $id, array $d, bool $huy = false): array
{
    $ly_do = can_ly_do($d['ly_do'] ?? null);
    return giao_dich(function () use ($id, $d, $huy, $ly_do) {
        $cu = mot('SELECT * FROM lich_thi WHERE id=? FOR UPDATE', [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy lịch thi.', 404);
        if ($cu['trang_thai'] === 'DA_HUY') {
            throw new Loi('DA_HUY', 'Lịch thi này đã hủy.', 409);
        }
        $dot = mot('SELECT * FROM dot_thi WHERE id=?', [$cu['dot_thi_id']]);
        $r = $huy ? ['trang_thai' => 'DA_HUY'] : array_diff_key(doc_lich($d, $dot, $cu), ['ma_mon' => 1, 'ma_lop' => 1]);
        $truoc = anh_chup_ca();
        sua('lich_thi', $id, $r + ['updated_at' => nay()]);
        ghi_log('lich_thi', $id, $huy ? 'SOFT_DELETE' : 'UPDATE', $cu, $r + $cu, $ly_do);
        if (!$huy) {
            can_khong_trung_nhan($dot);
        }
        $doi = $huy || $r['ngay_thi'] !== $cu['ngay_thi'] || $r['ca_thi_ma'] !== $cu['ca_thi_ma'] || $r['gio_bat_dau'] !== $cu['gio_bat_dau'] || $r['gio_ket_thuc'] !== $cu['gio_ket_thuc'];
        $n = danh_dau_xem_lai($truoc, $doi ? [$id] : [], "Lịch thi thay đổi: $ly_do");
        return lay_lich($id) + ['phan_cong_can_xem_lai' => $n];
    });
}
