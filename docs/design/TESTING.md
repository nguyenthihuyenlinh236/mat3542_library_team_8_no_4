# Checklist kiểm thử

Mỗi thành viên chịu trách nhiệm kiểm thử và xác minh chức năng thuộc ownership, kể cả code do Codex hỗ trợ trong phạm vi được phép. Kiểm thử trực tiếp Vue → PHP → MySQL với dữ liệu mẫu. Ghi ngắn lệnh/bước thực hiện, kết quả thật và lỗi còn lại; không yêu cầu framework kiểm thử phức tạp. CI #8: PHP lint, npm ci/build và smoke test DB phù hợp, không dùng DB thật hay secrets. CI xanh không thay nghiệm thu.

| Mốc | Kiểm tra |
|---|---|
| G1 (T2 nội bộ) | Cài chạy sạch, login/logout, quyền, Home, tìm/thêm thể loại, lịch sử theo sách/bạn đọc |
| G2 (T4 nội bộ) | Quản lý tài khoản, email thật/kích hoạt/reset và lỗi SMTP, kho sách, mượn/trả/gia hạn liên hoàn |
| G3 (T5 nội bộ) | Toàn bộ BB No1–18, kiểm thử lại sau tích hợp, hồ sơ nộp/demo/bảo vệ |

## Ca quan trọng
- Validation đúng trường, nhập/xác nhận/sửa lại/lưu, trùng mã/email/ISBN, tìm kiếm và phân trang, upload sai MIME hoặc quá 2MB.
- Admin/User/guest đúng quyền; khóa user mất quyền, token hết hạn/dùng lại, đổi mật khẩu, không truy cập/gia hạn phiếu của người khác.
- Hai trình duyệt cùng mượn cuốn cuối: chỉ một thành công. Cùng user mượn khác sách không vượt quota; giảm tồn kho đồng thời không làm sai số lượng. Không mượn trùng hoặc khi quá hạn/khóa.
- Trả lặp bị chặn; gia hạn sai điều kiện bị chặn; ngày đến hạn vẫn được gia hạn nếu còn lượt. Nhóm quá hạn 1–3/4–7/8–14/>14 đúng. Sổ cái, kho, lịch sử, OPAC và dashboard khớp DB.
- NC nếu được cấp phép: chạy lại BB sau thay đổi.

Review Linh→Đức, Đức→Chung, Chung→Linh. Sau merge kiểm chứng lại; ghi evidence thật, không báo PASS khi chưa chạy. Cài lại từ clone sạch, mỗi thành viên demo và giải thích phần mình. #1/#2/#8 vẫn cần nghiệm thu theo Issue; file này không phải evidence đã chạy test.
