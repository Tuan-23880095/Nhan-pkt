<?php
// Công cụ chung cho kiểm thử qua HTTP. Chỉ chạy với cấu hình có 'kiem_thu' => true và một CSDL riêng.
declare(strict_types=1);
require dirname(__DIR__) . '/app/tai.php';
if (PHP_SAPI !== 'cli' || !cau_hinh('kiem_thu')) {
    exit("Chỉ chạy với cấu hình kiểm thử.\n");
}

$dem = ['dat' => 0, 'hong' => 0];
function kiem(string $ten, bool $dat, mixed $xem = null): void
{
    global $dem;
    $dem[$dat ? 'dat' : 'hong']++;
    if (!$dat) {
        echo "HỎNG  $ten" . ($xem === null ? '' : '  ' . mb_substr(json($xem), 0, 700)) . "\n";
    }
}
function gio(string $luc): void
{
    file_put_contents(cau_hinh('thu_muc') . '/gio-gia-lap', $luc);
}
function thu_da_gui(): array
{
    return array_map(fn($s) => json_decode($s, true), @file(cau_hinh('thu_muc') . '/thu-thu.jsonl') ?: []);
}

/** Một trình duyệt giả, giữ cookie riêng. */
class Khach
{
    private string $lo;
    public int $ma = 0;
    public string $tho = '';
    public function __construct(private string $goc = '')
    {
        $this->goc = $goc ?: (getenv('NHANKT_URL') ?: 'http://127.0.0.1:8088/nhan-kt/');
        $this->lo = tempnam(sys_get_temp_dir(), 'ck');
    }
    public function goi(string $pt, string $duong, mixed $d = null, array $tieu_de = ['X-NhanKT: 1']): mixed
    {
        $h = curl_init($this->goc . "api/v1/$duong");
        $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $pt, CURLOPT_COOKIEJAR => $this->lo, CURLOPT_COOKIEFILE => $this->lo, CURLOPT_USERAGENT => 'KiemThu/1.0', CURLOPT_PROXY => ''];
        if ($d instanceof CURLFile) {
            $o[CURLOPT_POSTFIELDS] = ['tep' => $d];
        } elseif ($pt !== 'GET') {
            $o[CURLOPT_POSTFIELDS] = json_encode($d ?? new stdClass(), JSON_UNESCAPED_UNICODE);
            $tieu_de[] = 'Content-Type: application/json';
        }
        curl_setopt_array($h, $o + [CURLOPT_HTTPHEADER => $tieu_de]);
        $this->tho = (string)curl_exec($h);
        $this->ma = curl_getinfo($h, CURLINFO_RESPONSE_CODE);
        unset($h);
        return json_decode($this->tho, true);
    }
    public function get(string $d): mixed
    {
        return $this->goi('GET', $d);
    }
    public function post(string $d, mixed $x = null): mixed
    {
        return $this->goi('POST', $d, $x);
    }
    public function put(string $d, mixed $x = null): mixed
    {
        return $this->goi('PUT', $d, $x);
    }
}

const COT_LICH = ['STT', 'Đợt thi', 'MM/ML', 'Mã MH', 'Tên môn học', 'Mã lớp', 'Ngày thi', 'Ca thi', 'Giờ thi', 'Tg thi tối đa', 'Số SV', 'Mã CB', 'Họ tên CBGD', 'Ghi chú'];
/** Tạo file .xlsx tạm từ các dòng. */
function tep_excel(array $dong, string $ten = 'thu.xlsx'): CURLFile
{
    $s = new PhpOffice\PhpSpreadsheet\Spreadsheet();
    $s->getActiveSheet()->fromArray($dong, null, 'A1', true);
    $tep = tempnam(sys_get_temp_dir(), 'xl');
    (new PhpOffice\PhpSpreadsheet\Writer\Xlsx($s))->save($tep);
    return new CURLFile($tep, 'application/octet-stream', $ten);
}
/** [mã môn, lớp, ngày d/m/Y, ca, giờ, phút, ghi chú] => một dòng của file lịch thi. */
function dong_thi(string $dot, array $x): array
{
    static $n = 0;
    return [++$n, $dot, "$x[0]/$x[1]", $x[0], "Môn thử $x[0]", $x[1], $x[2], $x[3], $x[4], $x[5], 40, '9001', 'Giảng Viên Thử', $x[6] ?? ''];
}
function nhap_lich_thu(Khach $a, string $dot, string $ky, string $he, array $ds): array
{
    $l = $a->post('imports', tep_excel([COT_LICH, ...array_map(fn($x) => dong_thi($dot, $x), $ds)], "$dot.xlsx"));
    if (empty($l['dot']['da_chon'])) {
        $l = $a->put("imports/{$l['id']}", ['dot' => ['ten_dot' => $dot, 'hoc_ky' => 'HK1/2026-2027', 'loai_ky_thi' => $ky, 'he' => $he]]);
    }
    return $l;
}
/** Xóa sạch CSDL thử rồi tạo lại bảng và tài khoản quản lý. */
function lam_moi(): Khach
{
    if (!preg_match('/^(kt|thu|test)/', cau_hinh('csdl')['ten'])) {
        exit("Tên CSDL thử phải bắt đầu bằng kt, thu hoặc test.\n");
    }
    db()->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $b) {
        db()->exec("DROP TABLE $b");
    }
    db()->exec('SET FOREIGN_KEY_CHECKS=1');
    foreach (['thu-thu.jsonl', 'thu-hong', 'sao-luu/*'] as $f) {
        array_map('unlink', glob(cau_hinh('thu_muc') . "/$f"));
    }
    passthru('php ' . escapeshellarg(dirname(__DIR__) . '/bin/cai-dat.php') . ' >/dev/null', $kq);
    if ($kq) {
        exit("Không tạo được bảng.\n");
    }
    $a = new Khach();
    $ma = tao_lien_ket('quanly', 'Quản lý thử');
    $a->post('auth/set-password', ['ma' => $ma, 'mat_khau_moi' => 'mat-khau-thu-1']);
    return $a;
}
function them_cb(Khach $a, string $ma, string $ten, ?string $email = null): string
{
    return $a->post('staff', ['ma_can_bo' => $ma, 'ho_ten' => $ten, 'email' => $email])['id'];
}
function ma_trong_thu(string $email): ?string
{
    $ds = array_values(array_filter(thu_da_gui(), fn($t) => $t['den'] === $email && preg_match('/là: \d{4}\s/u', $t['noi_dung'])));
    return $ds && preg_match('/là: (\d{4})\s/u', end($ds)['noi_dung'], $m) ? $m[1] : null;
}
/** Vào trang cán bộ bằng mã gửi qua email. */
function vao_can_bo(string $email): Khach
{
    $k = new Khach();
    $k->post('auth/email-code', ['email' => $email]);
    $k->post('auth/verify-email', ['email' => $email, 'ma' => ma_trong_thu($email)]);
    return $k;
}
/** Khai phòng cho một ca: ['E101' => 2, ...]. */
function khai_phong(Khach $a, string $ngay, string $ca, string $he, array $phong, string $ky = 'CUOI_KY', string $ly_do = 'Thử'): mixed
{
    return $a->put('exam-rooms', ['ngay_thi' => $ngay, 'ca_thi_ma' => $ca, 'loai_ky_thi' => $ky, 'he' => $he, 'ky_hieu_phu' => '', 'ly_do' => $ly_do,
        'phong' => array_map(fn($p, $n) => ['phong' => (string)$p, 'so_can' => $n], array_keys($phong), $phong)]);
}
function dan(Khach $a, string $tin, array $them = []): array
{
    return $a->post('inbox/parse', ['noi_dung' => $tin] + $them);
}
function xac_nhan(Khach $a, array $t, array $them = [], string $ma = 'n1'): mixed
{
    return $a->post('inbox/confirm', ['id' => $t['id'], 'ma' => $ma] + $them);
}
function tong_ket(): never
{
    global $dem;
    echo "Đạt {$dem['dat']}, hỏng {$dem['hong']}.\n";
    exit($dem['hong'] ? 1 : 0);
}
