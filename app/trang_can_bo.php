<?php
// Trang riêng của cán bộ coi thi: xem lịch, xin hủy ca, đăng ký coi thêm (BR-21).
// Mọi hàm ở đây lấy cán bộ từ phiên đăng nhập, không nhận mã cán bộ từ trình duyệt.
// Yêu cầu vào hàng chờ xử lý (Inbox) và có hiệu lực khi admin xác nhận.
declare(strict_types=1);

const NGUON_TRANG = 'Trang cán bộ';
const TOI_DA_CHO = 30;

function cb_cua_toi(bool $bat_buoc = true): ?array
{
    return mot('SELECT b.id, b.ma_can_bo, b.ho_ten, b.so_dien_thoai FROM nguoi_dung u JOIN can_bo b ON b.id=u.can_bo_id WHERE u.id=? AND b.trang_thai_hoat_dong=1', [nguoi_dung_id()])
        ?? ($bat_buoc ? throw new Loi('KHONG_QUYEN', 'Tài khoản này không gắn với cán bộ đang hoạt động.', 403) : null);
}
function da_bat_dau(array $c): bool
{
    return "{$c['ngay_thi']} {$c['gio_bat_dau']}" <= nay();
}
/** Kết quả tự rà của một đăng ký đang chờ, tính lại mỗi lần admin mở trang: [đạt hay không, câu mô tả]. */
function tu_ra(array $t): array
{
    $n = json_decode($t['du_lieu_boc_tach'], true)[0];
    if ($n['yeu_cau'] !== 'DANG_KY') {
        return [];
    }
    if (!$n['can_bo_id']) {
        return [[false, $t['ly_do_cho_xac_minh'] ?? 'Chưa xác nhận được người gửi']];
    }
    $x = doi_chieu($n, $t);
    $p = phong_theo_ca($n['ngay_thi'], $n['ngay_thi'])[khoa_ca($n)][khoa_phong($n['phong_thi'])] ?? null;
    $trong = con_trong($p);
    $email = gia_tri('SELECT ten_dang_nhap FROM nguoi_dung WHERE id=? AND can_bo_id IS NULL', [$t['nguoi_gui_id']]);
    return [$email ? [null, "Khớp mã và họ tên, danh mục chưa có số điện thoại. Duyệt là xác nhận $email đúng người"] : [true, 'Khớp danh mục cán bộ'], ...array_map(fn($l) => [false, $l], $x['loi']), $x['xung_dot'] ? [false, $x['xung_dot']] : [true, 'Không trùng ca'],
        $trong === null ? [null, 'Phòng chưa khai số người'] : ($trong ? [true, "Phòng {$p['phong']} còn $trong chỗ"] : [false, "Phòng {$p['phong']} đã đủ người"]), ...(!empty($p['cho_thay']) ? [[null, 'Phòng này đang có người xin hủy chờ thay']] : [])];
}
/** Mọi ca của học kỳ. Chỉ gồm thông tin ca, lớp và số chỗ, không có giảng viên hay tên người coi khác. */
function toi_xem_lich(): array
{
    $cb = cb_cua_toi(false);
    $tu = bay_gio()->modify('-150 days')->format('Y-m-d');
    $phong = phong_theo_ca($tu);
    $ca = [];
    foreach (cac_ca(['tu' => $tu]) as $c) {
        $ca[khoa_ca($c)] = array_intersect_key($c, array_flip(['ngay_thi', 'ca_thi_ma', 'loai_ky_thi', 'he', 'gio_bat_dau', 'gio_ket_thuc', 'so_lop', 'so_sinh_vien', 'nhan_ca', 'ky_hieu_phu']))
            + ['hoc_ky' => null, 'lop' => [], 'cua_toi' => null, 'trung' => false, 'da_qua' => da_bat_dau($c), 'phong_cua_toi' => null,
                // con_trong null: phòng chưa khai số người nên chưa mở ô đăng ký.
                'phong' => array_map(fn($p) => ['phong' => $p['phong'], 'so_can' => $p['so_can'], 'con_trong' => con_trong($p)], array_values($phong[khoa_ca($c)] ?? []))];
    }
    foreach (tat_ca("SELECT l.ngay_thi, l.ca_thi_ma, d.loai_ky_thi, d.he, d.ky_hieu_phu, d.hoc_ky, l.ma_mon, l.ten_mon, l.ma_lop, l.gio_bat_dau, l.gio_ket_thuc, l.phong_thi
        FROM lich_thi l JOIN dot_thi d ON d.id=l.dot_thi_id WHERE l.trang_thai='HIEU_LUC' AND l.ngay_thi>=? ORDER BY l.ma_mon, l.ma_lop", [$tu]) as $l) {
        $ca[khoa_ca($l)]['hoc_ky'] ??= $l['hoc_ky'];
        $ca[khoa_ca($l)]['lop'][] = array_diff_key($l, ['ngay_thi' => 1, 'ca_thi_ma' => 1, 'loai_ky_thi' => 1, 'he' => 1, 'ky_hieu_phu' => 1, 'hoc_ky' => 1]);
    }
    $phut = fn($g) => (int)substr($g, 0, 2) * 60 + (int)substr($g, 3, 2);
    foreach ($cb ? toi_phan_cong($cb['id'], $tu) : [] as $p) {
        // Trùng giờ xét chung cả hai hệ, vì một người không thể coi hai nơi (BR-23).
        foreach ($p['cho_thay_nguoi'] ? [] : $ca as $k => $c) {
            if ($c['ngay_thi'] === $p['ngay_thi'] && $k !== khoa_ca($p) && $phut($c['gio_bat_dau']) < $phut($p['gio_ket_thuc']) + CACH_TOI_THIEU_PHUT && $phut($p['gio_bat_dau']) < $phut($c['gio_ket_thuc']) + CACH_TOI_THIEU_PHUT) {
                $ca[$k]['trung'] = true;
            }
        }
        if (isset($ca[khoa_ca($p)])) {
            $ca[khoa_ca($p)]['cua_toi'] = $p['cho_thay_nguoi'] ? 'CHO_THAY' : $p['vai_tro'];
            $ca[khoa_ca($p)]['phong_cua_toi'] = $p['phong_thi'];
        }
    }
    return ['ca' => array_values($ca), 'dot' => tat_ca('SELECT DISTINCT d.ten_dot, d.hoc_ky, d.loai_ky_thi, d.he, d.ngay_bat_dau FROM dot_thi d JOIN lich_thi l ON l.dot_thi_id=d.id WHERE l.ngay_thi>=? ORDER BY d.ngay_bat_dau DESC', [$tu])];
}
function toi_phan_cong(string $can_bo_id, string $tu): array
{
    return array_map(fn($p) => ['nhan_ca' => nhan_ca($p), 'cho_thay_nguoi' => cho_thay_nguoi($p), 'da_qua' => da_bat_dau($p)] + array_diff_key($p, ['trang_thai_thong_tin' => 1, 'yeu_cau_gan_nhat' => 1]),
        tat_ca("SELECT id, dot_thi_id, ngay_thi, ca_thi_ma, loai_ky_thi, he, gio_bat_dau, gio_ket_thuc, phong_thi, vai_tro, trang_thai_thong_tin, yeu_cau_gan_nhat
            FROM ca_thi_phan_cong WHERE can_bo_id=? AND ngay_thi>=? AND trang_thai_thong_tin<>'DA_HUY' ORDER BY ngay_thi, gio_bat_dau", [$can_bo_id, $tu]));
}
/** Trạng thái một yêu cầu, tính từ tin tương ứng trong hàng chờ xử lý. */
function toi_trinh_bay_yc(array $t): array
{
    $n = json_decode($t['du_lieu_boc_tach'], true)[0];
    $tt = $t['trang_thai_thong_tin'] === 'DA_HUY' ? ($t['xu_ly_trung'] ? 'KHONG_NHAN' : 'DA_RUT') : ['CHO' => 'CHO', 'DA_XAC_NHAN' => 'CHAP_NHAN', 'BO_QUA' => 'KHONG_NHAN'][$n['trang_thai']];
    return ['id' => $t['id'], 'gui_luc' => $t['gui_luc'], 'trang_thai' => $tt, 'phan_hoi' => $tt === 'KHONG_NHAN' ? ($n['phan_hoi'] ?? null) : null,
        'nhan_ca' => nhan_ca($n), 'ngoai_gio' => $n['yeu_cau'] === 'HUY_CA' && $t['ngoai_gio_hanh_chinh'], 'ly_do' => $n['ly_do_can_bo'] ?? null]
        + array_intersect_key($n, array_flip(['yeu_cau', 'ngay_thi', 'ca_thi_ma', 'loai_ky_thi', 'he', 'ky_hieu_phu', 'gio_cua_ca', 'phan_cong_id', 'phong_thi']));
}
function toi_yeu_cau(bool $chi_cho = false): array
{
    return array_map('toi_trinh_bay_yc', tat_ca('SELECT * FROM tin_nhan_inbox WHERE nguoi_gui_id=?' . ($chi_cho ? " AND trang_thai_thong_tin IN ('MOI_TIEP_NHAN','CHO_XAC_MINH')" : '')
        . ' ORDER BY created_at DESC LIMIT 200' . ($chi_cho ? ' FOR UPDATE' : ''), [nguoi_dung_id()]));
}
function toi_tong_hop(): array
{
    $cb = cb_cua_toi(false);
    $u = mot('SELECT ten_dang_nhap, ho_ten, khai_ma_can_bo, khai_so_dien_thoai FROM nguoi_dung WHERE id=?', [nguoi_dung_id()]);
    // can_bo null: email chưa nhận ra là ai; khai là phần đã điền ở lần đăng ký trước, đang chờ xác nhận.
    return ['email' => $u['ten_dang_nhap'], 'can_bo' => $cb ? array_diff_key($cb, ['id' => 1]) : null,
        'khai' => !$cb && $u['khai_ma_can_bo'] ? ['ma_can_bo' => $u['khai_ma_can_bo'], 'ho_ten' => $u['ho_ten'], 'so_dien_thoai' => $u['khai_so_dien_thoai']] : null,
        'phan_cong' => $cb ? toi_phan_cong($cb['id'], bay_gio()->modify('-150 days')->format('Y-m-d')) : [],
        'yeu_cau' => toi_yeu_cau(), 'gio_hanh_chinh' => gio_hanh_chinh(), 'dang_trong_gio' => !kiem_gio_gui(nay())['ngoai_gio_hanh_chinh']];
}
/** $d: {loai: HUY_CA, phan_cong_id, ly_do} hoặc {loai: DANG_KY, ngay_thi, ca_thi_ma, loai_ky_thi, he, ky_hieu_phu, phong, ma_can_bo, ho_ten, so_dien_thoai, ly_do}. */
function toi_gui_yeu_cau(array $d): array
{
    $loai = trong_ds($d['loai'] ?? null, ['HUY_CA' => 1, 'DANG_KY' => 1], 'Loại yêu cầu');
    $ly_do = chu($d['ly_do'] ?? null, 1000);
    if ($loai === 'HUY_CA' && !$ly_do) {
        throw new Loi('THIEU_LY_DO', 'Hãy ghi lý do xin hủy ca.');
    }
    return giao_dich(function () use ($d, $loai, $ly_do) {
        // Khóa theo người gửi: hai lần bấm liền nhau không tạo hai yêu cầu.
        truy_van('SELECT id FROM nguoi_dung WHERE id=? FOR UPDATE', [nguoi_dung_id()]);
        [$cb, $vuong, $tam] = $loai === 'HUY_CA' ? [cb_cua_toi(), null, false] : nhan_dien($d);
        $chac = $cb && !$tam ? $cb['id'] : null;
        $ai = $cb ?? ['id' => null] + mot('SELECT khai_ma_can_bo ma_can_bo, ho_ten, khai_so_dien_thoai so_dien_thoai FROM nguoi_dung WHERE id=?', [nguoi_dung_id()]);
        $cho = toi_yeu_cau(true);
        if (count($cho) >= TOI_DA_CHO) {
            throw new Loi('QUA_NHIEU', 'Bạn đang có ' . TOI_DA_CHO . ' yêu cầu chờ xử lý. Hãy đợi phản hồi trước khi gửi thêm.', 429);
        }
        $n = ['ma' => 'n1', 'yeu_cau' => $loai, 'can_bo_id' => $ai['id'], 'ma_tim' => $ai['ma_can_bo'], 'ten_tim' => $ai['ho_ten']] + noi_dung_trong('CA_THI');
        if ($loai === 'HUY_CA') {
            $c = mot("SELECT * FROM ca_thi_phan_cong WHERE id=? AND can_bo_id=? AND trang_thai_thong_tin<>'DA_HUY'", [chu($d['phan_cong_id'] ?? null, 36) ?? '', $cb['id']])
                ?? throw new Loi('KHONG_CO', 'Không tìm thấy ca này trong lịch coi thi của bạn.', 404);
            if (cho_thay_nguoi($c)) {
                throw new Loi('DA_XIN', 'Yêu cầu hủy ca này đã được nhận, đang tìm người thay.', 409);
            }
            $n['phan_cong_id'] = $c['id'];
        } else {
            $c = ca_trong_lich(ngay_hop_le($d['ngay_thi'] ?? null, 'Ngày thi'), ma_ca_chuan($d['ca_thi_ma'] ?? null) ?? throw new Loi('MA_CA', 'Cần chọn ca thi.'),
                trong_ds($d['loai_ky_thi'] ?? null, KY_THI, 'Loại kỳ thi'), trong_ds($d['he'] ?? null, HE, 'Hệ'), null, isset($d['ky_hieu_phu']) ? (string)$d['ky_hieu_phu'] : null);
            $co = pc_khop($chac ?? '-', $c['ngay_thi'], $c['ca_thi_ma'], $c['loai_ky_thi'], $c['he'], null, phu_cua($c));
            if (array_filter($co, fn($p) => $p['vai_tro'] === 'CHINH')) {
                throw new Loi('DA_CO', 'Ca này đã có trong lịch coi thi của bạn.', 409);
            }
            $trung_gio = !$chac ? [] : tim_xung_dot($chac, $c['ngay_thi'], $c['gio_bat_dau'], $c['gio_ket_thuc'], [], khoa_ca($c));
            if ($trung_gio) {
                throw new Loi('XUNG_DOT', 'Bạn đã có ' . implode(', ', array_map('ten_ca', $trung_gio)) . ', trùng giờ hoặc cách dưới ' . CACH_TOI_THIEU_PHUT . ' phút.', 409);
            }
        }
        if (da_bat_dau($c)) {
            throw new Loi('DA_QUA', 'Ca thi này đã bắt đầu hoặc đã qua.', 409);
        }
        foreach ($cho as $y) {
            if ($y['yeu_cau'] === $loai && khoa_ca($y) === khoa_ca($c)) {
                throw new Loi('DA_GUI', 'Bạn đã gửi yêu cầu này, đang chờ xử lý.', 409);
            }
        }
        $phong = null;
        if ($loai === 'DANG_KY') {
            $phong = phong_theo_ca($c['ngay_thi'], $c['ngay_thi'])[khoa_ca($c)][khoa_phong(chu($d['phong'] ?? null, 50))] ?? throw new Loi('PHONG', 'Hãy chọn một phòng trong ca này.');
            if (!con_trong($phong)) {
                throw new Loi('DU_NGUOI', $phong['so_can'] === null ? 'Phòng này chưa mở đăng ký.' : "Phòng {$phong['phong']} vừa đủ người. Hãy chọn phòng hoặc ca khác.", 409);
            }
        }
        $n = ['phong_thi' => $phong['phong'] ?? $c['phong_thi'] ?? null, 'ngay_thi' => $c['ngay_thi'], 'ca_thi_ma' => $c['ca_thi_ma'], 'loai_ky_thi' => $c['loai_ky_thi'], 'he' => $c['he'], 'ky_hieu_phu' => phu_cua($c), 'gio_cua_ca' => [$c['gio_bat_dau'], $c['gio_ket_thuc']], 'ly_do_can_bo' => $ly_do] + $n;
        $n['trich'] = "{$ai['ho_ten']} ({$ai['ma_can_bo']}) " . ($loai === 'HUY_CA' ? 'xin hủy ' : 'đăng ký coi ') . ten_ca($c) . ($n['phong_thi'] ? ", phòng {$n['phong_thi']}" : '') . ', ' . mb_strtolower(HE[$c['he']])
            . ($ly_do ? ($loai === 'HUY_CA' ? '. Lý do: ' : '. Lời nhắn: ') . $ly_do : '') . ($ai['so_dien_thoai'] ? ". Điện thoại: {$ai['so_dien_thoai']}" : '');
        cham_ca($c);
        $gio = kiem_gio_gui(nay());
        $id = uuid();
        $trung = tim_tin_trung($n['trich'], [$n]);
        chen('tin_nhan_inbox', $gio + ['id' => $id, 'noi_dung_goc' => $n['trich'], 'nguon_tin' => NGUON_TRANG, 'nguoi_gui_id' => nguoi_dung_id(), 'du_lieu_boc_tach' => json([gon_noi_dung($n)]),
            'trang_thai_thong_tin' => $trung || !$cb || $loai === 'HUY_CA' && $gio['ngoai_gio_hanh_chinh'] ? 'CHO_XAC_MINH' : 'MOI_TIEP_NHAN', 'ly_do_cho_xac_minh' => $cb ? null : "Chưa xác nhận được người gửi: $vuong", 'co_nghi_van_trung' => $trung ? 1 : 0, 'trung_voi_inbox_id' => $trung,
            'nguoi_tiep_nhan_id' => nguoi_dung_id(), 'created_at' => nay()]);
        tao_thong_bao($loai, $n['trich'], $id, null);
        ghi_log('tin_nhan_inbox', $id, 'INSERT', null, ['noi_dung_goc' => $n['trich']], 'Cán bộ gửi từ trang riêng', $id);
        return toi_trinh_bay_yc(mot('SELECT * FROM tin_nhan_inbox WHERE id=?', [$id]));
    });
}
function toi_rut_yeu_cau(string $id): array
{
    return giao_dich(function () use ($id) {
        $t = mot('SELECT * FROM tin_nhan_inbox WHERE id=? AND nguoi_gui_id=? FOR UPDATE', [$id, nguoi_dung_id()]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy yêu cầu.', 404);
        if (toi_trinh_bay_yc($t)['trang_thai'] !== 'CHO') {
            throw new Loi('DA_XONG', 'Yêu cầu này đã được xử lý nên không rút lại được.', 409);
        }
        cham_ca(json_decode($t['du_lieu_boc_tach'], true)[0]);
        sua('tin_nhan_inbox', $id, ['trang_thai_thong_tin' => 'DA_HUY']);
        ghi_log('tin_nhan_inbox', $id, 'SOFT_DELETE', ['trang_thai_thong_tin' => $t['trang_thai_thong_tin']], ['trang_thai_thong_tin' => 'DA_HUY'], 'Cán bộ tự rút yêu cầu', $id);
        return toi_trinh_bay_yc(['trang_thai_thong_tin' => 'DA_HUY'] + $t);
    });
}

/** Khi admin chấp nhận yêu cầu gửi từ trang riêng: xếp thư báo cho cán bộ, cùng giao dịch với thay đổi (BR-24). */
function bao_chap_nhan(array $t, array $n, ?string $thong_bao_id): void
{
    $u = mot('SELECT ten_dang_nhap, ho_ten FROM nguoi_dung WHERE id=?', [$t['nguoi_gui_id']]);
    $yc = $n['yeu_cau'] === 'HUY_CA' ? 'hủy' : 'coi thêm';
    $ca = ten_ca(['gio_bat_dau' => $n['gio_cua_ca'][0], 'gio_ket_thuc' => $n['gio_cua_ca'][1]] + $n) . (empty($n['phong_thi']) ? '' : ", phòng {$n['phong_thi']}") . ', ' . mb_strtolower(HE[$n['he']]);
    xep_thu($u['ten_dang_nhap'], "Yêu cầu $yc ca " . nhan_ca($n) . ' đã được chấp nhận', "Chào {$u['ho_ten']},\n\nYêu cầu $yc $ca của bạn đã được chấp nhận."
        . ($n['yeu_cau'] === 'HUY_CA' ? ' Bạn không phải coi ca này nữa.' : ' Ca này đã có trong lịch coi thi của bạn.') . "\n\nXem lịch của bạn tại:\n" . dia_chi_trang_can_bo(), $thong_bao_id);
}
