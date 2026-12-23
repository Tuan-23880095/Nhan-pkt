<?php
// Đọc ngày, giờ, thời lượng viết tay kiểu Việt Nam. Dùng chung cho Excel và tin nhắn.
declare(strict_types=1);

const RE_GIO = '(?<!\d)([01]?\d|2[0-3])\s*(?:[:hg]\s*([0-5]\d)?|giờ\s*([0-5]\d)?)(?![\p{L}\d])';

/** Mọi mốc giờ trong chuỗi, dạng HH:MM:00: "09g55", "7h", "14:00", "14 giờ 30". */
function cac_gio(string $s): array
{
    preg_match_all('/' . RE_GIO . '/iu', $s, $m, PREG_SET_ORDER);
    return array_map(fn($x) => sprintf('%02d:%02d:00', $x[1], (int)(($x[2] ?? '') ?: ($x[3] ?? 0))), $m);
}
/** Số phút: "90'", "90 phút", "1h30", "2 giờ". */
function so_phut(string $s): ?int
{
    if (preg_match('/^\s*(\d+)\s*(?:h|g|giờ|tiếng)\s*(\d{1,2})?/iu', $s, $m)) {
        $p = $m[1] * 60 + (int)($m[2] ?? 0);
    } elseif (preg_match('/^\s*(\d+)\s*(?:[\'’′]|phút|p|ph)?\s*$/iu', $s, $m)) {
        $p = (int)$m[1];
    } else {
        return null;
    }
    return $p > 0 && $p <= 600 ? $p : null;
}
/** Ngày đủ ngày, tháng, năm: "14/12/2026", "2026-12-14". Trả về YYYY-MM-DD hoặc null. */
function ngay_day_du(string $s): ?string
{
    if (preg_match('/(?<!\d)(\d{4})-(\d{1,2})-(\d{1,2})(?!\d)/', $s, $m)) {
        [$y, $t, $n] = [(int)$m[1], (int)$m[2], (int)$m[3]];
    } elseif (preg_match('#(?<!\d)(\d{1,2})\s*[/.\-]\s*(\d{1,2})\s*[/.\-]\s*(\d{4}|\d{2})(?!\d)#', $s, $m)) {
        [$n, $t, $y] = [(int)$m[1], (int)$m[2], (int)$m[3] + (strlen($m[3]) === 2 ? 2000 : 0)];
    } else {
        return null;
    }
    return checkdate($t, $n, $y) ? sprintf('%04d-%02d-%02d', $y, $t, $n) : null;
}
