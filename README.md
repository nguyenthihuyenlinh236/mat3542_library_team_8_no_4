# mat3542_library_team_8_no_4

Đồ án No4 — Quản lý thư viện. PHP Model–Controller, Vue và MySQL theo [phân công](docs/assigne_list.md), [đặc tả](docs/No4_quan_ly_thu_vien.md) và [architecture](docs/design/ARCHITECTURE.md). Giữ nguyên tài liệu giảng viên.

## Cài và chạy

Xem [hướng dẫn runtime WEB-003](docs/RUNTIME.md): nguồn tải chính thức, kiểm tra checksum, cài user-local không ghi đè môi trường đang dùng, cấu hình PHP/MySQL và các lệnh kiểm tra. Mẫu cấu hình không chứa secret nằm trong `runtime/`.

Từ root repo, dùng một subshell để chọn runtime đã cài, không đổi cấu hình shell lâu dài:

```bash
(
  . runtime/env.sh.example
  php -v
  php -m
  php -c runtime/php.ini final-api/tests/registration_password.php
  node -v
  npm -v
)
```

Nhánh `dev` hiện đã có schema/seed (#4), PHP foundation (#5) và Vue foundation (#6). Điều này chưa đồng nghĩa các luồng nghiệp vụ đã nghiệm thu end-to-end. Workflow CI ở [.github/workflows/ci.yml](.github/workflows/ci.yml) chạy PHP lint, Node 26 `npm ci`/test/build, rồi nạp schema và seed vào MySQL 8.4 dùng riêng cho job; smoke/model dùng tài khoản chỉ đọc, HTTP auth dùng tài khoản test chỉ được cập nhật `users.last_login`. Xem [hướng dẫn runtime và CI](docs/RUNTIME.md).

## Phiên bản và xác minh thực tế — môi trường Codex

Kiểm kê ngày 14/12/2026, baseline `dev` `aa48558c03545f2ed0840ddfa78cafb52370fcdd`. Đây **không phải xác nhận máy A/B/C**. Runtime user-local chỉ có hiệu lực khi chọn PATH theo hướng dẫn; Node mặc định ban đầu vẫn giữ nguyên.

| Thành phần | Yêu cầu repo | Môi trường được chọn cho #3 |
|---|---|---|
| OS | Không ấn định OS | Ubuntu 26.04.1 LTS, WSL2 Linux x86_64 |
| PHP | 8.6.x, mốc 8.6.0 | PHP CLI 8.6.0 build từ source upstream, prefix riêng |
| PHP extensions | pdo_mysql, mbstring, fileinfo, openssl, Argon2id | Build vào binary; thêm session/filter/ctype/tokenizer/mysqlnd cho CLI |
| Node | 26.x LTS, mốc 26.14.0 | v26.14.0 LTS Lithium; mặc định trước đó v24.15.0 không bị thay |
| npm | Đi kèm Node | 11.21.3 trong bản Node được chọn; mặc định trước đó 11.12.1 |
| Vue | 3.5.x, mốc 3.5.47 | Registry có 3.5.47; chưa cài/xác minh trong dự án, phụ thuộc #6 |
| MySQL | Đề xuất 8.4 LTS | Client và `SELECT VERSION()` báo 8.4.13 (archive upstream 8.4.13.1), sandbox socket-only, không schema/seed app |

Các lệnh nghiệm thu runtime: `php -v`, `php -m`, kiểm tra extension/timezone bằng PHP, `node -v`, `npm -v`, `mysql --version`, SQL `SELECT VERSION(), @@time_zone, @@skip_networking; SELECT 1` và PDO `SELECT 1` qua socket riêng. Không đồng nhất smoke server/PDO với nghiệm thu chức năng hay quyền DB ứng dụng.

## Phần còn phải xác minh

- Linh, Chung và Đức: **chưa có xác nhận runtime trên máy từng người**. Mỗi người chạy checklist trong hướng dẫn, cung cấp phiên bản/kết quả thật hoặc blocker, không gửi mật khẩu/log chứa secret.
- CI #8 được thiết lập trong workflow; kết quả GitHub Actions chỉ được xem là đạt sau khi workflow thực sự chạy. Workflow xanh không thay nghiệm thu nghiệp vụ Vue → PHP → MySQL.
- Đức review phần của Chung; Linh cấp phép merge, kiểm chứng sau merge trước DONE. Không tự merge/approve/đóng issue/đổi project status.

Không commit secret, dữ liệu DB, binaries, toolchain hoặc log.
