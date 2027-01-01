# Chạy PHP và MySQL trên máy phát triển

Chạy từ **gốc repository**, sau khi [chọn PHP 8.6 và kiểm tra extension](../docs/RUNTIME.md). Giữ terminal này cho PHP. Vue chạy trong terminal khác.

**Chọn phạm vi trước khi tạo DB.** Mục 1–2 mặc định cho T2. Với T4, đọc mục 2.1 trước để dùng DB và tài khoản riêng.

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

## 2.1. T4 tích lũy · tài khoản ứng dụng riêng

Dùng cấu hình này cho các luồng đã tích hợp ở dev `c5e7d32`, kể cả T2. Nếu chỉ demo T2, giữ nguyên mục 2. Không cộng dồn hai bộ quyền hoặc dùng tài khoản fixture của các bài test.

1. Quản trị viên thực hiện mục 1 trên **DB thử mới**, thay mọi `library_t2` ở mục đó bằng `library_t4`. Kiểm tra đúng sáu bảng sau khi nhập schema và seed. Không chạy lại lệnh nhập trên DB có dữ liệu.
2. Bỏ qua mục 2. Trong mysql của quản trị viên, chạy lệnh dưới cho TCP loopback. Nếu dùng Unix socket, đổi toàn bộ host của tài khoản trong mục này thành `localhost` và dùng cấu hình socket ở mục 3. Dừng nếu tài khoản đã tồn tại. GRANT không thu hồi quyền cũ hoặc quyền qua role.
3. Lưu mật khẩu MySQL sinh ra trong kho bí mật trước khi tiếp tục. Không ghi kết quả CREATE USER vào log, ảnh hoặc PR.

```sql
CREATE USER 'library_t4_app'@'127.0.0.1' IDENTIFIED BY RANDOM PASSWORD;
```

Sau khi tạo thành công, cấp quyền theo cột. DELETE áp dụng cho cả bảng, nên điều kiện xóa và quyền Admin vẫn phải kiểm tra tại API.

```sql
GRANT SELECT (id, login_id, password, actived_flag)
  ON library_t4.admins TO 'library_t4_app'@'127.0.0.1';

GRANT SELECT (id, name, email, user_code, type, password, avatar, description,
              status, activation_token, token_expired, reset_requested, created),
      INSERT (name, email, user_code, type, password, avatar, description, status,
              activation_token, token_expired, reset_requested, reset_requested_at),
      UPDATE (last_login, status, password, reset_requested, reset_requested_at,
              activation_token, token_expired), DELETE
  ON library_t4.users TO 'library_t4_app'@'127.0.0.1';

GRANT SELECT (id, code, name, sort_order), INSERT (code, name, sort_order),
      UPDATE (code, name, sort_order), DELETE
  ON library_t4.categories TO 'library_t4_app'@'127.0.0.1';

GRANT SELECT (id, category_id, isbn, name, author, publisher, publish_year,
              shelf, quantity, cover, description),
      INSERT (category_id, isbn, name, author, publisher, publish_year,
              shelf, quantity, cover, description),
      UPDATE (category_id, isbn, name, author, publisher, publish_year,
              shelf, quantity, cover, description), DELETE
  ON library_t4.books TO 'library_t4_app'@'127.0.0.1';

GRANT SELECT (user_type, max_books, loan_days, renew_days, max_renew)
  ON library_t4.loan_rules TO 'library_t4_app'@'127.0.0.1';

GRANT SELECT (id, book_id, user_id, borrowed_date, return_plan_date,
              return_actual_date, renew_count, description),
      INSERT (book_id, user_id, borrowed_date, return_plan_date,
              return_actual_date, renew_count, lend_admin_id, description),
      UPDATE (return_plan_date, renew_count, return_actual_date, return_admin_id)
  ON library_t4.book_transactions TO 'library_t4_app'@'127.0.0.1';

SHOW GRANTS FOR 'library_t4_app'@'127.0.0.1';
exit
```

### Đối chiếu câu lệnh và quyền

| Bảng | Truy vấn của ứng dụng |
|---|---|
| admins | [Auth](app/model/auth.php) tra login, hash và cờ hoạt động, kiểm tra lại phiên theo ID. Chỉ đọc. |
| users | Auth ghi last_login. [Quên mật khẩu](app/model/forgot.php) ghi cờ và thời điểm. [No8](app/model/users.php) tìm, khóa/mở, xóa khi chưa có lịch sử và reset sau yêu cầu. [No9](app/model/reader_create.php) tạo tài khoản active. [No14/15](app/model/registration.php) đọc created, thay pending quá hạn bằng DELETE và INSERT, kích hoạt bằng UPDATE có điều kiện. Không cấp sửa email, tên, mã hoặc loại. |
| categories | [Thể loại](app/model/categories.php) đọc, thêm, sửa code/name/sort_order và xóa khi không còn sách. |
| books | [Kho sách](app/model/books.php) tìm, thêm, sửa cả cover và quantity, xóa nếu chưa có lịch sử. Đọc phiếu mở để kiểm tra tồn. |
| loan_rules | [Quy định](app/common/loan_rule.php) chỉ đọc hạn mức theo loại bạn đọc khi mượn và gia hạn. |
| book_transactions | [Mượn](app/model/lend.php) INSERT phiếu và lend_admin_id. [Sổ mượn](app/model/ledger.php) gia hạn chỉ sửa return_plan_date/renew_count, trả chỉ sửa return_actual_date/return_admin_id. [Lịch sử](app/model/ledger_history.php) đọc và nối sách, thể loại, bạn đọc. Không cấp xóa phiếu hoặc đổi người mượn. |

**Khóa và tồn kho.** MySQL 8.4 yêu cầu SELECT và ít nhất một trong UPDATE, DELETE hoặc LOCK TABLES cho SELECT ... FOR UPDATE. Tài khoản T2 chỉ đọc books nên khóa sách có thể báo 1142. Trên DB thử trước đây, cấp tạm UPDATE(quantity) đã cho phép khóa, sau đó đã thu hồi. T4 có sẵn quyền UPDATE theo cột do nghiệp vụ quản lý kho, bạn đọc và phiếu. Không cần thêm LOCK TABLES. Giữ transaction mượn khóa users rồi books trước khi đếm và ghi phiếu. Sửa sách cũng khóa books, gia hạn khóa phiếu trong truy vấn nối users. Tồn khả dụng bằng quantity trừ số phiếu chưa trả. Mượn, gia hạn và trả không ghi quantity.

### Chọn đúng tài khoản khi chạy

Các bài test tạo fixture cần DB riêng và quyền riêng. Ví dụ [lend_http.php](tests/lend_http.php) yêu cầu WEB026_TEST_DSN trỏ web026_test. Không trỏ bài test đó vào library_t4.

Trong mục 3 thay `DB_NAME` bằng `library_t4` và `DB_USER` bằng `library_t4_app` **trước khi chạy** khối lệnh cho hệ điều hành tương ứng. Nhập mật khẩu vừa tạo khi được hỏi. Với T4, cài [Composer và kiểm tra Argon2id](../docs/RUNTIME.md), cấu hình [SMTP](../docs/SMTP.md), [PUBLIC_API_BASE_URL và PUBLIC_APP_URL](../docs/WEB-014.md) và cho tiến trình PHP ghi vào web/avatar, web/cover. Chỉ gửi thư tới hộp thư được phép.

Từ gốc repo, sau mục 3, dùng chính PHP và ini sẽ chạy API. Chạy lệnh sau bằng Bash hoặc PowerShell 7.3+ để kiểm tra danh tính, quyền thực tế và khóa trước khi mở Vue.

```sh
php -r 'require "final-api/app/common/db.php";
$d = db();
print_r($d->query("SELECT CURRENT_USER(), DATABASE(), @@session.time_zone")->fetch());
print_r($d->query("SHOW GRANTS")->fetchAll(PDO::FETCH_COLUMN));
$d->beginTransaction();
try {
    foreach (["users","books","book_transactions"] as $table) {
        $d->query("SELECT id FROM $table WHERE id = 1 FOR UPDATE")->fetchAll();
    }
} finally { $d->rollBack(); }'
```

Đối chiếu đúng tài khoản và host, DB library_t4, +07:00 và sáu GRANT trên. USAGE không cấp quyền truy cập dữ liệu. Dừng nếu có quyền ghi rộng hơn, quyền DDL, GRANT OPTION hoặc lỗi khóa. Tiếp tục mục 4 với tên DB T4. Nếu thay đổi truy vấn, đối chiếu lại cả cột đọc trong WHERE, JOIN và biểu thức UPDATE trước khi cấp thêm quyền.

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

Kết quả mong đợi ngay sau seed là library_t2 (T2) hoặc library_t4 (T4), MySQL 8.4.x, +07:00, 3 admin và 7 user. Khi đó mới chạy server local.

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
