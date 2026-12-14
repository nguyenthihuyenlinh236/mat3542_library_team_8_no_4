# Phạm vi đồ án và Issue

Tài liệu chính: [phân công giảng viên](../assigne_list.md), [đặc tả](../No4_quan_ly_thu_vien.md), [HTML mẫu](../No4_quan_ly_thu_vien.html), [starter](../final-api/). Mọi trường, validation, thao tác và thông báo theo đề. Không bổ sung nghiệp vụ ngoài đề.

| No | Chức năng | Người | Issue | Mốc nội bộ |
|---|---|---|---|---|
| 1 | Login/logout, Home/header; quên mật khẩu; dashboard | Linh, Linh, Đức | #9, #11, #29 | G1/G2/G3 |
| 2–4 | Tìm/xóa, thêm, sửa thể loại | Chung | #16–18 | G1/G2 |
| 5–7 | Tìm/xóa, thêm, sửa sách | Chung | #19–21 | G2 |
| 8–9 | Quản lý và thêm bạn đọc | Linh | #12–13 | G2 |
| 10 | Sửa bạn đọc, dùng chung form No9 | Chung | #22 | G3 |
| 11–12 | Mượn, sổ cái, trả/gia hạn | Đức | #26–27 | G2 |
| 13 | Lịch sử theo sách/bạn đọc | Đức | #24 | G1 |
| 14–15 | Đăng ký, kích hoạt email | Linh | #14 | G2 |
| 16 | Hồ sơ, đổi mật khẩu | Linh | #15 | G3 |
| 17 | Tra cứu công khai và trang chi tiết | Chung | #23 | G3 |
| 18 | Sách của tôi, tự gia hạn | Đức | #28 | G3 |
| NC | Batch, popup sách/ảnh, popup lịch sử | Linh/Chung/Đức | #34–36 | Tùy chọn |

Việc chung: #1–8 baseline, Git, runtime, SQL, PHP/Vue, upload, CI cơ bản; #10 mail; #25 loan_rule; #30–33 tích hợp, nghiệm thu, báo cáo/bảo vệ. Mỗi thành viên làm trọn DB → PHP → Vue cho mảng mình. BB trước NC; chi tiết bằng trang riêng nếu không làm popup. G0 14/12, G1 20/12, G2 29/12, BB freeze 03/01, G3 07/01/2027; báo cáo 14/01. T2/T4 chính thức chưa xác nhận.

## Đối chiếu mã yêu cầu (giữ để đọc Issue)
FR-01A login/home→009;
FR-01B forgot→011;
FR-01C dashboard→029;
FR-02→016;
FR-03→017;
FR-04→018;
FR-05→019;
FR-06→020;
FR-07→021;
FR-08→012;
FR-09→013;
FR-10→022;
FR-11→026;
FR-12→027;
FR-13→024;
FR-14/15→014;
FR-16→015;
FR-17→023;
FR-18→028. NC-01 batch→034;
NC-02 book popup/large image→035;
NC-03 history popup→036. TEC-01 runtime→003;
TEC-02 starter→005;
TEC-03 Vue/API→006 plus all vertical slices;
TEC-04 SQL→004. SEC-01 server auth→009 and all protected endpoints;
SEC-02 hash/session/token→009/012/014/015;
SEC-03 prepared/validation→005 and feature tests;
SEC-04 concurrent lend→025/026/032;
SEC-05 IDOR→015/028/032;
SEC-06 upload→007/013/014/015/020/021/022;
SEC-07 CSRF/secrets→005/006/009/010/032;
SEC-08 concurrency→019/021/022/025/026/027/032. API-01/02 envelope/pagination→005/006/list slices;
UI-01/02/03→006 and features. QA-01 acceptance→032;
QA-02 CI→008;
QA-03 failure/concurrency→008/026/027/032. PM-01 governance/ownership/review→001/002/030/031/033;
SUB-01 T2→030, SUB-02 T4→031, SUB-03/05/07 final package/report/defense→033, SUB-04/06 tests/demo→032/033.

