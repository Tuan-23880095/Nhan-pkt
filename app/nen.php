<?php
// Nền chung: cấu hình, CSDL, thời gian, lỗi nghiệp vụ, nhật ký.
declare(strict_types=1);

date_default_timezone_set('Asia/Ho_Chi_Minh');
mb_internal_encoding('UTF-8');

const KY_THI = ['GIUA_KY' => 'Giữa kỳ', 'CUOI_KY' => 'Cuối kỳ'];
const HE = ['CHINH_QUY' => 'Chính quy đại trà', 'CT_KHAC' => 'Chương trình khác'];
const TT_VIEC = ['CHUA_LAM' => 'Chưa làm', 'DANG_LAM' => 'Đang làm', 'CHO_PHAN_HOI' => 'Chờ phản hồi',
    'TAM_HOAN' => 'Tạm hoãn', 'DA_HOAN_THANH' => 'Đã hoàn thành'];
const TT_TIN = ['MOI_TIEP_NHAN' => 'Mới tiếp nhận', 'CHO_XAC_MINH' => 'Chờ xác minh', 'DA_XAC_MINH' => 'Đã xác minh',
    'DA_CAP_NHAT' => 'Đã cập nhật', 'DA_HUY' => 'Đã hủy'];
const YEU_CAU = ['DANG_KY' => 'Đăng ký', 'HUY_CA' => 'Hủy ca', 'DOI_CA' => 'Đổi ca', 'THAY_THE' => 'Thay thế'];
const NHOM_VIEC = ['Họp', 'Lịch hẹn', 'Báo cáo', 'Email', 'Khác'];

/** Lỗi nghiệp vụ: trả về cho người dùng nguyên văn thông điệp. */
class Loi extends Exception
{
    public function __construct(public string $ma, string $thong_diep, public int $http = 422, public array $chi_tiet = [])
    {
        parent::__construct($thong_diep);
    }
}

/**
 * Cấu hình nằm ngoài thư mục web: tìm "private/nhan-kt/config.php" từ thư mục mã nguồn đi ngược lên.
 * Biến môi trường NHANKT_CONFIG được ưu tiên (dùng khi kiểm thử).
 */
function cau_hinh(?string $khoa = null, $mac_dinh = null)
{
    static $ch = null;
    if ($ch === null) {
        $tep = getenv('NHANKT_CONFIG') ?: null;
        for ($d = dirname(__DIR__); !$tep; $d = dirname($d)) {
            if (@is_file("$d/private/nhan-kt/config.php")) {
                $tep = "$d/private/nhan-kt/config.php";
            } elseif ($d === dirname($d)) {
                break;
            }
        }
        if (!$tep) {
            throw new RuntimeException('Chưa có file cấu hình private/nhan-kt/config.php');
        }
        $ch = require $tep;
        $ch['thu_muc'] = dirname($tep);
    }
    return $khoa === null ? $ch : ($ch[$khoa] ?? $mac_dinh);
}

/** Đường dẫn gốc của trang, luôn bắt đầu và kết thúc bằng "/". Đổi trong config.php, khóa "duong_dan". */
function duong_dan_goc(): string
{
    $p = trim((string)cau_hinh('duong_dan', '/nhan-kt'), '/');
    return $p === '' ? '/' : "/$p/";
}

function bay_gio(): DateTimeImmutable
{
    if (cau_hinh('kiem_thu') && ($g = @file_get_contents(cau_hinh('thu_muc') . '/gio-gia-lap'))) {
        return new DateTimeImmutable(trim($g));
    }
    return new DateTimeImmutable('now');
}
function nay(): string
{
    return bay_gio()->format('Y-m-d H:i:s');
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = cau_hinh('csdl');
        $pdo = new PDO("mysql:host={$c['host']};port=" . ($c['port'] ?? 3306) . ";dbname={$c['ten']};charset=utf8mb4", $c['nguoi_dung'], $c['mat_khau'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone='+07:00', NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, sql_mode='STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO'");
    }
    return $pdo;
}
function truy_van(string $sql, array $ts = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($ts);
    return $st;
}
function mot(string $sql, array $ts = []): ?array
{
    return truy_van($sql, $ts)->fetch() ?: null;
}
function tat_ca(string $sql, array $ts = []): array
{
    return truy_van($sql, $ts)->fetchAll();
}
function gia_tri(string $sql, array $ts = [])
{
    return truy_van($sql, $ts)->fetchColumn();
}
function chen(string $bang, array $d): void
{
    truy_van("INSERT INTO $bang (" . implode(',', array_keys($d)) . ') VALUES (' . implode(',', array_fill(0, count($d), '?')) . ')', array_values($d));
}
function sua(string $bang, string $id, array $d): void
{
    truy_van("UPDATE $bang SET " . implode(',', array_map(fn($k) => "$k=?", array_keys($d))) . ' WHERE id=?', [...array_values($d), $id]);
}
/** Chạy trong một giao dịch; có lỗi thì hoàn tác toàn bộ. */
function giao_dich(callable $f)
{
    if (db()->inTransaction()) {
        return $f();
    }
    db()->beginTransaction();
    try {
        $kq = $f();
        db()->commit();
        return $kq;
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        throw $e;
    }
}

function uuid(): string
{
    $b = random_bytes(16);
    $b[6] = chr(ord($b[6]) & 0x0f | 0x40);
    $b[8] = chr(ord($b[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}
function json(mixed $d): string
{
    return json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

/** Chuẩn hóa chữ nhập vào: NFC, bỏ khoảng trắng thừa; chuỗi rỗng thành null. */
function chu(mixed $s, int $toi_da = 65000): ?string
{
    if ($s === null || is_array($s)) {
        return null;
    }
    $s = (string)$s;
    if (!mb_check_encoding($s, 'UTF-8')) {
        throw new Loi('KY_TU', 'Nội dung có ký tự không đọc được.');
    }
    $s = preg_replace('/^[\s\x{A0}\x00]+|[\s\x{A0}\x00]+$/u', '', Normalizer::normalize($s, Normalizer::FORM_C) ?: $s); // không dùng trim() với U+A0: nó cắt byte cuối của chữ "à"
    if (mb_strlen($s) > $toi_da) {
        throw new Loi('QUA_DAI', "Nội dung dài quá $toi_da ký tự.");
    }
    return $s === '' ? null : $s;
}
/** Bỏ dấu tiếng Việt, giữ nguyên số ký tự, để so khớp mềm. */
function bo_dau(string $s): string
{
    static $bang = null;
    if ($bang === null) {
        $bang = [];
        foreach (['a' => 'àáảãạăằắẳẵặâầấẩẫậ', 'e' => 'èéẻẽẹêềếểễệ', 'i' => 'ìíỉĩị', 'o' => 'òóỏõọôồốổỗộơờớởỡợ',
            'u' => 'ùúủũụưừứửữự', 'y' => 'ỳýỷỹỵ', 'd' => 'đ'] as $k => $ds) {
            foreach (mb_str_split($ds) as $c) {
                $bang[$c] = $k;
            }
        }
    }
    return strtr(mb_strtolower($s), $bang);
}
/** Khóa so sánh tên người: bỏ dấu câu, gom khoảng trắng, giữ dấu tiếng Việt. */
function khoa_ten(string $s): string
{
    return trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($s))));
}

function ngay_hop_le(mixed $s, string $ten = 'Ngày'): string
{
    if (is_string($s) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        return $s;
    }
    throw new Loi('NGAY', "$ten không hợp lệ.");
}
function gio_hop_le(mixed $s, string $ten = 'Giờ'): string
{
    if (is_string($s) && preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', $s, $m)) {
        return "$m[1]:$m[2]:00";
    }
    throw new Loi('GIO', "$ten không hợp lệ.");
}
function thoi_diem_hop_le(mixed $s, string $ten): string
{
    if (is_string($s) && preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})(:\d{2})?$/', $s, $m)) {
        return ngay_hop_le($m[1], $ten) . ' ' . gio_hop_le($m[2], $ten);
    }
    throw new Loi('THOI_DIEM', "$ten không hợp lệ.");
}
function trong_ds(mixed $s, array $ds, string $ten): string
{
    if (is_string($s) && isset($ds[$s])) {
        return $s;
    }
    throw new Loi('GIA_TRI', "$ten không hợp lệ.");
}
function ngay_vn(string $ngay): string
{
    return (new DateTimeImmutable($ngay))->format('d/m/Y');
}
function gio_ngan(?string $g): string
{
    return $g ? substr($g, 0, 5) : '?';
}

function can_ly_do(mixed $s): string
{
    $s = chu($s, 1000);
    if ($s === null) {
        throw new Loi('THIEU_LY_DO', 'Bắt buộc nhập lý do thay đổi.');
    }
    return $s;
}

function nguoi_dung_id(?string $dat = null): string
{
    static $id = null;
    if ($dat !== null) {
        $id = $dat;
    }
    if ($id === null) {
        throw new Loi('CHUA_DANG_NHAP', 'Bạn cần đăng nhập.', 401);
    }
    return $id;
}
function nguoi_dung_id_neu_co(): ?string
{
    try {
        return nguoi_dung_id();
    } catch (Loi) {
        return null;
    }
}

/** Ghi nhật ký bất biến (BR-08). Luôn gọi trong cùng giao dịch với thay đổi. */
function ghi_log(string $bang, ?string $id, string $hanh_dong, ?array $cu, array $moi, string $ly_do, ?string $inbox_id = null): void
{
    $bo = ['du_lieu_nhap_goc' => 1, 'updated_at' => 1, 'khoa_dong_excel' => 1];
    $cb_cu = $bang === 'ca_thi_phan_cong' && $cu && $cu['can_bo_id'] !== ($moi['can_bo_id'] ?? null) ? $cu['can_bo_id'] : null;
    chen('audit_log', ['bang_ap_dung' => $bang, 'ban_ghi_id' => $id, 'hanh_dong' => $hanh_dong,
        'du_lieu_cu' => $cu ? json(array_diff_key($cu, $bo)) : null, 'du_lieu_moi' => json(array_diff_key($moi, $bo)),
        'ly_do_thay_doi' => $ly_do, 'nguoi_thuc_hien_id' => nguoi_dung_id(), 'inbox_id' => $inbox_id,
        'can_bo_cu_id' => $cb_cu, 'thoi_diem_sua' => nay()]);
    if (in_array($bang, ['ca_thi_phan_cong', 'vi_tri_can_thay', 'lich_thi'], true)) {
        foreach (array_filter([$cu, $moi], fn($c) => isset($c['ngay_thi'], $c['ca_thi_ma'])) as $c) {
            cham_ca($c);
        }
    }
}
/** Nhớ nhãn các ca mà thao tác đang chạy động tới, để ghi vào nhật ký hoạt động đúng nhãn lúc đó (BR-28.4). */
function cham_ca(?array $c = null): array
{
    static $ds = [];
    if ($c) {
        $ds[nhan_ca($c + (isset($c['he']) ? [] : mot('SELECT he, loai_ky_thi FROM dot_thi WHERE id=?', [$c['dot_thi_id']])))] = 1;
    }
    return array_keys($ds);
}
