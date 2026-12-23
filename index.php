<?php
// Điểm vào duy nhất: trang ứng dụng, manifest, service worker và API /api/v1.
declare(strict_types=1);

require __DIR__ . '/app/tai.php';

const CSP = "default-src 'self'; style-src 'self' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'";

function tra(mixed $d, int $http = 200): never
{
    global $thao_tac, $da_ghi;
    if ($thao_tac && !$da_ghi) {
        ghi_nhat_ky($thao_tac[0], $http < 400 ? 'OK' : ($d['ma'] ?? (string)$http), $thao_tac[1]);
    }
    http_response_code($http);
    header('Content-Type: application/json; charset=utf-8');
    $s = json($d);
    echo $s;
    if ($thao_tac && $http < 400) {
        // Trả lời xong mới gửi thư, để người dùng không phải đợi máy chủ thư.
        foreach (['litespeed_finish_request', 'fastcgi_finish_request'] as $f) {
            if (function_exists($f)) {
                $f();
                break;
            }
        }
        try {
            gui_thu_cho();
        } catch (Throwable $e) {
            error_log('nhan-kt thu: ' . $e->getMessage());
        }
    }
    exit;
}
function tai_ve(string $noi_dung, string $ten, string $kieu): never
{
    header("Content-Type: $kieu");
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '-', bo_dau($ten)) . "\"; filename*=UTF-8''" . rawurlencode($ten));
    header('Content-Length: ' . strlen($noi_dung));
    echo $noi_dung;
    exit;
}

/** Trang hướng dẫn cho quản lý, nằm trong thư mục huong-dan/. */
function tep_huong_dan(string $tep): never
{
    $f = __DIR__ . "/huong-dan/$tep";
    if (!is_file($f)) {
        throw new Loi('KHONG_CO', 'Hướng dẫn đang được soạn.', 404);
    }
    header('Content-Type: ' . ['html' => 'text/html; charset=utf-8', 'css' => 'text/css; charset=utf-8', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'][pathinfo($f, PATHINFO_EXTENSION)]);
    header('X-Content-Type-Options: nosniff');
    readfile($f);
    exit;
}

/** Mọi địa chỉ dành cho tài khoản cán bộ. Vai cán bộ không gọi được địa chỉ nào ngoài bảng này. */
function duong_dan_can_bo(): array
{
    return [
        ['GET', 'me', fn() => toi_tong_hop()],
        ['GET', 'me/exam-slots', fn() => toi_xem_lich()],
        ['POST', 'me/requests', fn($q, $d) => toi_gui_yeu_cau($d)],
        ['POST', 'me/requests/([\w-]+)/withdraw', fn($q, $d, $id) => toi_rut_yeu_cau($id)],
    ];
}
/** Địa chỉ dành cho tài khoản quản lý: [phương thức, mẫu, hàm($q, $d, ...$tham_so)]. */
function duong_dan_api(): array
{
    return [
        ['GET', 'dashboard/metrics', fn() => tong_quan()],
        ['GET', 'guide/(huong-dan\.html|huong-dan\.css|img/[a-z0-9-]+\.(?:png|jpg|webp|svg))', fn($q, $d, $tep) => tep_huong_dan($tep)],

        ['GET', 'inbox', fn($q) => ds_tin($q)],
        ['POST', 'inbox/parse', fn($q, $d) => phan_tich_tin($d)],
        ['POST', 'inbox/confirm', fn($q, $d) => xac_nhan_tin($d)],
        ['GET', 'inbox/(\w[\w-]+)', fn($q, $d, $id) => lay_tin($id)],
        ['POST', 'inbox/([\w-]+)/check', fn($q, $d, $id) => thu_noi_dung($id, $d)],
        ['PUT', 'inbox/([\w-]+)/sent-time', fn($q, $d, $id) => sua_gio_gui($id, $d)],
        ['POST', 'inbox/([\w-]+)/office-hours-decision', fn($q, $d, $id) => quyet_dinh_ngoai_gio($id, $d)],
        ['POST', 'inbox/([\w-]+)/resolve-duplicate', fn($q, $d, $id) => xu_ly_tin_trung($id, $d)],

        ['GET', 'staff', fn($q) => ds_can_bo($q)],
        ['POST', 'staff', fn($q, $d) => them_can_bo($d)],
        ['PUT', 'staff/([\w-]+)', fn($q, $d, $id) => sua_can_bo($id, $d)],
        ['GET', 'staff/([\w-]+)/history', fn($q, $d, $id) => lich_su_can_bo($id)],
        ['PUT', 'staff/([\w-]+)/opinion', fn($q, $d, $id) => an_y_kien($id, $d)],
        ['GET', 'accounts', fn() => ds_tai_khoan()],
        ['POST', 'accounts/([\w-]+)/approve', fn($q, $d, $id) => duyet_tai_khoan($id, $d)],
        ['PUT', 'accounts/([\w-]+)/status', fn($q, $d, $id) => doi_trang_thai_tai_khoan($id, $d)],
        ['GET', 'notifications', fn($q) => ds_thong_bao($q)],
        ['PUT', 'notifications/([\w-]+)', fn($q, $d, $id) => xem_thong_bao($id, $d)],
        ['POST', 'mails/([\w-]+)/resend', fn($q, $d, $id) => gui_lai_thu($id)],
        ['GET', 'activity-log', fn($q) => ds_nhat_ky($q)],
        ['GET', 'staff-statistics', fn($q) => thong_ke_can_bo($q)],
        ['PUT', 'events/([\w-]+)', fn($q, $d, $id) => sua_su_kien($id, $d)],
        ['GET', 'backup-suggestions', fn() => ca_nen_du_phong()],

        ['GET', 'timeline', fn($q) => lich_theo_ngay($q)],
        ['GET', 'exam-schedules', fn($q) => ds_lich($q)],
        ['POST', 'exam-schedules', fn($q, $d) => tao_lich($d)],
        ['PUT', 'exam-schedules/([\w-]+)', fn($q, $d, $id) => sua_lich($id, $d)],
        ['PUT', 'exam-schedules/([\w-]+)/cancel', fn($q, $d, $id) => sua_lich($id, $d, true)],
        ['GET', 'exam-slots', fn($q) => cac_ca($q)],
        ['GET', 'exam-slots/suggestions', fn($q) => goi_y_cho_ca($q)],

        ['PUT', 'exam-rooms', fn($q, $d) => luu_phong($d)],

        ['GET', 'assignments', fn($q) => ds_pc($q)],
        ['POST', 'assignments', fn($q, $d) => tao_pc($d)],
        ['GET', 'assignments/([\w-]+)', fn($q, $d, $id) => lay_pc($id)],
        ['PUT', 'assignments/status', fn($q, $d) => ['so' => trang_thai_nhieu($d)]],
        ['PUT', 'assignments/([\w-]+)', fn($q, $d, $id) => sua_pc($id, $d)],
        ['PUT', 'assignments/([\w-]+)/status', function ($q, $d, $id) {
            cap_nhat_trang_thai('ca_thi_phan_cong', $id, $d);
            return lay_pc($id);
        }],
        ['PUT', 'assignments/([\w-]+)/cancel', fn($q, $d, $id) => huy_pc($id, $d)],

        ['GET', 'vacancies', fn($q) => ds_vi_tri($q)],
        ['GET', 'vacancies/([\w-]+)/suggestions', fn($q, $d, $id) => goi_y_vi_tri($id)],
        ['POST', 'vacancies/([\w-]+)/decline', fn($q, $d, $id) => tu_choi_vi_tri($id, $d)],
        ['POST', 'vacancies/([\w-]+)/assign', fn($q, $d, $id) => chon_nguoi_thay($id, $d)],
        ['POST', 'vacancies/([\w-]+)/close', fn($q, $d, $id) => dong_vi_tri($id, $d)],

        ['GET', 'attendance/pending', fn() => ca_chua_ghi_nhan()],
        ['GET', 'attendance', fn($q) => ghi_nhan_cua_ca($q)],
        ['POST', 'attendance', fn($q, $d) => ['so' => ghi_nhan_nhieu($d)]],
        ['POST', 'attendance/all-on-time', fn($q, $d) => tat_ca_dung_gio($d)],
        ['PUT', 'attendance/([\w-]+)', fn($q, $d, $id) => ghi_nhan($id, $d)],

        ['GET', 'shifts', fn($q) => ds_khung_gio($q)],
        ['POST', 'shifts', fn($q, $d) => luu_khung_gio(null, $d)],
        ['PUT', 'shifts/([\w-]+)', fn($q, $d, $id) => luu_khung_gio($id, $d)],
        ['GET', 'exam-periods', fn() => ds_dot_thi()],
        ['POST', 'exam-periods', fn($q, $d) => luu_dot_thi(null, $d)],
        ['PUT', 'exam-periods/([\w-]+)', fn($q, $d, $id) => luu_dot_thi($id, $d)],
        ['GET', 'exam-periods/([\w-]+)/imports', fn($q, $d, $id) => ds_lan_nhap($id)],
        ['POST', 'exam-periods/([\w-]+)/registrations/imports', fn($q, $d, $id) => tai_tep_len('DANG_KY', $id, $_FILES['tep'] ?? null)],
        ['POST', 'imports', fn() => tai_tep_len('LICH_THI', null, $_FILES['tep'] ?? null)],
        ['GET', 'imports/([\w-]+)', fn($q, $d, $id) => xem_lan_nhap($id)],
        ['PUT', 'imports/([\w-]+)', fn($q, $d, $id) => sua_lan_nhap($id, $d)],
        ['POST', 'imports/([\w-]+)/confirm', fn($q, $d, $id) => xac_nhan_nhap($id)],
        ['GET', 'imports/([\w-]+)/file', function ($q, $d, $id) {
            $l = mot('SELECT ten_tep, noi_dung_tep FROM lan_nhap_excel WHERE id=?', [$id]) ?? throw new Loi('KHONG_CO', 'Không tìm thấy file.', 404);
            tai_ve($l['noi_dung_tep'], $l['ten_tep'], 'application/octet-stream');
        }],

        ['GET', 'tasks', fn($q) => ds_ghi_chu($q)],
        ['POST', 'tasks', fn($q, $d) => tao_ghi_chu($d)],
        ['GET', 'tasks/([\w-]+)', fn($q, $d, $id) => lay_ghi_chu($id)],
        ['PUT', 'tasks/([\w-]+)', fn($q, $d, $id) => sua_ghi_chu($id, $d)],
        ['PUT', 'tasks/([\w-]+)/status', function ($q, $d, $id) {
            cap_nhat_trang_thai('ghi_chu_hanh_chinh', $id, $d);
            return lay_ghi_chu($id);
        }],

        ['GET', 'search', fn($q) => tra_cuu($q)],
        ['GET', 'export/excel', fn($q) => tai_ve(xuat_excel($q), (($q['bang'] ?? '') === 'thong_ke' ? 'Thong-ke-can-bo-' : 'Lich-coi-thi-') . bay_gio()->format('Ymd-Hi') . '.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')],
        ['GET', 'audit-logs/([\w-]+)', fn($q, $d, $id) => lich_su($id)],
        ['DELETE', 'audit-logs/([\w-]+)', fn() => throw new Loi('BAT_BIEN', 'Dữ liệu lịch sử kiểm toán là bất biến và không thể xóa', 403)],

        ['PUT', 'auth/password', fn($q, $d) => doi_mat_khau($d)],
        ['GET', 'settings/warning-thresholds', fn() => nguong()],
        ['PUT', 'settings/warning-thresholds', fn($q, $d) => luu_nguong($d)],
        ['GET', 'settings/office-hours', fn() => gio_hanh_chinh()],
        ['PUT', 'settings/office-hours', fn($q, $d) => luu_gio_hanh_chinh($d)],

        ['POST', 'system/backup', fn() => array_diff_key(tao_sao_luu('THU_CONG'), ['sha256' => 1])],
        ['GET', 'system/backups', fn() => ds_sao_luu()],
        ['GET', 'system/backups/([\w-]+)/file', fn($q, $d, $id) => tai_ve((string)file_get_contents(tep_sao_luu($id)), "nhan-kt-$id.json.gz", 'application/gzip')],
        ['POST', 'system/backups/([\w-]+)/restore', fn($q, $d, $id) => phuc_hoi($id, $d)],
    ];
}

// Thao tác đang chạy, để ghi nhật ký khi trả lời: [phương thức và địa chỉ, email hoặc tên người gõ khi chưa đăng nhập].
$thao_tac = null;
$da_ghi = false; // nhật ký của thao tác này đã nằm trong giao dịch

function chay_api(string $duong): never
{
    global $thao_tac, $da_ghi;
    header('Cache-Control: no-store');
    $pt = $_SERVER['REQUEST_METHOD'];
    try {
        $d = [];
        if ($pt !== 'GET') {
            // Trình duyệt của trang khác không gửi được tiêu đề này nếu không được máy chủ cho phép.
            if (($_SERVER['HTTP_X_NHANKT'] ?? '') !== '1') {
                throw new Loi('NGUON', 'Yêu cầu không hợp lệ.', 403);
            }
            if (str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
                $d = json_decode((string)file_get_contents('php://input'), true);
                if (!is_array($d)) {
                    throw new Loi('JSON', 'Dữ liệu gửi lên không đọc được.', 400);
                }
            }
        }
        // Các địa chỉ duy nhất gọi được khi chưa đăng nhập.
        $mo = ['auth/login' => 'dang_nhap', 'auth/set-password' => 'dat_mat_khau_qua_lien_ket', 'auth/email-code' => 'xin_ma', 'auth/verify-email' => 'kiem_ma'];
        if ($pt === 'POST' && isset($mo[$duong])) {
            $ten = $d['email'] ?? $d['ten_dang_nhap'] ?? null;
            $thao_tac = ["$pt $duong", is_string($ten) ? $ten : null];
            tra($mo[$duong]($d));
        }
        $toi = phien_hien_tai();
        $ghi_xem = $pt === 'GET' && preg_match('#^(me/exam-slots|export/|imports/.+/file|system/backups/.+/file)#', $duong);
        $thao_tac = $toi && ($pt !== 'GET' || $ghi_xem) ? ["$pt $duong", $toi['ten_dang_nhap']] : null;
        if (!$toi) {
            throw new Loi('CHUA_DANG_NHAP', 'Bạn cần đăng nhập.', 401);
        }
        $co = false;
        $chung = [
            ['GET', 'auth/me', fn() => $toi],
            ['POST', 'auth/logout', fn() => dang_xuat()],
        ];
        $rieng = match ($toi['vai_tro']) {
            'QUAN_LY' => duong_dan_api(), 'CAN_BO' => duong_dan_can_bo()
        };
        foreach ([...$chung, ...$rieng] as [$m, $mau, $f]) {
            if (preg_match("#^$mau$#", $duong, $ts)) {
                $co = true;
                if ($m === $pt) {
                    $chay = fn() => $f($_GET, $d, ...array_slice($ts, 1)) ?? ['ok' => true];
                    if ($pt === 'GET' || preg_match('#^(auth|system)/#', $duong)) {
                        if ($ghi_xem) {
                            ghi_nhat_ky($thao_tac[0], 'OK', $thao_tac[1]);
                            $thao_tac = null;
                        }
                        tra($chay());
                    }
                    // Nhật ký nằm cùng giao dịch: không ghi được nhật ký thì thay đổi cũng không được lưu (BR-27).
                    $kq = giao_dich(function () use ($chay, $thao_tac) {
                        $kq = $chay();
                        ghi_nhat_ky($thao_tac[0], 'OK', $thao_tac[1], true);
                        return $kq;
                    });
                    $da_ghi = true;
                    tra($kq);
                }
            }
        }
        if ($toi['vai_tro'] !== 'QUAN_LY') {
            throw new Loi('KHONG_QUYEN', 'Tài khoản của bạn không có quyền này.', 403);
        }
        throw new Loi('DUONG_DAN', $co ? 'Thao tác không được hỗ trợ.' : 'Không có địa chỉ này.', $co ? 405 : 404);
    } catch (Loi $e) {
        tra(['ma' => $e->ma, 'loi' => $e->getMessage()] + $e->chi_tiet, $e->http);
    } catch (Throwable $e) {
        error_log('nhan-kt: ' . $e);
        // 1213, 1205: hai thao tác chạm cùng dữ liệu, thử lại là được.
        $khoa = $e instanceof PDOException && in_array($e->errorInfo[1] ?? 0, [1213, 1205], true);
        tra(['ma' => 'HE_THONG', 'loi' => $khoa ? 'Có thao tác khác đang chạy, hãy thử lại.' : 'Hệ thống gặp lỗi, dữ liệu chưa thay đổi. Hãy thử lại.'], $khoa ? 409 : 500);
    }
}

$goc = duong_dan_goc();
$duong = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex, nofollow');
header('Content-Security-Policy: ' . CSP);
if (!str_starts_with($duong, $goc)) {
    header("Location: $goc", true, 302);
    exit;
}
$duong = substr($duong, strlen($goc));
if (str_starts_with($duong, 'api/v1/')) {
    chay_api(rtrim(substr($duong, 7), '/'));
}
$pb = substr(hash('sha256', implode('', array_map(fn($f) => (string)filemtime(__DIR__ . "/assets/$f"), ['chung.js', 'app.js', 'can-bo.js', 'app.css', 'sw.js']))), 0, 10);
switch ($duong) {
    case 'manifest.webmanifest':
        header('Content-Type: application/manifest+json; charset=utf-8');
        echo json(['name' => 'Quản lý ca thi', 'short_name' => 'Ca thi', 'lang' => 'vi', 'start_url' => $goc, 'scope' => $goc, 'display' => 'standalone', 'background_color' => '#F6F7F3', 'theme_color' => '#1F4E79',
            'icons' => [['src' => "{$goc}assets/icons/icon-192.png", 'sizes' => '192x192', 'type' => 'image/png'], ['src' => "{$goc}assets/icons/icon-512.png", 'sizes' => '512x512', 'type' => 'image/png']]]);
        exit;
    case 'sw.js':
        header('Content-Type: text/javascript; charset=utf-8');
        header('Cache-Control: no-cache');
        echo "const PB='$pb',GOC='$goc';\n" . file_get_contents(__DIR__ . '/assets/sw.js');
        exit;
    case '':
    case 'index.php':
    case 'can-bo':
        $trang = $duong === 'can-bo' ? 'can-bo' : 'app';
        header('Cache-Control: no-cache');
        header('Content-Type: text/html; charset=utf-8');
        require __DIR__ . '/app/trang.php';
        exit;
    default:
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Không có trang này.';
}
