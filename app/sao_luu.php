<?php
// Sao lưu và phục hồi (UC-08, UC-11, BR-12). Bản sao nằm ngoài thư mục web, dạng JSON nén, mỗi dòng một bản ghi.
declare(strict_types=1);

// Theo thứ tự khóa ngoại: bảng cha trước.
const BANG_DU_LIEU = ['danh_muc_ca_thi', 'dot_thi', 'phong_thi_ca', 'can_bo', 'tin_nhan_inbox', 'lan_nhap_excel', 'lich_thi', 'ca_thi_phan_cong', 'vi_tri_can_thay', 'su_kien_coi_thi',
    'nguong_canh_bao', 'y_kien_da_an', 'khung_gio_hanh_chinh', 'ngay_nghi', 'ghi_chu_hanh_chinh', 'thong_bao'];
// Phục hồi chỉ thêm dòng còn thiếu vào các bảng này, không xóa.
const BANG_CHI_THEM = ['nguoi_dung', 'audit_log', 'nhat_ky_thao_tac'];
const GIU_NGAY = 30;

function thu_muc_sao_luu(): string
{
    $d = cau_hinh('thu_muc') . '/sao-luu';
    if (!is_dir($d) && !mkdir($d, 0700, true) && !is_dir($d)) {
        throw new Loi('SAO_LUU', 'Không tạo được thư mục sao lưu.', 500);
    }
    return $d;
}
/** Đọc hoặc sửa danh sách bản sao lưu; khóa file để việc chạy tự động và chạy tay không ghi đè nhau. */
function chi_muc(?callable $sua = null): array
{
    $h = fopen(thu_muc_sao_luu() . '/chi-muc.json', 'c+');
    flock($h, $sua ? LOCK_EX : LOCK_SH);
    $ds = json_decode(stream_get_contents($h) ?: '[]', true) ?: [];
    if ($sua) {
        $ds = array_values($sua($ds));
        rewind($h);
        ftruncate($h, 0);
        fwrite($h, json($ds));
        fflush($h);
    }
    fclose($h);
    return $ds;
}
function dung_luong_thap(): bool
{
    $t = @disk_total_space(thu_muc_sao_luu());
    $c = @disk_free_space(thu_muc_sao_luu());
    return $t && $c !== false && $c < $t * 0.1;
}
/** $loai: TU_DONG, THU_CONG, TRUOC_PHUC_HOI. */
function tao_sao_luu(string $loai): array
{
    if ($loai !== 'TRUOC_PHUC_HOI' && dung_luong_thap()) {
        throw new Loi('DUNG_LUONG', 'Dung lượng lưu trữ còn dưới 10%. Hãy giải phóng bộ nhớ trước khi sao lưu.', 507);
    }
    $id = bay_gio()->format('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $tep = thu_muc_sao_luu() . "/$id.json.gz";
    $rieng = !db()->inTransaction();
    try {
        if ($rieng) {
            db()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            db()->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        }
        $z = gzopen("$tep.tam", 'wb6');
        $dong = ['_' => 'nhan-kt', 'phien_ban' => 1, 'luc' => nay()];
        $n = 0;
        $ghi = function ($d) use ($z) {
            $s = json($d) . "\n";
            if (gzwrite($z, $s) !== strlen($s)) {
                throw new RuntimeException('Ghi bản sao lưu không đủ dữ liệu');
            }
        };
        $ghi($dong);
        foreach (['nguoi_dung', ...BANG_DU_LIEU, 'audit_log', 'nhat_ky_thao_tac'] as $b) {
            foreach ($b === 'lan_nhap_excel' ? truy_van('SELECT id FROM lan_nhap_excel ORDER BY created_at')->fetchAll() : truy_van("SELECT * FROM $b") as $r) {
                if ($b === 'lan_nhap_excel') {
                    $r = mot('SELECT * FROM lan_nhap_excel WHERE id=?', [$r['id']]); // từng file một để không nạp mọi file vào bộ nhớ
                    $r['noi_dung_tep'] = base64_encode($r['noi_dung_tep']);
                }
                $ghi([$b, $r]);
                $n++;
            }
        }
        $ghi(['HET', $n]);
        if (!gzclose($z) || !rename("$tep.tam", $tep)) {
            throw new RuntimeException('Không hoàn tất được file sao lưu');
        }
        chmod($tep, 0600);
    } catch (Throwable $e) {
        @unlink("$tep.tam");
        error_log('sao_luu: ' . $e->getMessage());
        throw new Loi('SAO_LUU', 'Không tạo được bản sao lưu.', 500);
    } finally {
        if ($rieng) {
            db()->exec('COMMIT');
        }
    }
    $m = ['id' => $id, 'loai' => $loai, 'luc' => nay(), 'so_dong' => $n, 'dung_luong' => filesize($tep), 'sha256' => hash_file('sha256', $tep)];
    chi_muc(function ($ds) use ($m) {
        $han = bay_gio()->modify('-' . GIU_NGAY . ' days')->format('Y-m-d H:i:s');
        $giu = [$m];
        foreach ($ds as $c) {
            if ($c['loai'] !== 'TRUOC_PHUC_HOI' && $c['luc'] < $han) {
                @unlink(thu_muc_sao_luu() . "/{$c['id']}.json.gz");
            } else {
                $giu[] = $c;
            }
        }
        return $giu;
    });
    return $m;
}
function ds_sao_luu(): array
{
    return ['ds' => array_map(fn($m) => array_diff_key($m, ['sha256' => 1]) + ['con_file' => is_file(thu_muc_sao_luu() . "/{$m['id']}.json.gz")], chi_muc()), 'dung_luong_thap' => dung_luong_thap()];
}
function tep_sao_luu(string $id): string
{
    foreach (chi_muc() as $m) {
        if ($m['id'] === $id) {
            $tep = thu_muc_sao_luu() . "/$id.json.gz";
            if (!is_file($tep) || !hash_equals($m['sha256'], hash_file('sha256', $tep))) {
                throw new Loi('HONG', 'Bản sao lưu này bị hỏng hoặc đã mất. Dữ liệu hiện tại được giữ nguyên.', 409);
            }
            return $tep;
        }
    }
    throw new Loi('KHONG_CO', 'Không tìm thấy bản sao lưu.', 404);
}
/** Phục hồi trong một giao dịch. Nhật ký không bao giờ bị xóa: dòng còn thiếu được thêm lại, dòng phát sinh sau vẫn giữ. */
function phuc_hoi(string $id, array $d): array
{
    xac_nhan_mat_khau($d['mat_khau'] ?? null);
    $ly_do = can_ly_do($d['ly_do'] ?? null);
    set_time_limit(300);
    $tep = tep_sao_luu($id);
    $truoc = tao_sao_luu('TRUOC_PHUC_HOI');
    try {
        db()->exec('SET FOREIGN_KEY_CHECKS=0');
        giao_dich(function () use ($tep, $id, $truoc, $ly_do) {
            foreach (array_reverse(BANG_DU_LIEU) as $b) {
                truy_van("DELETE FROM $b");
            }
            $z = gzopen($tep, 'rb');
            $dau = json_decode((string)gzgets($z), true);
            if (($dau['_'] ?? '') !== 'nhan-kt') {
                throw new RuntimeException('Không phải bản sao lưu của ứng dụng');
            }
            $n = 0;
            $het = false;
            $lenh = $cot = [];
            while (($s = gzgets($z)) !== false) {
                [$b, $r] = json_decode($s, true, 64, JSON_THROW_ON_ERROR);
                if ($b === 'HET') {
                    $het = $r === $n;
                    break;
                }
                $n++;
                if (!in_array($b, [...BANG_CHI_THEM, ...BANG_DU_LIEU], true)) {
                    throw new RuntimeException("Bảng lạ: $b");
                }
                if ($b === 'lan_nhap_excel') {
                    $r['noi_dung_tep'] = base64_decode($r['noi_dung_tep']);
                }
                // Tên cột lấy từ CSDL, không ghép tên cột trong file vào câu lệnh.
                $cot[$b] ??= array_flip(truy_van("SHOW COLUMNS FROM $b")->fetchAll(PDO::FETCH_COLUMN));
                $r = array_intersect_key($r, $cot[$b]);
                $k = "$b:" . implode(',', array_keys($r));
                $lenh[$k] ??= db()->prepare((in_array($b, BANG_CHI_THEM, true) ? 'INSERT IGNORE' : 'INSERT') . " INTO $b (" . implode(',', array_keys($r)) . ') VALUES (' . implode(',', array_fill(0, count($r), '?')) . ')');
                $lenh[$k]->execute(array_values($r));
            }
            gzclose($z);
            if (!$het) {
                throw new RuntimeException('Bản sao lưu thiếu dữ liệu ở cuối');
            }
            ghi_log('he_thong', null, 'RESTORE', null, ['ban_sao_luu' => $id, 'ban_sao_luu_truoc_phuc_hoi' => $truoc['id']], $ly_do);
            truy_van('DELETE FROM phien');
        });
    } catch (Throwable $e) {
        error_log('phuc_hoi: ' . $e->getMessage());
        throw new Loi('PHUC_HOI', 'Phục hồi không thành công. Dữ liệu trước khi phục hồi được giữ nguyên.', 500);
    } finally {
        db()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
    dat_cookie('', 1);
    return ['truoc_phuc_hoi' => $truoc['id']];
}
