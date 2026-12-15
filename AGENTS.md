# Hướng dẫn phát triển — Web-Library

## Yêu cầu và tổ chức code
- Đọc `docs/assigne_list.md` (No4), `docs/No4_quan_ly_thu_vien.md`, HTML mẫu và `docs/final-api/`. Đây là tài liệu gốc; không sửa để hợp thức hóa code.
- Dùng PHP Model–Controller theo starter, Vue và MySQL. Code rõ tên, hàm có nhiệm vụ cụ thể, dùng chung đúng chỗ; không thêm framework, tầng service/repository hoặc pattern không cần thiết.
- Tuân thủ các hợp đồng dùng chung trong `docs/design/`, Issue và quy định giảng viên. Nếu có mâu thuẫn, báo nhóm trưởng trước khi sửa.
- Giữ phân quyền server, validation, prepared SQL, hash mật khẩu, email thật, upload an toàn, sáu bảng và transaction mượn/trả/gia hạn. Không lưu trạng thái/tồn kho dư thừa. Không đưa secrets hoặc dữ liệu cá nhân vào repo.
- AI-assisted development: trong phạm vi giảng viên cho phép và Issue READY thuộc ownership/GO đã cấp, Codex có thể trực tiếp viết/sửa code, debug, chạy test; commit/push nhánh riêng và tạo PR khi prompt cấp quyền cụ thể. Không bắt buộc sinh viên tự gõ từng dòng. Thành viên chịu trách nhiệm đọc diff, hiểu, kiểm thử/xác minh, giải thích và bảo vệ phần code; khai báo AI trung thực theo yêu cầu. Không vượt quy định môn học; nếu một thao tác chưa được phép thì không thực hiện.

## Làm việc nhóm
- Linh (nhóm trưởng): `nguyenthihuyenlinh236`; Chung: `LangXiTrum2005`; Đức: `ducnt05`. Chung review Linh, Đức review Chung, Linh review Đức.
- Khi trao đổi, viết prompt, báo cáo, Issue, PR hoặc review, AI và thành viên gọi trực tiếp tên Linh, Chung, Đức; không gọi riêng A/B/C. Chỉ đối chiếu ký hiệu A = Linh, B = Chung, C = Đức khi đọc phân công gốc của giảng viên hoặc lịch sử. Không thay đổi ownership hay reviewer.
- `dev` tích hợp, `main` release. Làm trên nhánh riêng từ dev, PR về dev, không direct/force push. Không tự merge, approve, đóng Issue hay đổi owner/status ngoài quyền cấp.
- Đặt tên nhánh riêng theo `<loại>/WEB-<mã>-<mô-tả>`, ví dụ `feature/WEB-009-auth`, `chore/WEB-002-git-governance`. Mỗi PR nêu Issue liên quan (không dùng từ khóa tự đóng), phạm vi, checkpoint được phép, kết quả kiểm tra thật và blocker theo `.github/pull_request_template.md`. Có thể mở draft PR để bàn giao phần còn blocker; draft không phải đã nghiệm thu.
- Trước merge, `main`/`dev` phải có ruleset Active yêu cầu PR, ít nhất 1 approval, hủy approval cũ khi push thêm, approval cho lần push cuối và giải quyết hết review threads; chặn xóa nhánh và force push. Reviewer theo vòng A → C → B → A (A review C, C review B, B review A); người làm không tự approve/merge. Quy tắc áp dụng cả PR release từ `dev` sang `main`; không thử protection bằng push trực tiếp.
- Giữ labels hiện có: `scope:bb`/`scope:nc`, `priority:P0`/`priority:P1`/`priority:P3`, `area:*`, `gate:*`, `status:backlog`/`status:ready`/`status:frozen`. Đối chiếu label với nội dung Issue và GO mới nhất; không tự đổi status/owner hay tạo label trùng. Labels không tự chứng minh còn chỗ WIP.
- WIP tối đa 2/người, kể cả review và các phiên khác. Một phiên ghi một branch tại một thời điểm, kể cả Codex; kiểm tra HEAD, PR, dependency và quyền trước khi làm. Chỉ bắt đầu Issue READY được cấp phép. **Implementation FROZEN cho đến GO riêng của nhóm trưởng.** NC sau BB và có phép.
- Khi kiểm tra WIP, tính cả Issue đang làm, PR chưa bàn giao xong, review được yêu cầu và phiên khác; không đếm Issue chỉ đang READY là đang làm. Nếu không đọc được Projects hoặc không biết công việc ở phiên khác, ghi rõ giới hạn, không khẳng định WIP toàn bộ đã đạt và không mở thêm việc vượt giới hạn.
- Chỉ bổ sung required status checks sau khi #8 cung cấp check CI thực tế: lấy đúng tên check đã chạy trên PR, xác minh kết quả rồi nhờ người có quyền cập nhật protection. Không đặt tên check giả hoặc dùng trạng thái `pending` không có check làm bằng chứng CI. Không có quyền xem/sửa cấu hình thì ghi mục chưa xác minh và bàn giao chủ repo, không kết luận đạt.
- Kiểm thử luồng đúng, lỗi, biên, phân quyền và nghiệp vụ liên quan. Ghi kết quả thật; không báo PASS khi chưa chạy. Review tập trung lỗi ảnh hưởng thực tế; kiểm chứng sau merge trước DONE.
- Mục tiêu nội bộ 07/01/2027; báo cáo 14/01/2027. Các mốc khác theo Issue. Không có quyền triển khai chỉ vì đọc file này.
