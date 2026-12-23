<?php
// Đọc file .xls, .xlsx thành các dòng chữ. Đọc cả cột ẩn, giữ số 0 ở đầu mã, bỏ ký tự ẩn.
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as NgayExcel;

const TEP_TOI_DA = 8 * 1024 * 1024;

function mo_tep(string $duong_dan, ?string $sheet = null, bool $chi_ten = false)
{
    $dau = (string)file_get_contents($duong_dan, false, null, 0, 8);
    $loai = str_starts_with($dau, "\xD0\xCF\x11\xE0") ? 'Xls' : (str_starts_with($dau, "PK\x03\x04") ? 'Xlsx' : null);
    $hong = fn() => new Loi('TEP_HONG', 'Không đọc được file. Hãy chọn file Excel (.xlsx hoặc .xls) mở được bằng Excel và không đặt mật khẩu.');
    if (!$loai) {
        throw $hong();
    }
    if ($loai === 'Xlsx') {
        $z = new ZipArchive();
        $tong = 0;
        if ($z->open($duong_dan) !== true || $z->locateName('xl/workbook.xml') === false) {
            throw $hong();
        }
        for ($i = 0; $i < $z->numFiles; $i++) {
            $tong += $z->statIndex($i)['size'];
        }
        $z->close();
        if ($tong > 80 * 1024 * 1024) {
            throw new Loi('TEP_LON', 'File quá lớn sau khi giải nén.');
        }
    }
    try {
        $r = IOFactory::createReader($loai);
        if ($chi_ten) {
            return $r->listWorksheetInfo($duong_dan);
        }
        $r->setLoadSheetsOnly([$sheet]);
        return $r->load($duong_dan)->getSheetByName($sheet) ?? throw $hong();
    } catch (Loi $e) {
        throw $e;
    } catch (Throwable $e) {
        error_log('nhap_excel: ' . $e->getMessage());
        throw $hong();
    }
}
function chu_cua_o($o): string
{
    $v = $o->getValue();
    if ($o->isFormula()) {
        $v = $o->getOldCalculatedValue();
    }
    if ($v instanceof PhpOffice\PhpSpreadsheet\RichText\RichText) {
        $v = $v->getPlainText();
    }
    if ($v === null || is_bool($v)) {
        return '';
    }
    if (is_int($v) || is_float($v)) {
        $dang = $o->getStyle()->getNumberFormat()->getFormatCode();
        if (preg_match('/^0+$/', $dang)) {
            return str_pad((string)(int)$v, strlen($dang), '0', STR_PAD_LEFT);
        }
        if (NgayExcel::isDateTimeFormatCode($dang) && $v >= 0 && $v < 2958466) {
            $t = NgayExcel::excelToDateTimeObject($v);
            return $v < 1 ? $t->format('H:i') : $t->format(fmod((float)$v, 1.0) > 0.00001 ? 'd/m/Y H:i' : 'd/m/Y');
        }
        return is_float($v) && floor($v) === $v && abs($v) < 1e15 ? (string)(int)$v : (string)$v;
    }
    $v = Normalizer::normalize((string)$v, Normalizer::FORM_C) ?: (string)$v;
    return trim(preg_replace(['/\p{Cf}+/u', '/[ \t\x{A0}]+/u'], ['', ' '], $v));
}
/** Các dòng của một sheet: [số dòng Excel => [ô, ...]]. Ô gộp theo chiều dọc được chép xuống. */
function doc_sheet(string $duong_dan, string $ten): array
{
    $s = mo_tep($duong_dan, $ten);
    $cao = $s->getHighestDataRow();
    $rong = min(60, PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($s->getHighestDataColumn()));
    if ($cao > 12000) {
        throw new Loi('TEP_DAI', 'Sheet có hơn 12.000 dòng. Hãy tách file theo từng kỳ thi.');
    }
    $kq = [];
    for ($r = 1; $r <= $cao; $r++) {
        for ($c = 1; $c <= $rong; $c++) {
            $kq[$r][] = $s->cellExists([$c, $r]) ? chu_cua_o($s->getCell([$c, $r])) : '';
        }
    }
    foreach ($s->getMergeCells() as $vung) {
        [[$c1, $r1], [, $r2]] = PhpOffice\PhpSpreadsheet\Cell\Coordinate::rangeBoundaries($vung);
        for ($r = $r1 + 1; $r <= min($r2, $cao) && $c1 <= $rong; $r++) {
            $kq[$r][$c1 - 1] = $kq[$r1][$c1 - 1];
        }
    }
    return array_filter($kq, fn($d) => implode('', $d) !== '');
}
