# Quản lý ca thi

Trang web cho Phòng Khảo thí và Đảm bảo chất lượng, Trường Đại học Khoa học Tự nhiên, ĐHQG-HCM: nhập lịch thi từ Excel, phân công người coi thi, xử lý hủy và đổi ca, gợi ý người thay, thống kê.
Đang là **bản chạy thử nghiệm**.

- `/nhan-kt/`: trang quản lý
- `/nhan-kt/can-bo`: trang cán bộ coi thi, vào bằng email trường và mã 4 số gửi qua thư (không có mật khẩu)

PHP 8.2 trở lên và MySQL/MariaDB, không dùng framework. Repo công khai: không đưa file Excel thật, dữ liệu cán bộ hay mật khẩu vào đây.

## Cấu trúc

| Thư mục | Nội dung |
|---|---|
| `index.php` | Điểm vào duy nhất, bảng địa chỉ API và phân quyền |
| `app/` | Nghiệp vụ, mỗi file một phần |
| `assets/` | Giao diện: `app.js` quản lý, `can-bo.js` cán bộ, `chung.js` dùng chung |
| `huong-dan/` | Trang hướng dẫn cho quản lý, chỉ mở được sau khi đăng nhập |
| `sql/schema.sql` | Các bảng |
| `bin/` | Lệnh cài đặt, tạo liên kết đặt mật khẩu, sao lưu, gửi thư |
| `tests/` | Kiểm thử và dữ liệu mẫu (dữ liệu bịa) |

## Cấu hình

Tạo `private/nhan-kt/config.php` **ngoài thư mục web**, cùng cấp với `public_html` (hoặc chỉ đường dẫn bằng biến môi trường `NHANKT_CONFIG`):

```php
<?php return [
    'csdl' => ['host' => '127.0.0.1', 'port' => 3306, 'ten' => '...', 'nguoi_dung' => '...', 'mat_khau' => '...'],
    'duong_dan' => '/nhan-kt',                       // trang con, đổi được
    'ten_mien' => 'https://hopviec.diemdanhsv.com',
    'don_vi' => 'Phòng Khảo thí và Đảm bảo chất lượng, Trường Đại học Khoa học Tự nhiên, ĐHQG-HCM',
    'duoi_email' => 'hcmus.edu.vn',                  // đuôi email vào được trang cán bộ
    'ban_thu' => true,                               // false khi chạy chính thức
    'thu' => ['hop_thu' => 'id hộp thư', 'khoa' => 'khóa API', 'ten' => 'Lịch coi thi', 'dia_chi' => 'địa chỉ gửi'],
];
```

Thư gửi qua Hostinger Mail API, hạn mức 100 thư mỗi 24 giờ (đổi bằng khóa `gioi_han` trong `thu`). Chưa có `thu` thì thư nằm chờ, các phần khác vẫn chạy.

## Cài đặt

```
composer install --no-dev
php bin/cai-dat.php                    # tạo bảng, chạy lại được
php bin/lien-ket-mat-khau.php quanly "Họ tên" https://hopviec.diemdanhsv.com   # liên kết một lần để quản lý đặt mật khẩu
```

Lịch chạy tự động: `bin/sao-luu.php` mỗi đêm, `bin/gui-thu.php` mỗi 5 phút.

Chuyển máy chủ: chép mã nguồn, tạo cấu hình mới, chạy `bin/cai-dat.php`, chép thư mục `sao-luu` cạnh file cấu hình rồi phục hồi ở mục Thiết lập. Nếu máy chủ mới không dùng thư Hostinger thì sửa hàm gửi trong `app/thu.php`.

## Đăng ký coi thi

Quản lý khai phòng của từng ca và số cán bộ mỗi phòng (1 đến 3) ở mục Lịch thi. Phòng đã khai số người hiện ô trống trên trang cán bộ. Lần đầu bấm ô trống, cán bộ điền mã cán bộ, họ tên, số điện thoại; khớp danh mục (kể cả số điện thoại) thì được nhận diện ngay; danh mục chưa có số điện thoại thì email chỉ được gắn khi quản lý duyệt ca; còn vướng thì quản lý xác nhận ở mục Tài khoản cán bộ. Mọi đăng ký đều chờ quản lý duyệt ở mục Thông báo.

## Cập nhật bản đang chạy

Kéo mã mới rồi chạy lại `php bin/cai-dat.php`: lệnh này tạo bảng và thêm cột còn thiếu, không đụng dữ liệu đã có.

## Chạy tại chỗ

Cần một CSDL riêng có tên bắt đầu bằng `kt`, `thu` hoặc `test`. Các lệnh trong `tests/` **xóa sạch CSDL này**. Thêm `'kiem_thu' => true` vào cấu hình: thư được ghi ra file `thu-thu.jsonl` thay vì gửi đi.

```
export NHANKT_CONFIG=/duong/dan/config.php
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8088 tests/router.php
php tests/du-lieu-mau.php              # dữ liệu bịa; tài khoản ghi ở đầu file
php tests/may-chu.php && php tests/trang-can-bo.php
```
