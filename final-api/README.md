# Chạy PHP và MySQL trên máy phát triển

Chạy từ **gốc repository**, sau khi [chọn PHP 8.6 và kiểm tra extension](../docs/RUNTIME.md). Giữ terminal này cho PHP. Vue chạy trong terminal khác.

## 1. Khởi tạo DB thử một lần

**Cảnh báo** — [schema.sql](../database/schema.sql) có DROP và [seed.sql](../database/seed.sql) có TRUNCATE. Chỉ dùng MySQL thử riêng. Không chạy trên DB đang dùng. Dùng tài khoản quản trị để tạo DB và cấp quyền, sau đó thoát.

Với MySQL TCP trên Windows hoặc Ubuntu/WSL, chạy lệnh sau và nhập tên quản trị thay cho TEN_QUAN_TRI. Dùng cổng thực tế nếu khác 3306.

```sh
mysql --protocol=TCP --host=127.0.0.1 --port=3306 --user=TEN_QUAN_TRI -p --default-character-set=utf8mb4
```

Riêng sandbox Unix socket của mục 3 trong RUNTIME, dùng m và s ở mục 4. Sandbox riêng này không mở TCP.

```bash
LD_LIBRARY_PATH="$m/local-libs/usr/lib/x86_64-linux-gnu" "$m/bin/mysql" --no-defaults --socket="$s/mysql.sock" -u root --default-character-set=utf8mb4
```

Trong mysql, chạy từng bước. Xác minh đúng server 8.4 thử trước khi tạo DB.

```sql
SELECT VERSION(), @@hostname, @@port, @@time_zone, @@skip_networking;
CREATE DATABASE library_t2 CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
```

**Dừng nếu CREATE DATABASE báo lỗi hoặc tên đã tồn tại.** Đổi sang tên mới và thay đồng bộ trong lệnh SQL lẫn DB_NAME. Chỉ tiếp tục khi DATABASE() đúng và SHOW TABLES trống.

```sql
USE library_t2;
SELECT DATABASE();
SHOW TABLES;
```

Nạp theo thứ tự trong mysql từ gốc repo, dừng ngay khi gặp lỗi.

```sql
source database/schema.sql
source database/seed.sql
SHOW TABLES;
SELECT (SELECT COUNT(*) FROM admins) AS admins, (SELECT COUNT(*) FROM users) AS users,
       (SELECT COUNT(*) FROM categories) AS categories, (SELECT COUNT(*) FROM books) AS books,
       (SELECT COUNT(*) FROM loan_rules) AS rules, (SELECT COUNT(*) FROM book_transactions) AS loans;
```

Mốc 8891860 và 7815bbb có 6 bảng, số dòng tương ứng 3, 7, 6, 8, 2, 10. Chỉ nhập seed một lần trên DB vừa tạo.

## 2. Cấp quyền ứng dụng G1

Ví dụ TCP local. Với socket, thay **tất cả** `'127.0.0.1'` trong phần cấp quyền bằng `'localhost'`. Tạo tài khoản mới. Nếu trùng tên, dừng và đổi tên đồng bộ với DB_USER. MySQL hiển thị mật khẩu sinh ngẫu nhiên một lần. Lưu kín vào trình quản lý mật khẩu, không chụp màn hình hoặc ghi log.

```sql
CREATE USER 'library_t2_app'@'127.0.0.1' IDENTIFIED BY RANDOM PASSWORD;
```

Sau khi tạo thành công, cấp quyền cho đúng DB thử.

```sql
GRANT SELECT ON library_t2.admins TO 'library_t2_app'@'127.0.0.1';
GRANT SELECT, UPDATE(last_login) ON library_t2.users TO 'library_t2_app'@'127.0.0.1';
GRANT SELECT, INSERT, DELETE ON library_t2.categories TO 'library_t2_app'@'127.0.0.1';
GRANT SELECT ON library_t2.books TO 'library_t2_app'@'127.0.0.1';
GRANT SELECT ON library_t2.book_transactions TO 'library_t2_app'@'127.0.0.1';
SHOW GRANTS FOR 'library_t2_app'@'127.0.0.1';
exit
```

Không chạy PHP bằng root. [Auth](app/model/auth.php) chỉ ghi users.last_login. [Thể loại](app/model/categories.php) đọc categories và books, thêm và xóa trên categories. [Lịch sử](app/model/ledger_history.php) đọc book_transactions, books, users và categories. Chỉ cấp INSERT trên categories cho No3. Nếu tài khoản đã có quyền G1 cũ, chạy riêng lệnh GRANT cho categories ở trên rồi kiểm tra SHOW GRANTS. Không cấp DDL hoặc quyền toàn schema. Quyền này chỉ dành cho demo T2.

### Quyền ngoài T2 trên dev 53abfab

Không chạy cả nhóm lệnh sau cho demo T2. Nếu thử riêng một thao tác trên DB dùng một lần, quản trị viên chỉ cấp phần tương ứng ngoài quyền G1. Dùng đúng account và host ở trên, kiểm tra SHOW GRANTS, thu hồi phần bổ sung sau test. Tránh chạy đồng thời các test làm thay đổi cùng bộ seed.

| Thao tác | Quyền tăng thêm |
|---|---|
| [No8](app/model/users.php) danh sách, lọc | Không cần thêm |
| Khóa và mở khóa | `GRANT UPDATE(status) ON library_t2.users TO 'library_t2_app'@'127.0.0.1';` |
| Xóa có điều kiện | `DELETE` trên users. Giữ SELECT trên book_transactions để chặn bạn đọc có lịch sử. Chỉ thử trên DB riêng và thư mục avatar thử có quyền ghi. |
| [Quên mật khẩu](app/model/forgot.php) | `UPDATE(reset_requested, reset_requested_at)` trên users |
| Admin reset | `UPDATE(password, reset_requested, reset_requested_at)` trên users. Cần [Composer](../docs/RUNTIME.md) và [SMTP](../docs/SMTP.md). Không dùng hộp thư cá nhân khi chưa được phép. |

No9 thêm INSERT trên users. No14/15 cần INSERT, DELETE (thay pending quá hạn) và UPDATE(status, activation_token, token_expired) trên users. Xem [URL công khai và SMTP](../docs/WEB-014.md). Tách tài khoản theo phạm vi thử. T2 không cấp UPDATE categories của No4 hoặc quyền ghi sách, phiếu của các màn sau.

**Đọc có khóa.** MySQL 8.4 yêu cầu SELECT và ít nhất một trong UPDATE, DELETE hoặc LOCK TABLES để dùng SELECT … FOR UPDATE. Trên DB thử 8.4.13, quyền UPDATE(last_login) sẵn có đủ cho câu khóa users của No8. Kiểm tra khóa bằng phiên ứng dụng trong transaction ngắn.

```sql
START TRANSACTION;
SELECT id FROM users WHERE id = 1 FOR UPDATE;
ROLLBACK;
```

[No11](app/model/lend.php) khóa thêm books. SELECT đơn thuần trên books trả 1142. Đối chứng trên sandbox, cấp tạm `UPDATE(quantity)` trên books cho phép khóa rồi đã thu hồi. Quyền đó cũng cho phép sửa số lượng. Không thêm mặc định vào T2. No11 còn đọc loan_rules và ghi INSERT vào book_transactions. Cần duyệt quyền riêng trước triển khai. Sau #67, xem [lend_http.php](tests/lend_http.php) để đặt WEB026_TEST_DSN và tài khoản thử đúng DB riêng. Đây là kiểm thử ngoài T2.

## 3. Cấu hình môi trường cho tiến trình PHP

Khai báo từng origin Vue đúng scheme, host và cổng trong CORS_ALLOWED_ORIGINS, không dùng wildcard. [Client](../final-frontend/src/services/api.js) gửi cookie với credentials include và X-CSRF-Token từ phiên cho thao tác cần CSRF. Với HTTPS kể cả kết thúc TLS tại proxy, đặt `session.cookie_secure=1` trong ini của API. [Auth](app/common/auth.php) giữ cờ này hoặc bật khi nhận HTTPS trực tiếp, bỏ qua forwarded headers. HTTP local dùng Secure tắt. Giữ HttpOnly, SameSite=Lax và Path=/.

Các biến DB và SMTP chỉ đặt cho backend. Không commit mật khẩu hoặc đưa chúng vào biến VITE_*.

[db.php](app/common/db.php) đọc getenv(). [.env.example](.env.example) chỉ mô tả tên biến. PHP không tự nạp file này. Dùng terminal riêng, không bật ghi phiên hoặc shell tracing. Mật khẩu DB khác mật khẩu demo.

**PowerShell trên Windows**

```powershell
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '3306'
$env:DB_NAME = 'library_t2'
$env:DB_USER = 'library_t2_app'
$env:DB_TIMEZONE = '+07:00'
$env:CORS_ALLOWED_ORIGINS = 'http://localhost:5173,http://127.0.0.1:5173'
$secret = Read-Host 'DB password' -AsSecureString
$env:DB_PASSWORD = [System.Net.NetworkCredential]::new('', $secret).Password
Remove-Variable secret
```

**Bash trên Ubuntu/WSL**

```bash
export DB_HOST=127.0.0.1 DB_PORT=3306 DB_NAME=library_t2 DB_USER=library_t2_app
export DB_TIMEZONE='+07:00'
export CORS_ALLOWED_ORIGINS='http://localhost:5173,http://127.0.0.1:5173'
read -rs -p 'DB password: ' DB_PASSWORD
echo
export DB_PASSWORD
```

Nếu dùng sandbox socket, sau khối Bash đặt `export DB_HOST=localhost`. Thêm `-d "pdo_mysql.default_socket=$s/mysql.sock"` ngay sau `php` trong **cả hai** lệnh kiểm tra PDO và chạy server. Không đổi hostname web vì lựa chọn kết nối DB.

## 4. Xác nhận PDO trước khi mở Vue

Lệnh sau dùng cùng hàm db() với Auth. Chạy trong terminal đã đặt biến, từ gốc repo. Dùng Bash hoặc PowerShell 7.3+ ở chế độ truyền đối số chuẩn.

```sh
php -r 'require "final-api/app/common/db.php"; print_r(db()->query("SELECT DATABASE(), VERSION(), @@session.time_zone, (SELECT COUNT(*) FROM admins), (SELECT COUNT(*) FROM users)")->fetch());'
```

Với Windows PowerShell 5.1, chuyển mã qua stdin để giữ dấu nháy.

```powershell
'<?php require "final-api/app/common/db.php"; print_r(db()->query("SELECT DATABASE(), VERSION(), @@session.time_zone, (SELECT COUNT(*) FROM admins), (SELECT COUNT(*) FROM users)")->fetch());' | php
```

Kết quả mong đợi là library_t2, MySQL 8.4.x, +07:00, 3 admin và 7 user. Khi đó mới chạy server local.

```sh
php -S 127.0.0.1:8000 -t final-api
```

Mở [session guest](http://127.0.0.1:8000/app/controller/auth.php?action=session) trong cửa sổ riêng tư. Mong đợi HTTP 200 và data.role bằng guest. Guest chưa cần truy vấn DB nên vẫn phải kiểm tra PDO riêng. Sau đó [chạy frontend](../README.md). Không mở port PHP ra mạng ngoài.

Dừng bằng Ctrl+C và đóng terminal hoặc xóa DB_PASSWORD bằng `unset DB_PASSWORD` (Bash) hay `Remove-Item Env:DB_PASSWORD` (PowerShell).

## 5. Khoanh vùng lỗi

| Hiện tượng | Kiểm tra |
|---|---|
| HTTP 500 | Xem stderr hoặc error_log cục bộ. Chạy lại PDO trong chính terminal PHP. Kiểm tra DB_NAME, DB_USER, DB_PORT hợp lệ, session.save_path ghi được và không dùng wildcard CORS. Không công khai log, DSN, cookie hoặc token. |
| could not find driver, thiếu mb_strlen | Xem php --ini, php -m và đúng PHP 8.6 CLI. Bật pdo_mysql, mbstring trong ini thực tế. Bỏ cấu hình mẫu ghi đè rồi khởi động lại server. |
| Access denied (1045) | Đối chiếu tài khoản, host TCP/socket, cổng và mật khẩu DB. Nhập lại bằng prompt kín và khởi động lại PHP. Không chuyển sang root. |
| PDO đọc được nhưng User login lỗi 500 | Kiểm tra SHOW GRANTS của tài khoản ứng dụng, nhất là UPDATE(last_login). Sai mật khẩu đăng nhập giao diện thường trả 401. |
| Connection refused hoặc No such file | Kiểm tra dịch vụ, port hoặc socket thật. Trên Unix, localhost có thể chọn socket khác TCP 127.0.0.1. |
| Quay lại Login hoặc lỗi CORS | Dùng cùng hostname và giao thức cho Vue/API, đúng origin cổng 5173. Để trống VITE_API_BASE_URL hoặc dùng http://127.0.0.1:8000/app/controller/ với Vue trên 127.0.0.1. Khởi động lại Vite sau khi đổi. |

## 6. Categories — WEB-016

Mọi request tới `app/controller/categories.php` cần `require_admin()`. Mọi POST (validate, create, delete) còn yêu cầu `require_csrf()`. Giữ nguyên kiểm tra này khi demo.

- `GET categories.php?q=...&page=1&per_page=10`: code/name substring search,
  literal `%`/`_`, descending ID, `data.items` with
  `id,code,name,sort_order,book_count` and the starter `data.pagination`.
  Default page size is 10, allowed values are 10 and 20.
- `POST categories.php?action=delete` with JSON `{ "id": 123 }`: 200 when
  deleted, 404 if missing, 409 with “Thể loại đang có sách, không thể xóa.”
  if the books FK restricts deletion. The database enforces the check
  atomically, including concurrent book creation.

Model integration checks use a disposable MySQL database with the six-table
schema already imported. Set `WEB016_TEST_DSN`, `WEB016_TEST_USER`, and
`WEB016_TEST_PASSWORD` outside source, then run:

```sh
php -c runtime/php.ini final-api/tests/categories.php
```

Run from the repository root. The test adds its own fixtures in a transaction
and rolls them back; it does not import/drop a schema or prove protected
HTTP/UI integration. Never point it at a database used by the team.

Riêng tài khoản model thử nghiệm cần SELECT, INSERT, DELETE trên categories và SELECT, INSERT trên books. Dùng DSN dạng `mysql:host=127.0.0.1;port=3306;dbname=library_t2;charset=utf8mb4` hoặc `mysql:unix_socket=/duong/dan/mysql.sock;dbname=library_t2;charset=utf8mb4`. Chỉ dùng php.ini mẫu nếu đủ extension. Chạy trên DB dùng một lần vì rollback vẫn có thể làm tăng AUTO_INCREMENT.

## 7. Lịch sử mượn — WEB-024

Đăng nhập Admin rồi mở `/admin/ledger-history`. [Controller](app/controller/ledger_history.php) chỉ cho Admin đọc. Guest nhận 401, User nhận 403. Thử lọc Physics, mở chi tiết, quay lại và chuyển nhóm bạn đọc. Kiểm tra request GET tới `ledger_history.php` và đối chiếu [kịch bản T2](../docs/T2.md). Nếu 500 sau khi nâng từ bản chỉ có Auth, kiểm tra lại SHOW GRANTS ở mục 2.

## 8. Create category — WEB-017

- `POST categories.php?action=validate`, JSON `{code,name,sort_order}`:
  validates and checks code/name uniqueness, returning 200 with normalized
  fields in `data` without inserting a row.
- `POST categories.php?action=create`, same JSON: repeats validation and
  uniqueness checks, inserts once and returns 201 with `data.id` and the
  normalized fields. There is no automatic write retry.
- Field errors return 422. A duplicate that wins the race after the final
  precheck is caught by MySQL UNIQUE and returned as 409 with the relevant
  `errors.code` or `errors.name`. Other database errors are not swallowed.
- `category_validation.php` exposes `validate_category_fields(array)` for
  both create and edit: uppercase ASCII letters/digits, max 10;
  name max 50 Unicode characters; integer order 0–999. It returns normalized
  fields or throws an ApiException with field errors; it never writes.

For independent validation/create model checks on a disposable schema, set
`WEB017_TEST_DSN`, `WEB017_TEST_USER`, `WEB017_TEST_PASSWORD` outside source:

```sh
php -c runtime/php.ini final-api/tests/category_create.php
```

These transaction/rollback tests do not prove Admin/CSRF or protected HTTP/UI.


## Edit category — WEB-018

- `GET categories.php?id=123`: returns `id,code,name,sort_order`, or 404 for a missing row.
- `POST categories.php?action=validate` with `{id,code,name,sort_order}`:
  checks the selected row and returns normalized fields without writing. The
  duplicate check ignores only that row; validation without `id` remains the
  create flow.
- `POST categories.php?action=update` with the same fields: validates again,
  updates by ID, and returns 200 with the ID and normalized fields, even if
  unchanged. Invalid IDs return 422; missing or deleted rows return 404.
  Duplicate fields return 422, or 409 if MySQL UNIQUE detects a concurrent write.
- The endpoint requires Admin; POST actions also require CSRF. The application
  database account needs UPDATE on `categories(code,name,sort_order)` in addition
  to its existing privileges.
