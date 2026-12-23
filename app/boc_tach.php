<?php
// Bóc tách tin nhắn tự do thành các nội dung ca thi hoặc ghi chú (UC-01, BR-13).
// Chỉ đọc chữ và đoán ý; việc đối chiếu với lịch thi và khóa nút lưu nằm ở inbox.php.
declare(strict_types=1);

/** Bản không dấu có cùng số ký tự với $s, để cắt chuỗi theo cùng vị trí. */
function co_dau(string $s): bool
{
    return (bool)preg_match('/[àáảãạăằắẳẵặâầấẩẫậèéẻẽẹêềếểễệìíỉĩịòóỏõọôồốổỗộơờớởỡợùúủũụưừứửữựỳýỷỹỵđ]/iu', $s);
}

/** Loại yêu cầu trong một câu. Câu có dấu thì so theo dấu, để không nhầm tên "Huy" với "hủy", "thầy" với "thay". */
function tim_yeu_cau(string $s): array
{
    $t = mb_strtolower($s);
    $mau = co_dau($s) ? [
        'PHU_DINH' => 'không\s+(?:cần\s+)?(?:hủy|huỷ|đổi|thay)(?!\s*được)|khỏi\s+(?:hủy|huỷ|đổi)',
        'NHO_NGUOI' => '(?:nhờ|tìm|cần|kiếm)\s+(?:ai|người|bạn nào|thầy cô nào)[^,.]*thay|(?:nhờ|tìm|cần|kiếm)\s+người',
        'THAY_THE' => '\bthay\b(?!\s+đổi)|coi\s+(?:giúp|hộ|giùm)|(?<=\s|^)nhờ\s+(?!người|ai)',
        'DOI_CA' => 'đổi(?!\s+(?:tên|số|mật))|chuyển\s+(?:sang|qua|ca|lịch|từ)|dời\s+(?:sang|qua|ca)',
        'HUY_CA' => 'h(?:ủy|uỷ)|xin\s+nghỉ|xin\s+rút|rút\s+(?:tên|ca|khỏi)|không\s+(?:thể\s+)?(?:coi|đi|tham gia|gác|trông)|báo\s+bận|(?:bị|có việc)\s+bận|bận\s+(?:việc|đột xuất|không)',
        'DANG_KY' => 'đăng\s*k[ýíyi]|(?:xin\s+)?nhận\s+(?:coi\s+)?ca|xin\s+coi\s+(?:thi\s+)?ca',
    ] : [
        'PHU_DINH' => 'khong\s+(?:can\s+)?(?:huy|doi|thay)(?!\s*duoc)',
        'NHO_NGUOI' => '(?:nho|tim|can|kiem)\s+(?:ai|nguoi)\b',
        'THAY_THE' => 'coi\s+(?:thay|giup|ho|gium)|thay\s+(?:the|cho|em|minh|toi)|nho\s+.{2,40}\s+(?:coi|thay)',
        'DOI_CA' => '(?:xin\s+)?doi\s+(?:ca|sang|tu|qua|lich)|chuyen\s+(?:sang|qua|ca|lich|tu)',
        'HUY_CA' => 'xin\s+huy|huy\s+(?:ca|lich|coi|dang)|xin\s+nghi|xin\s+rut|khong\s+(?:the\s+)?(?:coi|di|tham gia)|bao\s+ban',
        'DANG_KY' => 'dang\s*k[yi]|nhan\s+(?:coi\s+)?ca|xin\s+coi',
    ];
    $co = [];
    foreach ($mau as $k => $re) {
        if (preg_match("/$re/u", $t, $m, PREG_OFFSET_CAPTURE)) {
            $co[$k] = mb_strlen(substr($t, 0, $m[0][1]));
        }
    }
    return $co;
}
function la_ghi_chu(string $s): bool
{
    $t = mb_strtolower($s);
    return (bool)preg_match(co_dau($s) ? '/(?<!\p{L})(?:họp|cuộc hẹn|lịch hẹn|hẹn|nộp|báo cáo|deadline|hạn chót|hạn cuối|email|e-mail|hội nghị|tập huấn|gửi (?:bảng|file|danh|biên))(?!\p{L})/u'
        : '/\b(?:hop|lich hen|nop|bao cao|deadline|han chot|email|hoi nghi|tap huan)\b/', $t);
}
function nhom_viec_cua(string $s): string
{
    $t = bo_dau($s);
    return match (true) { (bool)preg_match('/\b(hop|hoi nghi|tap huan)\b/', $t) => 'Họp', (bool)preg_match('/\bbao cao\b/', $t) => 'Báo cáo', (bool)preg_match('/\be-?mail\b/', $t) => 'Email', (bool)preg_match('/\bhen\b/', $t) => 'Lịch hẹn', default => 'Khác' };
}

/** Các ngày trong câu: [['ngay','vi_tri','dai','lech_thu']]. Thiếu năm thì lấy năm gần hôm nay nhất. */
function tim_ngay(string $s): array
{
    $nay = bay_gio()->setTime(0, 0);
    $k = bo_dau($s);
    $kq = [];
    $them = function (int $n, int $t, ?int $y, int $vt, int $dai, ?int $thu = null) use (&$kq, $nay) {
        if (!$y) {
            $gan = null;
            foreach ([-1, 0, 1] as $c) {
                $nam = (int)$nay->format('Y') + $c;
                if (checkdate($t, $n, $nam)) {
                    $x = abs((int)$nay->diff(new DateTimeImmutable("$nam-$t-$n"))->format('%r%a'));
                    if ($gan === null || $x < $gan) {
                        [$gan, $y] = [$x, $nam];
                    }
                }
            }
        }
        if (!$y || !checkdate($t, $n, $y)) {
            return;
        }
        foreach ($kq as $c) {
            if ($vt < $c['vi_tri'] + $c['dai'] && $c['vi_tri'] < $vt + $dai) {
                return;
            }
        }
        $d = new DateTimeImmutable("$y-$t-$n");
        $kq[] = ['ngay' => $d->format('Y-m-d'), 'vi_tri' => $vt, 'dai' => $dai, 'lech_thu' => $thu !== null && (int)$d->format('w') !== $thu];
    };
    $thu_so = fn(string $x) => ['cn' => 0, 'chu nhat' => 0, 'hai' => 1, 'ba' => 2, 'tu' => 3, 'nam' => 4, 'sau' => 5, 'bay' => 6][$x] ?? (int)$x - 1;
    $re_thu = '(?:(?:thu\s*|\bt)([2-7]|hai|ba|tu|nam|sau|bay)\b|\b(cn|chu nhat)\b)';
    preg_match_all("#(?:$re_thu\s*[,(]?\s*(?:ngay\s*)?)?(?<![\d/])(\d{1,2})\s*/\s*(\d{1,2})(?:\s*/\s*(\d{4}|\d{2}))?(?![\d/])#", $k, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
    foreach ($m as $x) {
        $thu = $x[1][0] ?? $x[2][0] ?? null;
        $y = isset($x[5][0]) ? (int)$x[5][0] + (strlen($x[5][0]) === 2 ? 2000 : 0) : null;
        $them((int)$x[3][0], (int)$x[4][0], $y, mb_strlen(substr($k, 0, $x[0][1])), mb_strlen($x[0][0]), $thu === null ? null : $thu_so($thu));
    }
    preg_match_all('#\bngay\s*(\d{1,2})\s*(?:thang\s*|[.\-]\s*)(\d{1,2})(?:\s*(?:nam\s*|[.\-]\s*)(\d{4}))?(?!\d)#', $k, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($m as $x) {
        $them((int)$x[1][0], (int)$x[2][0], isset($x[3]) ? (int)$x[3][0] : null, mb_strlen(substr($k, 0, $x[0][1])), mb_strlen($x[0][0]));
    }
    $tuong_doi = ['hom nay|toi nay|sang nay|chieu nay' => 0, 'ngay mai|sang mai|chieu mai|toi mai|\bmai\b(?= *(?:,|em|toi|minh|$))' => 1, 'ngay mot|ngay kia|ngay mốt' => 2];
    foreach ($tuong_doi as $re => $cong) {
        if (preg_match("#$re#u", $k, $x, PREG_OFFSET_CAPTURE)) {
            $d = $nay->modify("+$cong days");
            $them((int)$d->format('j'), (int)$d->format('n'), (int)$d->format('Y'), mb_strlen(substr($k, 0, $x[0][1])), mb_strlen($x[0][0]));
        }
    }
    if (!$kq && preg_match("#$re_thu(\s*tuan\s*(sau|toi|nay))?#", $k, $x, PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL)) {
        $thu = $thu_so($x[1][0] ?? $x[2][0]);
        $dau_tuan = $nay->modify('-' . (((int)$nay->format('w') + 6) % 7) . ' days');
        $d = $dau_tuan->modify('+' . (($thu + 6) % 7) . ' days');
        if (in_array($x[4][0] ?? '', ['sau', 'toi'], true) || (!isset($x[4][0]) && $d < $nay)) {
            $d = $d->modify('+7 days');
        }
        $them((int)$d->format('j'), (int)$d->format('n'), (int)$d->format('Y'), mb_strlen(substr($k, 0, $x[0][1])), mb_strlen($x[0][0]));
    }
    if (!$kq && preg_match('#\bngay\s*(\d{1,2})(?![\d/.\-])#', $k, $x, PREG_OFFSET_CAPTURE)) {
        for ($d = $nay; !checkdate((int)$d->format('n'), (int)$x[1][0], (int)$d->format('Y')) || (int)$d->format('j') > (int)$x[1][0]; $d = $d->modify('first day of next month')) {
            if ((int)$x[1][0] < 1 || (int)$x[1][0] > 31) {
                break;
            }
        }
        $them((int)$x[1][0], (int)$d->format('n'), (int)$d->format('Y'), mb_strlen(substr($k, 0, $x[0][1])), mb_strlen($x[0][0]));
    }
    usort($kq, fn($a, $b) => $a['vi_tri'] <=> $b['vi_tri']);
    return $kq;
}
/** Các mã ca: "ca 2", "ca 1, 3", "ca 1 và ca 2". */
function tim_ca(string $s): array
{
    $kq = [];
    preg_match_all('/(?<![a-z])ca\s*(?:thi\s*|so\s*)?0?(\d{1,2})(?![\d:hg]|\s*\/)((?:\s*(?:,|va|&|\+)\s*(?:ca\s*)?0?\d{1,2}(?![\d:hg]|\s*[\/.]\s*\d|\s*thang))*)/', bo_dau($s), $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($m as $x) {
        $vt = mb_strlen(substr(bo_dau($s), 0, $x[0][1]));
        preg_match_all('/\d{1,2}/', $x[2][0] ?? '', $n);
        foreach ([$x[1][0], ...$n[0]] as $c) {
            $kq[] = ['ca' => ltrim($c, '0') ?: '0', 'vi_tri' => $vt];
        }
    }
    return $kq;
}
/** Người được nhắc đến, theo thứ tự xuất hiện. Có mã đúng danh mục thì xác định được; chỉ có tên thì đưa ra gợi ý. */
function tim_nguoi(string $s): array
{
    $kho = kho_can_bo();
    $kq = [];
    $la = [];
    $co = function ($id) use (&$kq) { // tham chiếu, vì $kq còn được thêm ở dưới
        return (bool)array_filter($kq, fn($n) => $n['id'] === $id);
    };
    $truoc_la = '/(?:phòng|phong|p\.|lớp|lop|môn|mon|mã lớp|ma lop|mm\/ml|sđt|sdt|đt|dt)\s*:?\s*$/iu';
    preg_match_all('/(?<![\p{L}\p{N}\/_.:\-])([A-Za-z]{0,6}\d{1,9}[A-Za-z]{0,2}|[A-Z]{4,10})(?![\p{L}\p{N}\/_:]|\.\d|\s*\/\s*\d)/u', $s, $m, PREG_OFFSET_CAPTURE);
    foreach ($m[1] as [$x, $o]) {
        $dau = substr($s, 0, $o);
        $ma = strtoupper($x);
        $vt = mb_strlen($dau);
        if (isset($kho['ma'][$ma]) && !preg_match('/(?:ca|ngày|ngay|tháng|thang|phòng|phong)\s*$/iu', $dau)) {
            if (!$co($kho['ma'][$ma]['id'])) {
                $kq[] = ['id' => $kho['ma'][$ma]['id'], 'ma' => $ma, 'ten' => $kho['ma'][$ma]['ho_ten'], 'vi_tri' => $vt, 'goi_y' => []];
            }
        } elseif (!preg_match($truoc_la, $dau) && (preg_match('/^[A-Z]+\d+$/', $ma) || preg_match('/(?:mã(?: số| cb| cán bộ)?|mscb|msgv)\s*:?\s*$/iu', $dau)) && !preg_match('/^(CA|T|CN|G|H)\d{1,2}$/', $ma)) {
            $la[] = ['id' => null, 'ma' => $ma, 'ten' => null, 'vi_tri' => $vt, 'goi_y' => []];
        }
    }
    // Họ tên đầy đủ có trong danh mục.
    $cd = co_dau($s);
    $chuoi = $cd ? mb_strtolower($s) : bo_dau($s);
    foreach ($kho['ten'] as $ten => $ds) {
        $t = $cd ? $ten : bo_dau($ten);
        if (str_contains($t, ' ') && preg_match('/(?<!\p{L})' . str_replace(' ', '\s+', preg_quote($t, '/')) . '(?!\p{L})/u', $chuoi, $x, PREG_OFFSET_CAPTURE)) {
            if (array_filter($ds, fn($c) => $co($c['id']))) {
                continue;
            }
            $kq[] = ['id' => null, 'ma' => null, 'ten' => $ds[0]['ho_ten'], 'vi_tri' => mb_strlen(substr($chuoi, 0, $x[0][1])), 'goi_y' => array_column($ds, 'id')];
        }
    }
    if (!$kq) {
        $kq = array_slice($la, 0, 2);
        // Mã lạ đi kèm một tên: gợi ý theo tên.
    }
    // Tên viết tắt sau cách xưng hô: "thầy Tuấn", "em là Lan".
    preg_match_all('/(?<!\p{L})(?:thầy|cô|anh|chị|bạn|em|tôi|mình|em là|tôi là|mình là|gv|ths\.?|ts\.?|pgs\.?)\s+(?:là\s+)?((?:\p{Lu}[\p{Ll}]*\.?\s*){1,5})/u', $s, $m, PREG_OFFSET_CAPTURE);
    foreach ($m[1] as [$x, $o]) {
        $vt = mb_strlen(substr($s, 0, $o));
        $ten = khoa_ten($x);
        if ($ten === '' || array_filter($kq, fn($n) => $n['ten'] !== null && str_contains(khoa_ten($n['ten']), $ten)) || array_filter($kq, fn($n) => abs($n['vi_tri'] - $vt) < mb_strlen($x) + 6)) {
            continue;
        }
        $kd = bo_dau($ten);
        $gy = [];
        foreach ($kho['ten'] as $t => $ds) {
            if (preg_match('/(?:^| )' . preg_quote($kd, '/') . '$/', bo_dau($t))) {
                array_push($gy, ...array_column($ds, 'id'));
            }
        }
        $kq[] = ['id' => null, 'ma' => null, 'ten' => trim($x), 'vi_tri' => $vt, 'goi_y' => array_slice($gy, 0, 8)];
    }
    usort($kq, fn($a, $b) => $a['vi_tri'] <=> $b['vi_tri']);
    return $kq;
}
function tim_ky(string $s): ?string
{
    $k = bo_dau($s);
    [$g, $c] = [(bool)preg_match('/giua\s*(?:hoc\s*)?k[yi]|\bgk\b/', $k), (bool)preg_match('/cuoi\s*(?:hoc\s*)?k[yi]|\bck\b/', $k)];
    return $g === $c ? null : ($g ? 'GIUA_KY' : 'CUOI_KY');
}
function tim_phong(string $s): ?string
{
    return preg_match('/(?:phòng|phong|\bP\.)\s*(?:thi\s*)?:?\s*([A-Z]{0,3}[.\-]?\d{1,4}[A-Z]?(?:[.\-]\d{1,3})?)/iu', $s, $m) ? mb_strtoupper($m[1]) : null;
}

/** Cắt tin thành câu; giữ nguyên các chữ viết tắt có dấu chấm như TS., ThS. */
function cat_cau(string $s): array
{
    $s = preg_replace('/\b(PGS|GS|TS|ThS|BS|KS|P|Tp|TP|GV)\.\s*/u', '$1․ ', $s);
    $cau = [];
    foreach (preg_split('/\n+|;|(?<=[^\d\s])[.!?](?=\s|$)|(?<=\d)[.!?](?=\s+\p{L}|$)/u', $s) as $c) {
        $c = preg_replace('/^[ \t\-*•+,]+|[ \t\-*•+,]+$/u', '', str_replace('․ ', '. ', $c));
        if ($c === '') {
            continue;
        }
        // "CB01 hủy ca 2 25/12, CB02 đăng ký ca 3 25/12": mỗi vế có người và ca riêng thì tách.
        $ve = preg_split('/,\s+(?=[A-Za-z]{0,4}\d{2,}\b)/u', $c);
        if (count($ve) > 1 && count(array_filter($ve, fn($v) => tim_nguoi($v) && tim_yeu_cau($v))) === count($ve)) {
            array_push($cau, ...$ve);
        } else {
            $cau[] = $c;
        }
    }
    return $cau;
}

/** Vai trong yêu cầu thay thế: [người đang coi, người thay]. */
function vai_thay(string $s, array $ng, int $vt_thay): array
{
    if (count($ng) < 2) {
        // Một người: "CB02 thay em", "nhờ CB02 coi giúp" thì đó là người thay.
        $la_thay = $ng && ($ng[0]['vi_tri'] < $vt_thay || preg_match('/(?:nhờ|nho|bằng|bang)\s+(?:thầy|cô|anh|chị|bạn)?\s*$/iu', mb_substr($s, 0, $ng[0]['vi_tri'])));
        return $la_thay ? [null, $ng[0]] : [$ng[0] ?? null, null];
    }
    $sau = array_values(array_filter($ng, fn($n) => $n['vi_tri'] > $vt_thay));
    $truoc = array_values(array_filter($ng, fn($n) => $n['vi_tri'] <= $vt_thay));
    $nho = preg_match('/^(?:nhờ|nho|coi|thay\s*(?:thế)?\s*(?:bằng|bởi|là))/iu', trim(mb_substr($s, $vt_thay, 14)));
    if ($sau && $truoc) {
        return $nho ? [$truoc[0], $sau[0]] : [$sau[0], end($truoc)];
    }
    return [$ng[0], $ng[1]];
}

function noi_dung_trong(string $loai = ''): array
{
    return ['loai' => $loai ?: null, 'trang_thai' => 'CHO', 'trich' => '', 'yeu_cau' => null, 'can_bo_id' => null, 'ma_tim' => null, 'ten_tim' => null, 'goi_y' => [], 'ngay_thi' => null, 'ca_thi_ma' => null,
        'gio' => null, 'loai_ky_thi' => null, 'he' => null, 'ky_hieu_phu' => null, 'nhan_ca' => null, 'phong_thi' => null, 'den_ngay' => null, 'den_ca' => null, 'nguoi_thay_id' => null, 'thay_tim' => null, 'goi_y_thay' => [], 'phan_cong_id' => null, 'phan_cong_2_id' => null,
        'can_soat' => [], 'tieu_de' => null, 'noi_dung_chi_tiet' => null, 'ngay_thuc_hien' => null, 'gio_bat_dau' => null, 'gio_ket_thuc' => null, 'han_chot_hoan_thanh' => null, 'nhom_cong_viec' => 'Khác'];
}
function gan_nguoi(array &$n, ?array $ng, string $vai = ''): void
{
    if (!$ng) {
        return;
    }
    if ($vai === 'THAY') {
        [$n['nguoi_thay_id'], $n['thay_tim'], $n['goi_y_thay']] = [$ng['id'], $ng['ma'] ?? $ng['ten'], $ng['goi_y']];
    } else {
        [$n['can_bo_id'], $n['ma_tim'], $n['ten_tim'], $n['goi_y']] = [$ng['id'], $ng['ma'], $ng['ten'], $ng['goi_y']];
    }
}
function tach_ghi_chu(string $c): array
{
    $n = ['trich' => $c] + noi_dung_trong('GHI_CHU');
    $ten = preg_replace('/^(?:dạ|kính gửi|chào|thông báo|nhắc|lưu ý|tb)\b[\s:,]*/iu', '', $c);
    $n['tieu_de'] = mb_strtoupper(mb_substr($ten, 0, 1)) . mb_substr($ten, 1, 198);
    $n['nhom_cong_viec'] = nhom_viec_cua($c);
    dien_gio_ghi_chu($n, $c);
    return $n;
}
function dien_gio_ghi_chu(array &$n, string $c): void
{
    $ngay = tim_ngay($c);
    $gio = cac_gio($c);
    if ($ngay) {
        $n['ngay_thuc_hien'] = $ngay[0]['ngay'];
        if ($ngay[0]['lech_thu']) {
            $n['can_soat'][] = 'Thứ trong tin không khớp ngày ' . ngay_vn($ngay[0]['ngay']);
        }
    }
    $la_han = preg_match('/(?:trước|hạn|chậm nhất|deadline|muộn nhất|truoc|han chot|cham nhat|nộp|nop)/iu', $c);
    if ($la_han && $n['ngay_thuc_hien']) {
        $n['han_chot_hoan_thanh'] = $n['ngay_thuc_hien'] . ' ' . ($gio[0] ?? '23:59:00');
    } else {
        $n['gio_bat_dau'] = $gio[0] ?? $n['gio_bat_dau'];
        $n['gio_ket_thuc'] = isset($gio[1]) && $gio[1] > $gio[0] ? $gio[1] : $n['gio_ket_thuc'];
    }
}

const DAU_NHAN = "\u{2063}"; // ký tự ẩn, đánh số thứ tự nhãn trong tin

/** Thay mỗi nhãn ca (BR-28) bằng "ca 2 ngày 25/12/2026" để các bước sau đọc như câu thường. Trả về [tin, các nhãn đã thay]. */
function thay_nhan(string $tin): array
{
    $nhan = [];
    $tin = preg_replace_callback('/(?<![\p{L}\p{N}-])(DT|CT)\s?-\s?(GK|CK)\s?-\s?(\d{1,2})[.\/](\d{1,2})\s?-\s?C([A-Z0-9]{1,6})(?:-([A-Z0-9]{1,10}))?(?![\p{L}\p{N}-])/iu', function ($m) use (&$nhan) {
        $x = ['goc' => $m[0], 'he' => array_flip(NHAN_HE)[strtoupper($m[1])], 'ky' => array_flip(NHAN_KY)[strtoupper($m[2])], 'ca' => ma_ca_chuan($m[5]), 'phu' => strtoupper($m[6] ?? '')];
        // Nhãn không ghi năm: lấy năm có ca đó trong lịch thi, không có thì năm gần nhất.
        $ngay = array_column(array_filter(cac_ca(['ca' => $x['ca'], 'ky' => $x['ky'], 'he' => $x['he'], 'phu' => $x['phu']]), fn($c) => substr($c['ngay_thi'], 5) === sprintf('%02d-%02d', $m[4], $m[3])), 'ngay_thi');
        $x['ngay'] = $ngay ? end($ngay) : (tim_ngay((int)$m[3] . '/' . (int)$m[4])[0]['ngay'] ?? null);
        if (!$x['ngay']) {
            return $m[0];
        }
        $nhan[] = $x += ['thay' => "ca {$x['ca']} ngày " . ngay_vn($x['ngay']) . str_repeat(DAU_NHAN, count($nhan) + 1) . ' '];
        return $x['thay'];
    }, $tin);
    return [$tin, $nhan];
}
/** Gán hệ, kỳ thi theo nhãn cho các nội dung vừa tách từ một câu, rồi trả lại nguyên văn câu. */
function gan_nhan(array $ds, string $cau, array $nhan): array
{
    $co = array_filter($nhan, fn($x) => preg_match('/(?<!' . DAU_NHAN . ')' . preg_quote(rtrim($x['thay']), '/') . '(?!' . DAU_NHAN . ')/u', $cau));
    foreach ($ds as &$n) {
        foreach ($co as $i => $x) {
            if ($n['loai'] === 'CA_THI' && $n['ngay_thi'] === $x['ngay'] && $n['ca_thi_ma'] === $x['ca']) {
                [$n['he'], $n['loai_ky_thi'], $n['ky_hieu_phu']] = [$x['he'], $x['ky'], $x['phu']];
                unset($co[$i]);
                break;
            }
        }
        foreach ($co as $x) {
            if (($n['den_ngay'] ?? null) === $x['ngay'] && $n['den_ca'] === $x['ca'] && $n['he'] && [$n['he'], $n['loai_ky_thi'], $n['ky_hieu_phu']] !== [$x['he'], $x['ky'], $x['phu']]) {
                $n['can_soat'][] = "Ca muốn đổi sang ({$x['goc']}) thuộc hệ, kỳ thi hoặc đợt khác với ca đang coi";
            }
        }
        foreach (array_reverse($nhan) as $x) {
            foreach (['trich', 'tieu_de', 'noi_dung_chi_tiet'] as $k) {
                $n[$k] = $n[$k] === null ? null : trim(str_replace(rtrim($x['thay']), $x['goc'], $n[$k]));
            }
        }
    }
    return $ds;
}
/** Trả về danh sách nội dung thô của tin. */
function boc_tach(string $tin): array
{
    $goc = $tin;
    [$tin, $nhan] = thay_nhan($tin);
    $kq = [];
    $bc = ['nguoi' => [], 'yeu_cau' => null, 'ngay' => null, 'cau' => null];
    $ky_chung = tim_ky($tin);
    $nguoi_ca_tin = [];
    foreach (cat_cau($tin) as $c) {
        $yc = tim_yeu_cau($c);
        $ca = tim_ca($c);
        $ngay = tim_ngay($c);
        $ng = tim_nguoi($c);
        $gio = cac_gio($c);
        foreach ($ng as $n) {
            $nguoi_ca_tin[$n['id'] ?? $n['ma'] ?? $n['ten']] ??= $n;
        }
        $cuoi = $kq ? count($kq) - 1 : null;
        if (la_ghi_chu($c) && !$ca && !array_intersect_key($yc, ['HUY_CA' => 1, 'DOI_CA' => 1, 'THAY_THE' => 1, 'DANG_KY' => 1])) {
            $kq[] = tach_ghi_chu($c);
            continue;
        }
        if (!$ca && !($yc && ($ngay || $gio))) {
            // Câu chỉ có ngày, giờ: bổ sung cho nội dung ngay trước còn thiếu.
            if ($cuoi !== null && $kq[$cuoi]['loai'] === 'GHI_CHU' && ($ngay || $gio) && !$yc) {
                if (!$kq[$cuoi]['ngay_thuc_hien'] || !$kq[$cuoi]['gio_bat_dau'] && !$ngay) {
                    dien_gio_ghi_chu($kq[$cuoi], $c);
                }
                $kq[$cuoi]['trich'] .= "\n$c";
                $kq[$cuoi]['noi_dung_chi_tiet'] = $kq[$cuoi]['trich'];
                continue;
            }
            if ($cuoi !== null && $ngay && !$kq[$cuoi]['ngay_thi'] && $kq[$cuoi]['loai'] === 'CA_THI') {
                foreach ($kq as &$x) {
                    $x['ngay_thi'] ??= $x['loai'] === 'CA_THI' ? $ngay[0]['ngay'] : null;
                }
                unset($x);
            }
            $bc['nguoi'] = $ng ?: $bc['nguoi'];
            $bc['ngay'] = $ngay[0]['ngay'] ?? $bc['ngay'];
            if ($yc) {
                [$bc['yeu_cau'], $bc['cau']] = [$yc, $c];
            }
            continue;
        }
        array_push($kq, ...gan_nhan(tach_ca_thi($c, $yc ?: ($bc['yeu_cau'] ?? []), $ca, $ngay, $ng ?: $bc['nguoi'], $gio, $bc['ngay']), $c, $nhan));
        $bc['nguoi'] = $ng ?: $bc['nguoi'];
        $bc['ngay'] = $ngay[0]['ngay'] ?? $bc['ngay'];
    }
    if (!$kq && $bc['yeu_cau']) {
        $kq = tach_ca_thi($bc['cau'], $bc['yeu_cau'], [], [], $bc['nguoi'], [], $bc['ngay']);
    }
    if (!$kq) {
        $kq[] = ['trich' => mb_substr($goc, 0, 500), 'tieu_de' => mb_substr(preg_replace('/\s+/u', ' ', $goc), 0, 200)] + noi_dung_trong();
    }
    foreach ($kq as $i => &$n) {
        $n['ma'] = 'n' . ($i + 1);
        if ($n['loai'] === 'CA_THI') {
            $n['loai_ky_thi'] ??= $ky_chung;
            if (!$n['can_bo_id'] && !$n['ma_tim'] && !$n['ten_tim'] && !$n['nguoi_thay_id'] && count($nguoi_ca_tin) === 1) {
                gan_nguoi($n, reset($nguoi_ca_tin));
            }
        }
    }
    unset($n);
    return $kq;
}
function tach_ca_thi(string $c, array $yc, array $ca, array $ngay, array $ng, array $gio, ?string $ngay_truoc): array
{
    $n = ['trich' => $c, 'loai_ky_thi' => tim_ky($c), 'phong_thi' => tim_phong($c)] + noi_dung_trong('CA_THI');
    foreach ($ngay as $d) {
        if ($d['lech_thu']) {
            $n['can_soat'][] = 'Thứ trong tin không khớp ngày ' . ngay_vn($d['ngay']);
        }
    }
    $loai = null;
    if (isset($yc['PHU_DINH'])) {
        $n['can_soat'][] = 'Tin có ý phủ định, hãy kiểm tra lại loại yêu cầu';
    } elseif (isset($yc['NHO_NGUOI']) && count($ng) < 2) {
        $loai = 'HUY_CA'; // nhờ tìm người thay nhưng chưa có ai
    } elseif (isset($yc['THAY_THE']) && (count($ng) > 1 || !isset($yc['HUY_CA']) && !isset($yc['DOI_CA']))) {
        $loai = 'THAY_THE';
    } else {
        $loai = array_values(array_intersect(['DOI_CA', 'HUY_CA', 'THAY_THE', 'DANG_KY'], array_keys($yc)))[0] ?? null;
    }
    $n['yeu_cau'] = $loai;

    if ($loai === 'DOI_CA') {
        $kd = bo_dau($c);
        $moc = preg_match('/\b(?:sang|qua|thanh|toi|den)\b|->|→|=>/u', $kd, $m, PREG_OFFSET_CAPTURE, min(strlen($kd), strlen(mb_substr($kd, 0, $yc['DOI_CA'] ?? 0)))) ? mb_strlen(substr($kd, 0, $m[0][1])) : null;
        if (count($ng) > 1) {
            // Hai người: có hai ca thì đổi cho nhau, một ca thì chưa rõ ý.
            gan_nguoi($n, $ng[0]);
            gan_nguoi($n, $ng[1], 'THAY');
            $n['yeu_cau'] = count($ca) > 1 || preg_match('/cho nhau/', $kd) ? 'DOI_CHEO' : 'THAY_THE';
            if ($n['yeu_cau'] === 'THAY_THE') {
                $n['can_soat'][] = 'Tin nói đổi với người khác nhưng chỉ có một ca, hãy kiểm tra là thay người hay đổi ca cho nhau';
            }
            $n['ngay_thi'] = $ngay[0]['ngay'] ?? $ngay_truoc;
            $n['ca_thi_ma'] = $ca[0]['ca'] ?? null;
            $n['den_ngay'] = $ngay[1]['ngay'] ?? $n['ngay_thi'];
            $n['den_ca'] = $ca[1]['ca'] ?? null;
            return [$n];
        }
        $moc ??= count($ca) > 1 ? $ca[1]['vi_tri'] - 1 : PHP_INT_MAX;
        $trai = fn($ds) => array_values(array_filter($ds, fn($x) => $x['vi_tri'] < $moc));
        $phai = fn($ds) => array_values(array_filter($ds, fn($x) => $x['vi_tri'] >= $moc));
        [$n1, $n2, $c1, $c2] = [$trai($ngay)[0]['ngay'] ?? null, $phai($ngay)[0]['ngay'] ?? null, $trai($ca)[0]['ca'] ?? null, $phai($ca)[0]['ca'] ?? null];
        $n['ngay_thi'] = $n1 ?? ($c1 !== null ? $n2 ?? $ngay_truoc : null);
        $n['ca_thi_ma'] = $c1;
        $n['den_ngay'] = $n2 ?? ($c2 !== null ? $n1 ?? $ngay_truoc : null);
        $n['den_ca'] = $c2 ?? ($n2 ? $c1 : null);
        gan_nguoi($n, $ng[0] ?? null);
        return [$n];
    }
    if ($loai === 'THAY_THE') {
        [$cu, $moi] = vai_thay($c, $ng, $yc['THAY_THE'] ?? 0);
        gan_nguoi($n, $cu);
        gan_nguoi($n, $moi, 'THAY');
    } else {
        gan_nguoi($n, $ng[0] ?? null);
        if (count($ng) > 1) {
            $n['can_soat'][] = 'Tin nhắc đến nhiều người, hãy kiểm tra lại cán bộ';
        }
    }
    $n['gio'] = $gio[0] ?? null;
    // Mỗi ca một nội dung. Ca đi với ngày đứng ngay sau nó, không có thì ngày đứng trước.
    $kq = [];
    foreach ($ca ?: [['ca' => null, 'vi_tri' => 0]] as $i => $x) {
        $d = null;
        if (count($ngay) === 1 || !$ca) {
            $d = $ngay[0]['ngay'] ?? null;
        } elseif ($ngay) {
            $ngay_dau = $ngay[0]['vi_tri'] < $ca[0]['vi_tri'];
            $ds = array_values(array_filter($ngay, fn($y) => $ngay_dau ? $y['vi_tri'] < $x['vi_tri'] : $y['vi_tri'] > $x['vi_tri']));
            $d = ($ngay_dau ? end($ds) : ($ds[0] ?? end($ngay)))['ngay'] ?? null;
        }
        $kq[] = ['ca_thi_ma' => $x['ca'], 'ngay_thi' => $d ?? $ngay_truoc, 'gio' => count($ca) > 1 ? ($gio[$i] ?? null) : $n['gio']] + $n;
    }
    if (!$ca && count($ngay) > 1) {
        $kq = array_map(fn($y) => ['ngay_thi' => $y['ngay']] + $n, $ngay);
    }
    return $kq;
}
