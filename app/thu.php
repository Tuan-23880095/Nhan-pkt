<?php
// Gửi thư tự động qua Hostinger Mail API. Khóa truy cập nằm trong config.php, ngoài thư mục web.
declare(strict_types=1);

const THU_THU_LAI = 3; // BR-25
const THU_BAO_TRUOC = 20; // báo quản lý khi hạn mức còn chừng này thư
const THU_DANH_CHO_MA = 10; // phần cuối của hạn mức chỉ dành cho mã xác nhận
const HET_HAN_MUC = 'Hộp thư đã hết hạn mức gửi';

function co_thu(): bool
{
    return (bool)cau_hinh('thu') || (bool)cau_hinh('kiem_thu');
}
/** Bản chạy thử: hiện dải báo ở mọi trang và ghi vào tiêu đề thư. Tắt bằng 'ban_thu' => false trong config.php. */
function ban_thu(): bool
{
    return (bool)cau_hinh('ban_thu', true);
}
/** Địa chỉ người nhận thấy ở ô "Từ". Trang cán bộ hiện đúng địa chỉ này để không bị tưởng là thư lừa đảo (BR-25.5). */
function dia_chi_gui(): ?string
{
    return cau_hinh('thu')['dia_chi'] ?? null;
}
/** Số thư đã gửi trong 24 giờ qua (hộp thư giới hạn theo 24 giờ gần nhất, không theo ngày dương lịch) và hạn mức. */
function han_muc_thu(): array
{
    $da_gui = (int)gia_tri("SELECT COUNT(*) FROM nhat_ky_thao_tac WHERE luc>? AND ket_qua='OK' AND (hanh_dong LIKE 'Gửi thư: %' OR hanh_dong='POST auth/email-code')",
        [bay_gio()->modify('-24 hours')->format('Y-m-d H:i:s')]);
    $toi_da = (int)(cau_hinh('thu')['gioi_han'] ?? 100);
    return ['da_gui' => $da_gui, 'toi_da' => $toi_da, 'sap_het' => $da_gui >= $toi_da - THU_BAO_TRUOC];
}
/** Gửi ngay một thư. Trả về null nếu máy chủ thư đã nhận, ngược lại là câu mô tả lỗi (không kèm nội dung thư). */
function gui_thu(string $den, string $tieu_de, string $noi_dung): ?string
{
    $noi_dung .= "\n\n--\n" . (cau_hinh('don_vi') ? cau_hinh('don_vi') . "\n" : '') . "Thư tự động từ trang Quản lý lịch coi thi. Vui lòng không trả lời thư này. Chúng tôi không bao giờ hỏi mật khẩu của bạn qua email.";
    if (ban_thu()) {
        $tieu_de = "[Thử nghiệm] $tieu_de";
        $noi_dung .= "\nTrang đang chạy thử nghiệm.";
    }
    if (cau_hinh('kiem_thu')) {
        // Khi kiểm thử không gửi thư thật, chỉ ghi ra file.
        file_put_contents(cau_hinh('thu_muc') . '/thu-thu.jsonl', json(['tu' => dia_chi_gui(), 'den' => $den, 'tieu_de' => $tieu_de, 'noi_dung' => $noi_dung]) . "\n", FILE_APPEND);
        return is_file(cau_hinh('thu_muc') . '/thu-hong') ? 'Máy chủ thư báo lỗi (giả lập)' : null;
    }
    $c = cau_hinh('thu');
    if (!$c) {
        return 'Chưa cấu hình hộp thư gửi';
    }
    $h = curl_init('https://api.mail.hostinger.com/api/v1/mailboxes/' . rawurlencode($c['hop_thu']) . '/send');
    curl_setopt_array($h, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', "Authorization: Bearer {$c['khoa']}"],
        CURLOPT_POSTFIELDS => json(['to' => [$den], 'subject' => $tieu_de, 'text' => $noi_dung, 'displayName' => $c['ten'] ?? 'Quản lý ca thi'])]);
    $kq = curl_exec($h);
    $ma = curl_getinfo($h, CURLINFO_RESPONSE_CODE);
    if ($ma === 429) {
        return HET_HAN_MUC;
    }
    return $kq === false ? 'Không kết nối được máy chủ thư' : ($ma >= 200 && $ma < 300 ? null : "Máy chủ thư từ chối (mã $ma)");
}
/** Xếp thư vào hàng chờ, cùng giao dịch với việc được báo tin: việc hoàn tác thì thư cũng không gửi. */
function xep_thu(string $den, string $tieu_de, string $noi_dung, ?string $thong_bao_id = null): void
{
    chen('thu_cho_gui', ['id' => uuid(), 'thong_bao_id' => $thong_bao_id, 'den' => $den, 'tieu_de' => $tieu_de, 'noi_dung' => $noi_dung, 'trang_thai' => 'CHO', 'thu_lai_luc' => nay(), 'created_at' => nay()]);
}
/** Gửi các thư đến lượt. Gọi sau mỗi thao tác của admin và mỗi 5 phút từ cron; thư lỗi được thử lại thưa dần. */
function gui_thu_cho(int $toi_da = 20): int
{
    if (!co_thu()) {
        return 0; // thư vẫn nằm chờ, trang tổng quan nhắc admin cấu hình hộp thư
    }
    $m = han_muc_thu();
    $toi_da = min($toi_da, $m['toi_da'] - THU_DANH_CHO_MA - $m['da_gui']);
    if ($toi_da <= 0) {
        return 0; // hết hạn mức không phải là lỗi: thư chờ đến khi có lượt
    }
    $so = 0;
    foreach (tat_ca("SELECT id FROM thu_cho_gui WHERE trang_thai='CHO' AND thu_lai_luc<=? ORDER BY created_at LIMIT $toi_da", [nay()]) as $x) {
        // Giành thư trước khi gửi để hai tiến trình không gửi trùng.
        $luc = bay_gio()->modify('+5 minutes')->format('Y-m-d H:i:s');
        if (!truy_van("UPDATE thu_cho_gui SET thu_lai_luc=?, so_lan=so_lan+1 WHERE id=? AND trang_thai='CHO' AND thu_lai_luc<=?", [$luc, $x['id'], nay()])->rowCount()) {
            continue;
        }
        $t = mot('SELECT * FROM thu_cho_gui WHERE id=?', [$x['id']]);
        $loi = gui_thu($t['den'], $t['tieu_de'], $t['noi_dung']);
        if (!$loi) {
            sua('thu_cho_gui', $t['id'], ['trang_thai' => 'DA_GUI', 'gui_luc' => nay(), 'loi' => null]);
            $so++;
            ghi_nhat_ky('Gửi thư: ' . $t['tieu_de'], 'OK', $t['den']);
        } elseif ($loi === HET_HAN_MUC) {
            truy_van('UPDATE thu_cho_gui SET so_lan=so_lan-1, thu_lai_luc=? WHERE id=?', [bay_gio()->modify('+30 minutes')->format('Y-m-d H:i:s'), $t['id']]);
            break;
        } else {
            $het = $t['so_lan'] >= THU_THU_LAI;
            ghi_nhat_ky('Gửi thư: ' . $t['tieu_de'], 'LOI', $t['den']);
            if ($het) {
                tao_thong_bao('THU_LOI', "Thư chưa gửi được đến {$t['den']}: {$t['tieu_de']}. $loi", null, null, $t['id']);
            }
            sua('thu_cho_gui', $t['id'], ['loi' => $loi, 'thu_lai_luc' => bay_gio()->modify('+' . 5 * 3 ** ($t['so_lan'] - 1) . ' minutes')->format('Y-m-d H:i:s')] + ($het ? ['trang_thai' => 'LOI'] : []));
        }
    }
    return $so;
}
function gui_lai_thu(string $id): array
{
    if (!truy_van("UPDATE thu_cho_gui SET trang_thai='CHO', so_lan=0, thu_lai_luc=? WHERE id=? AND trang_thai='LOI'", [nay(), $id])->rowCount()) {
        throw new Loi('DA_GUI', 'Thư này đã gửi hoặc đang chờ gửi.', 409);
    }
    truy_van('UPDATE thong_bao SET da_xem_luc=?, da_xem_boi_id=? WHERE thu_id=? AND da_xem_luc IS NULL', [nay(), nguoi_dung_id(), $id]);
    return mot('SELECT id, den, tieu_de, trang_thai, loi, gui_luc FROM thu_cho_gui WHERE id=?', [$id]);
}
