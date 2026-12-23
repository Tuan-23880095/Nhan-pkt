<?php
// Vòng đời một lần nhập Excel, dùng chung cho lịch thi (nhap_lich.php) và danh sách đăng ký (nhap_dang_ky.php).
// Tải file -> ghép cột -> xem trước, sửa -> xác nhận. Trước khi xác nhận chưa có dữ liệu nào thay đổi.
declare(strict_types=1);

const LOAI_FILE = ['LICH_THI' => 'Lịch thi', 'DANG_KY' => 'Danh sách đăng ký'];
const LUA_CHON_TRONG = ['sua' => [], 'bo_qua' => [], 'gan_can_bo' => [], 'them_can_bo' => [], 'chon' => [], 'vang' => [], 'khan_cap' => []];

function vai_tro_cot(string $loai): array
{
    return $loai === 'LICH_THI' ? VAI_TRO_LICH : VAI_TRO_DANG_KY;
}
/** Gợi ý vai trò của từng cột theo tiêu đề. Mỗi vai trò gợi ý cho một cột. */
function goi_y_vai_tro(array $tieu_de, string $loai): array
{
    $kq = [];
    foreach ($tieu_de as $i => $t) {
        $thuong = trim(preg_replace('/\s+/u', ' ', mb_strtolower($t)));
        foreach ($loai === 'LICH_THI' ? GOI_Y_LICH : GOI_Y_DANG_KY as $vt => $re) {
            // Mẫu có chữ có dấu so với tiêu đề gốc, còn lại so với tiêu đề bỏ dấu.
            if ($thuong !== '' && !in_array($vt, $kq, true) && preg_match($re, preg_match('/[^\x00-\x7F]/', $re) ? $thuong : bo_dau($thuong))) {
                $kq[$i] = $vt;
                break;
            }
        }
    }
    return $kq;
}
/** Câu báo thiếu cột bắt buộc, null nếu đủ. */
function thieu_cot(array $anh_xa, string $loai): ?string
{
    $can = $loai === 'LICH_THI' ? [['ma_mon'], ['ma_lop'], ['ngay_thi'], ['ca'], ['thoi_luong']] : [['ma_cb', 'ho_ten'], ['ngay_thi'], ['ca', 'gio_bat_dau']];
    $ten = vai_tro_cot($loai);
    $thieu = array_filter($can, fn($n) => !array_intersect($n, $anh_xa));
    return $thieu ? 'Còn thiếu cột bắt buộc: ' . implode('; ', array_map(fn($n) => implode(' hoặc ', array_map(fn($k) => $ten[$k], $n)), $thieu)) . '.' : null;
}
function tim_dong_tieu_de(array $dong, string $loai): int
{
    $tot = [array_key_first($dong) ?? 1, -1];
    foreach (array_slice($dong, 0, 40, true) as $r => $o) {
        $diem = count(goi_y_vai_tro($o, $loai)) * 10 + count(array_filter($o));
        if ($diem > $tot[1]) {
            $tot = [$r, $diem];
        }
    }
    return $tot[0];
}
function chon_sheet(string $duong_dan, string $ten, string $loai, ?int $dong_td = null): array
{
    $dong = doc_sheet($duong_dan, $ten);
    $dong_td ??= tim_dong_tieu_de($dong, $loai);
    $td = $dong[$dong_td] ?? [];
    $ck = hash('sha256', json(array_map('khoa_ten', $td)));
    $cu = null;
    foreach (tat_ca("SELECT ket_qua_doc FROM lan_nhap_excel WHERE loai_file=? AND trang_thai='DA_XAC_NHAN' ORDER BY xac_nhan_luc DESC LIMIT 10", [$loai]) as $l) {
        $k = json_decode($l['ket_qua_doc'], true);
        if (($k['chu_ky'] ?? '') === $ck) {
            $cu = $k['anh_xa'];
            break;
        }
    }
    $ax = $cu ?? goi_y_vai_tro($td, $loai);
    // Cột file lịch thi đã chốt nên nhận tự động; danh sách đăng ký thì admin xác nhận cột ở lần đầu.
    return ['sheet' => $ten, 'dong_tieu_de' => $dong_td, 'dong' => $dong, 'chu_ky' => $ck, 'anh_xa' => $ax,
        'da_ghep' => $cu !== null || ($loai === 'LICH_THI' && !thieu_cot($ax, $loai))] + LUA_CHON_TRONG;
}

function tai_tep_len(string $loai, ?string $dot_id, ?array $tep): array
{
    if ($loai === 'DANG_KY') {
        mot('SELECT id FROM dot_thi WHERE id=?', [$dot_id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy đợt thi.', 404);
        if (!cac_ca(['dot_thi_id' => $dot_id])) {
            throw new Loi('CHUA_CO_LICH', 'Đợt thi này chưa có lịch thi. Hãy nhập file lịch thi trước.', 409);
        }
    }
    if (!$tep || !is_string($tep['tmp_name'] ?? null) || $tep['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($tep['tmp_name'])) {
        throw new Loi('TEP', in_array($tep['error'] ?? 0, [1, 2]) ? 'File vượt quá dung lượng cho phép.' : 'Chưa nhận được file.');
    }
    if ($tep['size'] > TEP_TOI_DA) {
        throw new Loi('TEP_LON', 'File lớn hơn 8 MB.');
    }
    $noi_dung = file_get_contents($tep['tmp_name']);
    $sheets = array_map(fn($i) => ['ten' => $i['worksheetName'], 'so_dong' => $i['totalRows']], mo_tep($tep['tmp_name'], null, true));
    $chon = null;
    foreach ($sheets as $s) {
        if ($loai === 'LICH_THI' && trim(bo_dau($s['ten'])) === 'tong hop') {
            $chon = $s['ten'];
        }
    }
    $chon ??= array_column($sheets, 'ten', 'so_dong')[max(array_column($sheets, 'so_dong'))];
    $tt = ['sheets' => $sheets] + chon_sheet($tep['tmp_name'], $chon, $loai);
    if ($loai === 'LICH_THI') {
        [$dot_id, $tt['dot']] = nhan_dot_thi($tt);
    }
    $bam = hash('sha256', $noi_dung);
    if ($dot_id && $bam === gia_tri("SELECT ma_bam_tep FROM lan_nhap_excel WHERE dot_thi_id=? AND loai_file=? AND trang_thai='DA_XAC_NHAN' ORDER BY xac_nhan_luc DESC, created_at DESC LIMIT 1", [$dot_id, $loai])) {
        throw new Loi('KHONG_DOI', 'File này giống hệt file đã nhập lần trước, không có gì thay đổi.', 409);
    }
    return giao_dich(function () use ($loai, $dot_id, $tep, $noi_dung, $bam, $tt) {
        truy_van("UPDATE lan_nhap_excel SET trang_thai='DA_BO' WHERE loai_file=? AND trang_thai='XEM_TRUOC'", [$loai]);
        $id = uuid();
        chen('lan_nhap_excel', ['id' => $id, 'loai_file' => $loai, 'dot_thi_id' => $dot_id, 'ten_tep' => mb_substr(basename(chu($tep['name']) ?? 'tep.xlsx'), 0, 255),
            'noi_dung_tep' => $noi_dung, 'ma_bam_tep' => $bam, 'trang_thai' => 'XEM_TRUOC', 'ket_qua_doc' => json($tt), 'nguoi_nhap_id' => nguoi_dung_id(), 'created_at' => nay()]);
        return xem_lan_nhap($id);
    });
}
function lay_lan_nhap(string $id, bool $khoa = false): array
{
    $l = mot('SELECT l.id, l.loai_file, l.dot_thi_id, l.ten_tep, l.trang_thai, l.ket_qua_doc, l.created_at, l.xac_nhan_luc, d.ten_dot, d.ma_dot, d.loai_ky_thi, d.he
        FROM lan_nhap_excel l LEFT JOIN dot_thi d ON d.id=l.dot_thi_id WHERE l.id=?' . ($khoa ? ' FOR UPDATE' : ''), [$id])
        ?? throw new Loi('KHONG_CO', 'Không tìm thấy lần nhập.', 404);
    $l['tt'] = json_decode($l['ket_qua_doc'], true);
    unset($l['ket_qua_doc']);
    return $l;
}
function con_xem_truoc(array $l): void
{
    if ($l['trang_thai'] !== 'XEM_TRUOC') {
        throw new Loi('DA_XONG', $l['trang_thai'] === 'DA_XAC_NHAN' ? 'Lần nhập này đã được xác nhận.' : 'Lần nhập này đã được thay bằng file tải sau.', 409);
    }
}
function tinh_xem_truoc(array $l): array
{
    return $l['loai_file'] === 'LICH_THI' ? xem_truoc_lich($l) : xem_truoc_dang_ky($l);
}
/** Học kỳ và hệ đoán từ tên file để điền sẵn vào biểu mẫu; admin vẫn phải bấm xác nhận. */
function goi_y_tu_ten_tep(string $ten): array
{
    $s = bo_dau($ten);
    return ['hoc_ky' => preg_match('/hk\s*([1-3])[ _-]*(?:20)?(\d\d)[ _-]*(?:20)?(\d\d)(?!\d)/', $s, $m) && (int)$m[3] === (int)$m[2] + 1 ? "HK$m[1]/20$m[2]-20$m[3]" : null,
        'he' => preg_match('/\bde an\b|chuong trinh khac/', str_replace('_', ' ', $s)) ? 'CT_KHAC' : (preg_match('/dai tra/', str_replace('_', ' ', $s)) ? 'CHINH_QUY' : null)];
}
function xem_lan_nhap(string $id): array
{
    $l = lay_lan_nhap($id);
    $tt = $l['tt'];
    $mau = array_slice(array_filter($tt['dong'], fn($r) => $r > $tt['dong_tieu_de'], ARRAY_FILTER_USE_KEY), 0, 5);
    $cot = [];
    foreach ($tt['dong'][$tt['dong_tieu_de']] ?? [] as $i => $t) {
        $vd = array_values(array_filter(array_column($mau, $i), fn($x) => $x !== ''));
        if ($t !== '' || $vd) {
            $cot[] = ['i' => $i, 'ten' => $t, 'vi_du' => array_slice($vd, 0, 2), 'vai_tro' => $tt['anh_xa'][$i] ?? null];
        }
    }
    $x = ['sheets' => $tt['sheets'], 'sheet' => $tt['sheet'], 'dong_tieu_de' => $tt['dong_tieu_de'], 'cot' => $cot, 'da_ghep' => $tt['da_ghep'],
        'vai_tro' => vai_tro_cot($l['loai_file']), 'dot' => $tt['dot'] ?? null, 'thieu_cot' => thieu_cot($tt['anh_xa'], $l['loai_file'])];
    if ($l['trang_thai'] === 'XEM_TRUOC') {
        $x['goi_y_dot'] = goi_y_tu_ten_tep($l['ten_tep']);
        $x['xem_truoc'] = $tt['da_ghep'] ? tinh_xem_truoc($l) : null;
    } else {
        $x['tong_ket'] = $tt['tong_ket'] ?? null;
    }
    unset($l['tt']);
    return $l + $x;
}

/** Ghép cột, sửa dòng, bỏ qua dòng, gán cán bộ, chọn cách xử lý khác biệt. */
function sua_lan_nhap(string $id, array $d): array
{
    giao_dich(function () use ($id, $d) {
        $l = lay_lan_nhap($id, true);
        con_xem_truoc($l);
        $loai = $l['loai_file'];
        $tt = $l['tt'];
        if (isset($d['sheet']) || isset($d['dong_tieu_de'])) {
            $ten = $d['sheet'] ?? $tt['sheet'];
            if (!in_array($ten, array_column($tt['sheets'], 'ten'), true)) {
                throw new Loi('SHEET', 'Không có sheet này trong file.');
            }
            $tam = tempnam(sys_get_temp_dir(), 'nk');
            try {
                file_put_contents($tam, gia_tri('SELECT noi_dung_tep FROM lan_nhap_excel WHERE id=?', [$id]));
                $tt = array_intersect_key($tt, ['sheets' => 1]) + chon_sheet($tam, $ten, $loai, isset($d['dong_tieu_de']) ? (int)$d['dong_tieu_de'] : null);
            } finally {
                unlink($tam);
            }
            $nhan_lai_dot = true;
        }
        if (isset($d['anh_xa'])) {
            $vai = vai_tro_cot($loai);
            $ax = [];
            foreach ((array)$d['anh_xa'] as $i => $vt) {
                if (!$vt) {
                    continue;
                }
                if (!is_string($vt) || !isset($vai[$vt])) {
                    throw new Loi('GHEP_COT', 'Có cột được ghép không hợp lệ.');
                }
                if (in_array($vt, $ax, true)) {
                    throw new Loi('GHEP_COT', '"' . $vai[$vt] . '" đang được ghép với hai cột. Mỗi thông tin chỉ chọn một cột.');
                }
                $ax[(int)$i] = $vt;
            }
            if ($thieu = thieu_cot($ax, $loai)) {
                throw new Loi('THIEU_COT', $thieu);
            }
            $tt = ['anh_xa' => $ax, 'da_ghep' => true] + LUA_CHON_TRONG + $tt;
            $nhan_lai_dot = true;
        }
        if ($loai === 'LICH_THI') {
            if (isset($nhan_lai_dot)) {
                [$l['dot_thi_id'], $tt['dot']] = nhan_dot_thi($tt);
            }
            if (isset($d['dot'])) {
                [$l['dot_thi_id'], $tt['dot']] = chon_dot_thi($tt['dot'], (array)$d['dot']);
            }
        }
        foreach ((array)($d['sua'] ?? []) as $k => $s) {
            foreach ((array)$s as $t => $v) {
                $v = chu($v, 255);
                $tt['sua'][$k][$t] = $v === null ? null : match ($t) {
                    'ngay_thi' => ngay_hop_le($v, 'Ngày thi'), 'gio_bat_dau' => gio_hop_le($v, 'Giờ thi'), 'ca_thi_ma' => ma_ca_chuan($v),
                    'thoi_luong_phut' => phut_hop_le($v), 'ma_mon' => chu($v, 20), 'ma_lop' => chu($v, 50), 'ten_mon' => $v, 'phong_thi' => chu($v, 50),
                    default => throw new Loi('TRUONG', 'Thông tin này không sửa được ở bản xem trước.')
                };
            }
        }
        foreach (['bo_qua', 'them_can_bo'] as $o) {
            foreach ((array)($d[$o] ?? []) as $k => $v) {
                if ($v) {
                    $tt[$o][$k] = true;
                } else {
                    unset($tt[$o][$k]);
                }
            }
        }
        foreach (['gan_can_bo' => null, 'chon' => ['GIU', 'FILE'], 'vang' => ['GIU', 'HUY']] as $o => $cho_phep) {
            foreach ((array)($d[$o] ?? []) as $k => $v) {
                if ($v === null) {
                    unset($tt[$o][$k]);
                    continue;
                }
                if (!is_string($v) || ($cho_phep ? !in_array($v, $cho_phep, true) : !isset(kho_can_bo()['id'][$v]))) {
                    throw new Loi('LUA_CHON', 'Lựa chọn không hợp lệ.');
                }
                $tt[$o][$k] = $v;
            }
        }
        foreach ((array)($d['khan_cap'] ?? []) as $k => $v) {
            $tt['khan_cap'][$k] = can_ly_do($v);
        }
        sua('lan_nhap_excel', $id, ['ket_qua_doc' => json($tt), 'dot_thi_id' => $l['dot_thi_id']]);
    });
    return xem_lan_nhap($id);
}

/** Các ô của một dòng theo vai trò cột; vai trò không có cột thì là chuỗi rỗng. */
function gia_tri_dong(array $o, array $anh_xa, string $loai): array
{
    $v = array_fill_keys(array_keys(vai_tro_cot($loai)), '');
    foreach ($anh_xa as $i => $vt) {
        $v[$vt] = $o[$i] ?? '';
    }
    return $v;
}
/** Các lỗi giống nhau gộp lại, kèm số dòng trong Excel. */
function gop_loi(array $dong): array
{
    $gop = [];
    foreach ($dong as $d) {
        foreach ($d['loi'] as $e) {
            $gop[$e][$d['so_dong']] = $d['so_dong'];
        }
    }
    return array_map(fn($e, $r) => ['thong_diep' => $e, 'dong' => array_values($r)], array_keys($gop), $gop);
}
function xac_nhan_nhap(string $id): array
{
    return giao_dich(function () use ($id) {
        $l = lay_lan_nhap($id, true);
        con_xem_truoc($l);
        if (!$l['tt']['da_ghep']) {
            throw new Loi('CHUA_GHEP', 'Cần ghép cột trước khi xác nhận.', 409);
        }
        if ($l['loai_file'] === 'LICH_THI' && empty($l['tt']['dot']['da_chon'])) {
            throw new Loi('CHUA_CHON_DOT', 'Cần xác nhận đợt thi này là giữa kỳ hay cuối kỳ và thuộc hệ nào.', 409);
        }
        $x = tinh_xem_truoc($l);
        $t = $x['tong'];
        if (!$x['xac_nhan_duoc']) {
            $con = array_filter([$t['dong_loi'] ? "{$t['dong_loi']} dòng lỗi" : '', ($t['trung_lich'] ?? 0) ? "{$t['trung_lich']} phân công trùng lịch" : '',
                $t['chua_chon'] ? "{$t['chua_chon']} thay đổi chưa chọn cách xử lý" : '', ($t['trung_nhan'] ?? null) ? 'nhãn ca trùng với đợt khác' : '']);
            throw new Loi('CHUA_XONG', $con ? 'Chưa xác nhận được: còn ' . implode(', ', $con) . '.' : 'File không có dòng nào để nhập.', 409);
        }
        $lai = $l['dot_thi_id'] && gia_tri("SELECT 1 FROM lan_nhap_excel WHERE dot_thi_id=? AND loai_file=? AND trang_thai='DA_XAC_NHAN' LIMIT 1", [$l['dot_thi_id'], $l['loai_file']]);
        $ly_do = ($lai ? 'Nhập lại từ Excel: ' : 'Nhập từ Excel: ') . $l['ten_tep'];
        $kq = $l['loai_file'] === 'LICH_THI' ? ghi_lich($l, $x, $ly_do) : ghi_dang_ky($l, $x, $ly_do);
        sua('lan_nhap_excel', $id, ['trang_thai' => 'DA_XAC_NHAN', 'xac_nhan_luc' => nay(), 'dot_thi_id' => $kq['dot_thi_id'], 'ket_qua_doc' => json(['tong_ket' => $t] + $l['tt'])]);
        ghi_log('lan_nhap_excel', $id, 'INSERT', null, ['ten_tep' => $l['ten_tep'], 'loai_file' => $l['loai_file'], 'dot_thi_id' => $kq['dot_thi_id'], 'tong_ket' => $t], $ly_do);
        return ['tong_ket' => $t] + $kq;
    });
}
function ds_lan_nhap(string $dot_id): array
{
    return tat_ca("SELECT l.id, l.loai_file, l.ten_tep, l.trang_thai, l.created_at, l.xac_nhan_luc, u.ho_ten nguoi_nhap FROM lan_nhap_excel l JOIN nguoi_dung u ON u.id=l.nguoi_nhap_id
        WHERE l.dot_thi_id=? AND l.trang_thai<>'DA_BO' ORDER BY l.created_at DESC", [$dot_id]);
}
