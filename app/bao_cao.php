<?php
// Tổng quan, tra cứu, lịch sử thay đổi và dữ liệu xuất Excel (UC-06, UC-07, UC-08).
declare(strict_types=1);

function tong_quan(): array
{
    $nay = nay();
    $mai = bay_gio()->modify('+24 hours')->format('Y-m-d H:i:s');
    $hom_nay = substr($nay, 0, 10);
    $song = "p.trang_thai_thong_tin<>'DA_HUY' AND p.trang_thai_cong_viec<>'DA_HOAN_THANH'";
    $g_song = "g.trang_thai_thong_tin<>'DA_HUY' AND g.trang_thai_cong_viec<>'DA_HOAN_THANH'";
    $moc_g = "COALESCE(g.han_chot_hoan_thanh, TIMESTAMP(g.ngay_thuc_hien, COALESCE(g.gio_bat_dau,'23:59:59')))";
    $moc_p = 'TIMESTAMP(p.ngay_thi,p.gio_bat_dau)';
    $dem = [];
    foreach (["SELECT p.trang_thai_cong_viec k, COUNT(*) n, SUM($moc_p<? AND p.trang_thai_cong_viec<>'TAM_HOAN') qua FROM ca_thi_phan_cong p WHERE $song GROUP BY k",
        "SELECT g.trang_thai_cong_viec k, COUNT(*) n, SUM($moc_g<? AND g.trang_thai_cong_viec<>'TAM_HOAN') qua FROM ghi_chu_hanh_chinh g WHERE $g_song GROUP BY k"] as $sql) {
        foreach (tat_ca($sql, [$nay]) as $r) {
            $dem[$r['k']] = ($dem[$r['k']] ?? 0) + $r['n'];
            $dem['QUA_HAN'] = ($dem['QUA_HAN'] ?? 0) + $r['qua'];
        }
    }
    $tin = mot("SELECT COUNT(*) tong, COALESCE(SUM(trang_thai_thong_tin IN ('MOI_TIEP_NHAN','CHO_XAC_MINH')),0) cho FROM tin_nhan_inbox WHERE trang_thai_thong_tin<>'DA_HUY'");
    // Phân công được gộp theo ca để danh sách không dài theo số người.
    $gop = fn($dk, $ts) => array_map(fn($c) => ['nhan_ca' => nhan_ca($c)] + $c, tat_ca("SELECT p.ngay_thi, p.ca_thi_ma, p.loai_ky_thi, p.he, d.ky_hieu_phu, MIN(p.gio_bat_dau) gio_bat_dau, MAX(p.gio_ket_thuc) gio_ket_thuc, COUNT(*) so_nguoi FROM ca_thi_phan_cong p LEFT JOIN dot_thi d ON d.id=p.dot_thi_id
        WHERE $song AND $dk GROUP BY p.ngay_thi, p.ca_thi_ma, p.loai_ky_thi, p.he, d.ky_hieu_phu ORDER BY p.ngay_thi, gio_bat_dau LIMIT 50", $ts));
    $gc = fn($dk, $ts) => array_map('trinh_bay_ghi_chu', tat_ca(CHON_GHI_CHU . " WHERE $g_song AND $dk ORDER BY $moc_g LIMIT 50", $ts));
    $tb = ds_thong_bao();
    return ['thong_bao' => ['cho' => count($tb['CHO']), 'chua_duyet' => count($tb['DA_XEM'])], 'co_thu' => co_thu(), 'han_muc_thu' => han_muc_thu(), 'co_gio_hanh_chinh' => (bool)gio_hanh_chinh()['khung'],
        'so' => ['tong_tin' => (int)$tin['tong'], 'chua_xac_minh' => (int)$tin['cho'], 'chua_lam' => (int)($dem['CHUA_LAM'] ?? 0), 'dang_lam' => (int)($dem['DANG_LAM'] ?? 0),
            'cho_phan_hoi' => (int)($dem['CHO_PHAN_HOI'] ?? 0), 'tam_hoan' => (int)($dem['TAM_HOAN'] ?? 0), 'qua_han' => (int)($dem['QUA_HAN'] ?? 0)],
        'can_thay' => ds_vi_tri(), 'can_xem_lai' => ds_pc(['can_xem_lai' => 1, 'tu' => $hom_nay]),
        'sap_ca' => $gop("$moc_p>=? AND $moc_p<?", [$nay, $mai]), 'sap_ghi_chu' => $gc("$moc_g>=? AND $moc_g<?", [$nay, $mai]),
        'qua_ghi_chu' => $gc("$moc_g<? AND g.trang_thai_cong_viec<>'TAM_HOAN'", [$nay]),
        'chua_ghi_nhan' => ca_chua_ghi_nhan(), 'nen_du_phong' => ca_nen_du_phong(),
        'co_lich' => (bool)gia_tri('SELECT 1 FROM lich_thi LIMIT 1'), 'co_phan_cong' => (bool)gia_tri('SELECT 1 FROM ca_thi_phan_cong LIMIT 1')];
}

/** Lịch theo ngày: từng ca với số lớp, người coi thi và các lớp trong ca. */
function lich_theo_ngay(array $q): array
{
    $loc = array_intersect_key($q, array_flip(['tu', 'den', 'dot_thi_id', 'he']));
    $ca = [];
    foreach (cac_ca($loc) as $c) {
        $ca[khoa_ca($c)] = $c + ['nguoi' => [], 'lop' => []];
    }
    foreach (ds_lich($loc) as $l) {
        $ca[khoa_ca($l)]['lop'][] = $l;
    }
    foreach (ds_pc($loc) as $p) {
        $k = khoa_ca($p);
        // Phân công còn lại ở một ca không còn lớp nào vẫn phải thấy được để xử lý.
        $ca[$k] ??= array_intersect_key($p, array_flip(['loai_ky_thi', 'he', 'ngay_thi', 'ca_thi_ma', 'gio_bat_dau', 'gio_ket_thuc', 'dot_thi_id', 'nhan_ca', 'ky_hieu_phu'])) + ['so_nguoi_can' => null, 'so_lop' => 0, 'so_sinh_vien' => 0, 'nguoi' => [], 'lop' => []];
        $ca[$k]['nguoi'][] = $p;
    }
    // Khai đủ số người của mọi phòng thì số người cần của ca là tổng các phòng.
    foreach (phong_theo_ca($q['tu'] ?? '2000-01-01', $q['den'] ?? null) as $k => $ds) {
        if (isset($ca[$k])) {
            $ca[$k]['phong'] = array_values($ds);
            $so = array_column($ds, 'so_can');
            $ca[$k]['so_nguoi_can'] = in_array(null, $so, true) ? $ca[$k]['so_nguoi_can'] : array_sum($so);
        }
    }
    foreach (ds_vi_tri() as $v) {
        if (isset($ca[khoa_ca($v)]) && !$v['da_qua']) {
            $ca[khoa_ca($v)]['can_thay'] = ($ca[khoa_ca($v)]['can_thay'] ?? 0) + 1;
            $ca[khoa_ca($v)]['gap'] = ($ca[khoa_ca($v)]['gap'] ?? false) || $v['gap'];
        }
    }
    usort($ca, fn($a, $b) => [$a['ngay_thi'], $a['gio_bat_dau']] <=> [$b['ngay_thi'], $b['gio_bat_dau']]);
    $gc = ds_ghi_chu(array_intersect_key($q, ['tu' => 1, 'den' => 1]));
    return ['ca' => $ca, 'ghi_chu' => $gc];
}

const GIOI_HAN_XUAT = 10000;
const SQL_NHAN = "CONCAT(IF(p.he='CHINH_QUY','DT','CT'),'-',IF(p.loai_ky_thi='GIUA_KY','GK','CK'),'-',DATE_FORMAT(p.ngay_thi,'%d.%m'),'-C',p.ca_thi_ma,COALESCE((SELECT CONCAT('-',x.ky_hieu_phu) FROM dot_thi x WHERE x.id=p.dot_thi_id),''))";
/** Tra cứu phân công và ghi chú theo từ khóa, khoảng ngày, trạng thái, ca. */
function tra_cuu(array $q, int $gioi_han = 500): array
{
    $tu = empty($q['tu']) ? null : ngay_hop_le($q['tu'], 'Từ ngày');
    $den = empty($q['den']) ? null : ngay_hop_le($q['den'], 'Đến ngày');
    $tt = empty($q['trang_thai']) ? null : trong_ds($q['trang_thai'], TT_VIEC, 'Trạng thái');
    $s = chu($q['q'] ?? null, 100);
    // Từ khóa giống nhãn ca, đủ hoặc một phần: "dt-ck-25.12", "25.12-c2" (BR-28.7).
    $nhan = $s && preg_match('/^(?=.*[-.])[A-Za-z0-9.\-]{3,40}$/', $s) ? mb_strtoupper($s) : null;
    $tim = $s ? '%' . addcslashes($s, '%_\\') . '%' : null;
    $kq = [];
    $tong = 0;
    $loai = $q['loai'] ?? '';
    if ($loai !== 'GHI_CHU') {
        [$dk, $ts] = [['1=1'], []];
        foreach (['p.ngay_thi>=?' => $tu, 'p.ngay_thi<=?' => $den, 'p.trang_thai_cong_viec=?' => $tt, 'p.ca_thi_ma=?' => ma_ca_chuan($q['ca'] ?? null), 'p.dot_thi_id=?' => chu($q['dot_thi_id'] ?? null, 36), 'p.he=?' => chu($q['he'] ?? null, 20)] as $sql => $v) {
            if ($v !== null) {
                $dk[] = $sql;
                $ts[] = $v;
            }
        }
        if ($tim) {
            // Tìm người và tin trước để dùng chỉ mục, tránh quét toàn bảng nối.
            $dk[] = '(p.can_bo_id IN (SELECT id FROM can_bo WHERE ma_can_bo LIKE ? OR ho_ten LIKE ?) OR p.inbox_id IN (SELECT id FROM tin_nhan_inbox WHERE noi_dung_goc LIKE ?) OR p.lich_thi_id IN (SELECT id FROM lich_thi WHERE ma_mon LIKE ? OR ten_mon LIKE ? OR ma_lop LIKE ?)' . ($nhan ? ' OR ' . SQL_NHAN . ' LIKE ?' : '') . ')';
            array_push($ts, ...array_fill(0, $nhan ? 7 : 6, $tim));
        }
        if (empty($q['da_huy'])) {
            $dk[] = "p.trang_thai_thong_tin<>'DA_HUY'";
        }
        $noi = implode(' AND ', $dk);
        $tong += (int)gia_tri("SELECT COUNT(*) FROM ca_thi_phan_cong p WHERE $noi", $ts);
        $kq = array_map('trinh_bay_pc', tat_ca(CHON_PC . " WHERE $noi ORDER BY p.ngay_thi, p.gio_bat_dau, b.ho_ten LIMIT " . ($gioi_han + 1), $ts));
    }
    if ($loai !== 'PHAN_CONG' && empty($q['ca']) && empty($q['dot_thi_id']) && empty($q['he'])) {
        [$dk, $ts] = [["g.trang_thai_thong_tin<>'DA_HUY'"], []];
        foreach (['g.ngay_thuc_hien>=?' => $tu, 'g.ngay_thuc_hien<=?' => $den, 'g.trang_thai_cong_viec=?' => $tt] as $sql => $v) {
            if ($v !== null) {
                $dk[] = $sql;
                $ts[] = $v;
            }
        }
        if ($tim) {
            $dk[] = '(g.tieu_de LIKE ? OR g.noi_dung_chi_tiet LIKE ? OR b.ma_can_bo LIKE ? OR b.ho_ten LIKE ? OR g.inbox_id IN (SELECT id FROM tin_nhan_inbox WHERE noi_dung_goc LIKE ?))';
            array_push($ts, ...array_fill(0, 5, $tim));
        }
        $noi = implode(' AND ', $dk);
        $tong += (int)gia_tri("SELECT COUNT(*) FROM ghi_chu_hanh_chinh g LEFT JOIN can_bo b ON b.id=g.can_bo_lien_quan_id WHERE $noi", $ts);
        array_push($kq, ...array_map('trinh_bay_ghi_chu', tat_ca(CHON_GHI_CHU . " WHERE $noi ORDER BY g.ngay_thuc_hien LIMIT " . ($gioi_han + 1), $ts)));
        $khoa = fn($x) => ($x['ngay_thi'] ?? $x['ngay_thuc_hien']) . ($x['gio_bat_dau'] ?? '99');
        usort($kq, fn($a, $b) => $khoa($a) <=> $khoa($b));
    }
    $ca = $nhan ? array_values(array_filter(cac_ca(['tu' => $tu, 'den' => $den]), fn($c) => str_contains($c['nhan_ca'], $nhan))) : [];
    return ['tong' => $tong, 'ds' => array_slice($kq, 0, $gioi_han), 'ca' => array_slice($ca, 0, 200)];
}
function xuat_excel(array $q): string
{
    $d = fn($x) => $x ? ['ngay' => $x] : '';
    if (($q['bang'] ?? '') === 'thong_ke') {
        $dong = array_map(fn($r) => [$r['ma_can_bo'], $r['ho_ten'], $r['don_vi_khoa'], $r['duoc_giao'], $r['da_coi'], $r['huy'], $r['doi'], $r['luc_gap'], $r['nhan_thay'], $r['di_tre'], $r['vang'],
            $r['ty_le_huy'], $r['ty_le_tre'], $r['du_du_lieu'] || $r['y_kien'] ? implode('; ', array_map(fn($y) => "{$y['ten']}: {$y['cau']}", $r['y_kien'])) : 'Chưa đủ dữ liệu'], thong_ke_can_bo($q));
        return tao_xlsx('Thống kê cán bộ', ['Mã cán bộ' => 12, 'Họ tên' => 26, 'Đơn vị' => 24, 'Số ca được giao' => 11, 'Đã coi' => 9, 'Hủy' => 8, 'Đổi' => 8, 'Hủy/đổi lúc gấp' => 11, 'Nhận thay' => 10,
            'Đi trễ' => 8, 'Vắng' => 8, 'Tỷ lệ hủy/đổi (%)' => 12, 'Tỷ lệ đi trễ (%)' => 12, 'Ý kiến tham khảo' => 70], $dong);
    }
    $x = tra_cuu($q, GIOI_HAN_XUAT);
    if ($x['tong'] > GIOI_HAN_XUAT) {
        throw new Loi('QUA_NHIEU', 'Có ' . number_format($x['tong'], 0, ',', '.') . ' dòng, vượt mức 10.000. Hãy thu hẹp khoảng ngày.');
    }
    $dong = array_map(fn($r) => $r['loai'] === 'PHAN_CONG'
        ? ['Ca thi', $r['nhan_ca'], $d($r['ngay_thi']), $r['ca_thi_ma'], gio_ngan($r['gio_bat_dau']), gio_ngan($r['gio_ket_thuc']), KY_THI[$r['loai_ky_thi']], HE[$r['he']], $r['ma_can_bo'], $r['ho_ten'], $r['so_dien_thoai'], VAI_TRO[$r['vai_tro']], $r['phong_thi'],
            $r['ma_mon'] ? "{$r['ma_mon']}/{$r['ma_lop']} {$r['ten_mon']}" : '', $r['ghi_chu'], TT_TIN[$r['trang_thai_thong_tin']], TT_VIEC[$r['trang_thai_cong_viec']], $r['cho_thay_nguoi'] ? 'Xin hủy, chờ người thay' : YEU_CAU[$r['yeu_cau_gan_nhat']],
            $r['can_bo_id'] !== $r['can_bo_ban_dau_id'] ? "{$r['ten_ban_dau']} ({$r['ma_ban_dau']})" : '', $r['ket_qua_xu_ly']]
        : [$r['nhom_cong_viec'], '', $d($r['ngay_thuc_hien']), '', $r['gio_bat_dau'] ? gio_ngan($r['gio_bat_dau']) : '', $r['gio_ket_thuc'] ? gio_ngan($r['gio_ket_thuc']) : '', '', '', $r['ma_can_bo'], $r['ho_ten'], '', '', '',
            $r['tieu_de'], $r['noi_dung_chi_tiet'], TT_TIN[$r['trang_thai_thong_tin']], TT_VIEC[$r['trang_thai_cong_viec']], '', '', $r['ket_qua_xu_ly']], $x['ds']);
    return tao_xlsx('Lịch coi thi', ['Loại' => 10, 'Nhãn ca' => 20, 'Ngày' => 12, 'Ca' => 6, 'Giờ bắt đầu' => 9, 'Giờ kết thúc' => 9, 'Kỳ thi' => 10, 'Hệ' => 18, 'Mã cán bộ' => 12, 'Họ tên' => 26, 'Số điện thoại' => 14, 'Vai trò' => 10, 'Phòng' => 10,
        'Lớp thi / Nội dung' => 40, 'Ghi chú' => 30, 'Trạng thái thông tin' => 16, 'Trạng thái công việc' => 16, 'Yêu cầu gần nhất' => 18, 'Người được phân công ban đầu' => 28, 'Kết quả xử lý' => 30], $dong);
}
/** Ghi .xlsx theo dòng, không nạp cả bảng tính vào bộ nhớ. Mọi chữ được ghi dạng chuỗi nên không bị hiểu thành công thức. */
function tao_xlsx(string $ten_sheet, array $cot, array $dong): string
{
    $x = fn($s) => htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string)$s), ENT_XML1 | ENT_QUOTES);
    $o = function ($v, string $vt, int $kieu = 0) use ($x) {
        if (is_array($v)) {
            return '<c r="' . $vt . '" s="2"><v>' . (int)((strtotime($v['ngay'] . ' UTC') - strtotime('1899-12-30 UTC')) / 86400) . '</v></c>';
        }
        return is_int($v) || is_float($v) ? "<c r=\"$vt\" s=\"3\"><v>$v</v></c>" : ($v === null || $v === '' ? "<c r=\"$vt\" s=\"3\"/>" : "<c r=\"$vt\" s=\"" . ($kieu ?: 3) . '" t="inlineStr"><is><t xml:space="preserve">' . $x($v) . '</t></is></c>');
    };
    $ten_cot = array_map(fn($i) => $i < 26 ? chr(65 + $i) : 'A' . chr(39 + $i), range(0, count($cot) - 1));
    $cuoi = end($ten_cot) . (count($dong) + 1);
    $h = fopen('php://temp/maxmemory:8388608', 'w+');
    fwrite($h, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>');
    foreach (array_values($cot) as $i => $r) {
        fwrite($h, '<col min="' . ($i + 1) . '" max="' . ($i + 1) . "\" width=\"$r\" customWidth=\"1\"/>");
    }
    fwrite($h, '</cols><sheetData><row r="1" ht="32" customHeight="1">' . implode('', array_map(fn($t, $c) => $o($t, "{$c}1", 1), array_keys($cot), $ten_cot)) . '</row>');
    foreach ($dong as $i => $d) {
        fwrite($h, '<row r="' . ($i + 2) . '">' . implode('', array_map(fn($v, $c) => $o($v, $c . ($i + 2)), array_values($d), $ten_cot)) . '</row>');
    }
    fwrite($h, "</sheetData><autoFilter ref=\"A1:$cuoi\"/></worksheet>");
    rewind($h);
    $tep = tempnam(sys_get_temp_dir(), 'nkx');
    $z = new ZipArchive();
    $z->open($tep, ZipArchive::OVERWRITE);
    $dau = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $z->addFromString('[Content_Types].xml', $dau . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
    $z->addFromString('_rels/.rels', $dau . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $z->addFromString('xl/_rels/workbook.xml.rels', $dau . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $z->addFromString('xl/workbook.xml', $dau . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $x($ten_sheet) . '" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $z->addFromString('xl/styles.xml', $dau . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1F4E79"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="4"><xf/><xf fontId="1" fillId="2" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf><xf numFmtId="164" applyNumberFormat="1" applyAlignment="1"><alignment vertical="top" horizontal="left"/></xf><xf applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf></cellXfs></styleSheet>');
    $z->addFromString('xl/worksheets/sheet1.xml', stream_get_contents($h));
    $z->close();
    $kq = file_get_contents($tep);
    unlink($tep);
    return $kq;
}

/** Lịch sử của một bản ghi, cũ trước mới sau, kèm tin nhắn gốc. */
function lich_su(string $id): array
{
    $kho = kho_can_bo()['id'];
    return array_map(function ($l) use ($kho) {
        $l['du_lieu_cu'] = json_decode($l['du_lieu_cu'] ?? 'null', true);
        $l['du_lieu_moi'] = json_decode($l['du_lieu_moi'], true);
        $thay = [];
        foreach ($l['du_lieu_cu'] ? $l['du_lieu_moi'] : [] as $k => $v) {
            $cu = $l['du_lieu_cu'][$k] ?? null;
            if (is_scalar($v ?? '') && is_scalar($cu ?? '') && (string)$v !== (string)$cu) {
                $hien = fn($x) => str_starts_with($k, 'can_bo') || $k === 'nguoi_roi_id' ? (isset($kho[$x ?? '']) ? "{$kho[$x]['ho_ten']} ({$kho[$x]['ma_can_bo']})" : null) : $x;
                $thay[] = ['truong' => $k, 'cu' => $hien($cu), 'moi' => $hien($v)];
            }
        }
        return ['thay_doi' => $thay] + $l;
    }, tat_ca('SELECT a.id, a.bang_ap_dung, a.hanh_dong, a.du_lieu_cu, a.du_lieu_moi, a.ly_do_thay_doi, a.thoi_diem_sua, u.ho_ten nguoi_sua, t.noi_dung_goc tin_goc, t.nguon_tin, t.created_at tin_luc
        FROM audit_log a JOIN nguoi_dung u ON u.id=a.nguoi_thuc_hien_id LEFT JOIN tin_nhan_inbox t ON t.id=a.inbox_id WHERE a.ban_ghi_id=? ORDER BY a.id', [$id]));
}
