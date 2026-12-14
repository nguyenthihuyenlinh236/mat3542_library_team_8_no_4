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
- WIP tối đa 2/người, kể cả review và các phiên khác. Một phiên ghi một branch tại một thời điểm, kể cả Codex; kiểm tra HEAD, PR, dependency và quyền trước khi làm. Chỉ bắt đầu Issue READY được cấp phép. **Implementation FROZEN cho đến GO riêng của nhóm trưởng.** NC sau BB và có phép.
- Kiểm thử luồng đúng, lỗi, biên, phân quyền và nghiệp vụ liên quan. Ghi kết quả thật; không báo PASS khi chưa chạy. Review tập trung lỗi ảnh hưởng thực tế; kiểm chứng sau merge trước DONE.
- Mục tiêu nội bộ 07/01/2027; báo cáo 14/01/2027. Các mốc khác theo Issue. Không có quyền triển khai chỉ vì đọc file này.
