-- Cấu trúc dữ liệu. Chạy qua bin/cai-dat.php (chạy lại nhiều lần được).
-- Mọi thời điểm lưu theo giờ Việt Nam (UTC+7).
CREATE TABLE IF NOT EXISTS nguoi_dung (
  id CHAR(36) NOT NULL PRIMARY KEY,
  ten_dang_nhap VARCHAR(150) NOT NULL UNIQUE COMMENT 'Cán bộ: email đã xác nhận',
  mat_khau_bam VARCHAR(255) NOT NULL,
  ho_ten VARCHAR(150) NOT NULL,
  vai_tro VARCHAR(20) NOT NULL COMMENT 'QUAN_LY hoặc CAN_BO; cán bộ chỉ dùng được các địa chỉ me/...',
  can_bo_id CHAR(36) NULL UNIQUE,
  khai_ma_can_bo VARCHAR(10) NULL COMMENT 'Mã cán bộ tự khai khi đăng ký ca đầu tiên',
  khai_so_dien_thoai VARCHAR(20) NULL,
  trang_thai VARCHAR(20) NOT NULL COMMENT 'CHO_DUYET (email chưa nhận ra là cán bộ nào), HOAT_DONG, KHOA, TU_CHOI',
  so_lan_sai SMALLINT NOT NULL DEFAULT 0,
  khoa_den DATETIME NULL,
  lan_dang_nhap_cuoi DATETIME NULL,
  created_at DATETIME NOT NULL,
  CONSTRAINT ck_nd_vai CHECK (vai_tro='QUAN_LY' AND can_bo_id IS NULL OR vai_tro='CAN_BO' AND (can_bo_id IS NOT NULL OR trang_thai<>'HOAT_DONG'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS phien (
  ma_bam CHAR(64) NOT NULL PRIMARY KEY,
  nguoi_dung_id CHAR(36) NOT NULL,
  hoat_dong_cuoi DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  KEY k_phien_nguoi (nguoi_dung_id),
  CONSTRAINT fk_phien_nguoi FOREIGN KEY (nguoi_dung_id) REFERENCES nguoi_dung(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lien_ket_mat_khau (
  ma_bam CHAR(64) NOT NULL PRIMARY KEY,
  nguoi_dung_id CHAR(36) NOT NULL,
  het_han DATETIME NOT NULL,
  CONSTRAINT fk_lk_nguoi FOREIGN KEY (nguoi_dung_id) REFERENCES nguoi_dung(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mã 4 số gửi qua email, chỉ lưu dạng băm.
CREATE TABLE IF NOT EXISTS ma_xac_nhan (
  email VARCHAR(150) NOT NULL PRIMARY KEY,
  ma_bam VARCHAR(255) NULL,
  het_han DATETIME NULL,
  so_lan_sai SMALLINT NOT NULL DEFAULT 0,
  sai_ngay SMALLINT NOT NULL DEFAULT 0,
  sai_tu DATETIME NULL,
  gui_luc DATETIME NOT NULL,
  so_lan_gui SMALLINT NOT NULL DEFAULT 0,
  gio_dau DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Khung giờ dự phòng khi file không ghi giờ. Giờ kết thúc bình thường tính theo thời lượng của từng lớp.
CREATE TABLE IF NOT EXISTS danh_muc_ca_thi (
  id CHAR(36) NOT NULL PRIMARY KEY,
  loai_ky_thi VARCHAR(20) NOT NULL,
  he VARCHAR(20) NULL COMMENT 'NULL: dùng chung cho mọi hệ',
  ma_ca VARCHAR(20) NOT NULL,
  ten_ca VARCHAR(100) NULL,
  gio_bat_dau TIME NOT NULL,
  gio_ket_thuc TIME NULL,
  hieu_luc_tu DATE NOT NULL,
  hieu_luc_den DATE NULL,
  created_at DATETIME NOT NULL,
  KEY k_ca (loai_ky_thi, ma_ca, hieu_luc_tu),
  CONSTRAINT ck_ca_gio CHECK (gio_ket_thuc IS NULL OR gio_ket_thuc > gio_bat_dau)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dot_thi (
  id CHAR(36) NOT NULL PRIMARY KEY,
  ma_dot VARCHAR(50) NULL UNIQUE,
  ten_dot VARCHAR(150) NOT NULL,
  hoc_ky VARCHAR(20) NOT NULL,
  loai_ky_thi VARCHAR(20) NOT NULL,
  he VARCHAR(20) NOT NULL,
  ngay_bat_dau DATE NULL,
  ngay_ket_thuc DATE NULL,
  ky_hieu_phu VARCHAR(10) NULL,
  so_nguoi_moi_ca SMALLINT NULL,
  so_ngay_gap SMALLINT NOT NULL DEFAULT 2,
  created_at DATETIME NOT NULL,
  CONSTRAINT ck_dot_ngay CHECK (ngay_ket_thuc IS NULL OR ngay_bat_dau IS NULL OR ngay_ket_thuc >= ngay_bat_dau)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Phòng của từng ca và số cán bộ coi thi cần cho mỗi phòng, tối đa 3 người.
CREATE TABLE IF NOT EXISTS phong_thi_ca (
  id CHAR(36) NOT NULL PRIMARY KEY,
  dot_thi_id CHAR(36) NOT NULL,
  ngay_thi DATE NOT NULL,
  ca_thi_ma VARCHAR(20) NOT NULL,
  phong VARCHAR(50) NOT NULL,
  so_can TINYINT NULL COMMENT 'NULL: chưa khai, cán bộ chưa đăng ký được',
  trang_thai VARCHAR(20) NOT NULL DEFAULT 'HIEU_LUC' COMMENT 'HIEU_LUC, DA_BO',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY k_phong_ca (dot_thi_id, ngay_thi, ca_thi_ma, phong),
  KEY k_phong_ngay (ngay_thi),
  CONSTRAINT ck_phong_so CHECK (so_can BETWEEN 1 AND 3),
  CONSTRAINT fk_phong_dot FOREIGN KEY (dot_thi_id) REFERENCES dot_thi(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS can_bo (
  id CHAR(36) NOT NULL PRIMARY KEY,
  ma_can_bo VARCHAR(10) NOT NULL UNIQUE,
  ho_ten VARCHAR(150) NOT NULL,
  so_dien_thoai VARCHAR(20) NULL,
  email VARCHAR(150) NULL UNIQUE,
  don_vi_khoa VARCHAR(150) NULL,
  trang_thai_hoat_dong TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tin_nhan_inbox (
  id CHAR(36) NOT NULL PRIMARY KEY,
  noi_dung_goc TEXT NOT NULL,
  nguon_tin VARCHAR(50) NULL,
  du_lieu_boc_tach LONGTEXT NULL,
  trang_thai_thong_tin VARCHAR(30) NOT NULL,
  ly_do_cho_xac_minh TEXT NULL,
  gui_luc DATETIME NULL,
  ngoai_gio_hanh_chinh TINYINT(1) NOT NULL DEFAULT 0,
  quyet_dinh_ngoai_gio VARCHAR(20) NULL,
  co_nghi_van_trung TINYINT(1) NOT NULL DEFAULT 0,
  trung_voi_inbox_id CHAR(36) NULL,
  xu_ly_trung VARCHAR(20) NULL,
  nguoi_gui_id CHAR(36) NULL COMMENT 'Tài khoản cán bộ, khi yêu cầu gửi từ trang riêng',
  nguoi_tiep_nhan_id CHAR(36) NOT NULL,
  created_at DATETIME NOT NULL,
  KEY k_inbox_tt (trang_thai_thong_tin, created_at),
  KEY k_inbox_ngay (created_at),
  KEY k_inbox_gui (nguoi_gui_id, created_at),
  CONSTRAINT fk_inbox_trung FOREIGN KEY (trung_voi_inbox_id) REFERENCES tin_nhan_inbox(id),
  CONSTRAINT fk_inbox_nguoi FOREIGN KEY (nguoi_tiep_nhan_id) REFERENCES nguoi_dung(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- File gốc nằm trong noi_dung_tep để đi cùng mọi bản sao lưu.
CREATE TABLE IF NOT EXISTS lan_nhap_excel (
  id CHAR(36) NOT NULL PRIMARY KEY,
  loai_file VARCHAR(20) NOT NULL,
  dot_thi_id CHAR(36) NULL,
  ten_tep VARCHAR(255) NOT NULL,
  noi_dung_tep LONGBLOB NOT NULL,
  ma_bam_tep CHAR(64) NOT NULL,
  trang_thai VARCHAR(20) NOT NULL,
  ket_qua_doc LONGTEXT NULL,
  nguoi_nhap_id CHAR(36) NOT NULL,
  created_at DATETIME NOT NULL,
  xac_nhan_luc DATETIME NULL,
  KEY k_nhap_dot (dot_thi_id, created_at),
  CONSTRAINT fk_nhap_dot FOREIGN KEY (dot_thi_id) REFERENCES dot_thi(id),
  CONSTRAINT fk_nhap_nguoi FOREIGN KEY (nguoi_nhap_id) REFERENCES nguoi_dung(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lịch thi: mỗi dòng là một lớp học phần thi trong một ca. Cán bộ giảng dạy chỉ là thông tin của lớp.
CREATE TABLE IF NOT EXISTS lich_thi (
  id CHAR(36) NOT NULL PRIMARY KEY,
  dot_thi_id CHAR(36) NOT NULL,
  nguon_tao VARCHAR(20) NOT NULL,
  lan_nhap_id CHAR(36) NULL,
  khoa_dong_excel VARCHAR(100) NOT NULL,
  ma_mon VARCHAR(20) NOT NULL,
  ten_mon VARCHAR(255) NOT NULL,
  ma_lop VARCHAR(50) NOT NULL,
  ngay_thi DATE NOT NULL,
  ca_thi_ma VARCHAR(20) NOT NULL,
  gio_bat_dau TIME NOT NULL,
  thoi_luong_phut SMALLINT NOT NULL,
  gio_ket_thuc TIME NOT NULL,
  so_sinh_vien INT NULL,
  phong_thi VARCHAR(100) NULL,
  ma_cb_giang_day VARCHAR(20) NULL,
  ten_cb_giang_day VARCHAR(150) NULL,
  khoa_tuyen_sinh VARCHAR(20) NULL,
  khoa_quan_ly VARCHAR(150) NULL,
  ghi_chu TEXT NULL,
  trang_thai VARCHAR(20) NOT NULL,
  du_lieu_nhap_goc LONGTEXT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY u_dong_excel (dot_thi_id, khoa_dong_excel),
  KEY k_lich_ca (ngay_thi, ca_thi_ma, trang_thai),
  CONSTRAINT ck_lich_gio CHECK (gio_ket_thuc > gio_bat_dau),
  CONSTRAINT fk_lich_dot FOREIGN KEY (dot_thi_id) REFERENCES dot_thi(id),
  CONSTRAINT fk_lich_nhap FOREIGN KEY (lan_nhap_id) REFERENCES lan_nhap_excel(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Phân công: một cán bộ coi một ca (ngày và mã ca). Lớp cụ thể và phòng là tùy chọn.
CREATE TABLE IF NOT EXISTS ca_thi_phan_cong (
  id CHAR(36) NOT NULL PRIMARY KEY,
  inbox_id CHAR(36) NULL,
  dot_thi_id CHAR(36) NULL,
  lich_thi_id CHAR(36) NULL,
  nguon_tao VARCHAR(20) NOT NULL,
  lan_nhap_id CHAR(36) NULL,
  khoa_dong_excel VARCHAR(100) NULL,
  du_lieu_nhap_goc LONGTEXT NULL,
  can_bo_id CHAR(36) NOT NULL,
  can_bo_ban_dau_id CHAR(36) NOT NULL,
  ngay_thi DATE NOT NULL,
  ca_thi_ma VARCHAR(20) NOT NULL,
  gio_bat_dau TIME NOT NULL,
  gio_ket_thuc TIME NOT NULL,
  phong_thi VARCHAR(50) NULL,
  ghi_chu TEXT NULL,
  loai_ky_thi VARCHAR(20) NOT NULL,
  he VARCHAR(20) NOT NULL,
  yeu_cau_gan_nhat VARCHAR(30) NOT NULL,
  vai_tro VARCHAR(20) NOT NULL DEFAULT 'CHINH',
  can_xem_lai TINYINT(1) NOT NULL DEFAULT 0,
  ly_do_xem_lai VARCHAR(500) NULL,
  co_bo_tri_khan_cap TINYINT(1) NOT NULL DEFAULT 0,
  trang_thai_thong_tin VARCHAR(30) NOT NULL,
  trang_thai_cong_viec VARCHAR(30) NOT NULL,
  ket_qua_xu_ly TEXT NULL,
  ngay_hoan_thanh_thuc_te DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY k_can_bo (can_bo_id, ngay_thi, gio_bat_dau, gio_ket_thuc),
  KEY k_ngay (ngay_thi, ca_thi_ma),
  KEY k_viec (trang_thai_cong_viec, ngay_thi),
  CONSTRAINT ck_ct_gio CHECK (gio_ket_thuc > gio_bat_dau),
  CONSTRAINT fk_ct_inbox FOREIGN KEY (inbox_id) REFERENCES tin_nhan_inbox(id),
  CONSTRAINT fk_ct_dot FOREIGN KEY (dot_thi_id) REFERENCES dot_thi(id),
  CONSTRAINT fk_ct_lich FOREIGN KEY (lich_thi_id) REFERENCES lich_thi(id),
  CONSTRAINT fk_ct_nhap FOREIGN KEY (lan_nhap_id) REFERENCES lan_nhap_excel(id),
  CONSTRAINT fk_ct_cb FOREIGN KEY (can_bo_id) REFERENCES can_bo(id),
  CONSTRAINT fk_ct_cb0 FOREIGN KEY (can_bo_ban_dau_id) REFERENCES can_bo(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chỗ trống sau khi hủy hoặc đổi ca (BR-17). Gợi ý được tính lại mỗi lần mở, không lưu.
CREATE TABLE IF NOT EXISTS vi_tri_can_thay (
  id CHAR(36) NOT NULL PRIMARY KEY,
  phan_cong_goc_id CHAR(36) NOT NULL,
  nguoi_roi_id CHAR(36) NOT NULL,
  ly_do VARCHAR(20) NOT NULL,
  dot_thi_id CHAR(36) NULL,
  loai_ky_thi VARCHAR(20) NOT NULL,
  he VARCHAR(20) NOT NULL,
  ngay_thi DATE NOT NULL,
  ca_thi_ma VARCHAR(20) NOT NULL,
  gio_bat_dau TIME NOT NULL,
  gio_ket_thuc TIME NOT NULL,
  trang_thai VARCHAR(20) NOT NULL,
  can_bo_thay_id CHAR(36) NULL,
  da_tu_choi TEXT NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY k_vt (trang_thai, ngay_thi, gio_bat_dau),
  KEY k_vt_ca (ngay_thi, ca_thi_ma),
  CONSTRAINT fk_vt_pc FOREIGN KEY (phan_cong_goc_id) REFERENCES ca_thi_phan_cong(id),
  CONSTRAINT fk_vt_roi FOREIGN KEY (nguoi_roi_id) REFERENCES can_bo(id),
  CONSTRAINT fk_vt_dot FOREIGN KEY (dot_thi_id) REFERENCES dot_thi(id),
  CONSTRAINT fk_vt_thay FOREIGN KEY (can_bo_thay_id) REFERENCES can_bo(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lưu theo người tại thời điểm xảy ra, vì phân công có thể đã chuyển sang người khác (BR-18, BR-19).
CREATE TABLE IF NOT EXISTS su_kien_coi_thi (
  id CHAR(36) NOT NULL PRIMARY KEY,
  can_bo_id CHAR(36) NOT NULL,
  phan_cong_id CHAR(36) NOT NULL,
  dot_thi_id CHAR(36) NULL,
  ngay_thi DATE NOT NULL,
  ca_thi_ma VARCHAR(20) NOT NULL,
  loai VARCHAR(20) NOT NULL,
  so_phut_tre SMALLINT NULL,
  luc_gap TINYINT(1) NOT NULL DEFAULT 0,
  ly_do_chinh_dang TINYINT(1) NOT NULL DEFAULT 0,
  ghi_chu TEXT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY k_sk_cb (can_bo_id, dot_thi_id, loai),
  KEY k_sk_pc (phan_cong_id, can_bo_id),
  CONSTRAINT fk_sk_cb FOREIGN KEY (can_bo_id) REFERENCES can_bo(id),
  CONSTRAINT fk_sk_pc FOREIGN KEY (phan_cong_id) REFERENCES ca_thi_phan_cong(id),
  CONSTRAINT fk_sk_dot FOREIGN KEY (dot_thi_id) REFERENCES dot_thi(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nguong_canh_bao (
  id CHAR(36) NOT NULL PRIMARY KEY,
  ma VARCHAR(50) NOT NULL UNIQUE,
  gia_tri DECIMAL(8,2) NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ý kiến admin đã ẩn; hiện lại khi số lần vi phạm tăng thêm.
CREATE TABLE IF NOT EXISTS y_kien_da_an (
  can_bo_id CHAR(36) NOT NULL,
  ma VARCHAR(20) NOT NULL,
  so_lan INT NOT NULL,
  ly_do TEXT NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (can_bo_id, ma),
  CONSTRAINT fk_yk_cb FOREIGN KEY (can_bo_id) REFERENCES can_bo(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Để trống nghĩa là chưa áp dụng quy định giờ gửi tin hủy (BR-20). Thứ: 1 là thứ Hai, 7 là Chủ nhật.
CREATE TABLE IF NOT EXISTS khung_gio_hanh_chinh (
  id CHAR(36) NOT NULL PRIMARY KEY,
  thu_trong_tuan SMALLINT NOT NULL,
  gio_bat_dau TIME NOT NULL,
  gio_ket_thuc TIME NOT NULL,
  CONSTRAINT ck_hc_gio CHECK (gio_ket_thuc > gio_bat_dau)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ngay_nghi (
  id CHAR(36) NOT NULL PRIMARY KEY,
  ngay DATE NOT NULL UNIQUE,
  ten VARCHAR(150) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ghi_chu_hanh_chinh (
  id CHAR(36) NOT NULL PRIMARY KEY,
  inbox_id CHAR(36) NULL,
  tieu_de VARCHAR(200) NOT NULL,
  noi_dung_chi_tiet TEXT NULL,
  can_bo_lien_quan_id CHAR(36) NULL,
  ngay_thuc_hien DATE NOT NULL,
  gio_bat_dau TIME NULL,
  gio_ket_thuc TIME NULL,
  han_chot_hoan_thanh DATETIME NULL,
  nhom_cong_viec VARCHAR(50) NOT NULL,
  trang_thai_thong_tin VARCHAR(30) NOT NULL DEFAULT 'DA_XAC_MINH',
  trang_thai_cong_viec VARCHAR(30) NOT NULL,
  ket_qua_xu_ly TEXT NULL,
  ngay_hoan_thanh_thuc_te DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY k_gc_ngay (ngay_thuc_hien),
  KEY k_gc_viec (trang_thai_cong_viec, han_chot_hoan_thanh),
  CONSTRAINT fk_gc_inbox FOREIGN KEY (inbox_id) REFERENCES tin_nhan_inbox(id),
  CONSTRAINT fk_gc_cb FOREIGN KEY (can_bo_lien_quan_id) REFERENCES can_bo(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- can_bo_cu_id: người bị thay ra trong lần sửa này, để dòng thời gian của họ vẫn hiện ca đó.
CREATE TABLE IF NOT EXISTS audit_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  bang_ap_dung VARCHAR(50) NOT NULL,
  ban_ghi_id CHAR(36) NULL,
  hanh_dong VARCHAR(20) NOT NULL,
  du_lieu_cu LONGTEXT NULL,
  du_lieu_moi LONGTEXT NOT NULL,
  ly_do_thay_doi TEXT NOT NULL,
  nguoi_thuc_hien_id CHAR(36) NOT NULL,
  inbox_id CHAR(36) NULL,
  can_bo_cu_id CHAR(36) NULL,
  thoi_diem_sua DATETIME NOT NULL,
  KEY k_log_ban_ghi (ban_ghi_id, id),
  KEY k_log_cb (can_bo_cu_id),
  CONSTRAINT fk_log_nguoi FOREIGN KEY (nguoi_thuc_hien_id) REFERENCES nguoi_dung(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Trang thông báo của admin (BR-24). da_xem_luc trống: còn nằm chờ.
CREATE TABLE IF NOT EXISTS thong_bao (
  id CHAR(36) NOT NULL PRIMARY KEY,
  loai VARCHAR(20) NOT NULL,
  noi_dung TEXT NOT NULL,
  inbox_id CHAR(36) NULL,
  tai_khoan_id CHAR(36) NULL,
  thu_id CHAR(36) NULL,
  da_xem_luc DATETIME NULL,
  da_xem_boi_id CHAR(36) NULL,
  created_at DATETIME NOT NULL,
  KEY k_tb (da_xem_luc, created_at),
  KEY k_tb_inbox (inbox_id),
  KEY k_tb_tk (tai_khoan_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Thư báo kết quả cho cán bộ. Thư chứa mã xác nhận không đi qua bảng này.
CREATE TABLE IF NOT EXISTS thu_cho_gui (
  id CHAR(36) NOT NULL PRIMARY KEY,
  thong_bao_id CHAR(36) NULL,
  den VARCHAR(150) NOT NULL,
  tieu_de VARCHAR(200) NOT NULL,
  noi_dung TEXT NOT NULL,
  trang_thai VARCHAR(20) NOT NULL,
  so_lan SMALLINT NOT NULL DEFAULT 0,
  loi VARCHAR(200) NULL,
  thu_lai_luc DATETIME NOT NULL,
  gui_luc DATETIME NULL,
  created_at DATETIME NOT NULL,
  KEY k_thu (trang_thai, thu_lai_luc),
  KEY k_thu_tb (thong_bao_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ai làm gì, lúc nào, bằng trình duyệt nào. Chỉ thêm, không sửa, không xóa. Không chứa nội dung gửi lên.
CREATE TABLE IF NOT EXISTS nhat_ky_thao_tac (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  luc DATETIME NOT NULL,
  nguoi_dung_id CHAR(36) NULL,
  ten VARCHAR(150) NULL,
  hanh_dong VARCHAR(200) NOT NULL,
  doi_tuong VARCHAR(300) NULL,
  ket_qua VARCHAR(50) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  trinh_duyet VARCHAR(300) NOT NULL,
  KEY k_nk_luc (luc),
  KEY k_nk_ip (ip, hanh_dong, luc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
