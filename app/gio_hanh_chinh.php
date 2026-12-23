<?php
// Tin hủy ca phải gửi trong giờ hành chính (BR-20). Chưa cấu hình khung giờ thì không áp dụng.
declare(strict_types=1);

function gio_hanh_chinh(): array
{
    return ['khung' => tat_ca('SELECT thu_trong_tuan, gio_bat_dau, gio_ket_thuc FROM khung_gio_hanh_chinh ORDER BY thu_trong_tuan, gio_bat_dau'),
        'ngay_nghi' => tat_ca('SELECT ngay, ten FROM ngay_nghi ORDER BY ngay')];
}
function luu_gio_hanh_chinh(array $d): array
{
    $ly_do = can_ly_do($d['ly_do'] ?? null);
    $moi = ['khung' => [], 'ngay_nghi' => []];
    foreach ((array)($d['khung'] ?? []) as $k) {
        $thu = (int)($k['thu_trong_tuan'] ?? 0);
        $r = ['thu_trong_tuan' => $thu, 'gio_bat_dau' => gio_hop_le($k['gio_bat_dau'] ?? null, 'Giờ bắt đầu'), 'gio_ket_thuc' => gio_hop_le($k['gio_ket_thuc'] ?? null, 'Giờ kết thúc')];
        $ten = $thu === 7 ? 'Chủ nhật' : 'Thứ ' . ($thu + 1);
        if ($thu < 1 || $thu > 7 || $r['gio_ket_thuc'] <= $r['gio_bat_dau']) {
            throw new Loi('GIO', "$ten: giờ kết thúc phải sau giờ bắt đầu.");
        }
        foreach ($moi['khung'] as $c) {
            if ($c['thu_trong_tuan'] === $thu && $r['gio_bat_dau'] < $c['gio_ket_thuc'] && $c['gio_bat_dau'] < $r['gio_ket_thuc']) {
                throw new Loi('CHONG', "$ten có hai khung giờ chồng nhau.");
            }
        }
        $moi['khung'][] = $r;
    }
    foreach ((array)($d['ngay_nghi'] ?? []) as $k) {
        $n = ngay_hop_le($k['ngay'] ?? null, 'Ngày nghỉ');
        $moi['ngay_nghi'][$n] = ['ngay' => $n, 'ten' => chu($k['ten'] ?? null, 150)];
    }
    return giao_dich(function () use ($moi, $ly_do) {
        $cu = gio_hanh_chinh();
        foreach (['khung_gio_hanh_chinh' => $moi['khung'], 'ngay_nghi' => $moi['ngay_nghi']] as $bang => $ds) {
            truy_van("DELETE FROM $bang");
            foreach ($ds as $r) {
                chen($bang, ['id' => uuid()] + $r);
            }
        }
        ghi_log('khung_gio_hanh_chinh', null, 'UPDATE', $cu, gio_hanh_chinh(), $ly_do);
        return gio_hanh_chinh();
    });
}
/** Đúng giờ bắt đầu hoặc kết thúc của khung vẫn là trong giờ. */
function trong_gio_hanh_chinh(string $luc, array $hc): bool
{
    $d = new DateTimeImmutable($luc);
    if (in_array($d->format('Y-m-d'), array_column($hc['ngay_nghi'], 'ngay'), true)) {
        return false;
    }
    $gio = $d->format('H:i') . ':00';
    foreach ($hc['khung'] as $k) {
        if ((int)$k['thu_trong_tuan'] === (int)$d->format('N') && $gio >= $k['gio_bat_dau'] && $gio <= $k['gio_ket_thuc']) {
            return true;
        }
    }
    return false;
}
function kiem_gio_gui(?string $gui_luc): array
{
    if ($gui_luc && $gui_luc > nay()) {
        throw new Loi('GIO_GUI', 'Giờ gửi tin không được ở tương lai.');
    }
    $hc = gio_hanh_chinh();
    return ['gui_luc' => $gui_luc, 'ngoai_gio_hanh_chinh' => $hc['khung'] && $gui_luc && !trong_gio_hanh_chinh($gui_luc, $hc) ? 1 : 0];
}
/** Lấy giờ gửi ở đầu nội dung dán, như "[17:01, 22/12/2026] Tên: ...", và bỏ phần đó khỏi nội dung cần đọc. */
function tach_gio_gui(string $tin): array
{
    $g = '(?<gio>\d{1,2}:\d{2})(?::\d{2})?';
    $n = '(?<ngay>\d{1,2}\/\d{1,2}\/\d{4})';
    foreach (["{$g}[,\s]+$n", "{$n}[,\s]+$g"] as $re) {
        if (preg_match("/^\s*(?:\[$re\]|$re(?=\s*(?:\n|$|-)))[ \t]*-?[ \t]*(?:[^:\n]{1,50}:[ \t]+)?/uJ", $tin, $m)) {
            $gio = cac_gio($m['gio'])[0] ?? null;
            $ngay = ngay_day_du($m['ngay']);
            $than = trim(mb_substr($tin, mb_strlen($m[0])));
            if ($gio && $ngay && $than !== '' && "$ngay $gio" <= nay()) {
                // Giữ tên người gửi trong phần đọc, vì đó có thể là cán bộ xin hủy.
                return ["$ngay $gio", preg_match('/([^:\n\]]{2,50}):[ \t]+$/u', $m[0], $t) ? trim($t[1]) . "\n$than" : $than];
            }
        }
    }
    return [null, $tin];
}
/** Câu chặn lưu tin hủy vì giờ gửi, null nếu không vướng. */
function loi_gio_gui(array $t): ?string
{
    if (!$t['gui_luc']) {
        return gio_hanh_chinh()['khung'] ? 'Tin hủy ca cần có giờ gửi, hãy nhập giờ cán bộ gửi tin' : null;
    }
    return $t['ngoai_gio_hanh_chinh'] && $t['quyet_dinh_ngoai_gio'] !== 'CHAP_NHAN' ? 'Tin hủy gửi ngoài giờ hành chính, hãy chấp nhận (kèm lý do) hoặc từ chối' : null;
}
function sua_gio_gui(string $id, array $d): array
{
    $gio = kiem_gio_gui(empty($d['gui_luc']) ? null : thoi_diem_hop_le($d['gui_luc'], 'Giờ gửi tin'));
    giao_dich(function () use ($id, $gio) {
        $t = mot('SELECT id, trang_thai_thong_tin, gui_luc, nguoi_gui_id, ngoai_gio_hanh_chinh, quyet_dinh_ngoai_gio FROM tin_nhan_inbox WHERE id=? FOR UPDATE', [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy tin nhắn.', 404);
        if (!in_array($t['trang_thai_thong_tin'], ['MOI_TIEP_NHAN', 'CHO_XAC_MINH'], true)) {
            throw new Loi('DA_XONG', 'Tin này đã xử lý xong.', 409);
        }
        if ($t['nguoi_gui_id']) {
            throw new Loi('GIO_MAY', 'Giờ gửi của yêu cầu từ trang cán bộ do máy chủ ghi, không sửa được.', 409);
        }
        $moi = $gio + ['quyet_dinh_ngoai_gio' => null];
        sua('tin_nhan_inbox', $id, $moi);
        ghi_log('tin_nhan_inbox', $id, 'UPDATE', $t, $moi + $t, 'Nhập giờ cán bộ gửi tin', $id);
    });
    return lay_tin($id);
}
function quyet_dinh_ngoai_gio(string $id, array $d): array
{
    $qd = trong_ds($d['quyet_dinh'] ?? null, ['CHAP_NHAN' => 1, 'TU_CHOI' => 1], 'Quyết định');
    $ly_do = $qd === 'CHAP_NHAN' ? can_ly_do($d['ly_do'] ?? null) : (chu($d['ly_do'] ?? null, 1000) ?? 'Gửi ngoài giờ hành chính');
    giao_dich(function () use ($id, $qd, $ly_do) {
        $t = mot('SELECT * FROM tin_nhan_inbox WHERE id=? FOR UPDATE', [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy tin nhắn.', 404);
        if (!$t['ngoai_gio_hanh_chinh'] || $t['quyet_dinh_ngoai_gio'] || $t['trang_thai_thong_tin'] === 'DA_HUY') {
            throw new Loi('DA_XONG', 'Tin này không còn chờ quyết định về giờ gửi.', 409);
        }
        $moi = ['quyet_dinh_ngoai_gio' => $qd];
        if ($qd === 'TU_CHOI') {
            $ds = json_decode($t['du_lieu_boc_tach'], true);
            foreach ($ds as &$n) {
                if ($n['trang_thai'] === 'CHO' && $n['loai'] === 'CA_THI' && $n['yeu_cau'] === 'HUY_CA') {
                    $n = ['trang_thai' => 'BO_QUA', 'tom_tat' => 'Từ chối vì gửi ngoài giờ hành chính', 'phan_hoi' => $ly_do] + $n;
                }
            }
            unset($n);
            $moi['du_lieu_boc_tach'] = json($ds);
            if (!array_filter($ds, fn($n) => $n['trang_thai'] === 'CHO')) {
                $moi += ['trang_thai_thong_tin' => 'DA_XAC_MINH', 'ly_do_cho_xac_minh' => null];
            }
        }
        if ($qd === 'TU_CHOI' && $t['nguoi_gui_id']) {
            tich_thong_bao('inbox_id', $id);
        }
        sua('tin_nhan_inbox', $id, $moi);
        ghi_log('tin_nhan_inbox', $id, 'UPDATE', ['quyet_dinh_ngoai_gio' => null], ['quyet_dinh_ngoai_gio' => $qd], $ly_do, $id);
    });
    return lay_tin($id);
}
