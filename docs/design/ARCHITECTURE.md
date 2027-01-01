# Cấu trúc code

Dùng bộ khung giảng viên trong `docs/final-api/` làm mẫu, giữ nguyên tài liệu gốc. Không viết lại helper có sẵn.

- `final-api/app/common/`: db.php, api.php, auth.php, mail.php, upload.php, loan_rule.php — chỉ những hàm thực sự dùng chung.
- `final-api/app/controller/`: nhận request, kiểm tra quyền, validation, gọi model và trả JSON.
- `final-api/app/model/`: PDO prepared statements, truy vấn SQL và transaction liên quan dữ liệu.
- `final-api/web/avatar/`, `web/cover/`: ảnh, DB chỉ lưu tên tệp.
- `final-frontend/src/`: Vue views theo chức năng, components dùng chung, router, services/api.js; form và danh sách gọi PHP API thực tế.
- `database/schema.sql`, `seed.sql`: sáu bảng và dữ liệu mẫu.

Luồng: Vue → PHP Controller → Model → MySQL → JSON → Vue. Không cần thêm tầng trung gian. PHP 8.6.x, Vue 3.5.x, Node 26.x theo assignment (mốc 8.6.0/3.5.47/26.14.0). MySQL 8.4 LTS, Vite/Vue Router, PHPMailer là lựa chọn hỗ trợ đã đề xuất, không phải yêu cầu riêng của giảng viên. Kiểm tra môi trường thật; không tự hạ phiên bản.

## Các quy ước cần dùng chung
- Linh: auth/mail/header/form bạn đọc; Chung: API client/router/upload; Đức: SQL/PHP foundation/loan_rule/CI. Phối hợp khi sửa file chung.
- Dùng PHP session, tách Admin/User, kiểm tra quyền và trạng thái ở server mỗi request được bảo vệ. Regenerate session khi login/đổi pass; CSRF cho thao tác ghi có session, origin allowlist/credentials theo starter, cookie HttpOnly/SameSite=Lax, Secure khi HTTPS. HTTPS khi triển khai công khai. Không tin role/id client, không lưu password/token ở localStorage.
- Cấu hình DB/SMTP ngoài source, không log bí mật; đồng nhất timezone Asia/Ho_Chi_Minh cho PHP và DB. Dùng prepared SQL, escape LIKE, whitelist sort.
- Form theo đề: nhập → xác nhận (PHP validate, chưa ghi, che mật khẩu) → lưu (validate lại) → hoàn tất. Giữ giá trị khi sửa lại, lỗi theo trường. Ảnh multipart, kiểm tra MIME/đuôi/dung lượng, tên mới an toàn, không thực thi; giữ ảnh cũ nếu không chọn, dọn ảnh sau khi DB thành công/thất bại phù hợp.
- Dùng helper/starter thay vì tạo framework. Chỉ bổ sung cách xử lý tối thiểu khi nghiệp vụ cần.
