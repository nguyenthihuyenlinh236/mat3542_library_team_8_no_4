# No4 — Quản lý thư viện

> Đặc tả chức năng đề No4, sinh bởi `tools/no4_thu_vien.py` (viết lại từ bản Excel `excel/No4_quan_ly_thu_vien_v1.0 (1).xlsx`: sửa các điểm mâu thuẫn, bổ sung nghiệp vụ thư viện). Mỗi mục `##` là một màn hình; tên màn hình có tiền tố **[Admin]** / **[User]** theo quyền được vào.
> Bản giao diện (màu sắc, bố cục màn hình): [No4_quan_ly_thu_vien.html](No4_quan_ly_thu_vien.html).

## folder

**QUẢN LÝ THƯ VIỆN**

Đặc tả chức năng: giao diện, điều kiện kiểm tra, thao tác và ánh xạ dữ liệu.

Hai loại tài khoản, dùng chung một màn hình đăng nhập:

- **Admin** (bảng `admins`) — **thủ thư**: quản lý thể loại, sách, bạn đọc (người dùng); cho mượn sách tại quầy, nhận trả, gia hạn; xem lịch sử mượn.
- **User** (bảng `users`) — **bạn đọc** (sinh viên / giáo viên): tự đăng ký (hoặc thủ thư thêm), tra cứu sách, xem sách mình đang mượn và tự gia hạn.

**Quy trình mượn – trả:** bạn đọc tra cứu sách trên web → mang thẻ tới quầy → thủ thư lập phiếu mượn (màn hình Mượn sách) → bạn đọc gia hạn trên web (hoặc nhờ thủ thư) → trả sách tại quầy (thủ thư bấm Trả ở Sổ cái). Không có tiền phạt và không có đặt trước sách.

**Quy định mượn** (lưu ở bảng `loan_rules`, sửa trong DB không cần sửa code):

| Loại bạn đọc | Tối đa cùng lúc | Số ngày mượn | Gia hạn | Số lần gia hạn |
|---|---|---|---|---|
| Sinh viên | 5 cuốn | 14 ngày | + 7 ngày | 1 lần / phiếu |
| Giáo viên | 10 cuốn | 30 ngày | + 7 ngày | 1 lần / phiếu |

- Không cho mượn khi bạn đọc đang có sách **quá hạn**, tài khoản không hoạt động, đã mượn đủ số cuốn, hoặc đang mượn chính đầu sách đó.
- Chỉ gia hạn khi phiếu chưa trả, **chưa quá hạn** và chưa dùng hết số lần gia hạn.

Luồng nhập liệu nhiều bước: NHẬP THÔNG TIN → XÁC NHẬN THÔNG TIN → HOÀN TẤT.

**Danh mục nội dung:**

- DB — Cấu trúc dữ liệu và các điểm cần xác nhận
- No1.Login + Home
- No2.[Admin] Thể loại > tìm kiếm
- No3.[Admin] Thể loại > Đăng ký
- No4.[Admin] Thể loại > Sửa
- No5.[Admin] Sách > tìm kiếm
- No6.[Admin] Sách > Đăng ký
- No7.[Admin] Sách > Sửa
- No8.[Admin] Người dùng > tìm kiếm
- No9.[Admin] Người dùng > Đăng ký
- No10.[Admin] Người dùng > Sửa
- No11.[Admin] Mượn sách
- No12.[Admin] Sổ cái mượn – trả
- No13.[Admin] Lịch sử mượn
- No14.[User] Đăng ký
- No15.[User] Kích hoạt email
- No16.[User] Hồ sơ
- No17.[User] Tra cứu sách
- No18.[User] Sách của tôi
- BATCH — Xóa user chưa kích hoạt (cron)

## DB

### CẤU TRÚC DỮ LIỆU — QUẢN LÝ THƯ VIỆN

#### admins

| STT | Tên trường | Kiểu dữ liệu | Mặc định | Khóa chính | Khóa duy nhất | Diễn giải |
|---|---|---|---|---|---|---|
| 1 | id | int(10) | 1 | o |  | Tự động tăng |
| 2 | login_id | varchar(20) |  |  | o | Tài khoản thủ thư |
| 3 | password | varchar(255) |  |  |  | password_hash() |
| 4 | actived_flag | int(1) | 1 |  |  | 0: Khóa; 1: Hoạt động |
| 5 | updated | datetime |  |  |  |  |
| 6 | created | datetime |  |  |  |  |

#### users

| STT | Tên trường | Kiểu dữ liệu | Mặc định | Khóa chính | Khóa duy nhất | Diễn giải |
|---|---|---|---|---|---|---|
| 1 | id | int(10) | 1 | o |  | Tự động tăng |
| 2 | type | int(1) | 1 |  |  | 1: Giáo viên; 2: Sinh viên |
| 3 | name | varchar(250) |  |  |  | Họ và tên |
| 4 | user_code | varchar(15) |  |  | o | Mã người dùng (mã SV / mã GV). Cho phép NULL: user tự đăng ký chưa có mã, admin bổ sung ở màn hình Sửa |
| 5 | avatar | varchar(250) |  |  |  | Tên tệp ảnh trong web/avatar |
| 6 | description | text |  |  |  |  |
| 7 | email | varchar(100) |  |  | o | Dùng để đăng nhập. User tự đăng ký: bắt buộc |
| 8 | password | varchar(255) |  |  |  | password_hash(); không lưu mật khẩu gốc |
| 9 | status | int(1) | 0 |  |  | 0: Chưa kích hoạt; 1: Hoạt động; 2: Bị khóa |
| 10 | activation_token | varchar(64) |  |  |  | bin2hex(random_bytes(32)); rỗng sau khi kích hoạt |
| 11 | token_expired | datetime |  |  |  | Hạn link kích hoạt = thời điểm đăng ký + 24 giờ |
| 12 | last_login | datetime |  |  |  | Lần đăng nhập gần nhất |
| 13 | reset_requested | int(1) | 0 |  |  | 1: user đang yêu cầu cấp lại mật khẩu; 0: không có yêu cầu |
| 14 | reset_requested_at | datetime |  |  |  | Thời điểm yêu cầu cấp lại mật khẩu gần nhất |
| 15 | updated | datetime |  |  |  |  |
| 16 | created | datetime |  |  |  | Thời điểm đăng ký (batch dùng trường này) |

#### categories

| STT | Tên trường | Kiểu dữ liệu | Mặc định | Khóa chính | Khóa duy nhất | Diễn giải |
|---|---|---|---|---|---|---|
| 1 | id | int(10) | 1 | o |  | Tự động tăng |
| 2 | code | varchar(10) |  |  | o | Mã thể loại |
| 3 | name | varchar(50) |  |  | o | Tên thể loại |
| 4 | sort_order | int(3) | 0 |  |  | Thứ tự hiển thị |
| 5 | updated | datetime |  |  |  |  |
| 6 | created | datetime |  |  |  |  |

#### books

| STT | Tên trường | Kiểu dữ liệu | Mặc định | Khóa chính | Khóa duy nhất | Diễn giải |
|---|---|---|---|---|---|---|
| 1 | id | int(10) | 1 | o |  | Tự động tăng |
| 2 | category_id | int(10) |  |  |  | categories.id |
| 3 | isbn | varchar(13) |  |  | o | ISBN 10 / 13 chữ số; NULL được |
| 4 | name | varchar(250) |  |  |  | Tên sách |
| 5 | author | varchar(250) |  |  |  | Tác giả |
| 6 | publisher | varchar(100) |  |  |  | Nhà xuất bản |
| 7 | publish_year | int(4) |  |  |  | Năm xuất bản |
| 8 | shelf | varchar(20) |  |  |  | Vị trí kệ, vd A2-05 |
| 9 | quantity | int(3) | 1 |  |  | Tổng số cuốn (số còn lại tính từ book_transactions, không lưu) |
| 10 | cover | varchar(250) |  |  |  | Tên tệp ảnh bìa trong web/cover |
| 11 | description | text |  |  |  | Mô tả |
| 12 | updated | datetime |  |  |  |  |
| 13 | created | datetime |  |  |  |  |

#### loan_rules

| STT | Tên trường | Kiểu dữ liệu | Mặc định | Khóa chính | Khóa duy nhất | Diễn giải |
|---|---|---|---|---|---|---|
| 1 | id | int(10) | 1 | o |  | Tự động tăng |
| 2 | user_type | int(1) |  |  | o | users.type: 1 Giáo viên; 2 Sinh viên |
| 3 | max_books | int(2) |  |  |  | Số cuốn tối đa đang mượn cùng lúc |
| 4 | loan_days | int(3) |  |  |  | Số ngày mượn mặc định / tối đa |
| 5 | renew_days | int(3) |  |  |  | Số ngày cộng thêm mỗi lần gia hạn |
| 6 | max_renew | int(1) |  |  |  | Số lần gia hạn tối đa mỗi phiếu |
| 7 | updated | datetime |  |  |  |  |

#### book_transactions

| STT | Tên trường | Kiểu dữ liệu | Mặc định | Khóa chính | Khóa duy nhất | Diễn giải |
|---|---|---|---|---|---|---|
| 1 | id | int(10) | 1 | o |  | Tự động tăng |
| 2 | book_id | int(10) |  |  |  | books.id |
| 3 | user_id | int(10) |  |  |  | users.id |
| 4 | borrowed_date | date |  |  |  | Ngày mượn |
| 5 | return_plan_date | date |  |  |  | Hạn trả (đổi khi gia hạn) |
| 6 | return_actual_date | date |  |  |  | Ngày trả thực tế; NULL = chưa trả |
| 7 | renew_count | int(1) | 0 |  |  | Số lần đã gia hạn |
| 8 | lend_admin_id | int(10) |  |  |  | admins.id thủ thư cho mượn |
| 9 | return_admin_id | int(10) |  |  |  | admins.id thủ thư nhận trả |
| 10 | description | varchar(500) |  |  |  | Ghi chú (tình trạng sách lúc mượn…) |
| 11 | updated | datetime |  |  |  |  |
| 12 | created | datetime |  |  |  |  |

### ĐỐI CHIẾU NGHIỆP VỤ

Các quyết định thiết kế đã chọn cho đề quản lý thư viện:

- **Viết lại từ Excel**: Các điểm “chưa xác định” của bản Excel đã chốt: cột mã người dùng đổi tên users.user_code (bỏ trùng 2 cột id); bỏ menu Phòng học; gộp 2 màn Sổ cái thành 1 có bộ lọc nâng cao; gộp 2 màn Lịch sử mượn thành 1 có ô chọn kiểu hiển thị; mượn sách có bước XÁC NHẬN; thể loại thành bảng categories.
- **Trạng thái phiếu mượn**: Tính khi truy vấn, không lưu cột: **Đang mượn** = chưa trả và hôm nay ≤ hạn trả; **Quá hạn N ngày** = chưa trả và hôm nay > hạn trả (N = hôm nay − hạn trả); **Đã trả** = trả đúng hạn; **Trả muộn N ngày** = ngày trả > hạn trả.
- **Nhóm quá hạn**: 4 nhóm không chồng nhau: 1–3 ngày, 4–7 ngày, 8–14 ngày, trên 14 ngày.
- **Mượn đồng thời**: Mượn trong 1 transaction: SELECT … FROM books WHERE id = :id FOR UPDATE, đếm lại số đang mượn rồi mới INSERT, tránh 2 thủ thư cùng cho mượn cuốn cuối cùng.
- **Ngoài phạm vi**: Không có tiền phạt trả muộn, không có đặt trước sách, không quản lý từng cuốn (mã vạch) — chỉ quản lý số lượng theo đầu sách.
- **Admin / user**: admin dùng bảng admins, tạo sẵn bằng SQL, không có màn hình đăng ký. User thường tự đăng ký, lưu ở bảng users. Session tách riêng: $_SESSION['admin'] và $_SESSION['user']; trang của admin không nhận session user và ngược lại.
- **Kích hoạt email**: user tự đăng ký có status = 0, chỉ đăng nhập được sau khi bấm link trong email (token dùng 1 lần, hạn 24 giờ). Batch mỗi giờ xóa user status = 0 đăng ký quá 1 ngày.
- **Mật khẩu user**: password_hash() / password_verify(). Bảng admins giữ cơ chế cũ của đề.
- **Quên mật khẩu**: user chỉ gửi yêu cầu (bật cờ users.reset_requested), hệ thống KHÔNG tự gửi email. Gửi yêu cầu bao nhiêu lần cũng chỉ là 1 cờ. Admin bấm Reset mật khẩu ở màn hình quản lý user thì mới sinh mật khẩu ngẫu nhiên, gửi email cho user và tắt cờ (nút Reset biến mất).
- **Xem ảnh trong danh sách**: ở mọi bảng danh sách có ảnh (avatar, ảnh sản phẩm / thiết bị...), bấm vào ảnh thì mở popup xem ảnh cỡ lớn ngay trên màn hình (không chuyển trang); popup có nút Đóng / × để đóng, bấm ra ngoài cũng đóng.
- **Khóa tài khoản**: status = 2. Mỗi request của user đọc lại status từ DB, bị khóa thì hủy session ngay (không đợi đăng xuất).
- **Gộp bảng users**: người dùng do admin nhập và user tự đăng ký dùng chung bảng users. Admin thêm người dùng thì nhập luôn email + mật khẩu ban đầu và tài khoản hoạt động ngay (không gửi email). User tự đăng ký chưa có mã (users.user_code) và phân loại mặc định 1; admin bổ sung ở màn hình Sửa.

## No1.Login + Home

### LOGIN + HOME

### ĐĂNG NHẬP

> **Màn hình mẫu:** Người dùng · Mật khẩu · Quên mật khẩu

#### 1) Đặc tả giao diện

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu | Điều kiện kiểm tra | Thông báo lỗi | Diễn giải |
|---|---|---|---|---|---|---|
| 1 | Người dùng | Ô nhập văn bản |  | Bắt buộc<br>Tối thiểu 4 ký tự<br>Kiểm tra tồn tại | "Hãy nhập login id"<br>"Hãy nhập login id tối thiểu 4 ký tự"<br>"login id và password không đúng" | User nhập email, admin nhập login_id. Xem mục Phân quyền khi đăng nhập. |
| 2 | Mật khẩu | Ô nhập mật khẩu |  | Bắt buộc<br>Tối thiểu 6 ký tự | "Hãy nhập password"<br>"Hãy nhập mật khẩu tối thiểu 6 ký tự" |  |

#### 2) Đặc tả thao tác

##### 2.1) Quên mật khẩu

Di chuyển tới khối QUÊN MẬT KHẨU (nhập email) ngay dưới TRANG CHỦ của màn hình này.

##### 2.2) Đăng nhập

Khi nhấn vào đăng nhập, sẽ tiến hành gửi biểu mẫu. Sau khi gửi biểu mẫu, PHP tiến hành validate theo rule validation ở phần "Đặc tả giao diện".

Trường hợp không có lỗi nào, thì di chuyển sang TRANG CHỦ (USER) hoặc TRANG CHỦ (ADMIN) theo quyền

Trường hợp có lỗi, thì hiển thị nội dung lỗi bên trên item có lỗi & hiển thị lại giá trị đã input

#### Phân quyền khi đăng nhập

Hệ thống có 2 loại tài khoản nhưng dùng **chung một màn hình ĐĂNG NHẬP** (màn hình này):

| Loại | Bảng | Nhập ở ô Người dùng | Sau khi đăng nhập |
|---|---|---|---|
| User | users | email | Lưu $_SESSION['user'] (id, email, name, avatar, role = 'user'); chuyển sang TRANG CHỦ (USER) |
| Admin | admins | login_id | Lưu $_SESSION['admin'] (id, login_id, role = 'admin'); chuyển sang TRANG CHỦ (ADMIN) |

Thứ tự kiểm tra khi nhấn Đăng nhập (sau khi validate bắt buộc / độ dài):

| Bước | Xử lý | Kết quả |
|---|---|---|
| 1 | **Luôn tìm trong bảng users trước**: SELECT … FROM users WHERE email = :login | Có bản ghi → sang bước 2. Không có → bước 3 |
| 2 | password_verify(mật khẩu, users.password); đúng thì kiểm tra users.status | status = 1: đăng nhập với **quyền user**. status = 0: “Tài khoản chưa được kích hoạt. Vui lòng kiểm tra email.” status = 2: “Tài khoản đã bị khóa. Vui lòng liên hệ quản trị viên.” Sai mật khẩu: “Tài khoản hoặc mật khẩu không đúng.” (không thử tiếp bảng admins) |
| 3 | Tìm trong bảng admins: WHERE login_id = :login AND actived_flag = 1, rồi kiểm tra mật khẩu theo cơ chế của bảng admins | Đúng: đăng nhập với **quyền admin**. Sai / không có: “Tài khoản hoặc mật khẩu không đúng.” |

- Đăng nhập thành công: session_regenerate_id(true); với user thì UPDATE users.last_login.
- Mọi màn hình kiểm tra quyền **phía server** ở đầu trang: màn hình của admin chỉ nhận $_SESSION['admin'], màn hình của user chỉ nhận $_SESSION['user']. Sai quyền hoặc chưa đăng nhập: chuyển về màn hình ĐĂNG NHẬP. Không dựa vào việc ẩn menu ở giao diện.
- Với user, mỗi request đọc lại users.status; khác 1 thì hủy session và chuyển về ĐĂNG NHẬP.
- Không để lộ tài khoản thuộc bảng nào: thông báo sai luôn là “Tài khoản hoặc mật khẩu không đúng.”

> **Ghi chú:** Trong thực tế, người ta **không gộp** màn hình đăng nhập của user và admin làm một vì lý do bảo mật (trang quản trị thường tách URL riêng, giới hạn IP / VPN, bật xác thực 2 bước, không để lộ đường vào trang quản trị cho người dùng thường, và tránh việc dò tài khoản admin qua form đăng nhập công khai). Ở đề này gộp chung một màn hình đăng nhập **để luyện phần phân quyền** (kiểm tra bảng nào trước, lưu quyền vào session, chặn truy cập sai quyền).

### TRANG CHỦ (ADMIN)

> **Màn hình mẫu:** [Header phải: avatar tròn · admin001 ▾ → Logout] · Thể loại · Sách · Người dùng · Mượn / trả · Lịch sử mượn · [Tổng quan hôm nay]

#### 1) Đặc tả giao diện

Thông tin người đăng nhập nằm ở **góc phải header** của màn hình (không còn hiển thị trong thân trang):

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu | Diễn giải |
|---|---|---|---|---|
| 1 | Avatar | Hình ảnh tròn 32 × 32 px | Admin không có ảnh đại diện: luôn dùng icon mặc định | Chưa có ảnh: icon mặc định hình người màu xám mờ (kiểu Facebook) |
| 2 | Tên đăng nhập | Nút (mở menu con) | admins.login_id | Bấm vào tên: mở / đóng menu con; bấm ra ngoài thì đóng |
| 3 | Thời gian đăng nhập | Nhãn hiển thị (dòng đầu menu con) | Thời điểm đăng nhập thành công, định dạng Y-m-d H:i |  |
| 4 | Logout | Mục menu con |  | Xóa $_SESSION['admin'], chuyển về màn hình ĐĂNG NHẬP |

Menu con của admin chỉ có Logout (không có My Profile vì tài khoản admin được cấu hình trực tiếp trong DB).

#### 2) Đặc tả thao tác

Các link di chuyển đến các màn hình/chức năng tương ứng (Thể loại, Sách, Người dùng, Mượn sách, Sổ cái, Lịch sử mượn).

**Tổng quan hôm nay** (dưới menu): 4 thẻ — Đầu sách / tổng số cuốn; Đang được mượn; Quá hạn (số phiếu, link sang Sổ cái lọc Quá hạn); Đến hạn trong 3 ngày tới. Bảng “Phiếu quá hạn lâu nhất” 5 dòng: bạn đọc, sách, hạn trả, số ngày quá hạn.

Các màn hình nghiệp vụ yêu cầu người dùng đăng nhập trước khi truy cập.

Nếu truy cập trực tiếp URL khi chưa đăng nhập, chuyển về màn hình ĐĂNG NHẬP.

### TRANG CHỦ (USER)

> **Màn hình mẫu:** [Header phải: avatar tròn · user001 ▾ → My Profile / Logout] · Sách · Mượn sách · Tài khoản

#### 1) Đặc tả giao diện

Bố cục giống TRANG CHỦ (ADMIN). Khác biệt:

| STT | Mục | TRANG CHỦ (ADMIN) | TRANG CHỦ (USER) |
|---|---|---|---|
| 1 | Tên login ở header | admins.login_id (vd admin001) | users.name (vd user001) |
| 2 | Avatar ở header | icon mặc định | web/avatar/{users.avatar}; rỗng thì icon mặc định |
| 3 | Menu con ở header | Chỉ có Logout | My Profile (chuyển sang màn hình User > Hồ sơ) và Logout |
| 4 | Menu Quản lý user | Có | **Không có** |

User là **bạn đọc**: menu TRANG CHỦ (USER) chỉ gồm Tra cứu sách, Sách của tôi (xem phiếu đang mượn, tự gia hạn) và Hồ sơ. Các màn hình [Admin] (thể loại, sách, người dùng, mượn sách, sổ cái, lịch sử) không hiển thị và tự chặn quyền phía server. Mượn và trả sách làm tại quầy thủ thư.

#### 2) Đặc tả thao tác

Các link di chuyển đến màn hình tương ứng. Logout: xóa $_SESSION['user'], chuyển về màn hình ĐĂNG NHẬP.

### QUÊN MẬT KHẨU (USER)

> **Màn hình mẫu:** Email · Gửi yêu cầu · Đăng nhập

#### 0) Trạng thái khởi tạo

Không cần đăng nhập. Hiển thị biểu mẫu trống.

Màn hình này KHÔNG gửi email. Chỉ ghi nhận yêu cầu để admin xử lý ở màn hình quản lý user (admin bấm Reset mật khẩu thì hệ thống mới sinh mật khẩu ngẫu nhiên và gửi email).

#### 1) Đặc tả giao diện

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu | Điều kiện kiểm tra | Thông báo lỗi | Diễn giải |
|---|---|---|---|---|---|---|
| 1 | Email | Ô nhập văn bản |  | Bắt buộc<br>Đúng định dạng email | "Hãy nhập email."<br>"Email không đúng định dạng." |  |

#### 2) Đặc tả thao tác

##### 2.1) Gửi yêu cầu

Validate phía PHP. Hợp lệ thì tìm users theo email:

| STT | Trường hợp | Xử lý |
|---|---|---|
| 1 | Có user, status = 1 | UPDATE users SET reset_requested = 1, reset_requested_at = NOW(). Đã có yêu cầu trước đó thì chỉ cập nhật thời điểm — vẫn là 1 yêu cầu |
| 2 | Không có user / chưa kích hoạt / bị khóa | Không xử lý gì |

Cả 2 trường hợp đều hiển thị cùng một thông báo: “Đã ghi nhận yêu cầu. Nếu email đã đăng ký, mật khẩu mới sẽ được gửi tới email sau khi quản trị viên xác nhận.” (không để lộ email có tồn tại hay không).

Chống gửi liên tục: cùng phiên gửi quá 5 lần trong 10 phút thì báo “Vui lòng thử lại sau.”


## No2.[Admin] Thể loại > tìm kiếm

### THỂ LOẠI > TÌM KIẾM

> **Màn hình mẫu:** Từ khóa

#### Số thể loại tìm thấy: XXX

**Màn hình mẫu — bảng danh sách:**

| STT | Mã | Tên thể loại | Thứ tự | Số đầu sách | Thao tác |
|---|---|---|---|---|---|
| 1 | CNTT | Công nghệ thông tin | 10 | 31 |  |
| 2 | KT | Kinh tế | 20 | 12 |  |
| 3 | NN | Ngoại ngữ | 30 | 15 |  |
| 4 | VH | Văn học | 40 | 14 |  |

#### 0) Trạng thái khởi tạo

**Quyền: chỉ admin (thủ thư).** Kiểm tra $_SESSION['admin'] ở đầu trang / API (phía server); chưa đăng nhập hoặc đang là user thì chuyển về màn hình ĐĂNG NHẬP.

Lấy các bản ghi từ categories và hiển thị theo đặc tả kết quả tìm kiếm. Sắp xếp giảm dần theo ID bản ghi.

Có phân trang: mặc định 10 dòng / trang, cho chọn 10 hoặc 20 dòng / trang.

#### 1) Đặc tả giao diện

##### 1.1) Bộ lọc tìm kiếm

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu | Điều kiện kiểm tra | Thông báo lỗi |
|---|---|---|---|---|---|
| 1 | Từ khóa | Ô nhập văn bản |  |  |  |

##### 1.2) Kết quả tìm kiếm

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu | Diễn giải |
|---|---|---|---|---|
| 1 | Số kết quả tìm kiếm | Nhãn hiển thị | Số bản ghi thỏa mãn điều kiện tìm kiếm |  |
| 2 | STT | Nhãn hiển thị | Số thứ tự tăng dần của bản ghi |  |
| 3 | Mã | Nhãn hiển thị | categories.code |  |
| 4 | Tên thể loại | Nhãn hiển thị | categories.name |  |
| 5 | Thứ tự | Nhãn hiển thị | categories.sort_order |  |
| 6 | Số đầu sách | Nhãn hiển thị | COUNT books thuộc thể loại |  |
| 7 | Xóa | nút |  | Thực hiện chức năng xóa |
| 8 | Sửa | nút |  | Thực hiện chức năng edit |

#### 2) Đặc tả thao tác

##### 2.0) Tìm kiếm

Khi nhấn Tìm kiếm, gửi bộ lọc và truy vấn bảng categories cùng các bảng liên quan theo điều kiện bên dưới. Trường bỏ trống thì không lọc theo trường đó.

| STT | biểu mẫu search | Kiểu so sánh | trường tương ứng trong DB |
|---|---|---|---|
| 1 | Từ khóa | gần đúng ( LIKE %% ) | categories.code hoặc categories.name |

##### 2.1) Xóa

Khi nhấn Xóa, hiển thị hộp thoại: “Bạn có chắc chắn muốn xóa thể loại {thông tin bản ghi được chọn}?”

Nếu nhấn Cancel: sẽ đóng hộp thoại và ko xử lý gì

Nếu chọn OK, xóa bản ghi được chọn trong DB và tải lại danh sách.

Không cho xóa thể loại còn sách: “Thể loại đang có sách, không thể xóa.”

##### 2.2) Sửa

Khi nhấn Sửa, chuyển sang màn hình sửa thể loại. Truyền ID bản ghi được chọn trên URL để tải đúng dữ liệu.


## No3.[Admin] Thể loại > Đăng ký

### THỂ LOẠI > ĐĂNG KÝ

### 1) NHẬP THÔNG TIN

> **Màn hình mẫu:** Mã thể loại · Tên thể loại · Thứ tự hiển thị

#### 0) Trạng thái khởi tạo

Hiển thị biểu mẫu trống.

**Quyền: chỉ admin (thủ thư).** Kiểm tra $_SESSION['admin'] ở đầu trang / API (phía server); chưa đăng nhập hoặc đang là user thì chuyển về màn hình ĐĂNG NHẬP.

#### 1) Đặc tả giao diện

##### 1.1) Các trường thông tin

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu | Điều kiện kiểm tra | Thông báo lỗi | Diễn giải |
|---|---|---|---|---|---|---|
| 1 | Mã thể loại | Ô nhập văn bản |  | Bắt buộc<br>Tối đa 10 ký tự<br>Chữ in hoa, số<br>Không trùng | Hãy nhập mã thể loại.<br>Không nhập quá 10 ký tự.<br>Mã chỉ gồm chữ in hoa và số.<br>Mã thể loại đã tồn tại. |  |
| 2 | Tên thể loại | Ô nhập văn bản |  | Bắt buộc<br>Tối đa 50 ký tự<br>Không trùng | Hãy nhập tên thể loại.<br>Không nhập quá 50 ký tự.<br>Tên thể loại đã tồn tại. |  |
| 3 | Thứ tự hiển thị | Ô nhập số |  | Bắt buộc<br>Số nguyên 0–999 | Hãy nhập thứ tự.<br>Thứ tự phải là số nguyên từ 0 đến 999. | Số nhỏ hiển thị trước trong danh sách chọn. |

#### 2) Đặc tả thao tác

##### 2.1) Xác nhận

Khi nhấn Xác nhận, gửi biểu mẫu và kiểm tra dữ liệu phía server (PHP) theo các điều kiện trong phần Đặc tả giao diện.

Nếu dữ liệu không hợp lệ, hiển thị thông báo lỗi tại trường tương ứng và giữ lại giá trị đã nhập.

Nếu dữ liệu hợp lệ, chuyển sang bước XÁC NHẬN THÔNG TIN.

### 2) XÁC NHẬN THÔNG TIN

> **Màn hình mẫu:** Mã thể loại · Tên thể loại · Thứ tự hiển thị

#### 0) Trạng thái khởi tạo

Hiển thị các giá trị đã nhập ở bước NHẬP THÔNG TIN (chỉ đọc).

#### 1) Đặc tả giao diện

##### 1.1) Các trường thông tin

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu |
|---|---|---|---|
| 1 | Mã thể loại | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 2 | Tên thể loại | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 3 | Thứ tự hiển thị | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |

#### 2) Đặc tả thao tác

##### 2.1) Đăng ký

Thêm bản ghi mới (INSERT). Trước khi lưu, kiểm tra lại các điều kiện không trùng; khi lưu thành công, chuyển sang bước HOÀN TẤT.

Quy tắc thêm dữ liệu (INSERT)

| STT | Bảng | Trường | Giá trị lưu |
|---|---|---|---|
| 1 | categories | code / name / sort_order | giá trị các item tương ứng |

##### 2.2) Sửa lại

Quay lại bước NHẬP THÔNG TIN và giữ các giá trị đã nhập.

### 3) HOÀN TẤT

> **Màn hình mẫu:** Bạn đã đăng ký thành công thể loại. · Trở về trang chủ


## No4.[Admin] Thể loại > Sửa

### THỂ LOẠI > SỬA

### 1) NHẬP THÔNG TIN

> **Màn hình mẫu:** Mã thể loại · Tên thể loại · Thứ tự hiển thị

#### 0) Trạng thái khởi tạo

Hiển thị biểu mẫu với các giá trị tương ứng trong DB của bản ghi được chọn (ID truyền trên URL). Nếu ID không tồn tại, quay về màn hình tìm kiếm.

**Quyền: chỉ admin (thủ thư).** Kiểm tra $_SESSION['admin'] ở đầu trang / API (phía server); chưa đăng nhập hoặc đang là user thì chuyển về màn hình ĐĂNG NHẬP.

#### 1) Đặc tả giao diện

##### 1.1) Các trường thông tin

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu | Điều kiện kiểm tra | Thông báo lỗi | Diễn giải |
|---|---|---|---|---|---|---|
| 1 | Mã thể loại | Ô nhập văn bản | categories.code | Bắt buộc<br>Tối đa 10 ký tự<br>Chữ in hoa, số<br>Không trùng | Hãy nhập mã thể loại.<br>Không nhập quá 10 ký tự.<br>Mã chỉ gồm chữ in hoa và số.<br>Mã thể loại đã tồn tại. |  |
| 2 | Tên thể loại | Ô nhập văn bản | categories.name | Bắt buộc<br>Tối đa 50 ký tự<br>Không trùng | Hãy nhập tên thể loại.<br>Không nhập quá 50 ký tự.<br>Tên thể loại đã tồn tại. |  |
| 3 | Thứ tự hiển thị | Ô nhập số | categories.sort_order | Bắt buộc<br>Số nguyên 0–999 | Hãy nhập thứ tự.<br>Thứ tự phải là số nguyên từ 0 đến 999. | Số nhỏ hiển thị trước trong danh sách chọn. |

#### 2) Đặc tả thao tác

##### 2.1) Xác nhận

Khi nhấn Xác nhận, gửi biểu mẫu và kiểm tra dữ liệu phía server (PHP) theo các điều kiện trong phần Đặc tả giao diện.

Nếu dữ liệu không hợp lệ, hiển thị thông báo lỗi tại trường tương ứng và giữ lại giá trị đã nhập.

Nếu dữ liệu hợp lệ, chuyển sang bước XÁC NHẬN THÔNG TIN.

### 2) XÁC NHẬN THÔNG TIN

> **Màn hình mẫu:** Mã thể loại · Tên thể loại · Thứ tự hiển thị

#### 0) Trạng thái khởi tạo

Hiển thị các giá trị đã nhập ở bước NHẬP THÔNG TIN (chỉ đọc).

#### 1) Đặc tả giao diện

##### 1.1) Các trường thông tin

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu |
|---|---|---|---|
| 1 | Mã thể loại | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 2 | Tên thể loại | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 3 | Thứ tự hiển thị | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |

#### 2) Đặc tả thao tác

##### 2.1) Cập nhật

Cập nhật bản ghi được chọn (UPDATE). Trước khi lưu, kiểm tra lại các điều kiện không trùng; khi lưu thành công, chuyển sang bước HOÀN TẤT.

Quy tắc cập nhật dữ liệu (UPDATE)

| STT | Bảng | Trường | Giá trị lưu |
|---|---|---|---|
| 1 | categories | code / name / sort_order | giá trị các item tương ứng |

##### 2.2) Sửa lại

Quay lại bước NHẬP THÔNG TIN và giữ các giá trị đã nhập.

### 3) HOÀN TẤT

> **Màn hình mẫu:** Bạn đã cập nhật thành công thể loại. · Trở về trang chủ


## No5.[Admin] Sách > tìm kiếm

### SÁCH > TÌM KIẾM

> **Màn hình mẫu:** Thể loại · Từ khóa · Tình trạng

#### Số sách tìm thấy: XXX

**Màn hình mẫu — bảng danh sách:**

| STT | Ảnh bìa | Tên sách | Tác giả | Thể loại | Vị trí | Số lượng | Đang mượn | Còn lại | Thao tác |
|---|---|---|---|---|---|---|---|---|---|
| 1 | (ảnh) | <span>Lập trình PHP căn bản</span><br><small>ISBN 9786043236501</small> | Phạm Hữu Khang | Công nghệ thông tin | <span class="nw">A1-01</span> | 5 | 0 | <span class="tg ok">Còn 5</span> |  |
| 2 | (ảnh) | <span>MySQL cho người mới bắt đầu</span><br><small>ISBN 9786043157202</small> | Nguyễn Thị Hòa | Công nghệ thông tin | <span class="nw">B2-02</span> | 4 | 3 | <span class="tg ok">Còn 1</span> |  |
| 3 | (ảnh) | <span>Vue.js thực hành</span><br><small>ISBN 9786048043109</small> | Trần Minh Đức | Công nghệ thông tin | <span class="nw">C3-03</span> | 3 | 2 | <span class="tg ok">Còn 1</span> |  |
| 4 | (ảnh) | <span>Cấu trúc dữ liệu và giải thuật</span><br><small>ISBN 9786047342107</small> | Lê Minh Hoàng | Giáo trình | <span class="nw">D4-04</span> | 8 | 0 | <span class="tg ok">Còn 8</span> |  |

#### 0) Trạng thái khởi tạo

**Quyền: chỉ admin (thủ thư).** Kiểm tra $_SESSION['admin'] ở đầu trang / API (phía server); chưa đăng nhập hoặc đang là user thì chuyển về màn hình ĐĂNG NHẬP.

Lấy các bản ghi từ books (JOIN categories, đếm phiếu chưa trả) và hiển thị theo đặc tả kết quả tìm kiếm. Sắp xếp giảm dần theo ID bản ghi.

Có phân trang: mặc định 10 dòng / trang, cho chọn 10 hoặc 20 dòng / trang.

#### 1) Đặc tả giao diện

##### 1.1) Bộ lọc tìm kiếm

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu | Điều kiện kiểm tra | Thông báo lỗi |
|---|---|---|---|---|---|
| 1 | Thể loại | Danh sách chọn | categories |  |  |
| 2 | Từ khóa | Ô nhập văn bản |  |  |  |
| 3 | Tình trạng | Ô chọn (chọn nhiều) | Không chọn = tất cả |  |  |

##### 1.2) Kết quả tìm kiếm

Bấm vào ảnh trong danh sách: mở popup XEM ẢNH hiển thị ảnh cỡ lớn (ảnh gốc, không phải ảnh thu nhỏ) ngay trên màn hình; popup có nút Đóng và nút × ở góc phải, bấm ra ngoài popup cũng đóng.

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu | Diễn giải |
|---|---|---|---|---|
| 1 | Số kết quả tìm kiếm | Nhãn hiển thị | Số bản ghi thỏa mãn điều kiện tìm kiếm |  |
| 2 | STT | Nhãn hiển thị | Số thứ tự tăng dần của bản ghi |  |
| 3 | Ảnh bìa | Nhãn hiển thị | web/cover/{books.cover}; bấm xem ảnh lớn |  |
| 4 | Tên sách | Nhãn hiển thị | books.name, dòng dưới ISBN |  |
| 5 | Tác giả | Nhãn hiển thị | books.author |  |
| 6 | Thể loại | Nhãn hiển thị | categories.name |  |
| 7 | Vị trí | Nhãn hiển thị | books.shelf |  |
| 8 | Số lượng | Nhãn hiển thị | books.quantity |  |
| 9 | Đang mượn | Nhãn hiển thị | COUNT book_transactions của sách có return_actual_date IS NULL |  |
| 10 | Còn lại | Nhãn hiển thị | Số lượng − Đang mượn; nhãn “Còn N” / “Hết” |  |
| 11 | Xóa | nút |  | Thực hiện chức năng xóa |
| 12 | Sửa | nút |  | Thực hiện chức năng edit |

#### 2) Đặc tả thao tác

##### 2.0) Tìm kiếm

Khi nhấn Tìm kiếm, gửi bộ lọc và truy vấn bảng books cùng các bảng liên quan theo điều kiện bên dưới. Trường bỏ trống thì không lọc theo trường đó.

| STT | biểu mẫu search | Kiểu so sánh | trường tương ứng trong DB |
|---|---|---|---|
| 1 | Thể loại | chính xác ( = ) | books.category_id |
| 2 | Từ khóa | gần đúng ( LIKE %% ) | books.name, books.author, books.isbn hoặc books.publisher |
| 3 | Tình trạng | Còn sách: còn lại > 0; Hết sách: còn lại = 0 | books.quantity − số phiếu mượn chưa trả |

##### 2.1) Xóa

Khi nhấn Xóa, hiển thị hộp thoại: “Bạn có chắc chắn muốn xóa sách {thông tin bản ghi được chọn}?”

Nếu nhấn Cancel: sẽ đóng hộp thoại và ko xử lý gì

Nếu chọn OK, xóa bản ghi được chọn trong DB và tải lại danh sách.

Không cho xóa sách đã từng có phiếu mượn (kể cả đã trả) để giữ lịch sử: “Sách đã có lịch sử mượn, không thể xóa.”. Xóa được: xóa luôn tệp ảnh bìa.

##### 2.2) Sửa

Khi nhấn Sửa, chuyển sang màn hình sửa sách. Truyền ID bản ghi được chọn trên URL để tải đúng dữ liệu.


## No6.[Admin] Sách > Đăng ký

### SÁCH > ĐĂNG KÝ

### 1) NHẬP THÔNG TIN

> **Màn hình mẫu:** Thể loại · ISBN · Tên sách · Tác giả · Nhà xuất bản · Năm xuất bản · Vị trí kệ · Số lượng · Ảnh bìa · Mô tả

#### 0) Trạng thái khởi tạo

Hiển thị biểu mẫu trống.

**Quyền: chỉ admin (thủ thư).** Kiểm tra $_SESSION['admin'] ở đầu trang / API (phía server); chưa đăng nhập hoặc đang là user thì chuyển về màn hình ĐĂNG NHẬP.

Các giá trị của thể loại: categories sắp theo sort_order.

#### 1) Đặc tả giao diện

##### 1.1) Các trường thông tin

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu | Điều kiện kiểm tra | Thông báo lỗi | Diễn giải |
|---|---|---|---|---|---|---|
| 1 | Thể loại | Danh sách chọn | categories, sắp theo sort_order | Bắt buộc<br>Có trong bảng categories | Hãy chọn thể loại.<br>Thể loại không hợp lệ. |  |
| 2 | ISBN | Ô nhập văn bản |  | Không bắt buộc<br>10 hoặc 13 chữ số (cho phép nhập dấu gạch ngang)<br>Không trùng | ISBN phải gồm 10 hoặc 13 chữ số.<br>ISBN đã tồn tại. | Mã số sách quốc tế in ở bìa sau. Bỏ dấu gạch ngang rồi mới kiểm tra và lưu. |
| 3 | Tên sách | Ô nhập văn bản |  | Bắt buộc<br>Tối đa 250 ký tự | Hãy nhập tên sách.<br>Không nhập quá 250 ký tự. |  |
| 4 | Tác giả | Ô nhập văn bản |  | Bắt buộc<br>Tối đa 250 ký tự | Hãy nhập tác giả.<br>Không nhập quá 250 ký tự. | Nhiều tác giả: ngăn cách bằng dấu phẩy. |
| 5 | Nhà xuất bản | Ô nhập văn bản |  | Không bắt buộc<br>Tối đa 100 ký tự | Không nhập quá 100 ký tự. |  |
| 6 | Năm xuất bản | Ô nhập số |  | Không bắt buộc<br>Số nguyên từ 1900 đến năm hiện tại | Năm xuất bản không hợp lệ. |  |
| 7 | Vị trí kệ | Ô nhập văn bản |  | Không bắt buộc<br>Tối đa 20 ký tự | Không nhập quá 20 ký tự. | Dãy – kệ – tầng, giúp thủ thư lấy sách và bạn đọc tra cứu. |
| 8 | Số lượng | Ô nhập số |  | Bắt buộc<br>Số nguyên 1–999<br>Khi sửa: ≥ số cuốn đang được mượn | Hãy nhập số lượng.<br>Số lượng phải là số nguyên từ 1 đến 999.<br>Đang có {n} cuốn được mượn, số lượng không được nhỏ hơn {n}. | Tổng số cuốn thư viện có. Số còn lại = số lượng − số cuốn đang được mượn (tính từ phiếu mượn, không lưu cột riêng). |
| 9 | Ảnh bìa | Chọn tệp |  | Không bắt buộc<br>jpg, jpeg, png; tối đa 2MB | Ảnh bìa phải là jpg, jpeg, png và không quá 2MB. | Lưu web/cover, DB chỉ lưu tên tệp. Sửa mà không chọn ảnh: giữ ảnh cũ. |
| 10 | Mô tả | Ô nhập nhiều dòng |  | Không bắt buộc<br>Tối đa 2000 ký tự | Không nhập quá 2000 ký tự. |  |

#### 2) Đặc tả thao tác

##### 2.1) Xác nhận

Khi nhấn Xác nhận, gửi biểu mẫu và kiểm tra dữ liệu phía server (PHP) theo các điều kiện trong phần Đặc tả giao diện.

Nếu dữ liệu không hợp lệ, hiển thị thông báo lỗi tại trường tương ứng và giữ lại giá trị đã nhập.

Nếu dữ liệu hợp lệ, chuyển sang bước XÁC NHẬN THÔNG TIN.

### 2) XÁC NHẬN THÔNG TIN

> **Màn hình mẫu:** Thể loại · ISBN · Tên sách · Tác giả · Nhà xuất bản · Năm xuất bản · Vị trí kệ · Số lượng · Ảnh bìa · Mô tả

#### 0) Trạng thái khởi tạo

Hiển thị các giá trị đã nhập ở bước NHẬP THÔNG TIN (chỉ đọc).

#### 1) Đặc tả giao diện

##### 1.1) Các trường thông tin

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu |
|---|---|---|---|
| 1 | Thể loại | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 2 | ISBN | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 3 | Tên sách | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 4 | Tác giả | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 5 | Nhà xuất bản | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 6 | Năm xuất bản | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 7 | Vị trí kệ | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 8 | Số lượng | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 9 | Ảnh bìa | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 10 | Mô tả | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |

#### 2) Đặc tả thao tác

##### 2.1) Đăng ký

Thêm bản ghi mới (INSERT). Trước khi lưu, kiểm tra lại các điều kiện không trùng; khi lưu thành công, chuyển sang bước HOÀN TẤT.

Quy tắc thêm dữ liệu (INSERT)

| STT | Bảng | Trường | Giá trị lưu |
|---|---|---|---|
| 1 | books | category_id / isbn / name / author / publisher / publish_year / shelf / quantity / description | giá trị các item tương ứng (ISBN đã bỏ dấu gạch ngang; rỗng lưu NULL) |
| 2 | books | cover | tên tệp mới (uniqid() + phần mở rộng) hoặc giữ tên cũ khi sửa không chọn ảnh |

##### 2.2) Sửa lại

Quay lại bước NHẬP THÔNG TIN và giữ các giá trị đã nhập.

### 3) HOÀN TẤT

> **Màn hình mẫu:** Bạn đã đăng ký thành công sách. · Trở về trang chủ


## No7.[Admin] Sách > Sửa

### SÁCH > SỬA

### 1) NHẬP THÔNG TIN

> **Màn hình mẫu:** Thể loại · ISBN · Tên sách · Tác giả · Nhà xuất bản · Năm xuất bản · Vị trí kệ · Số lượng · Ảnh bìa · Mô tả

#### 0) Trạng thái khởi tạo

Hiển thị biểu mẫu với các giá trị tương ứng trong DB của bản ghi được chọn (ID truyền trên URL). Nếu ID không tồn tại, quay về màn hình tìm kiếm.

**Quyền: chỉ admin (thủ thư).** Kiểm tra $_SESSION['admin'] ở đầu trang / API (phía server); chưa đăng nhập hoặc đang là user thì chuyển về màn hình ĐĂNG NHẬP.

Các giá trị của thể loại: categories sắp theo sort_order.

#### 1) Đặc tả giao diện

##### 1.1) Các trường thông tin

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu | Điều kiện kiểm tra | Thông báo lỗi | Diễn giải |
|---|---|---|---|---|---|---|
| 1 | Thể loại | Danh sách chọn | books.category_id | Bắt buộc<br>Có trong bảng categories | Hãy chọn thể loại.<br>Thể loại không hợp lệ. |  |
| 2 | ISBN | Ô nhập văn bản | books.isbn | Không bắt buộc<br>10 hoặc 13 chữ số (cho phép nhập dấu gạch ngang)<br>Không trùng | ISBN phải gồm 10 hoặc 13 chữ số.<br>ISBN đã tồn tại. | Mã số sách quốc tế in ở bìa sau. Bỏ dấu gạch ngang rồi mới kiểm tra và lưu. |
| 3 | Tên sách | Ô nhập văn bản | books.name | Bắt buộc<br>Tối đa 250 ký tự | Hãy nhập tên sách.<br>Không nhập quá 250 ký tự. |  |
| 4 | Tác giả | Ô nhập văn bản | books.author | Bắt buộc<br>Tối đa 250 ký tự | Hãy nhập tác giả.<br>Không nhập quá 250 ký tự. | Nhiều tác giả: ngăn cách bằng dấu phẩy. |
| 5 | Nhà xuất bản | Ô nhập văn bản | books.publisher | Không bắt buộc<br>Tối đa 100 ký tự | Không nhập quá 100 ký tự. |  |
| 6 | Năm xuất bản | Ô nhập số | books.publish_year | Không bắt buộc<br>Số nguyên từ 1900 đến năm hiện tại | Năm xuất bản không hợp lệ. |  |
| 7 | Vị trí kệ | Ô nhập văn bản | books.shelf | Không bắt buộc<br>Tối đa 20 ký tự | Không nhập quá 20 ký tự. | Dãy – kệ – tầng, giúp thủ thư lấy sách và bạn đọc tra cứu. |
| 8 | Số lượng | Ô nhập số | books.quantity | Bắt buộc<br>Số nguyên 1–999<br>Khi sửa: ≥ số cuốn đang được mượn | Hãy nhập số lượng.<br>Số lượng phải là số nguyên từ 1 đến 999.<br>Đang có {n} cuốn được mượn, số lượng không được nhỏ hơn {n}. | Tổng số cuốn thư viện có. Số còn lại = số lượng − số cuốn đang được mượn (tính từ phiếu mượn, không lưu cột riêng). |
| 9 | Ảnh bìa | Chọn tệp | books.cover | Không bắt buộc<br>jpg, jpeg, png; tối đa 2MB | Ảnh bìa phải là jpg, jpeg, png và không quá 2MB. | Lưu web/cover, DB chỉ lưu tên tệp. Sửa mà không chọn ảnh: giữ ảnh cũ. |
| 10 | Mô tả | Ô nhập nhiều dòng | books.description | Không bắt buộc<br>Tối đa 2000 ký tự | Không nhập quá 2000 ký tự. |  |

#### 2) Đặc tả thao tác

##### 2.1) Xác nhận

Khi nhấn Xác nhận, gửi biểu mẫu và kiểm tra dữ liệu phía server (PHP) theo các điều kiện trong phần Đặc tả giao diện.

Nếu dữ liệu không hợp lệ, hiển thị thông báo lỗi tại trường tương ứng và giữ lại giá trị đã nhập.

Nếu dữ liệu hợp lệ, chuyển sang bước XÁC NHẬN THÔNG TIN.

### 2) XÁC NHẬN THÔNG TIN

> **Màn hình mẫu:** Thể loại · ISBN · Tên sách · Tác giả · Nhà xuất bản · Năm xuất bản · Vị trí kệ · Số lượng · Ảnh bìa · Mô tả

#### 0) Trạng thái khởi tạo

Hiển thị các giá trị đã nhập ở bước NHẬP THÔNG TIN (chỉ đọc).

#### 1) Đặc tả giao diện

##### 1.1) Các trường thông tin

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu |
|---|---|---|---|
| 1 | Thể loại | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 2 | ISBN | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 3 | Tên sách | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 4 | Tác giả | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 5 | Nhà xuất bản | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 6 | Năm xuất bản | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 7 | Vị trí kệ | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 8 | Số lượng | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 9 | Ảnh bìa | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 10 | Mô tả | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |

#### 2) Đặc tả thao tác

##### 2.1) Cập nhật

Cập nhật bản ghi được chọn (UPDATE). Trước khi lưu, kiểm tra lại các điều kiện không trùng; khi lưu thành công, chuyển sang bước HOÀN TẤT.

Quy tắc cập nhật dữ liệu (UPDATE)

| STT | Bảng | Trường | Giá trị lưu |
|---|---|---|---|
| 1 | books | category_id / isbn / name / author / publisher / publish_year / shelf / quantity / description | giá trị các item tương ứng (ISBN đã bỏ dấu gạch ngang; rỗng lưu NULL) |
| 2 | books | cover | tên tệp mới (uniqid() + phần mở rộng) hoặc giữ tên cũ khi sửa không chọn ảnh |

##### 2.2) Sửa lại

Quay lại bước NHẬP THÔNG TIN và giữ các giá trị đã nhập.

### 3) HOÀN TẤT

> **Màn hình mẫu:** Bạn đã cập nhật thành công sách. · Trở về trang chủ


## No8.[Admin] Người dùng > tìm kiếm

### NGƯỜI DÙNG > TÌM KIẾM

> **Màn hình mẫu:** Phân loại · Trạng thái · Từ khóa · Yêu cầu reset · Tìm kiếm

#### Số người dùng tìm thấy: XXX

**Màn hình mẫu — bảng danh sách:**

| STT | Mã | Tên người dùng | Email | Phân loại | Trạng thái | Thao tác |
|---|---|---|---|---|---|---|
| 1 | (chưa cấp) | Nguyễn Văn An | user01@example.com | Giáo viên | Chưa kích hoạt | Sửa / Xóa |
| 2 | (chưa cấp) | Trần Văn Hoa | user02@example.com | Sinh viên | Chưa kích hoạt | Sửa / Xóa |
| 3 | (chưa cấp) | Lê Văn Dung | user03@example.com | Giáo viên | Chưa kích hoạt | Sửa / Xóa |
| 4 | (chưa cấp) | Phạm Thị Minh | user04@example.com | Sinh viên | Chưa kích hoạt | Sửa / Xóa |
| 5 | GV005 | Hoàng Thị Hải | user05@example.com | Giáo viên | Bị khóa | Sửa / Mở khóa / Xóa |
| 6 | SV006 | Vũ Thị Cường | user06@example.com | Sinh viên | Hoạt động | Sửa / Khóa / Xóa |
| 7 | GV007 | Đặng Minh Lan | user07@example.com | Giáo viên | Hoạt động | Sửa / Reset mật khẩu / Khóa / Xóa |

#### 0) Trạng thái khởi tạo

Bắt buộc đăng nhập admin. Lấy tất cả users (gồm người dùng do admin thêm và user tự đăng ký), sắp xếp giảm dần theo ID bản ghi; phân trang 10 / 20 dòng.

#### 1) Đặc tả giao diện

##### 1.1) Bộ lọc tìm kiếm

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu | Điều kiện kiểm tra | Thông báo lỗi | Diễn giải |
|---|---|---|---|---|---|---|
| 1 | Phân loại | Danh sách chọn | {Giáo viên, Sinh viên} |  |  |  |
| 2 | Trạng thái | Danh sách chọn | {0: Chưa kích hoạt, 1: Hoạt động, 2: Bị khóa} |  |  |  |
| 3 | Từ khóa | Ô nhập văn bản |  |  |  |  |
| 4 | Yêu cầu reset | Ô chọn | Không chọn |  |  | Chọn: chỉ lấy users có reset_requested = 1 |

##### 1.2) Kết quả tìm kiếm

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu |
|---|---|---|---|
| 1 | Số kết quả tìm kiếm | Nhãn hiển thị | Số bản ghi thỏa mãn điều kiện |
| 2 | Mã | Nhãn hiển thị | users.user_code; rỗng hiển thị “(chưa cấp)” |
| 3 | Tên người dùng | Nhãn hiển thị | users.name |
| 4 | Email | Nhãn hiển thị | users.email |
| 5 | Phân loại | Nhãn hiển thị | tên của users.type |
| 6 | Trạng thái | Nhãn hiển thị | tên của users.status |
| 7 | Sửa | nút |  |
| 8 | Reset mật khẩu | nút | Chỉ hiển thị khi users.reset_requested = 1 (user yêu cầu nhiều lần vẫn chỉ 1 nút) |
| 9 | Khóa / Mở khóa | nút | Hoạt động: Khóa; Bị khóa: Mở khóa; Chưa kích hoạt: không hiển thị |
| 10 | Xóa | nút |  |

#### 2) Đặc tả thao tác

##### 2.0) Tìm kiếm

| STT | biểu mẫu search | Kiểu so sánh | trường tương ứng trong DB |
|---|---|---|---|
| 1 | Phân loại | chính xác ( = ) | users.type |
| 2 | Trạng thái | chính xác ( = ) | users.status |
| 3 | Từ khóa | gần đúng ( LIKE %% ) | users.name, users.email, users.user_code hoặc users.description |
| 4 | Yêu cầu reset | chính xác ( = 1 ) khi được chọn | users.reset_requested |

##### 2.1) Khóa / Mở khóa

Khóa: hộp thoại “Bạn có chắc chắn muốn khóa tài khoản {email}?”; OK: UPDATE users.status = 2. User đang đăng nhập bị đăng xuất ở request kế tiếp và không đăng nhập lại được.

Mở khóa: hộp thoại “Mở khóa tài khoản {email}?”; OK: UPDATE users.status = 1.

Chỉ áp dụng cho user status 1 / 2; điều kiện UPDATE có kèm status hiện tại để tránh xử lý trùng.

##### 2.2) Xóa

Hộp thoại “Bạn có chắc chắn muốn xóa tài khoản {email}?”. Cancel: đóng hộp thoại. OK: kiểm tra ràng buộc bên dưới, xóa bản ghi users, xóa tệp avatar trong web/avatar, tải lại danh sách.

Không cho xóa người dùng đang mượn sách chưa trả (book_transactions có return_actual_date rỗng): “Người dùng đang mượn sách, không thể xóa. Hãy khóa tài khoản.” Người dùng đã có lịch sử mượn: chỉ khóa, không xóa, để giữ lịch sử.

##### 2.3) Sửa

Chuyển sang màn hình No10 (Người dùng > Sửa), truyền ID bản ghi trên URL.

##### 2.4) Reset mật khẩu

Chỉ hiển thị với user có reset_requested = 1. Hộp thoại “Cấp lại mật khẩu cho {email}? Mật khẩu mới sẽ được gửi qua email.”. OK: xử lý theo bảng dưới; xong tải lại danh sách — nút Reset mật khẩu không còn hiển thị.

| Bước | Xử lý |
|---|---|
| 1 | Sinh mật khẩu ngẫu nhiên 10 ký tự gồm chữ hoa, chữ thường, số (dùng random_int(), không dùng rand()) |
| 2 | beginTransaction; UPDATE users SET password = password_hash(mật khẩu mới), reset_requested = 0 WHERE id = :id AND reset_requested = 1 (không cập nhật được dòng nào = đã có admin khác xử lý: báo và dừng) |
| 3 | Gửi email mật khẩu mới (app/common/mail.php) |
| 4 | Gửi thành công: commit, báo “Đã gửi mật khẩu mới tới {email}.”. Gửi lỗi: rollBack (giữ nguyên mật khẩu cũ và cờ yêu cầu), ghi error_log(), báo “Không gửi được email, vui lòng thử lại.” |

Email mật khẩu mới

| STT | Mục | Nội dung |
|---|---|---|
| 1 | Người nhận | users.email |
| 2 | Tiêu đề | [Quản lý thư viện] Mật khẩu mới của bạn |
| 3 | Nội dung | Xin chào {name},<br>Theo yêu cầu của bạn, quản trị viên đã cấp lại mật khẩu.<br>Mật khẩu mới: {mật khẩu mới}<br>Hãy đăng nhập và đổi mật khẩu ngay tại màn hình Hồ sơ.<br>Nếu bạn không yêu cầu, hãy liên hệ quản trị viên. |

Mật khẩu gốc chỉ nằm trong biến tạm để gửi email; không lưu DB, không ghi log, không hiển thị cho admin.


## No9.[Admin] Người dùng > Đăng ký

### NGƯỜI DÙNG > ĐĂNG KÝ

### 1) NHẬP THÔNG TIN

> **Màn hình mẫu:** Họ và tên · Phân loại · Mã người dùng · Email · Mật khẩu ban đầu · Mô tả chi tiết · Avatar

#### 0) Trạng thái khởi tạo

Hiển thị biểu mẫu trống.

Bắt buộc đăng nhập admin.

#### 1) Đặc tả giao diện

##### 1.1) Các trường thông tin

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu | Điều kiện kiểm tra | Thông báo lỗi | Diễn giải |
|---|---|---|---|---|---|---|
| 1 | Họ và tên | Ô nhập văn bản |  | Bắt buộc<br>Tối đa 100 ký tự | Hãy nhập họ và tên.<br>Không nhập quá 100 ký tự. |  |
| 2 | Phân loại | Nút chọn một | {1: Giáo viên, 2: Sinh viên} | Bắt buộc | Hãy chọn phân loại. |  |
| 3 | Mã người dùng | Ô nhập văn bản |  | Bắt buộc<br>Chữ cái / chữ số ASCII, tối đa 10 ký tự<br>Không trùng | Hãy nhập ID.<br>Chỉ nhập không quá 10 ký tự chữ hoặc số tiếng Anh.<br>ID đã tồn tại. | Mã sinh viên / mã giáo viên (users.user_code). |
| 4 | Email | Ô nhập văn bản |  | Bắt buộc<br>Tối đa 100 ký tự<br>Đúng định dạng email<br>Không trùng | Hãy nhập email.<br>Không nhập quá 100 ký tự.<br>Email không đúng định dạng.<br>Email đã được đăng ký. | Kiểm tra định dạng bằng filter_var(FILTER_VALIDATE_EMAIL). |
| 5 | Mật khẩu ban đầu | Ô nhập mật khẩu |  | Bắt buộc<br>Từ 8 đến 32 ký tự<br>Có ít nhất 1 chữ và 1 số | Hãy nhập mật khẩu ban đầu.<br>Mật khẩu từ 8 đến 32 ký tự.<br>Mật khẩu phải có cả chữ và số. | Admin báo mật khẩu cho người dùng; người dùng đổi lại ở màn hình Hồ sơ. |
| 6 | Mô tả chi tiết | Ô nhập nhiều dòng |  | Bắt buộc<br>Tối đa 1000 ký tự | Hãy nhập mô tả chi tiết.<br>Không nhập quá 1000 ký tự. |  |
| 7 | Avatar | Chọn tệp |  | Bắt buộc khi đăng ký; khi sửa được bỏ trống (giữ ảnh cũ)<br>Định dạng jpg, jpeg, png, gif<br>Dung lượng tối đa 2MB | Hãy chọn avatar.<br>Avatar phải là ảnh jpg, jpeg, png hoặc gif.<br>Avatar không vượt quá 2MB. | Kiểm tra cả phần mở rộng và kiểu MIME thật. Lưu web/avatar với tên mới (uniqid()), DB chỉ lưu tên tệp. |

#### 2) Đặc tả thao tác

##### 2.1) Xác nhận

Khi nhấn Xác nhận, gửi biểu mẫu và kiểm tra dữ liệu phía server (PHP) theo các điều kiện trong phần Đặc tả giao diện.

Nếu dữ liệu không hợp lệ, hiển thị thông báo lỗi tại trường tương ứng và giữ lại giá trị đã nhập.

Nếu dữ liệu hợp lệ, chuyển sang bước XÁC NHẬN THÔNG TIN.

### 2) XÁC NHẬN THÔNG TIN

> **Màn hình mẫu:** Họ và tên · Phân loại · Mã người dùng · Email · Mật khẩu ban đầu · Mô tả chi tiết · Avatar

#### 0) Trạng thái khởi tạo

Hiển thị các giá trị đã nhập ở bước NHẬP THÔNG TIN (chỉ đọc).

#### 1) Đặc tả giao diện

##### 1.1) Các trường thông tin

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu |
|---|---|---|---|
| 1 | Họ và tên | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 2 | Phân loại | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 3 | Mã người dùng | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 4 | Email | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 5 | Mật khẩu ban đầu | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 6 | Mô tả chi tiết | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 7 | Avatar | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |

#### 2) Đặc tả thao tác

##### 2.1) Đăng ký

Thêm bản ghi mới (INSERT). Trước khi lưu, kiểm tra lại các điều kiện không trùng; khi lưu thành công, chuyển sang bước HOÀN TẤT.

Quy tắc thêm dữ liệu (INSERT)

| STT | Bảng | Trường | Giá trị lưu |
|---|---|---|---|
| 1 | users | name | giá trị của item "Họ và tên" |
| 2 | users | type | giá trị của item "Phân loại" |
| 3 | users | user_code | giá trị của item "Mã người dùng" |
| 4 | users | email | giá trị của item "Email" |
| 5 | users | password | password_hash() của item "Mật khẩu ban đầu" |
| 6 | users | description | giá trị của item "Mô tả chi tiết" |
| 7 | users | avatar | tên tệp mới trong web/avatar |
| 8 | users | status | 1 (hoạt động ngay, không gửi email kích hoạt) |

##### 2.2) Sửa lại

Quay lại bước NHẬP THÔNG TIN và giữ các giá trị đã nhập.

### 3) HOÀN TẤT

> **Màn hình mẫu:** Bạn đã đăng ký thành công người dùng. · Trở về trang chủ


## No10.[Admin] Người dùng > Sửa

### NGƯỜI DÙNG > SỬA

### 1) NHẬP THÔNG TIN

> **Màn hình mẫu:** Họ và tên · Phân loại · Mã người dùng · Email · Mật khẩu mới · Mô tả chi tiết · Avatar

#### 0) Trạng thái khởi tạo

Hiển thị biểu mẫu với các giá trị tương ứng trong DB của bản ghi được chọn (ID truyền trên URL). Nếu ID không tồn tại, quay về màn hình tìm kiếm.

Bắt buộc đăng nhập admin.

Nếu người dùng là user tự đăng ký chưa có ID / phân loại, admin bổ sung tại đây.

#### 1) Đặc tả giao diện

##### 1.1) Các trường thông tin

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu | Điều kiện kiểm tra | Thông báo lỗi | Diễn giải |
|---|---|---|---|---|---|---|
| 1 | Họ và tên | Ô nhập văn bản | users.name | Bắt buộc<br>Tối đa 100 ký tự | Hãy nhập họ và tên.<br>Không nhập quá 100 ký tự. |  |
| 2 | Phân loại | Nút chọn một | users.type | Bắt buộc | Hãy chọn phân loại. |  |
| 3 | Mã người dùng | Ô nhập văn bản | users.user_code | Bắt buộc<br>Chữ cái / chữ số ASCII, tối đa 10 ký tự<br>Không trùng | Hãy nhập ID.<br>Chỉ nhập không quá 10 ký tự chữ hoặc số tiếng Anh.<br>ID đã tồn tại. | Mã sinh viên / mã giáo viên (users.user_code). |
| 4 | Email | Ô nhập văn bản | users.email | Bắt buộc<br>Tối đa 100 ký tự<br>Đúng định dạng email<br>Không trùng | Hãy nhập email.<br>Không nhập quá 100 ký tự.<br>Email không đúng định dạng.<br>Email đã được đăng ký. | Kiểm tra định dạng bằng filter_var(FILTER_VALIDATE_EMAIL). |
| 5 | Mật khẩu mới | Ô nhập mật khẩu | Bỏ trống | Không bắt buộc (bỏ trống = không đổi)<br>Từ 8 đến 32 ký tự<br>Có ít nhất 1 chữ và 1 số | Mật khẩu từ 8 đến 32 ký tự.<br>Mật khẩu phải có cả chữ và số. |  |
| 6 | Mô tả chi tiết | Ô nhập nhiều dòng | users.description | Bắt buộc<br>Tối đa 1000 ký tự | Hãy nhập mô tả chi tiết.<br>Không nhập quá 1000 ký tự. |  |
| 7 | Avatar | Chọn tệp | users.avatar | Bắt buộc khi đăng ký; khi sửa được bỏ trống (giữ ảnh cũ)<br>Định dạng jpg, jpeg, png, gif<br>Dung lượng tối đa 2MB | Hãy chọn avatar.<br>Avatar phải là ảnh jpg, jpeg, png hoặc gif.<br>Avatar không vượt quá 2MB. | Kiểm tra cả phần mở rộng và kiểu MIME thật. Lưu web/avatar với tên mới (uniqid()), DB chỉ lưu tên tệp. |

#### 2) Đặc tả thao tác

##### 2.1) Xác nhận

Khi nhấn Xác nhận, gửi biểu mẫu và kiểm tra dữ liệu phía server (PHP) theo các điều kiện trong phần Đặc tả giao diện.

Nếu dữ liệu không hợp lệ, hiển thị thông báo lỗi tại trường tương ứng và giữ lại giá trị đã nhập.

Nếu dữ liệu hợp lệ, chuyển sang bước XÁC NHẬN THÔNG TIN.

### 2) XÁC NHẬN THÔNG TIN

> **Màn hình mẫu:** Họ và tên · Phân loại · Mã người dùng · Email · Mật khẩu mới · Mô tả chi tiết · Avatar

#### 0) Trạng thái khởi tạo

Hiển thị các giá trị đã nhập ở bước NHẬP THÔNG TIN (chỉ đọc).

#### 1) Đặc tả giao diện

##### 1.1) Các trường thông tin

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu |
|---|---|---|---|
| 1 | Họ và tên | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 2 | Phân loại | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 3 | Mã người dùng | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 4 | Email | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 5 | Mật khẩu mới | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 6 | Mô tả chi tiết | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 7 | Avatar | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |

#### 2) Đặc tả thao tác

##### 2.1) Cập nhật

Cập nhật bản ghi được chọn (UPDATE). Trước khi lưu, kiểm tra lại các điều kiện không trùng; khi lưu thành công, chuyển sang bước HOÀN TẤT.

Quy tắc cập nhật dữ liệu (UPDATE)

| STT | Bảng | Trường | Giá trị lưu |
|---|---|---|---|
| 1 | users | name | giá trị của item "Họ và tên" |
| 2 | users | type | giá trị của item "Phân loại" |
| 3 | users | user_code | giá trị của item "Mã người dùng" |
| 4 | users | email | giá trị của item "Email" |
| 5 | users | password | password_hash() của item "Mật khẩu mới"; bỏ trống thì không cập nhật |
| 6 | users | description | giá trị của item "Mô tả chi tiết" |
| 7 | users | avatar | tên tệp mới trong web/avatar; không chọn thì giữ ảnh cũ |

##### 2.2) Sửa lại

Quay lại bước NHẬP THÔNG TIN và giữ các giá trị đã nhập.

### 3) HOÀN TẤT

> **Màn hình mẫu:** Bạn đã cập nhật thành công người dùng. · Trở về trang chủ


## No11.[Admin] Mượn sách

### MƯỢN SÁCH

### 1) NHẬP THÔNG TIN

> **Màn hình mẫu:** Bạn đọc · [dòng thông tin: loại, đang mượn / tối đa, quá hạn] · Sách · [còn lại] · Ngày mượn · Hạn trả · Ghi chú · Xác nhận

#### 0) Trạng thái khởi tạo

**Quyền: chỉ admin (thủ thư).** Kiểm tra $_SESSION['admin'] ở đầu trang / API (phía server); chưa đăng nhập hoặc đang là user thì chuyển về màn hình ĐĂNG NHẬP.

Ngày mượn = hôm nay (chỉ đọc). Hạn trả để trống cho tới khi chọn bạn đọc; chọn xong tự điền = hôm nay + loan_rules.loan_days của loại bạn đọc.

#### 1) Đặc tả giao diện

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu | Điều kiện kiểm tra | Thông báo lỗi | Diễn giải |
|---|---|---|---|---|---|---|
| 1 | Bạn đọc | Danh sách chọn có ô tìm (theo mã / tên / email) | users có status = 1; hiển thị “mã – tên (loại)” | Bắt buộc<br>Tồn tại, đang hoạt động | Hãy chọn bạn đọc.<br>Tài khoản bạn đọc không hoạt động. | Chọn xong hiển thị dòng thông tin (gọi API, JSON): loại bạn đọc, số cuốn đang mượn / tối đa, số phiếu quá hạn |
| 2 | Sách | Danh sách chọn có ô tìm (theo tên / ISBN / tác giả) | books có còn lại > 0; hiển thị “tên – tác giả (còn N)” | Bắt buộc<br>Còn lại > 0 | Hãy chọn sách.<br>Sách đã được mượn hết. |  |
| 3 | Ngày mượn | Nhãn hiển thị | Hôm nay (giờ server) |  |  | Không cho nhập lùi ngày |
| 4 | Hạn trả | Ô chọn ngày | Hôm nay + loan_days | Bắt buộc<br>> Ngày mượn<br>≤ Ngày mượn + loan_days | Hãy chọn hạn trả.<br>Hạn trả phải sau ngày mượn.<br>{Loại bạn đọc} được mượn tối đa {n} ngày. | Được chọn ngắn hơn mặc định (vd mượn đọc tại chỗ vài ngày) |
| 5 | Ghi chú | Ô nhập nhiều dòng |  | Không bắt buộc<br>Tối đa 500 ký tự | Không nhập quá 500 ký tự. | Tình trạng sách lúc mượn (rách bìa, ghi chú…) |

##### 1.2) Kiểm tra quy định mượn (phía server, khi Xác nhận và lại khi Lưu)

| STT | Điều kiện | Thông báo lỗi |
|---|---|---|
| 1 | Bạn đọc không có phiếu quá hạn (chưa trả và hạn trả < hôm nay) | Bạn đọc đang có {n} sách quá hạn, cần trả trước khi mượn thêm. |
| 2 | Số phiếu chưa trả của bạn đọc < loan_rules.max_books | Bạn đọc đã mượn đủ {max} cuốn. |
| 3 | Bạn đọc không đang mượn chính đầu sách này | Bạn đọc đang mượn sách này. |
| 4 | Sách còn lại > 0 | Sách đã được mượn hết. |

#### 2) Đặc tả thao tác

##### 2.1) Xác nhận

Hợp lệ thì chuyển sang XÁC NHẬN THÔNG TIN.

### 2) XÁC NHẬN THÔNG TIN

Hiển thị (chỉ đọc) bạn đọc, sách (kèm vị trí kệ để thủ thư lấy sách), ngày mượn, hạn trả, ghi chú.

##### 2.1) Lưu phiếu mượn

Trong 1 transaction: SELECT books … FOR UPDATE; kiểm tra lại 4 điều kiện ở 1.2; INSERT book_transactions; commit. Điều kiện không còn đúng (vd cuốn cuối vừa được người khác mượn): rollBack, quay lại bước 1 với thông báo.

| STT | Bảng | Trường | Giá trị lưu |
|---|---|---|---|
| 1 | book_transactions | book_id / user_id | sách, bạn đọc đã chọn |
| 2 | book_transactions | borrowed_date | ngày hiện tại (server) |
| 3 | book_transactions | return_plan_date | giá trị item Hạn trả |
| 4 | book_transactions | renew_count | 0 |
| 5 | book_transactions | lend_admin_id | admin đang đăng nhập |
| 6 | book_transactions | description | giá trị item Ghi chú |

##### 2.2) Sửa lại

Quay lại bước 1, giữ giá trị.

### 3) HOÀN TẤT

> **Màn hình mẫu:** Đã lập phiếu mượn: {tên sách} cho {bạn đọc}, hạn trả {ngày}. · Mượn tiếp cho bạn đọc này · Về Sổ cái


## No12.[Admin] Sổ cái mượn – trả

### SỔ CÁI MƯỢN – TRẢ

> **Màn hình mẫu:** Sách · Bạn đọc · Tình trạng · Số ngày quá hạn · Ngày mượn từ · đến · Tìm kiếm · Mượn sách · [Danh sách phiếu mượn] · Trả · Gia hạn

#### 0) Trạng thái khởi tạo

**Quyền: chỉ admin (thủ thư).** Kiểm tra $_SESSION['admin'] ở đầu trang / API (phía server); chưa đăng nhập hoặc đang là user thì chuyển về màn hình ĐĂNG NHẬP.

Mặc định lọc Tình trạng = Đang mượn + Quá hạn, sắp hạn trả tăng dần (phiếu sắp / đã quá hạn lên đầu). Phân trang 10 / 20.

#### 1) Đặc tả giao diện

##### 1.1) Bộ lọc

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu | Điều kiện kiểm tra | Thông báo lỗi | Diễn giải |
|---|---|---|---|---|---|---|
| 1 | Sách | Ô nhập văn bản |  |  |  | Tên sách hoặc ISBN (gần đúng) |
| 2 | Bạn đọc | Ô nhập văn bản |  |  |  | Mã, tên hoặc email bạn đọc (gần đúng) |
| 3 | Tình trạng | Ô chọn (chọn nhiều) | Chọn sẵn Đang mượn, Quá hạn |  |  | Đang mượn / Quá hạn / Đã trả (gồm cả trả muộn) |
| 4 | Số ngày quá hạn | Danh sách chọn | {1–3 ngày, 4–7 ngày, 8–14 ngày, Trên 14 ngày} |  |  | Chỉ áp dụng cho phiếu Quá hạn |
| 5 | Ngày mượn từ / đến | Ô chọn ngày |  | Từ ≤ Đến | Ngày mượn từ phải trước hoặc bằng ngày mượn đến. |  |

##### 1.2) Kết quả

| STT | Cột | Nguồn dữ liệu |
|---|---|---|
| 1 | Sách | books.name, dòng dưới ISBN |
| 2 | Bạn đọc | users.user_code – users.name |
| 3 | Ngày mượn | borrowed_date |
| 4 | Hạn trả | return_plan_date |
| 5 | Ngày trả | return_actual_date; chưa trả “—” |
| 6 | Gia hạn | renew_count (lần) |
| 7 | Tình trạng | Đang mượn / Quá hạn N ngày (đỏ) / Đã trả / Trả muộn N ngày (cam) — xem Đối chiếu nghiệp vụ |
| 8 | Thao tác | Trả: phiếu chưa trả. Gia hạn: phiếu chưa trả, chưa quá hạn, renew_count < max_renew |

#### 2) Đặc tả thao tác

##### 2.0) Tìm kiếm

| STT | biểu mẫu search | Điều kiện |
|---|---|---|
| 1 | Sách | books.name LIKE hoặc books.isbn LIKE |
| 2 | Bạn đọc | users.user_code / users.name / users.email LIKE |
| 3 | Tình trạng | Đang mượn: return_actual_date IS NULL AND return_plan_date >= CURDATE(); Quá hạn: return_actual_date IS NULL AND return_plan_date < CURDATE(); Đã trả: return_actual_date IS NOT NULL |
| 4 | Số ngày quá hạn | DATEDIFF(CURDATE(), return_plan_date) BETWEEN 1 AND 3 / 4 AND 7 / 8 AND 14 / > 14 (cùng điều kiện chưa trả) |
| 5 | Ngày mượn từ / đến | borrowed_date >= / <= |

##### 2.1) Trả

Hộp thoại “Xác nhận bạn đọc {tên} trả sách {tên sách}?” (phiếu quá hạn: thêm dòng “Trả muộn N ngày”). OK: fetch POST ledger.php (action = return): UPDATE book_transactions SET return_actual_date = CURDATE(), return_admin_id = :admin WHERE id = :id AND return_actual_date IS NULL; rowCount() = 0 → “Phiếu đã được trả trước đó.” Thành công: cập nhật dòng (tình trạng, ẩn nút).

##### 2.2) Gia hạn

Hộp thoại “Gia hạn sách {tên sách} đến {hạn mới}?” (hạn mới = hạn trả + loan_rules.renew_days). OK: fetch POST ledger.php (action = renew): UPDATE … SET return_plan_date = DATE_ADD(return_plan_date, INTERVAL :days DAY), renew_count = renew_count + 1 WHERE id = :id AND return_actual_date IS NULL AND return_plan_date >= CURDATE() AND renew_count < :max_renew; rowCount() = 0 → “Phiếu không đủ điều kiện gia hạn.” Hàm kiểm tra dùng chung với màn hình [User] Sách của tôi.

##### 2.3) Mượn sách

Chuyển sang màn hình [Admin] Mượn sách.


## No13.[Admin] Lịch sử mượn

### LỊCH SỬ MƯỢN

> **Màn hình mẫu:** Sách · Bạn đọc · Từ ngày · Đến ngày · Tìm kiếm · Số kết quả … · Hiển thị [Theo sách / Theo bạn đọc] · [Bảng tổng hợp] · Chi tiết (popup)

#### 0) Trạng thái khởi tạo

**Quyền: chỉ admin (thủ thư).** Kiểm tra $_SESSION['admin'] ở đầu trang / API (phía server); chưa đăng nhập hoặc đang là user thì chuyển về màn hình ĐĂNG NHẬP.

Mặc định 12 tháng gần nhất, hiển thị Theo sách. Tổng hợp book_transactions theo khoảng ngày mượn.

#### 1) Đặc tả giao diện

| STT | Thành phần | Nội dung |
|---|---|---|
| 1 | Bộ lọc | Sách (tên / ISBN), Bạn đọc (mã / tên), Ngày mượn từ – đến (Từ ≤ Đến) |
| 2 | Hiển thị | Ô chọn cuối dòng số kết quả: Theo sách (mặc định) / Theo bạn đọc; đổi kiểu không tải lại trang |
| 3 | Theo sách | Mỗi đầu sách 1 dòng: Tên sách, Thể loại, Số lượt mượn, Đang mượn, Số lần trả muộn, Lần mượn gần nhất, nút Chi tiết. Sắp số lượt mượn giảm dần (sách được mượn nhiều nhất lên đầu) |
| 4 | Theo bạn đọc | Mỗi bạn đọc 1 dòng: Mã – tên, Loại, Số lượt mượn, Đang mượn, Số lần trả muộn, Lần mượn gần nhất, nút Chi tiết |
| 5 | Popup Chi tiết | Danh sách phiếu của sách / bạn đọc đó trong khoảng lọc: bạn đọc (hoặc sách), ngày mượn, hạn trả, ngày trả, gia hạn, tình trạng; nút × và Đóng |

#### 2) Đặc tả thao tác

Tìm kiếm: GROUP BY book_id (hoặc user_id) với COUNT / SUM(CASE …) / MAX(borrowed_date). Chi tiết: fetch GET ledger_history.php?book_id=… (hoặc user_id=…) trả JSON, đổ vào popup.


## No14.[User] Đăng ký

### USER > ĐĂNG KÝ TÀI KHOẢN

### 1) NHẬP THÔNG TIN

> **Màn hình mẫu:** Email · Mật khẩu · Nhập lại mật khẩu · Họ và tên · Avatar

#### 0) Trạng thái khởi tạo

Hiển thị biểu mẫu trống.

Không cần đăng nhập. User đang đăng nhập thì chuyển sang màn hình Hồ sơ.

#### 1) Đặc tả giao diện

##### 1.1) Các trường thông tin

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu | Điều kiện kiểm tra | Thông báo lỗi | Diễn giải |
|---|---|---|---|---|---|---|
| 1 | Email | Ô nhập văn bản |  | Bắt buộc<br>Tối đa 100 ký tự<br>Đúng định dạng email<br>Không trùng | Hãy nhập email.<br>Không nhập quá 100 ký tự.<br>Email không đúng định dạng.<br>Email đã được đăng ký. | Kiểm tra định dạng bằng filter_var(FILTER_VALIDATE_EMAIL). |
| 2 | Mật khẩu | Ô nhập mật khẩu |  | Bắt buộc<br>Từ 8 đến 32 ký tự<br>Có ít nhất 1 chữ và 1 số | Hãy nhập mật khẩu.<br>Mật khẩu từ 8 đến 32 ký tự.<br>Mật khẩu phải có cả chữ và số. |  |
| 3 | Nhập lại mật khẩu | Ô nhập mật khẩu |  | Bắt buộc<br>Giống Mật khẩu | Hãy nhập lại mật khẩu.<br>Mật khẩu nhập lại không khớp. | Không lưu vào DB. |
| 4 | Họ và tên | Ô nhập văn bản |  | Bắt buộc<br>Tối đa 100 ký tự | Hãy nhập họ và tên.<br>Không nhập quá 100 ký tự. |  |
| 5 | Avatar | Chọn tệp |  | Không bắt buộc<br>Định dạng jpg, jpeg, png, gif<br>Dung lượng tối đa 2MB | Avatar phải là ảnh jpg, jpeg, png hoặc gif.<br>Avatar không vượt quá 2MB. | Kiểm tra cả phần mở rộng và kiểu MIME thật. Lưu web/avatar với tên mới (uniqid()), DB chỉ lưu tên tệp. |

Trường hợp email đã tồn tại nhưng là tài khoản chưa kích hoạt và đã đăng ký quá 1 ngày (batch chưa kịp xóa): xóa bản ghi cũ (và tệp avatar cũ) rồi cho đăng ký lại, không báo trùng.

#### 2) Đặc tả thao tác

##### 2.1) Xác nhận

Khi nhấn Xác nhận, gửi biểu mẫu và kiểm tra dữ liệu phía server (PHP) theo các điều kiện trong phần Đặc tả giao diện.

Nếu dữ liệu không hợp lệ, hiển thị thông báo lỗi tại trường tương ứng và giữ lại giá trị đã nhập.

Nếu dữ liệu hợp lệ, chuyển sang bước XÁC NHẬN THÔNG TIN.

### 2) XÁC NHẬN THÔNG TIN

> **Màn hình mẫu:** Email · Mật khẩu · Nhập lại mật khẩu · Họ và tên · Avatar

#### 0) Trạng thái khởi tạo

Hiển thị các giá trị đã nhập ở bước NHẬP THÔNG TIN (chỉ đọc).

#### 1) Đặc tả giao diện

##### 1.1) Các trường thông tin

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu |
|---|---|---|---|
| 1 | Email | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 2 | Mật khẩu | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 3 | Nhập lại mật khẩu | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 4 | Họ và tên | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |
| 5 | Avatar | Nhãn hiển thị | Giá trị đã nhập ở bước NHẬP THÔNG TIN |

#### 2) Đặc tả thao tác

##### 2.1) Đăng ký

Thêm bản ghi mới (INSERT). Trước khi lưu, kiểm tra lại các điều kiện không trùng; khi lưu thành công, chuyển sang bước HOÀN TẤT.

Quy tắc thêm dữ liệu (INSERT)

| STT | Bảng | Trường | Giá trị lưu |
|---|---|---|---|
| 1 | users | email | giá trị của item "Email" |
| 2 | users | password | password_hash() của item "Mật khẩu" |
| 3 | users | name | giá trị của item "Họ và tên" |
| 4 | users | avatar | tên tệp mới trong web/avatar, hoặc rỗng nếu không chọn |
| 5 | users | status | 0 (chưa kích hoạt) |
| 6 | users | activation_token | bin2hex(random_bytes(32)) |
| 7 | users | token_expired | thời điểm hiện tại + 24 giờ |
| 8 | users | type | 1 (mặc định; admin sửa sau) |

Gửi email kích hoạt (sau khi INSERT thành công)

| STT | Mục | Nội dung |
|---|---|---|
| 1 | Người nhận | users.email vừa đăng ký |
| 2 | Tiêu đề | [Quản lý thư viện] Kích hoạt tài khoản |
| 3 | Nội dung | Xin chào {name},<br>Bạn vừa đăng ký tài khoản bằng email này. Bấm vào liên kết sau để kích hoạt (hiệu lực 24 giờ; quá hạn tài khoản sẽ bị xóa):<br>http://localhost/final-api/user/activate.php?token={activation_token}<br>Nếu bạn không đăng ký, hãy bỏ qua email này. |

Gửi email dùng hàm chung trong app/common/mail.php. Gửi thất bại: xóa bản ghi vừa INSERT, ghi error_log() và báo “Không gửi được email kích hoạt, vui lòng thử lại sau.” (không in lỗi chi tiết ra màn hình).

##### 2.2) Sửa lại

Quay lại bước NHẬP THÔNG TIN và giữ các giá trị đã nhập.

### 3) HOÀN TẤT

> **Màn hình mẫu:** Đăng ký thành công. Email kích hoạt đã được gửi tới {email}. Vui lòng bấm vào liên kết trong email trong vòng 24 giờ. · Đến trang đăng nhập


## No15.[User] Kích hoạt email

### USER > KÍCH HOẠT EMAIL

> **Màn hình mẫu:** Kích hoạt tài khoản thành công · Đăng nhập · Liên kết không hợp lệ · Liên kết đã hết hạn · Đăng ký lại

#### 0) Trạng thái khởi tạo

User mở link activate.php?token=... trong email. Lấy token từ $_GET['token'] và tìm users có activation_token = :token AND status = 0 (prepared statement). Không cần đăng nhập.

#### 1) Đặc tả giao diện

| STT | Trường hợp | Điều kiện | Hiển thị |
|---|---|---|---|
| 1 | Thành công | Tìm thấy bản ghi và token_expired ≥ thời điểm hiện tại | “Kích hoạt tài khoản thành công. Bạn có thể đăng nhập.” + link Đăng nhập |
| 2 | Không hợp lệ | Không có token, hoặc không tìm thấy (sai token / đã kích hoạt / đã bị batch xóa) | “Liên kết kích hoạt không hợp lệ hoặc đã được sử dụng.” |
| 3 | Hết hạn | Tìm thấy nhưng token_expired < thời điểm hiện tại | “Liên kết kích hoạt đã hết hạn. Vui lòng đăng ký lại.” + link Đăng ký |

#### 2) Đặc tả thao tác

##### 2.1) Kích hoạt (trường hợp 1)

Quy tắc cập nhật dữ liệu (UPDATE)

| STT | Bảng | Trường | Giá trị lưu |
|---|---|---|---|
| 1 | users | status | 1 |
| 2 | users | activation_token | "" (token chỉ dùng 1 lần) |
| 3 | users | token_expired | NULL |

##### 2.2) Hết hạn (trường hợp 3)

Không gửi lại link: tài khoản chưa kích hoạt quá 1 ngày sẽ bị batch xóa; user đăng ký lại bằng cùng email (xem No14 — trường hợp email cũ chưa kích hoạt quá 1 ngày).


## No16.[User] Hồ sơ

### USER > HỒ SƠ

### 1) THÔNG TIN TÀI KHOẢN

> **Màn hình mẫu:** Email · Mã · Phân loại · Họ và tên · Avatar · Cập nhật

#### 0) Trạng thái khởi tạo

Bắt buộc đăng nhập user. Hiển thị thông tin của chính user đang đăng nhập (lấy id từ session, không nhận id trên URL).

Mở từ mục My Profile trong menu con ở góc phải header (bấm vào tên user).

Thông tin người đăng nhập nằm ở **góc phải header** của màn hình (không còn hiển thị trong thân trang):

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu | Diễn giải |
|---|---|---|---|---|
| 1 | Avatar | Hình ảnh tròn 32 × 32 px | web/avatar/{users.avatar} | Chưa có ảnh: icon mặc định hình người màu xám mờ (kiểu Facebook) |
| 2 | Tên đăng nhập | Nút (mở menu con) | users.name | Bấm vào tên: mở / đóng menu con; bấm ra ngoài thì đóng |
| 3 | Thời gian đăng nhập | Nhãn hiển thị (dòng đầu menu con) | Thời điểm đăng nhập thành công, định dạng Y-m-d H:i |  |
| 4 | My Profile | Mục menu con |  | Chuyển sang màn hình Hồ sơ (màn hình này) |
| 5 | Logout | Mục menu con |  | Xóa $_SESSION['user'], chuyển về màn hình ĐĂNG NHẬP (No1) |

#### 1) Đặc tả giao diện

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu | Điều kiện kiểm tra | Thông báo lỗi | Diễn giải |
|---|---|---|---|---|---|---|
| 1 | Email | Nhãn hiển thị | users.email |  |  | Không cho đổi email |
| 2 | Mã | Nhãn hiển thị | users.user_code |  |  | Chưa có thì hiển thị “(chưa cấp)” |
| 3 | Phân loại | Nhãn hiển thị | tên của users.type |  |  |  |
| 4 | Họ và tên | Ô nhập văn bản | users.name | Bắt buộc<br>Tối đa 100 ký tự | Hãy nhập họ và tên.<br>Không nhập quá 100 ký tự. |  |
| 5 | Avatar | Chọn tệp | users.avatar (hiển thị ảnh hiện tại) | Không bắt buộc (bỏ trống = giữ ảnh cũ)<br>Định dạng jpg, jpeg, png, gif<br>Tối đa 2MB | Avatar phải là ảnh jpg, jpeg, png hoặc gif.<br>Avatar không vượt quá 2MB. |  |

#### 2) Đặc tả thao tác

##### 2.1) Cập nhật

Validate phía PHP. Hợp lệ: UPDATE users.name (và users.avatar nếu chọn ảnh mới, xóa tệp ảnh cũ), cập nhật lại $_SESSION['user'], hiển thị “Đã cập nhật hồ sơ.”

### 2) ĐỔI MẬT KHẨU

#### 1) Đặc tả giao diện

| STT | Tên trường | Kiểu dữ liệu | Giá trị ban đầu / Nguồn dữ liệu | Điều kiện kiểm tra | Thông báo lỗi | Diễn giải |
|---|---|---|---|---|---|---|
| 1 | Mật khẩu hiện tại | Ô nhập mật khẩu |  | Bắt buộc<br>Đúng mật khẩu hiện tại | "Hãy nhập mật khẩu hiện tại."<br>"Mật khẩu hiện tại không đúng." | password_verify() với users.password |
| 2 | Mật khẩu mới | Ô nhập mật khẩu |  | Bắt buộc<br>Từ 8 đến 32 ký tự<br>Có chữ và số<br>Khác mật khẩu hiện tại | "Hãy nhập mật khẩu mới."<br>"Mật khẩu từ 8 đến 32 ký tự."<br>"Mật khẩu phải có cả chữ và số."<br>"Mật khẩu mới phải khác mật khẩu hiện tại." |  |
| 3 | Nhập lại mật khẩu mới | Ô nhập mật khẩu |  | Bắt buộc<br>Giống Mật khẩu mới | "Hãy nhập lại mật khẩu mới."<br>"Mật khẩu nhập lại không khớp." |  |

#### 2) Đặc tả thao tác

##### 2.1) Đổi mật khẩu

Hợp lệ: UPDATE users.password = password_hash(mật khẩu mới), session_regenerate_id(true), hiển thị “Đã đổi mật khẩu.”


## No17.[User] Tra cứu sách

### TRA CỨU SÁCH

> **Màn hình mẫu:** Thể loại · Từ khóa · Chỉ sách còn có thể mượn · Tìm kiếm · [Danh sách sách] · Chi tiết sách (popup)

#### 0) Trạng thái khởi tạo

Xem được cả khi chưa đăng nhập (tra cứu công khai); đã đăng nhập thì header hiển thị tài khoản. Sắp sách mới nhập lên đầu, phân trang 10 / 20. Chỉ đọc — mượn sách làm tại quầy thủ thư.

#### 1) Đặc tả giao diện

| STT | Thành phần | Nội dung |
|---|---|---|
| 1 | Bộ lọc | Thể loại (categories), Từ khóa (tên, tác giả, ISBN, NXB — gần đúng), ô chọn “Chỉ sách còn có thể mượn” (còn lại > 0) |
| 2 | Cột | Ảnh bìa (bấm xem lớn), Tên sách (link mở popup chi tiết), Tác giả, Thể loại, NXB / năm, Vị trí kệ, Tình trạng: “Còn N / tổng” (xanh) hoặc “Hết — dự kiến có lại {hạn trả sớm nhất}” (xám) |
| 3 | Popup chi tiết | Ảnh bìa, tên, tác giả, ISBN, thể loại, NXB, năm, vị trí kệ, mô tả, tình trạng; nút × và Đóng |

#### 2) Đặc tả thao tác

Tìm kiếm: GET opac.php; Từ khóa dùng prepared statement LIKE. Chi tiết: fetch GET opac.php?id=… trả JSON. “Dự kiến có lại” = MIN(return_plan_date) của các phiếu chưa trả của sách.


## No18.[User] Sách của tôi

### SÁCH CỦA TÔI

> **Màn hình mẫu:** [Thẻ: Đang mượn x / tối đa · Quá hạn · Hạn trả gần nhất] · Đang mượn (Gia hạn) · Lịch sử đã trả

#### 0) Trạng thái khởi tạo

**Quyền: chỉ user (bạn đọc).** Kiểm tra $_SESSION['user'] và users.status = 1 ở đầu trang / API; chưa đăng nhập thì chuyển về ĐĂNG NHẬP. Chỉ xem / thao tác trên phiếu mượn của chính mình (user_id = :uid lấy từ session).

Lấy book_transactions của user (JOIN books) và loan_rules theo users.type. Không có dữ liệu: “Bạn chưa mượn sách nào.”

#### 1) Đặc tả giao diện

| STT | Thành phần | Nội dung |
|---|---|---|
| 1 | Thẻ | Đang mượn x / max_books; Quá hạn (số phiếu, đỏ nếu > 0, kèm dòng “Hãy trả sách quá hạn để được mượn tiếp”); Hạn trả gần nhất |
| 2 | Đang mượn | Phiếu chưa trả, sắp hạn trả tăng dần: Sách, Ngày mượn, Hạn trả, Đã gia hạn (lần / tối đa), Tình trạng (Đang mượn / Còn N ngày / Quá hạn N ngày), nút Gia hạn |
| 3 | Nút Gia hạn | Chỉ hiện khi chưa quá hạn và renew_count < max_renew; hết lượt: chữ xám “Đã gia hạn” |
| 4 | Lịch sử đã trả | Phiếu đã trả, sắp ngày trả giảm dần, phân trang 10: Sách, Ngày mượn, Hạn trả, Ngày trả, Kết quả (Đúng hạn / Trả muộn N ngày) |

#### 2) Đặc tả thao tác

##### 2.1) Gia hạn

Hộp thoại “Gia hạn {tên sách} đến {hạn mới}?”. fetch POST my_books.php (action = renew): giống gia hạn ở Sổ cái nhưng thêm điều kiện **user_id = :uid** (không gia hạn được phiếu của người khác dù sửa ID). Thành công: cập nhật hạn trả và nút trên dòng.


## BATCH.Xóa user chưa kích hoạt

### BATCH > XÓA USER CHƯA KÍCH HOẠT

Chương trình chạy nền (cron), không có giao diện.

| STT | Mục | Nội dung |
|---|---|---|
| 1 | Tệp | final-api/batch/delete_inactive_users.php |
| 2 | Lịch chạy | Mỗi giờ, phút 0. Linux: crontab `0 * * * * php /var/www/final-api/batch/delete_inactive_users.php`. Windows / XAMPP: Task Scheduler chạy `C:\xampp\php\php.exe C:\xampp\htdocs\final-api\batch\delete_inactive_users.php` mỗi 1 giờ |
| 3 | Cách chạy | Chỉ chạy bằng PHP CLI: đầu tệp kiểm tra php_sapi_name() !== 'cli' thì exit (không cho gọi qua trình duyệt) |
| 4 | Đối tượng | users có status = 0 AND created < NOW() - INTERVAL 1 DAY |
| 5 | Nhật ký | Ghi 1 dòng mỗi lần chạy vào final-api/batch/log/delete_inactive_users.log: “Y-m-d H:i:s  deleted N users” hoặc “Y-m-d H:i:s  ERROR …” |

#### Xử lý

| Bước | Xử lý |
|---|---|
| 1 | Kết nối DB (app/common/db.php), beginTransaction |
| 2 | SELECT id, email, avatar FROM users WHERE status = 0 AND created < NOW() - INTERVAL 1 DAY |
| 3 | DELETE FROM users WHERE status = 0 AND created < NOW() - INTERVAL 1 DAY |
| 4 | commit; sau đó xóa các tệp avatar (nếu có) trong web/avatar của những user vừa xóa |
| 5 | Ghi nhật ký số user đã xóa; exit(0) |
| 6 | Lỗi (try / catch PDOException): rollBack, ghi error_log() và nhật ký ERROR, exit(1) |

Điều kiện status = 0 nằm trong cả câu DELETE: user kích hoạt đúng lúc batch đang chạy không bị xóa nhầm.

Kiểm thử: tạo user status = 0 với created lùi 25 giờ, chạy `php delete_inactive_users.php` bằng tay, kiểm tra bản ghi đã bị xóa và nhật ký có dòng deleted 1 users.
