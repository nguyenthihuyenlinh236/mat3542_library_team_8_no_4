# mat3542_library_team_8_no_4

Đồ án No4 — Quản lý thư viện. PHP Model–Controller, Vue và MySQL theo [phân công](docs/assigne_list.md), [đặc tả](docs/No4_quan_ly_thu_vien.md) và [architecture](docs/design/ARCHITECTURE.md). Giữ nguyên tài liệu giảng viên.

## Chạy từ clone sạch

Tại `dev 53abfab`, schema/seed, PHP và Vue đã tích hợp. Có thể thử đăng nhập, phân quyền, Home, đăng xuất và hai màn hình Admin [tìm/xóa thể loại](http://127.0.0.1:5173/admin/categories) và [lịch sử mượn](http://127.0.0.1:5173/admin/ledger-history). Từ danh sách, Admin mở [đăng ký thể loại](http://127.0.0.1:5173/admin/categories/new) (#48). Cập nhật [quyền INSERT trên categories](final-api/README.md) trước khi lưu. **G1/T2 chưa hoàn tất**. Theo dõi [phân công, checklist và demo 10 phút](docs/T2.md).

**Phạm vi chạy.** T2 gồm No1, No2, No3 và No13. Đọc [kết quả hậu kiểm No13 sau #69](docs/T2.md) trước demo. No8 đã tích hợp qua #60 tại [/admin/users](http://127.0.0.1:5173/admin/users). Khóa, xóa và reset cần quyền riêng theo [hướng dẫn API](final-api/README.md). T2 không cần gửi thư. Để thử reset, cài Composer và cấu hình [SMTP](docs/SMTP.md) cho hộp thư thử được phép. Dev đã có No9 (#63) và No14/15 (#61). Hai luồng tạo bạn đọc cần Argon2id cho mật khẩu vượt 72 byte. Xem [cấu hình đăng ký](docs/WEB-014.md). Release #59 được theo dõi riêng.

Dùng PowerShell trên Windows hoặc Bash trên Ubuntu/WSL. Cài Git trước, rồi chạy cả hai terminal trong cùng hệ điều hành. Với WSL, đặt repo trong thư mục home Linux.

```sh
git clone --branch dev https://github.com/nguyenthihuyenlinh236/mat3542_library_team_8_no_4.git
cd mat3542_library_team_8_no_4
git rev-parse HEAD
git status --short
```

Sau khi cài theo [runtime](docs/RUNTIME.md), kiểm tra bản Linux cục bộ trong subshell sau. Trên Windows dùng mục 4 của hướng dẫn với php.ini đã nạp DLL.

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

Các lệnh trên lấy dev hiện hành. Để lặp lại đúng mã ứng dụng của lần hậu kiểm này trên clone sạch, dùng `git switch --detach 53abfab6dadddce87ac5483cc9f9cf750d38f4d7`. Để kiểm tra cả tài liệu #51, dùng SHA của PR được ghi trong [checkpoint](https://github.com/nguyenthihuyenlinh236/mat3542_library_team_8_no_4/pull/51). Ghi lại HEAD sau khi chọn phiên bản.

1. [Chọn và kiểm tra runtime](docs/RUNTIME.md) PHP 8.6.x, Node 26.x và MySQL 8.4.x. Vue 3.5.47 được cài từ lockfile. Giữ php.ini thực tế có các extension của máy.
2. **Terminal 1, từ gốc repo** — [Tạo DB thử, nạp SQL, cấp quyền, kiểm tra PDO và chạy PHP](final-api/README.md). Chỉ chạy SQL trên DB trống dùng một lần. Dùng tài khoản ứng dụng riêng.
3. **Terminal 2, từ gốc repo** — chọn lại Node 26 nếu dùng PATH tạm. Trên Windows dùng `npm.cmd` nếu PowerShell chặn `npm.ps1`. Dừng nếu có lệnh lỗi.

```sh
cd final-frontend
node -v
npm -v
npm ci
npm test
npm run build
npm run dev -- --host 127.0.0.1 --port 5173 --strictPort
```

Mở [trang đăng nhập](http://127.0.0.1:5173/login). Dùng hai cặp **demo Admin và User** ở [dòng 14–15 của seed](database/seed.sql#L14-L15), chỉ dùng trong DB thử. Thử từng vai trò, tải lại Home, mở menu, đăng xuất và kiểm tra URL được bảo vệ quay về Login. Dừng từng server bằng Ctrl+C.

Để trống `VITE_API_BASE_URL` khi chạy local. Với hostname trên, API là `http://127.0.0.1:8000/app/controller/`. Nếu dùng `localhost`, dùng đồng thời cho hai server và trình duyệt. [Client](final-frontend/src/services/api.js) kiểm tra hostname và giao thức. Cấu hình sai có thể làm mất cookie. Nếu đổi cổng PHP sang 8014, đặt `VITE_API_BASE_URL=http://127.0.0.1:8014/app/controller/` trong môi trường của Vite trước khi khởi động. Nếu đổi cổng Vue, cập nhật `CORS_ALLOWED_ORIGINS` bên PHP theo đúng origin mới và khởi động lại cả hai. Không đưa bí mật vào biến `VITE_*`.

## Bằng chứng và giới hạn

- [CI dev tại 8891860](https://github.com/nguyenthihuyenlinh236/mat3542_library_team_8_no_4/actions/runs/49729557185) đã qua lint, test/build và smoke MySQL. [Checklist T2](docs/T2.md) ghi riêng smoke Auth sau merge và kết quả của từng người.
- Linh đã kiểm chứng Auth trên WSL Ubuntu. Đức đã báo cáo runtime và build tại [#3](https://github.com/nguyenthihuyenlinh236/mat3542_library_team_8_no_4/issues/3). Phiên Codex Linux không xác minh Windows native. Tại 8891860 chưa có thể loại và lịch sử. Sau #47 và #50, xem [phạm vi CI và quyền từng tài khoản](docs/RUNTIME.md) và kết quả Chromium tại [T2](docs/T2.md).
- Bảng dưới giữ nguyên số liệu lịch sử của #3. Những ghi chú “chưa cài” chỉ áp dụng tại baseline 14/12.

## Phiên bản và xác minh thực tế — môi trường Codex

Kiểm kê ngày 14/12/2026, baseline `dev` `aa48558c03545f2ed0840ddfa78cafb52370fcdd`. Đây **không phải xác nhận máy Linh, Chung hoặc Đức**. Runtime user-local chỉ có hiệu lực khi chọn PATH theo hướng dẫn; Node mặc định ban đầu vẫn giữ nguyên.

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

Không commit secret, dữ liệu DB, binaries, toolchain hoặc log.
