# WEB-010 · Gửi thư qua SMTP

[Helper](../final-api/app/common/mail.php) chỉ gửi một thư văn bản UTF-8 đến một địa chỉ. Chỉ gọi từ mã PHP phía server. Không tạo endpoint nhận tùy ý địa chỉ, tiêu đề hay nội dung từ trình duyệt.

## Cài đặt

Chọn PHP CLI 8.6.x có OpenSSL, mbstring, ctype, filter, hash và bộ CA tin cậy. Dùng [Composer 2](https://getcomposer.org/download/) với PHP có Phar. Từ gốc repo chạy:

```sh
cd final-api
php -v
php --ini
composer install --no-dev --prefer-dist --no-interaction
composer check-platform-reqs --no-dev
cd ..
```

Composer đọc [lockfile](../final-api/composer.lock). Giữ vendor/ ngoài Git. Nếu Composer và PHP server dùng hai binary hoặc php.ini khác nhau, kiểm tra `php -m` cho cả hai. Không bỏ kiểm tra platform. Máy chủ triển khai phải chặn truy cập HTTP tới vendor/, composer.* và file cấu hình.

## Cấu hình tiến trình PHP

Dùng trình quản lý bí mật hoặc biến môi trường riêng của tiến trình trước khi khởi động PHP. [.env.example](../final-api/.env.example) chỉ liệt kê tên biến. PHP không tự đọc file này. Không dùng biến VITE_*, không ghi vào mã, lịch sử lệnh, log hay PR.

| Biến bắt buộc | Giá trị |
|---|---|
| SMTP_HOST | Một hostname DNS hoặc IPv4 khớp chứng chỉ, không kèm giao thức hay cổng |
| SMTP_PORT | Số nguyên 1–65535 theo nhà cung cấp |
| SMTP_ENCRYPTION | `starttls` để nâng cấp lên TLS, thường 587, hoặc `smtps` để TLS ngay khi kết nối, thường 465 |
| SMTP_USERNAME, SMTP_PASSWORD | Tài khoản SMTP được cấp và mật khẩu ứng dụng của nhà cung cấp hỗ trợ SMTP AUTH |
| SMTP_FROM | Một địa chỉ gửi được tài khoản đó cho phép, không kèm tên hiển thị |
| SMTP_TIMEOUT | Số giây từ 1 đến 60, gợi ý 10. Giới hạn áp dụng theo thao tác SMTP, không phải thời hạn tổng cho toàn bộ thư |

Nếu lỗi chứng chỉ, kiểm tra tên máy, thời gian hệ thống, chuỗi CA và `openssl.cafile` trong php.ini thật. Không tắt xác minh TLS. SMTP cần kết nối TCP ra đúng host và port. Proxy HTTP hoặc biến bí mật chỉ được thay thế ở HTTPS không cung cấp kết nối SMTP.

## Contract cho caller

Nạp `app/common/mail.php` bằng require_once. Gọi `send_mail(string $recipient, string $subject, string $body): void`. Lấy địa chỉ từ bản ghi nghiệp vụ đã xác minh. Tạo tiêu đề cố định và nội dung đúng [đề No8, No14](No4_quan_ly_thu_vien.md). Không đưa mật khẩu hoặc token vào tiêu đề. Không dùng helper khi người đọc chỉ gửi yêu cầu quên mật khẩu.

- Trả về bình thường khi SMTP xác nhận nhận thư sau DATA. Hộp thư có thể chưa nhận được thư.
- Bắt `MailFailure` trước khi trả JSON. Chỉ dùng mã cố định từ `getMessage()` để ghi sự kiện nội bộ. `mail_invalid_message` là đầu vào sai, `mail_invalid_config` là cấu hình sai, `mail_unavailable` là thiếu dependency và `mail_transport_failed` là chưa xác nhận được gửi thành công. Không ghi exception, stack trace, ErrorInfo, nội dung, thông tin người nhận hoặc transcript. Không trả mã kỹ thuật cho người dùng.
- **#12, No8** — Caller giữ transaction. Sau khi cập nhật hash và cờ, gửi thư rồi mới commit. Nếu gửi lỗi, rollback để giữ mật khẩu cũ và cờ, báo “Không gửi được email, vui lòng thử lại.” Nếu SMTP đã nhận nhưng commit lỗi, cần xử lý thủ công.
- **#14, No14** — Sau INSERT, caller gửi liên kết kích hoạt có hiệu lực 24 giờ. Nếu gửi lỗi, xóa bản ghi vừa tạo theo đề và báo “Không gửi được email kích hoạt, vui lòng thử lại sau.”
- Helper không đụng DB. Không tự retry khi timeout hoặc mất kết nối vì thư có thể đã được nhận trước khi mất phản hồi.

## Kiểm tra

Từ gốc repo chạy `php -l final-api/app/common/mail.php` và `python3 scripts/tests/mail_smtp.py` với Python 3.10+, OpenSSL CLI và PHP trong PATH. [Bài thử](../scripts/tests/mail_smtp.py) chỉ dùng loopback, tạo chứng chỉ và giá trị thử tạm, kiểm tra UTF-8, STARTTLS, SMTPS, cấu hình, injection, lỗi TLS, lỗi AUTH, timeout, từ chối kết nối và từ chối DATA. Không dùng tài khoản ngoài.

Để nghiệm thu gửi thật, cần đủ bảy biến trên, mạng cho phép và hộp thư đã đồng ý nhận thử. Đặt địa chỉ thử vào biến cục bộ `SMTP_TEST_TO` riêng cho lần chạy CLI. Chỉ thực hiện sau khi được phép. Từ gốc repo, ví dụ Bash:

```bash
php -r 'require "final-api/app/common/mail.php"; try { send_mail((string)getenv("SMTP_TEST_TO"), "Thư kiểm tra thư viện", "Kiểm tra tiếng Việt."); echo "SMTP accepted", PHP_EOL; } catch (MailFailure $e) { echo $e->getMessage(), PHP_EOL; exit(1); }'
```

Xác minh tiêu đề và nội dung UTF-8 ở hộp thư đích, kể cả thư rác. Ghi riêng thời điểm, kết quả SMTP và kết quả nhận, không sao chép nội dung hoặc thông tin xác thực. Không dùng mật khẩu mới hay token thật trong thư kiểm tra.
