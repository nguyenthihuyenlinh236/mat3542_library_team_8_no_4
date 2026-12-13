# Database — sáu bảng theo đề

Cột, kiểu, mặc định và ràng buộc theo mục DB trong [đặc tả](../No4_quan_ly_thu_vien.md). Bảng tóm tắt dưới đây giữ các hợp đồng dùng chung, không thay thế đặc tả.

| Bảng | Dữ liệu chính |
|---|---|
| admins | Thủ thư, login_id duy nhất, password hash, actived_flag |
| users | Bạn đọc, type 1 giáo viên/2 sinh viên, user_code nullable unique, email unique, password hash, avatar, status 0/1/2, token và reset flags |
| categories | code/name duy nhất, sort_order |
| books | category_id, ISBN nullable unique, tên/tác giả/NXB/năm/kệ, quantity, cover, mô tả |
| loan_rules | user_type duy nhất, max_books, loan_days, renew_days, max_renew |
| book_transactions | book_id/user_id, borrowed_date, return_plan_date, return_actual_date nullable, renew_count, lend/return_admin_id, description |

Dùng MySQL InnoDB, utf8mb4; FK RESTRICT bảo vệ lịch sử, UNIQUE và CHECK cần thiết, index phục vụ truy vấn. Giữ created/updated và các cột đúng đề; ngày nghiệp vụ DATE, timestamp DATETIME. Nếu dùng FK users.type → loan_rules.user_type, seed rules trước. Chi tiết kiểu và giới hạn theo đề, không thêm bảng nghiệp vụ.

## Quy tắc
- Sinh viên 5 cuốn/14 ngày; giáo viên 10 cuốn/30 ngày; gia hạn +7 ngày, 1 lần/phiếu. Đọc từ loan_rules.
- Còn lại = quantity − số phiếu chưa trả (kể cả quá hạn). Không lưu available/status phiếu. Quá hạn khi chưa trả và hạn trả trước hôm nay; trả muộn khi ngày trả sau hạn. Nhóm 1–3, 4–7, 8–14, >14 ngày. OPAC dự kiến có lại = MIN(hạn trả của phiếu chưa trả), kể cả ngày đã qua.
- Không xóa thể loại còn sách, sách/bạn đọc có lịch sử; không giảm quantity dưới số đang mượn.
- Quyết định P04–P06: hash/verify cả Admin và User; user hoạt động chưa có mã vẫn xét mượn theo loại trong DB; đổi loại không hủy phiếu cũ, chặn mượn thêm khi đạt/vượt hạn mức mới; gia hạn dùng rule loại hiện tại.

## Transaction cần thiết
- Mượn: khóa user rồi book bằng FOR UPDATE, kiểm tra lại status, quá hạn, hạn mức, trùng sách, tồn kho, ngày và ghi phiếu trong cùng transaction. Dùng current reads hoặc READ COMMITTED để tránh đọc snapshot cũ. Không giữ transaction khi chờ xác nhận.
- Sửa số lượng/xóa sách khóa book; khóa/xóa/đổi loại bạn đọc khóa user. Thứ tự user → book → phiếu nếu cần nhiều khóa.
- Trả/gia hạn dùng UPDATE có điều kiện để chặn thao tác lặp, gia hạn sai hạn/sai lượt hoặc phiếu người khác; dùng chung loan_rule.php. Rollback khi lỗi; không tự retry SMTP.
- Kích hoạt token một lần, hết hạn 24 giờ; đăng ký lại/xóa batch chỉ xóa đúng user hết hạn chưa kích hoạt; chỉ dọn ảnh bản ghi thật sự đã xóa.
- Reset mật khẩu: chỉ khi cờ yêu cầu bật, gửi email thật trước commit; lỗi SMTP rollback. Nếu email đã gửi nhưng commit lỗi, báo và xử lý thủ công, không khẳng định DB/SMTP atomic.

Seed đủ hai loại user, trạng thái khóa/chưa kích hoạt, phiếu đang mượn, bốn nhóm quá hạn, đã trả đúng/muộn, gia hạn, sách còn một cuốn. Dùng dữ liệu demo, không dữ liệu cá nhân thật.
