<?php
// File danh sách đăng ký coi thi (UC-14, BR-16). Tên cột không cố định: admin ghép cột ở lần đầu, lần sau tự nhớ.
declare(strict_types=1);

const VAI_TRO_DANG_KY = [
    'ma_cb' => 'Mã cán bộ', 'ho_ten' => 'Họ tên', 'ngay_thi' => 'Ngày thi', 'ca' => 'Ca thi', 'gio_bat_dau' => 'Giờ thi', 'lop' => 'Lớp thi (mã lớp hoặc MM/ML)',
    'phong_thi' => 'Phòng thi', 'don_vi' => 'Khoa / đơn vị', 'so_dien_thoai' => 'Số điện thoại', 'email' => 'Email', 'ghi_chu' => 'Ghi chú',
];
// Chỉ là gợi ý ban đầu, admin sửa được.
const GOI_Y_DANG_KY = [
    'ma_cb' => '/^(ma|ms) ?(cb|gv|can bo|giang vien|so)|^(mscb|macb|msgv)/', 'ho_ten' => '/^(ho|ten|can bo|giang vien)/', 'ngay_thi' => '/^ngay/', 'ca' => '/^ca\b/',
    'gio_bat_dau' => '/^gio/', 'lop' => '/lop|^mm ?\/ ?ml/', 'phong_thi' => '/^phong/', 'don_vi' => '/^(khoa|don vi|bo mon)/', 'so_dien_thoai' => '/dien thoai|^(sdt|dt|so dt)/', 'email' => '/e-?mail/', 'ghi_chu' => '/ghi chu/',
];

/** Ngày thi: đủ năm, hoặc chỉ ngày/tháng khi khớp đúng một ngày có lịch thi của đợt. */
function ngay_trong_dot(string $s, array $cac_ngay): ?string
{
    if ($n = ngay_day_du($s)) {
        return $n;
    }
    if (preg_match('#(?<!\d)(\d{1,2})\s*[/.\-]\s*(\d{1,2})(?!\d)#', $s, $m)) {
        $khop = array_values(array_filter($cac_ngay, fn($n) => substr($n, 5) === sprintf('%02d-%02d', $m[2], $m[1])));
        return count($khop) === 1 ? $khop[0] : null;
    }
    return null;
}

function xem_truoc_dang_ky(array $l): array
{
    $tt = $l['tt'];
    $td = $tt['dong'][$tt['dong_tieu_de']];
    $kho = kho_can_bo();
    $ca = $gio_ca = $ngay_co = [];
    foreach (cac_ca(['dot_thi_id' => $l['dot_thi_id']]) as $c) {
        $ca["{$c['ngay_thi']}|{$c['ca_thi_ma']}"] = $c;
        $gio_ca[$c['ngay_thi']][$c['gio_bat_dau']] = $c['ca_thi_ma'];
        $ngay_co[$c['ngay_thi']] = $c['ngay_thi'];
    }
    $lop_theo_ca = [];
    foreach (tat_ca("SELECT id, ma_lop, khoa_dong_excel, ngay_thi, ca_thi_ma FROM lich_thi WHERE dot_thi_id=? AND trang_thai='HIEU_LUC'", [$l['dot_thi_id']]) as $x) {
        $k = "{$x['ngay_thi']}|{$x['ca_thi_ma']}|";
        $lop_theo_ca[$k . mb_strtoupper($x['ma_lop'])][] = $x['id'];
        $lop_theo_ca[$k . $x['khoa_dong_excel']][] = $x['id'];
    }

    $dong = [];
    $nguoi = [];
    $ten_theo_ma = [];
    $ngoai = 0;
    foreach ($tt['dong'] as $r => $o) {
        if ($r <= $tt['dong_tieu_de']) {
            continue;
        }
        $v = gia_tri_dong($o, $tt['anh_xa'], 'DANG_KY');
        $co_nguoi = $v['ma_cb'] !== '' || $v['ho_ten'] !== '';
        $co_ca = $v['ngay_thi'] !== '' || $v['ca'] !== '' || $v['gio_bat_dau'] !== '';
        if ($o === $td || !$co_nguoi && !$co_ca || count(array_filter([$v['ma_cb'], $v['ho_ten'], $v['ngay_thi'], $v['ca'], $v['gio_bat_dau']], fn($x) => $x !== '')) < 2) {
            $ngoai++;
            continue;
        }
        $ma = mb_strtoupper(preg_replace('/\s+/u', '', $v['ma_cb']));
        $khoa_ng = $ma . '|' . khoa_ten($v['ho_ten']);
        if ($co_nguoi) {
            $nguoi[$khoa_ng] ??= ['khoa' => $khoa_ng, 'ma' => $ma, 'ten' => $v['ho_ten'], 'don_vi_khoa' => '', 'so_dien_thoai' => '', 'email' => '', 'dong' => []];
            $nguoi[$khoa_ng]['dong'][] = $r;
            $nguoi[$khoa_ng]['don_vi_khoa'] = $nguoi[$khoa_ng]['don_vi_khoa'] ?: $v['don_vi'];
            $nguoi[$khoa_ng]['so_dien_thoai'] = $nguoi[$khoa_ng]['so_dien_thoai'] ?: $v['so_dien_thoai'];
            $nguoi[$khoa_ng]['email'] = $nguoi[$khoa_ng]['email'] ?: $v['email'];
            if ($ma !== '' && $v['ho_ten'] !== '') {
                $ten_theo_ma[$ma][khoa_ten($v['ho_ten'])] = $v['ho_ten'];
            }
        }
        // Một ô có thể ghi nhiều ca: "1, 2", "ca 1 và ca 3".
        $cac = array_values(array_filter(array_map('trim', preg_split('/[,;&+\n]|\s+và\s+/iu', $v['ca'])), fn($x) => $x !== '')) ?: [''];
        foreach ($cac as $i => $ma_ca) {
            $id = $r . ($i ? '@' . ($i + 1) : '');
            $dong[] = ['id' => $id, 'so_dong' => $r, 'khoa_nguoi' => $co_nguoi ? $khoa_ng : null, 'v' => ['ca' => $ma_ca] + $v, 'sua' => $tt['sua'][$id] ?? [], 'bo_qua' => isset($tt['bo_qua'][$id])];
        }
    }

    // Đối chiếu từng người với danh mục. Người mới chỉ được thêm khi admin đồng ý.
    foreach ($nguoi as $k => &$n) {
        $n += ['can_bo_id' => null, 'moi' => false, 'loi' => null, 'goi_y' => []];
        $co = $kho['ma'][$n['ma']] ?? null;
        if (isset($tt['gan_can_bo'][$k])) {
            $n['can_bo_id'] = $tt['gan_can_bo'][$k];
            $n['da_gan'] = true;
        } elseif ($n['ma'] === '') {
            $n['goi_y'] = array_map(fn($x) => array_intersect_key($x, ['id' => 1, 'ma_can_bo' => 1, 'ho_ten' => 1, 'don_vi_khoa' => 1]), $kho['ten'][khoa_ten($n['ten'])] ?? []);
            $n['loi'] = "File không ghi mã của \"{$n['ten']}\", cần chọn người trong danh mục";
        } elseif ($co && $n['ten'] !== '' && khoa_ten($co['ho_ten']) !== khoa_ten($n['ten'])) {
            $n['goi_y'] = [array_intersect_key($co, ['id' => 1, 'ma_can_bo' => 1, 'ho_ten' => 1, 'don_vi_khoa' => 1])];
            $n['loi'] = "Mã {$n['ma']} trong danh mục là {$co['ho_ten']}, trong file là {$n['ten']}";
        } elseif ($co) {
            $n['can_bo_id'] = $co['id'];
        } elseif (!preg_match('/^[A-Z0-9]{4,10}$/', $n['ma'])) {
            $n['loi'] = "Mã cán bộ {$n['ma']} không đúng 4 đến 10 ký tự chữ và số";
        } elseif (count($ten_theo_ma[$n['ma']] ?? []) > 1) {
            $n['loi'] = "Mã {$n['ma']} gắn với nhiều tên trong file: " . implode(', ', $ten_theo_ma[$n['ma']]);
        } elseif ($n['ten'] === '') {
            $n['loi'] = "Mã {$n['ma']} chưa có trong danh mục và file không ghi họ tên";
        } else {
            $n['moi'] = true;
            $n['dong_y'] = isset($tt['them_can_bo'][$k]);
            $n['can_bo_id'] = 'MOI:' . $n['ma'];
            $n['loi'] = $n['dong_y'] ? null : "{$n['ten']} ({$n['ma']}) chưa có trong danh mục, cần đồng ý thêm";
        }
        $cb = $kho['id'][$n['can_bo_id'] ?? ''] ?? null;
        if ($cb && !$cb['trang_thai_hoat_dong']) {
            $n['loi'] = "{$cb['ho_ten']} ({$cb['ma_can_bo']}) đang ngừng hoạt động trong danh mục";
        }
        $n['ma_dung'] = $cb['ma_can_bo'] ?? $n['ma'];
        $n['ten_dung'] = $cb['ho_ten'] ?? $n['ten'];
    }
    unset($n);

    $da_thay = [];
    foreach ($dong as &$d) {
        $v = $d['v'];
        $sua = $d['sua'];
        $loi = $cb = [];
        $n = $nguoi[$d['khoa_nguoi'] ?? ''] ?? null;
        if (!$n) {
            $loi[] = 'Thiếu mã cán bộ và họ tên';
        } elseif ($n['loi']) {
            $loi[] = $n['loi'];
        }
        $ngay = $sua['ngay_thi'] ?? ngay_trong_dot($v['ngay_thi'], $ngay_co);
        if (!$ngay) {
            $loi[] = $v['ngay_thi'] === '' ? 'Thiếu ngày thi' : "Ngày thi không đọc được: \"{$v['ngay_thi']}\"";
        }
        $gio = cac_gio($v['gio_bat_dau'] !== '' ? $v['gio_bat_dau'] : $v['ca'])[0] ?? null;
        try {
            $ma_ca = $sua['ca_thi_ma'] ?? (preg_match('/^(?:ca\s*(?:thi\s*)?)?0*(\w{1,5})\b/iu', $v['ca'], $m) && !cac_gio($v['ca']) ? $m[1] : null) ?? ($ngay && $gio ? $gio_ca[$ngay][$gio] ?? null : null);
        } catch (Loi) {
            $ma_ca = null;
        }
        $c = $ngay && $ma_ca ? $ca["$ngay|$ma_ca"] ?? null : null;
        if (!$ma_ca) {
            $loi[] = $v['ca'] === '' && $v['gio_bat_dau'] === '' ? 'Thiếu ca thi' : 'Không xác định được ca từ "' . trim($v['ca'] . ' ' . $v['gio_bat_dau']) . '"';
        } elseif ($ngay && !$c) {
            $loi[] = "Lịch thi không có ca $ma_ca ngày " . ngay_vn($ngay);
        } elseif ($c && $gio && $gio !== $c['gio_bat_dau']) {
            $cb[] = 'Giờ trong file (' . gio_ngan($gio) . ") khác giờ của ca $ma_ca (" . gio_ngan($c['gio_bat_dau']) . '), dùng giờ trong lịch thi';
        }
        $lich_id = null;
        if ($c && $v['lop'] !== '') {
            $khop = array_unique($lop_theo_ca["$ngay|$ma_ca|" . mb_strtoupper($v['lop'])] ?? []);
            $lich_id = count($khop) === 1 ? reset($khop) : null;
            if (!$lich_id) {
                $cb[] = "Không tìm thấy lớp \"{$v['lop']}\" trong ca này, phân công theo ca";
            }
        }
        $khoa = $n ? "{$n['ma_dung']}|$ngay|$ma_ca" : '';
        $d['trung_dong'] = null;
        if (!$d['bo_qua'] && !$loi) {
            $d['trung_dong'] = $da_thay[$khoa] ?? null;
            $da_thay[$khoa] ??= $d['so_dong'];
        }
        $d += ['khoa' => mb_substr($khoa, 0, 100), 'loi' => $loi, 'canh_bao' => $cb, 'xung_dot' => null, 'khan_cap' => null, 'nhom' => 'MOI', 'phan_cong_id' => null, 'hien_tai' => null, 'chon' => null,
            'gia_tri' => ['can_bo_id' => $n['can_bo_id'] ?? null, 'ngay_thi' => $ngay, 'ca_thi_ma' => $ma_ca, 'gio_bat_dau' => $c['gio_bat_dau'] ?? null, 'gio_ket_thuc' => $c['gio_ket_thuc'] ?? null,
                'lich_thi_id' => $lich_id, 'phong_thi' => mb_substr($v['phong_thi'], 0, 50) ?: null, 'ghi_chu' => mb_substr($v['ghi_chu'], 0, 2000) ?: null],
            'nguoi' => $n ? trim("{$n['ten_dung']} ({$n['ma_dung']})") : null, 'tho' => array_filter($v, fn($x) => $x !== '')];
        if ($lich_id) {
            $lop = lay_lich($lich_id);
            [$d['gia_tri']['gio_bat_dau'], $d['gia_tri']['gio_ket_thuc']] = [$lop['gio_bat_dau'], $lop['gio_ket_thuc']];
        }
        unset($d['v'], $d['sua']);
    }
    unset($d);
    $vang = so_sanh_dang_ky($l, $dong);
    kiem_xung_dot_tep($dong, $vang, $tt['khan_cap']);

    $song = array_values(array_filter($dong, fn($d) => !in_array($d['nhom'], ['BO_QUA', 'TRUNG_DONG'], true)));
    $theo_ca = [];
    foreach (tat_ca("SELECT p.id, p.ngay_thi, p.ca_thi_ma FROM ca_thi_phan_cong p WHERE p.dot_thi_id=? AND p.trang_thai_thong_tin<>'DA_HUY' AND p.yeu_cau_gan_nhat<>'HUY_CA'", [$l['dot_thi_id']]) as $p) {
        $theo_ca["{$p['ngay_thi']}|{$p['ca_thi_ma']}"][$p['id']] = 1;
    }
    foreach ($vang as $x) {
        if ($x['chon'] === 'HUY') {
            unset($theo_ca["{$x['ngay_thi']}|{$x['ca_thi_ma']}"][$x['id']]);
        }
    }
    foreach ($song as $d) {
        if (!$d['loi'] && ($d['nhom'] === 'MOI' || $d['chon'] === 'FILE')) {
            $theo_ca["{$d['gia_tri']['ngay_thi']}|{$d['gia_tri']['ca_thi_ma']}"]['f' . $d['id']] = 1;
        }
    }
    $tong = ['so_dang_ky' => count($song), 'so_moi' => count(array_filter($song, fn($d) => $d['nhom'] === 'MOI' || $d['chon'] === 'FILE')), 'so_nguoi' => count($nguoi),
        'can_bo_moi' => count(array_filter($nguoi, fn($n) => $n['moi'])), 'dong_loi' => count(array_filter($song, fn($d) => (bool)$d['loi'])),
        'trung_lich' => count(array_filter($song, fn($d) => $d['xung_dot'] && !$d['khan_cap'])), 'chua_chon' => count(array_filter($vang, fn($c) => !$c['chon'])),
        'nhom' => array_count_values(array_column($dong, 'nhom')), 'vang' => count($vang), 'ngoai_bang' => $ngoai, 'loi_gop' => gop_loi($song), 'canh_bao' => []];
    return ['tong' => $tong, 'dong' => $dong, 'vang' => $vang, 'nguoi' => array_values(array_filter($nguoi, fn($n) => $n['loi'] || $n['moi'] || !empty($n['da_gan']))),
        'theo_ca' => array_map(fn($k, $c) => ['ngay_thi' => $c['ngay_thi'], 'ca_thi_ma' => $c['ca_thi_ma'], 'gio_bat_dau' => $c['gio_bat_dau'], 'so_lop' => $c['so_lop'], 'so_nguoi' => count($theo_ca[$k] ?? [])], array_keys($ca), $ca),
        'xac_nhan_duoc' => $song && !$tong['dong_loi'] && !$tong['trung_lich'] && !$tong['chua_chon']];
}

/** So với phân công đã có: không ghi đè phần đã hủy, đổi hoặc thay người (BR-16). Trả về các đăng ký cũ không còn trong file. */
function so_sanh_dang_ky(array $l, array &$dong): array
{
    $tt = $l['tt'];
    $cu = $dang_co = [];
    foreach (tat_ca('SELECT p.*, b.ma_can_bo, b.ho_ten FROM ca_thi_phan_cong p JOIN can_bo b ON b.id=p.can_bo_id WHERE p.dot_thi_id=?', [$l['dot_thi_id']]) as $p) {
        if ($p['khoa_dong_excel'] !== null) {
            $cu[$p['khoa_dong_excel']] = $p;
        }
        if ($p['trang_thai_thong_tin'] !== 'DA_HUY' && !cho_thay_nguoi($p)) {
            $dang_co["{$p['ma_can_bo']}|{$p['ngay_thi']}|{$p['ca_thi_ma']}"] = $p['id'];
        }
    }
    $nguyen = fn($p) => $p['trang_thai_thong_tin'] !== 'DA_HUY' && !cho_thay_nguoi($p) && $p['khoa_dong_excel'] === "{$p['ma_can_bo']}|{$p['ngay_thi']}|{$p['ca_thi_ma']}";
    foreach ($dong as &$d) {
        $c = $cu[$d['khoa']] ?? null;
        unset($cu[$d['khoa']]);
        if ($d['bo_qua']) {
            $d['nhom'] = 'BO_QUA';
        } elseif ($d['trung_dong']) {
            $d['nhom'] = 'TRUNG_DONG';
        } elseif ($d['loi']) {
            $d['nhom'] = 'LOI';
        } elseif ($c && $nguyen($c) || !$c && isset($dang_co[$d['khoa']])) {
            $d['nhom'] = 'KHONG_DOI';
        } elseif ($c) {
            $d['nhom'] = 'GIU_SUA';
            $d['phan_cong_id'] = $c['id'];
            $d['chon'] = $tt['chon'][$c['id']] ?? 'GIU';
            $d['hien_tai'] = $c['trang_thai_thong_tin'] === 'DA_HUY' ? 'Đã hủy sau lần nhập trước' : (cho_thay_nguoi($c) ? 'Đang xin hủy, chờ người thay' : "Đã chuyển thành {$c['ho_ten']} ({$c['ma_can_bo']}), " . ten_ca($c));
        }
    }
    unset($d);
    $vang = [];
    foreach ($cu as $c) {
        if ($nguyen($c)) {
            $vang[] = array_intersect_key($c, array_flip(['id', 'ngay_thi', 'ca_thi_ma', 'gio_bat_dau', 'gio_ket_thuc', 'ma_can_bo', 'ho_ten'])) + ['chon' => $tt['vang'][$c['id']] ?? null];
        }
    }
    return $vang;
}

/** Trùng giờ hoặc thiếu khoảng nghỉ giữa các đăng ký mới với nhau và với phân công đã có (BR-03). */
function kiem_xung_dot_tep(array &$dong, array $vang, array $khan): void
{
    $theo = $ngay = [];
    foreach ($dong as $i => $d) {
        if (!$d['loi'] && ($d['nhom'] === 'MOI' || $d['chon'] === 'FILE')) {
            $g = $d['gia_tri'];
            $theo[$g['can_bo_id'] . $g['ngay_thi']][] = ['i' => $i, 'bd' => $g['gio_bat_dau'], 'kt' => $g['gio_ket_thuc'], 'ten' => "ca {$g['ca_thi_ma']} (dòng {$d['so_dong']})"];
            $ngay[] = $g['ngay_thi'];
        }
    }
    if (!$theo) {
        return;
    }
    $bo = array_column(array_filter($vang, fn($c) => $c['chon'] === 'HUY'), 'id');
    foreach (tat_ca("SELECT id, can_bo_id, dot_thi_id, he, loai_ky_thi, ngay_thi, gio_bat_dau, gio_ket_thuc, ca_thi_ma FROM ca_thi_phan_cong WHERE ngay_thi BETWEEN ? AND ?
        AND trang_thai_thong_tin<>'DA_HUY' AND yeu_cau_gan_nhat<>'HUY_CA'", [min($ngay), max($ngay)]) as $c) {
        if (!in_array($c['id'], $bo, true) && isset($theo[$c['can_bo_id'] . $c['ngay_thi']])) {
            $theo[$c['can_bo_id'] . $c['ngay_thi']][] = ['i' => null, 'bd' => $c['gio_bat_dau'], 'kt' => $c['gio_ket_thuc'], 'ten' => ten_ca($c)];
        }
    }
    $cach = CACH_TOI_THIEU_PHUT * 60;
    foreach ($theo as $ds) {
        foreach ($ds as $x => $a) {
            if ($a['i'] === null) {
                continue;
            }
            $vuong = [];
            foreach ($ds as $y => $b) {
                if ($x !== $y && strtotime($a['bd']) < strtotime($b['kt']) + $cach && strtotime($b['bd']) < strtotime($a['kt']) + $cach) {
                    $vuong[] = $b['ten'];
                }
            }
            if ($vuong) {
                $dong[$a['i']]['xung_dot'] = 'Trùng giờ hoặc cách dưới ' . CACH_TOI_THIEU_PHUT . ' phút với ' . implode(', ', $vuong);
                $dong[$a['i']]['khan_cap'] = $khan[$dong[$a['i']]['id']] ?? null;
            }
        }
    }
}

/** Email trong file chỉ được ghi vào danh mục khi đúng đuôi và chưa ai dùng; không thì để trống cho admin nhập sau. */
function email_dung_duoc(string $s): ?string
{
    try {
        $s = email_hop_le($s);
        return gia_tri('SELECT 1 FROM can_bo WHERE email=?', [$s]) ? null : $s;
    } catch (Loi) {
        return null;
    }
}
function ghi_dang_ky(array $l, array $x, string $ly_do): array
{
    $moi_id = [];
    $so_nguoi = 0;
    $can = array_flip(array_column(array_filter($x['dong'], fn($d) => $d['nhom'] === 'MOI' || $d['chon'] === 'FILE'), 'khoa_nguoi'));
    foreach ($x['nguoi'] as $n) {
        if ($n['moi'] && $n['dong_y'] && isset($can[$n['khoa']]) && !isset($moi_id[$n['can_bo_id']])) {
            $moi_id[$n['can_bo_id']] = them_can_bo(['ma_can_bo' => $n['ma'], 'ho_ten' => $n['ten'], 'don_vi_khoa' => mb_substr($n['don_vi_khoa'], 0, 150), 'so_dien_thoai' => mb_substr($n['so_dien_thoai'], 0, 20)]
                + ['email' => email_dung_duoc($n['email'])], $ly_do)['id'];
            $so_nguoi++;
        }
    }
    $them = 0;
    foreach ($x['vang'] as $v) {
        if ($v['chon'] === 'HUY') {
            huy_pc($v['id'], ['ly_do' => "$ly_do (không còn trong file)"]);
        }
    }
    foreach ($x['dong'] as $d) {
        if ($d['nhom'] !== 'MOI' && $d['chon'] !== 'FILE') {
            continue;
        }
        if ($d['chon'] === 'FILE') {
            sua('ca_thi_phan_cong', $d['phan_cong_id'], ['khoa_dong_excel' => null]);
        }
        $g = $d['gia_tri'];
        $g['can_bo_id'] = $moi_id[$g['can_bo_id']] ?? $g['can_bo_id'];
        $c = ['id' => uuid(), 'dot_thi_id' => $l['dot_thi_id'], 'nguon_tao' => 'DANG_KY_EXCEL', 'lan_nhap_id' => $l['id'], 'khoa_dong_excel' => $d['khoa'], 'du_lieu_nhap_goc' => json(['tho' => $d['tho']])] + $g
            + ['vai_tro' => 'CHINH', 'can_bo_ban_dau_id' => $g['can_bo_id'], 'loai_ky_thi' => $l['loai_ky_thi'], 'he' => $l['he'], 'yeu_cau_gan_nhat' => 'DANG_KY', 'co_bo_tri_khan_cap' => $d['khan_cap'] ? 1 : 0,
                'trang_thai_thong_tin' => 'DA_XAC_MINH', 'trang_thai_cong_viec' => 'CHUA_LAM', 'created_at' => nay(), 'updated_at' => nay()];
        kiem_phong($c, $c['phong_thi'] ?? null);
        chen('ca_thi_phan_cong', $c);
        ghi_log('ca_thi_phan_cong', $c['id'], 'INSERT', null, $c + ($d['khan_cap'] ? ['canh_bao' => $d['xung_dot']] : []), $ly_do . ($d['khan_cap'] ? " (bố trí khẩn cấp: {$d['khan_cap']})" : ''));
        them_su_kien($c, $c['can_bo_id'], 'DUOC_GIAO');
        $them++;
    }
    kho_can_bo(true);
    return ['dot_thi_id' => $l['dot_thi_id'], 'phan_cong_moi' => $them, 'can_bo_moi' => $so_nguoi];
}
