<?php
// File lịch thi: mỗi dòng là một lớp học phần (UC-13, BR-14, BR-15).
declare(strict_types=1);

const VAI_TRO_LICH = [
    'ma_mon' => 'Mã MH', 'ten_mon' => 'Tên môn học', 'ma_lop' => 'Mã lớp', 'mm_ml' => 'MM/ML', 'ngay_thi' => 'Ngày thi', 'ca' => 'Ca thi', 'gio_bat_dau' => 'Giờ thi',
    'thoi_luong' => 'Tg thi tối đa', 'so_sinh_vien' => 'Số SV', 'phong_thi' => 'Phòng thi', 'giang_vien_ma' => 'Mã CB giảng dạy', 'giang_vien_ten' => 'Họ tên CBGD',
    'khoa_tuyen_sinh' => 'Khóa', 'khoa_quan_ly' => 'Khoa', 'dot_thi' => 'Đợt thi', 'ghi_chu' => 'Ghi chú',
];
const GOI_Y_LICH = [
    'mm_ml' => '/^mm ?\/ ?ml$/', 'ma_mon' => '/^ma (mh|mon|hp|hoc phan)/', 'ten_mon' => '/^ten (mon|mh|hp|hoc phan)/', 'ma_lop' => '/^ma lop/', 'ngay_thi' => '/^ngay thi$/',
    'ca' => '/^ca( thi)?$/', 'gio_bat_dau' => '/^gio (thi|bat dau)$/', 'thoi_luong' => '/^(tg|thoi gian) thi|^thoi luong/', 'so_sinh_vien' => '/^(so|sl) (sv|sinh vien)/',
    'phong_thi' => '/^phong/', 'giang_vien_ma' => '/^ma (cb|gv|can bo|giang vien)/', 'giang_vien_ten' => '/^(ho )?ten (cb|gv|can bo|giang vien)/',
    'khoa_tuyen_sinh' => '/^khóa/u', 'khoa_quan_ly' => '/^khoa/u', 'dot_thi' => '/^dot thi/', 'ghi_chu' => '/^ghi chu/',
];
const TRUONG_LICH = ['ma_mon' => 'Mã môn', 'ten_mon' => 'Tên môn', 'ma_lop' => 'Mã lớp', 'ngay_thi' => 'Ngày thi', 'ca_thi_ma' => 'Ca', 'gio_bat_dau' => 'Giờ thi',
    'thoi_luong_phut' => 'Số phút', 'so_sinh_vien' => 'Số SV', 'phong_thi' => 'Phòng', 'ma_cb_giang_day' => 'Mã CBGD', 'ten_cb_giang_day' => 'Họ tên CBGD',
    'khoa_tuyen_sinh' => 'Khóa', 'khoa_quan_ly' => 'Khoa', 'ghi_chu' => 'Ghi chú', 'huy' => 'Trạng thái'];

/** Đợt thi đọc từ cột "Đợt thi". Trả về [id đợt đã có hoặc null, thông tin đợt]. */
function nhan_dot_thi(array $tt): array
{
    $ma = [];
    $cot = array_search('dot_thi', $tt['anh_xa'], true);
    foreach ($cot === false ? [] : $tt['dong'] as $r => $o) {
        if ($r > $tt['dong_tieu_de'] && ($o[$cot] ?? '') !== '' && count(array_filter($o)) > 3 && $o !== $tt['dong'][$tt['dong_tieu_de']]) {
            $ma[mb_substr($o[$cot], 0, 50)] = 1;
        }
    }
    $ma = array_map('strval', array_keys($ma));
    if (count($ma) > 1) {
        throw new Loi('NHIEU_DOT', 'File có nhiều mã đợt thi (' . implode(', ', array_slice($ma, 0, 5)) . '). Mỗi file chỉ nên có một đợt thi.');
    }
    $dot = $ma ? mot('SELECT * FROM dot_thi WHERE ma_dot=?', [$ma[0]]) : null;
    if ($dot) {
        return [$dot['id'], ['ma_dot' => $ma[0], 'ten_dot' => $dot['ten_dot'], 'hoc_ky' => $dot['hoc_ky'], 'loai_ky_thi' => $dot['loai_ky_thi'], 'he' => $dot['he'], 'ky_hieu_phu' => $dot['ky_hieu_phu'], 'da_co' => true, 'da_chon' => true]];
    }
    $goi_y = !$ma ? null : (preg_match('/CK\d*\b/i', $ma[0]) ? 'CUOI_KY' : (preg_match('/GK\d*\b/i', $ma[0]) ? 'GIUA_KY' : null));
    return [null, ['ma_dot' => $ma[0] ?? null, 'ten_dot' => $ma[0] ?? null, 'hoc_ky' => null, 'loai_ky_thi' => $goi_y, 'he' => null, 'ky_hieu_phu' => null, 'da_co' => false, 'da_chon' => false]];
}
/** Admin xác nhận tên và loại của đợt mới, hoặc chọn đợt đã có khi file không ghi mã đợt. */
function chon_dot_thi(array $dot, array $d): array
{
    if (!empty($d['dot_thi_id']) && !$dot['ma_dot']) {
        $co = mot('SELECT * FROM dot_thi WHERE id=?', [(string)$d['dot_thi_id']]) ?? throw new Loi('DOT_THI', 'Không tìm thấy đợt thi.');
        return [$co['id'], ['ten_dot' => $co['ten_dot'], 'hoc_ky' => $co['hoc_ky'], 'loai_ky_thi' => $co['loai_ky_thi'], 'he' => $co['he'], 'ky_hieu_phu' => $co['ky_hieu_phu'], 'da_co' => true, 'da_chon' => true] + $dot];
    }
    if ($dot['da_co'] && $dot['ma_dot']) {
        throw new Loi('DOT_THI', 'Đợt thi này đã có, hãy sửa ở mục Thiết lập.');
    }
    return [null, ['ten_dot' => chu($d['ten_dot'] ?? null, 150) ?? throw new Loi('TEN_DOT', 'Cần nhập tên đợt thi.'),
        'hoc_ky' => chu($d['hoc_ky'] ?? null, 20) ?? throw new Loi('HOC_KY', 'Cần nhập học kỳ, ví dụ HK1/2026-2027.'),
        'loai_ky_thi' => trong_ds($d['loai_ky_thi'] ?? null, KY_THI, 'Loại kỳ thi'), 'he' => trong_ds($d['he'] ?? null, HE, 'Hệ (chính quy đại trà hay chương trình khác)'),
        'ky_hieu_phu' => empty($d['ky_hieu_phu']) ? null : ky_hieu_phu_hop_le($d['ky_hieu_phu']), 'da_co' => false, 'da_chon' => true] + $dot];
}

function xem_truoc_lich(array $l): array
{
    $tt = $l['tt'];
    $td = $tt['dong'][$tt['dong_tieu_de']];
    $ky = $tt['dot']['loai_ky_thi'];
    $dong = [];
    $ten_theo_ma = [];
    $thieu_ma = [];
    $ngoai = 0;
    foreach ($tt['dong'] as $r => $o) {
        if ($r <= $tt['dong_tieu_de']) {
            continue;
        }
        $v = gia_tri_dong($o, $tt['anh_xa'], 'LICH_THI');
        // Phần lưu ý và chữ ký cuối file không có đủ thông tin của một lớp.
        if ($o === $td || count(array_filter([$v['mm_ml'], $v['ma_mon'], $v['ten_mon'], $v['ma_lop'], $v['ngay_thi'], $v['ca'], $v['gio_bat_dau'], $v['thoi_luong']], fn($x) => $x !== '')) < 3) {
            $ngoai++;
            continue;
        }
        $d = dong_lich($r, $o, $v, $td, $ky, $tt);
        if (!$d['bo_qua']) {
            $g = $d['gia_tri'];
            if ($g['ma_cb_giang_day'] === null) {
                $thieu_ma[] = $r;
            } elseif ($g['ten_cb_giang_day'] !== null) {
                $ten_theo_ma[$g['ma_cb_giang_day']][khoa_ten($g['ten_cb_giang_day'])] = $g['ten_cb_giang_day'];
            }
        }
        $dong[] = $d;
    }
    $theo_khoa = [];
    foreach ($dong as $i => $d) {
        if (!$d['bo_qua'] && $d['khoa'] !== '/') {
            $theo_khoa[$d['khoa']][] = $i;
        }
    }
    foreach ($theo_khoa as $khoa => $is) {
        foreach (count($is) > 1 ? $is : [] as $i) {
            $dong[$i]['loi'][] = "Trùng MM/ML $khoa (dòng " . implode(', ', array_map(fn($j) => $dong[$j]['so_dong'], $is)) . ')';
        }
    }

    $cu = [];
    foreach ($l['dot_thi_id'] ? tat_ca('SELECT * FROM lich_thi WHERE dot_thi_id=?', [$l['dot_thi_id']]) : [] as $c) {
        $cu[$c['khoa_dong_excel']] = $c;
    }
    foreach ($dong as &$d) {
        $c = $cu[$d['khoa']] ?? null;
        if ($d['bo_qua']) {
            $d['nhom'] = 'BO_QUA';
            // Dòng bỏ qua vẫn có trong file nên không bị coi là "không còn trong file".
        } elseif (!$c) {
            $d['nhom'] = 'MOI';
        } else {
            $d['lich_id'] = $c['id'];
            so_sanh_lich($d, $c, $tt['chon'][$c['id']] ?? null);
        }
        unset($cu[$d['khoa']]);
    }
    unset($d);
    $vang = [];
    foreach ($cu as $c) {
        if ($c['trang_thai'] === 'HIEU_LUC' && $c['nguon_tao'] === 'EXCEL') {
            $vang[] = array_intersect_key($c, array_flip(['id', 'ngay_thi', 'ca_thi_ma', 'gio_bat_dau', 'gio_ket_thuc', 'ma_mon', 'ten_mon', 'ma_lop'])) + ['chon' => $tt['vang'][$c['id']] ?? null];
        }
    }

    $song = array_values(array_filter($dong, fn($d) => $d['nhom'] !== 'BO_QUA'));
    $ngay = array_filter(array_map(fn($d) => $d['cuoi']['ngay_thi'], $song));
    $ca = [];
    foreach ($song as $d) {
        if (!$d['cuoi']['huy'] && $d['cuoi']['ngay_thi'] && $d['cuoi']['ca_thi_ma']) {
            $ca["{$d['cuoi']['ngay_thi']}|{$d['cuoi']['ca_thi_ma']}"] = 1;
        }
    }
    $trung = $tt['dot']['da_chon'] ? kiem_trung_nhan($l['dot_thi_id'], $tt['dot'], array_map(fn($k) => explode('|', $k, 2), array_keys($ca))) : null;
    $canh_bao = [];
    if ($thieu_ma) {
        $canh_bao[] = count($thieu_ma) . ' dòng thiếu Mã CB giảng dạy (dòng ' . implode(', ', array_slice($thieu_ma, 0, 20)) . ')';
    }
    foreach ($ten_theo_ma as $ma => $ten) {
        if (count($ten) > 1) {
            $canh_bao[] = "Mã CB giảng dạy $ma gắn với " . count($ten) . ' tên: ' . implode(', ', $ten);
        }
    }
    $tong = ['so_lop' => count($song), 'so_ca' => count($ca), 'huy' => count(array_filter($song, fn($d) => $d['cuoi']['huy'])), 'tu_ngay' => $ngay ? min($ngay) : null, 'den_ngay' => $ngay ? max($ngay) : null,
        'dong_loi' => count(array_filter($song, fn($d) => (bool)$d['loi'])), 'chua_chon' => count(array_filter($song, fn($d) => $d['nhom'] === 'XUNG_DOT' && !$d['chon'])) + count(array_filter($vang, fn($c) => !$c['chon'])),
        'nhom' => array_count_values(array_column($dong, 'nhom')), 'vang' => count($vang), 'ngoai_bang' => $ngoai, 'loi_gop' => gop_loi($song), 'trung_nhan' => $trung, 'canh_bao' => $canh_bao];
    return ['tong' => $tong, 'dong' => $dong, 'vang' => $vang, 'truong' => TRUONG_LICH, 'anh_huong' => $l['dot_thi_id'] ? anh_huong_khi_nhap($l, $dong, $vang) : [],
        'xac_nhan_duoc' => $song && !$tong['dong_loi'] && !$tong['chua_chon'] && !$trung && $tt['dot']['da_chon']];
}

function dong_lich(int $r, array $o, array $v, array $td, ?string $ky, array $tt): array
{
    $sua = $tt['sua'][$r] ?? [];
    $loi = $cb = [];
    $cat = fn($s, $n) => $s === '' ? null : mb_substr($s, 0, $n);
    $g = ['ma_mon' => $sua['ma_mon'] ?? $cat($v['ma_mon'], 20), 'ten_mon' => $sua['ten_mon'] ?? $cat($v['ten_mon'], 255), 'ma_lop' => $sua['ma_lop'] ?? $cat($v['ma_lop'], 50),
        'ngay_thi' => $sua['ngay_thi'] ?? ngay_day_du($v['ngay_thi'])];
    foreach (['ma_mon' => 'Mã MH', 'ten_mon' => 'Tên môn học', 'ma_lop' => 'Mã lớp'] as $k => $ten) {
        if ($g[$k] === null) {
            $loi[] = "Thiếu $ten";
        }
    }
    if (!$g['ngay_thi']) {
        $loi[] = $v['ngay_thi'] === '' ? 'Thiếu Ngày thi' : "Ngày thi không đọc được: \"{$v['ngay_thi']}\"";
    }
    try {
        $g['ca_thi_ma'] = $sua['ca_thi_ma'] ?? ma_ca_chuan($v['ca']);
        if ($g['ca_thi_ma'] === null) {
            $loi[] = 'Thiếu Ca thi';
        }
    } catch (Loi $e) {
        $g['ca_thi_ma'] = null;
        $loi[] = $e->getMessage();
    }
    $g['gio_bat_dau'] = $sua['gio_bat_dau'] ?? cac_gio($v['gio_bat_dau'])[0] ?? null;
    $tu_khung = false;
    if (!$g['gio_bat_dau'] && $v['gio_bat_dau'] !== '') {
        $loi[] = "Giờ thi không đọc được: \"{$v['gio_bat_dau']}\"";
    } elseif ($g['ca_thi_ma'] && $g['ngay_thi'] && $ky) {
        $k = khung_gio_cua($ky, $tt['dot']['he'], $g['ca_thi_ma'], $g['ngay_thi']);
        if (!$g['gio_bat_dau'] && $k) {
            $g['gio_bat_dau'] = $k['gio_bat_dau'];
            $tu_khung = true;
        } elseif (!$g['gio_bat_dau']) {
            $loi[] = "Ca {$g['ca_thi_ma']} " . mb_strtolower(KY_THI[$ky]) . ' chưa có khung giờ và file không ghi giờ';
        } elseif ($k && $k['gio_bat_dau'] !== $g['gio_bat_dau']) {
            $cb[] = 'Giờ trong file (' . gio_ngan($g['gio_bat_dau']) . ") khác khung giờ ca {$g['ca_thi_ma']} (" . gio_ngan($k['gio_bat_dau']) . '), dùng giờ của file';
        }
    }
    $g['thoi_luong_phut'] = $sua['thoi_luong_phut'] ?? so_phut($v['thoi_luong']);
    if (!$g['thoi_luong_phut']) {
        $loi[] = $v['thoi_luong'] === '' ? 'Thiếu Tg thi tối đa' : "Tg thi tối đa không đọc được: \"{$v['thoi_luong']}\"";
    }
    $g += ['so_sinh_vien' => ctype_digit($v['so_sinh_vien']) ? (int)$v['so_sinh_vien'] : null, 'phong_thi' => $sua['phong_thi'] ?? $cat($v['phong_thi'], 100),
        'ma_cb_giang_day' => $cat(mb_strtoupper($v['giang_vien_ma']), 20), 'ten_cb_giang_day' => $cat($v['giang_vien_ten'], 150), 'khoa_tuyen_sinh' => $cat($v['khoa_tuyen_sinh'], 20),
        'khoa_quan_ly' => $cat($v['khoa_quan_ly'], 150), 'ghi_chu' => $cat($v['ghi_chu'], 2000), 'huy' => (bool)preg_match('/^\s*huy lich thi/', bo_dau($v['ghi_chu']))];
    if ($g['gio_bat_dau'] && $g['thoi_luong_phut']) {
        try {
            them_phut($g['gio_bat_dau'], $g['thoi_luong_phut']);
        } catch (Loi $e) {
            $loi[] = $e->getMessage();
        }
    }
    $khoa = $v['mm_ml'] !== '' && !isset($sua['ma_mon']) && !isset($sua['ma_lop']) ? preg_replace('/\s+/u', '', $v['mm_ml']) : "{$g['ma_mon']}/{$g['ma_lop']}";
    $tho = [];
    foreach ($o as $i => $x) {
        if ($x !== '') {
            $tho[$td[$i] !== '' ? $td[$i] : 'Cột ' . ($i + 1)] = $x;
        }
    }
    return ['id' => (string)$r, 'so_dong' => $r, 'khoa' => mb_strtoupper(mb_substr($khoa, 0, 100)), 'gia_tri' => $g, 'cuoi' => $g, 'loi' => $loi, 'canh_bao' => $cb,
        'bo_qua' => isset($tt['bo_qua'][$r]), 'gio_tu_khung' => $tu_khung, 'tho' => $tho, 'lich_id' => null, 'khac' => [], 'chon' => null, 'nhom' => 'MOI'];
}

/** So sánh ba phía: lần nhập trước, hiện tại, file mới (BR-15). */
function so_sanh_lich(array &$d, array $c, ?string $chon): void
{
    $goc = json_decode($c['du_lieu_nhap_goc'] ?? '{}', true);
    $nen = $goc['gia_tri'] ?? [];
    $ht = ['huy' => $c['trang_thai'] === 'DA_HUY'] + $c;
    $m = &$d['gia_tri'];
    // Giờ lấy từ khung giờ không đổi theo khi khung giờ được sửa sau lần nhập trước.
    if ($d['gio_tu_khung'] && ($nen['ngay_thi'] ?? null) === $m['ngay_thi'] && ($nen['ca_thi_ma'] ?? null) === $m['ca_thi_ma']) {
        $m['gio_bat_dau'] = $nen['gio_bat_dau'];
    }
    $chuoi = fn($a) => (string)(is_bool($a) ? (int)$a : $a);
    $hien = fn($t, $x) => match (true) { $t === 'huy' => $x ? 'Đã hủy' : 'Còn thi', $x === null || $x === '' => '(trống)', $t === 'ngay_thi' => ngay_vn($x), $t === 'gio_bat_dau' => gio_ngan($x), default => (string)$x };
    $lai = !empty($goc['vang']); // lớp từng bị hủy vì mất khỏi file, nay có lại
    $co_xd = $co_moi = $co_sua = false;
    foreach (TRUONG_LICH as $t => $ten) {
        $doi = $chuoi($m[$t]) !== $chuoi($nen[$t] ?? null) || ($t === 'huy' && $lai);
        $da_sua = $chuoi($ht[$t]) !== $chuoi($nen[$t] ?? null) && !($t === 'huy' && $lai && $ht['huy']);
        $co_sua = $co_sua || $da_sua;
        if (!$doi || $chuoi($m[$t]) === $chuoi($ht[$t])) {
            $d['cuoi'][$t] = $ht[$t];
            continue;
        }
        $co_moi = true;
        $co_xd = $co_xd || $da_sua;
        $d['khac'][] = ['truong' => $t, 'ten' => $ten, 'truoc' => $hien($t, $nen[$t] ?? null), 'hien_tai' => $hien($t, $ht[$t]), 'moi' => $hien($t, $m[$t]), 'xung_dot' => $da_sua];
        $d['cuoi'][$t] = $da_sua && $chon !== 'FILE' ? $ht[$t] : $m[$t];
    }
    $d['nhom'] = $co_xd ? 'XUNG_DOT' : ($co_moi ? 'CAP_NHAT' : ($co_sua ? 'GIU_SUA' : 'KHONG_DOI'));
    $d['chon'] = $co_xd ? $chon : null;
}
function lop_bi_doi(array $cu, array $g): bool
{
    return $g['huy'] || $g['ngay_thi'] !== $cu['ngay_thi'] || $g['ca_thi_ma'] !== $cu['ca_thi_ma'] || $g['gio_bat_dau'] !== $cu['gio_bat_dau'] || (int)$g['thoi_luong_phut'] !== (int)$cu['thoi_luong_phut'];
}
/** Phân công sẽ bị ảnh hưởng nếu xác nhận, tính thử trên bộ nhớ. */
function anh_huong_khi_nhap(array $l, array $dong, array $vang): array
{
    $lich = [];
    $tt_phu = phu_cua(['dot_thi_id' => $l['dot_thi_id']]);
    foreach (tat_ca("SELECT l.id, d.loai_ky_thi, d.he, d.ky_hieu_phu, l.ngay_thi, l.ca_thi_ma, l.gio_bat_dau, l.gio_ket_thuc, l.thoi_luong_phut FROM lich_thi l JOIN dot_thi d ON d.id=l.dot_thi_id WHERE l.trang_thai='HIEU_LUC'") as $c) {
        $lich[$c['id']] = $c;
    }
    $doi = [];
    foreach ($dong as $d) {
        $g = $d['cuoi'];
        if ($d['nhom'] === 'BO_QUA' || $d['loi']) {
            continue;
        }
        $cu = $lich[$d['lich_id'] ?? ''] ?? null;
        if ($cu && lop_bi_doi($cu, $g)) {
            $doi[] = $cu['id'];
        }
        unset($lich[$d['lich_id'] ?? '']);
        if (!$g['huy']) {
            $lich[$d['lich_id'] ?? 'moi' . $d['id']] = ['loai_ky_thi' => $l['loai_ky_thi'], 'he' => $l['he'], 'ky_hieu_phu' => $tt_phu, 'gio_ket_thuc' => them_phut($g['gio_bat_dau'], (int)$g['thoi_luong_phut'])] + $g;
        }
    }
    foreach ($vang as $c) {
        if ($c['chon'] === 'HUY') {
            unset($lich[$c['id']]);
            $doi[] = $c['id'];
        }
    }
    $sau = [];
    foreach ($lich as $c) {
        $k = khoa_ca($c);
        $sau[$k] = [min($sau[$k][0] ?? $c['gio_bat_dau'], $c['gio_bat_dau']), max($sau[$k][1] ?? '', $c['gio_ket_thuc'])];
    }
    return array_map(fn($p) => ['ho_ten' => $p['ho_ten'], 'ma_can_bo' => $p['ma_can_bo'], 'ca' => ten_ca($p), 'vi_sao' => $p['vi_sao']],
        pc_bi_anh_huong(anh_chup_ca(), array_map(fn($x) => "$x[0]-$x[1]", $sau), $doi));
}

function ghi_lich(array $l, array $x, string $ly_do): array
{
    $id = $l['dot_thi_id'];
    if (!$id) {
        $id = luu_dot_thi(null, array_intersect_key($l['tt']['dot'], ['ma_dot' => 1, 'ten_dot' => 1, 'hoc_ky' => 1, 'loai_ky_thi' => 1, 'he' => 1, 'ky_hieu_phu' => 1]))['id'];
    }
    $dot = mot('SELECT * FROM dot_thi WHERE id=? FOR UPDATE', [$id]);
    $truoc = anh_chup_ca();
    $doi = [];
    foreach ($x['dong'] as $d) {
        if ($d['nhom'] === 'BO_QUA') {
            continue;
        }
        $goc = json(['gia_tri' => $d['gia_tri'], 'tho' => $d['tho']]);
        $moi = $d['cuoi'];
        $moi['gio_ket_thuc'] = them_phut($moi['gio_bat_dau'], (int)$moi['thoi_luong_phut']);
        $moi['trang_thai'] = $moi['huy'] ? 'DA_HUY' : 'HIEU_LUC';
        if (!$d['lich_id']) {
            unset($moi['huy']);
            $c = ['id' => uuid(), 'dot_thi_id' => $id, 'nguon_tao' => 'EXCEL', 'lan_nhap_id' => $l['id'], 'khoa_dong_excel' => $d['khoa'], 'du_lieu_nhap_goc' => $goc] + $moi + ['created_at' => nay(), 'updated_at' => nay()];
            chen('lich_thi', $c);
            ghi_log('lich_thi', $c['id'], 'INSERT', null, $c, $ly_do);
            continue;
        }
        $cu = mot('SELECT * FROM lich_thi WHERE id=? FOR UPDATE', [$d['lich_id']]);
        if ($cu['trang_thai'] === 'HIEU_LUC' && lop_bi_doi($cu, $moi)) {
            $doi[] = $cu['id'];
        }
        unset($moi['huy']);
        $thay = array_filter($moi, fn($v, $k) => (string)$v !== (string)$cu[$k], ARRAY_FILTER_USE_BOTH);
        if ($thay) {
            ghi_log('lich_thi', $cu['id'], ($thay['trang_thai'] ?? '') === 'DA_HUY' ? 'SOFT_DELETE' : 'UPDATE', $cu, $thay + $cu, $ly_do);
            $thay['updated_at'] = nay();
        }
        sua('lich_thi', $cu['id'], $thay + ['lan_nhap_id' => $l['id'], 'nguon_tao' => 'EXCEL', 'du_lieu_nhap_goc' => $goc]);
    }
    foreach ($x['vang'] as $v) {
        if ($v['chon'] === 'HUY') {
            $cu = mot('SELECT * FROM lich_thi WHERE id=? FOR UPDATE', [$v['id']]);
            sua('lich_thi', $v['id'], ['trang_thai' => 'DA_HUY', 'du_lieu_nhap_goc' => json(['vang' => true] + (json_decode($cu['du_lieu_nhap_goc'], true) ?: [])), 'updated_at' => nay()]);
            ghi_log('lich_thi', $v['id'], 'SOFT_DELETE', $cu, ['trang_thai' => 'DA_HUY'] + $cu, "$ly_do (không còn trong file)");
            $doi[] = $v['id'];
        }
    }
    $kh = mot("SELECT MIN(ngay_thi) a, MAX(ngay_thi) b FROM lich_thi WHERE dot_thi_id=? AND trang_thai='HIEU_LUC'", [$id]);
    $n = $kh['a'] ? ['ngay_bat_dau' => min($kh['a'], $dot['ngay_bat_dau'] ?? $kh['a']), 'ngay_ket_thuc' => max($kh['b'], $dot['ngay_ket_thuc'] ?? $kh['b'])] : [];
    if ($n && $n !== array_intersect_key($dot, $n)) {
        sua('dot_thi', $id, $n);
        ghi_log('dot_thi', $id, 'UPDATE', $dot, $n + $dot, $ly_do);
    }
    return ['dot_thi_id' => $id, 'phan_cong_can_xem_lai' => danh_dau_xem_lai($truoc, $doi, $ly_do)];
}
