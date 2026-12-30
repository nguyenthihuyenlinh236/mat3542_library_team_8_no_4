# Vue foundation — WEB-006

Node **26.x**, Vue **3.5.47** (lockfile thật). Không dùng Node 24 thay yêu cầu assignment.

```sh
cd final-frontend
npm ci
npm run dev
npm test
npm run build
npm run preview
```

## Router và layout

- History routes: `/` → `/login`, `/login`, `/admin`, `/user`; URL khác hiển thị không tìm thấy, không giả chức năng.
- App chỉ chứa main/RouterView và skip link. Không bọc thêm Header: AdminHome/UserHome của Linh đã chứa Header.
- LoginView.vue, AdminHome.vue, UserHome.vue, components/Header.vue thuộc Linh (#9 / #40), chưa có trong dev baseline `26d4aa7`. Router tự nhận đúng các file đó qua Vite glob khi chúng được tích hợp. Khi chưa có, trang chỉ báo dependency, không có form giả hoặc dữ liệu nghiệp vụ.
- Không có guard phân quyền client thay server. #40 tự đọc session và PHP phải kiểm tra quyền trên mọi request bảo vệ.
- Vite dev/preview hỗ trợ reload history. Production server phải trả `index.html` cho URL frontend không phải file tĩnh; không rewrite PHP API về Vue. Deploy tại root URL; nếu cần subpath phải thống nhất lại base của Vite/router.

## API và cấu hình

`.env.example` chỉ là cấu hình public, không chứa secret. Bỏ trống `VITE_API_BASE_URL` ở local: suy ra giao thức/hostname của Vue và port 8000, đường dẫn `/app/controller/`. Ví dụ Vue `http://localhost:5173` → PHP `http://localhost:8000/app/controller/`. Không trộn localhost với 127.0.0.1; không trộn HTTP với HTTPS. Production cần base HTTP(S) hoặc path bắt đầu bằng /, kết thúc / được chuẩn hóa. Không gắn tài khoản/query/fragment vào base. API CORS phải allowlist đúng origin Vue và cho credentials/Content-Type/X-CSRF-Token. Chạy PHP với document root `final-api/` sau khi #5 được tích hợp; không serve tài liệu starter như backend nghiệm thu.

```js
import { api, ApiError } from './services/api.js'

try {
  const result = await api.request('users.php?action=validate', {
    method: 'POST',
    body: formData, // FormData hoặc object JSON; không tự đặt multipart boundary
  })
  // result giữ nguyên { success, code, message, data, errors }
} catch (error) {
  if (error instanceof ApiError) {
    // error.errors keyed theo trường; giữ lại giá trị form ở caller.
    // error.message, status, code, data và kind vẫn có để hiển thị đúng lỗi.
  }
}
```

- Tất cả request gửi `credentials: include`; không localStorage/password/token URL, không retry thao tác ghi.
- Login/session lấy csrf_token vào bộ nhớ; write sau reload tự GET `auth.php?action=session` rồi gửi `X-CSRF-Token` nếu phiên có token. Login không cần bootstrap. Logout/401 xóa token. Gọi login/logout qua client để đồng bộ token; không lấy token từ DTO nghiệp vụ.
- 401 ngoài login chuyển `/login` qua handler main.js; login sai giữ lỗi trên form. 403 không tự đăng xuất/retry: #40 dùng cùng code 403 cho quyền và CSRF, chỉ message chính xác “Mã CSRF không hợp lệ.” được phân loại `kind: csrf`; các 403 khác là `forbidden`, luôn giữ message/errors server. Không suy tất cả 403 là token hết hạn.
- `network` (kể cả bị chặn CORS/redirect) khác `protocol` (không phải JSON/envelope starter). HTTP errors giữ status thật. Endpoint chỉ được nằm trong API base.

## Dependency và nghiệm thu

#42/schema đã tích hợp; #40/Auth và #45/PHP foundation còn mở tại thời điểm bắt đầu. #40 đang dùng fetch riêng trong component; việc chuyển các caller Auth sang client chung thuộc Linh, không sửa component đó trong #6. Sau tích hợp, Linh kiểm tra login → Home → logout và chuyển caller bằng API trên, không coi build foundation là nghiệm thu Auth.

`npm test` là test protocol cô lập bằng response fixtures: JSON/errors, CSRF/session, credentials option, 401/403, network, base URL và chặn endpoint ngoài base. **Không phải bằng chứng cookie trình duyệt, PHP/MySQL hoặc nghiệp vụ đã đạt.** Kiểm tra cookie/CSRF thật và Vue → PHP → MySQL còn chờ endpoint/config của #5/#9 tích hợp và runtime đúng yêu cầu.

AI assistance: Codex hỗ trợ triển khai và kiểm tra theo quyền của Chung; Chung chịu trách nhiệm đọc, hiểu, xác minh và bảo vệ code. Kết quả chạy thực tế được ghi trong PR, không suy bằng chứng lịch sử thành lần chạy mới.

## Lịch sử mượn — WEB-024

- `/admin/ledger-history` là route lịch sử được liên kết từ AdminHome. Summary URL giữ `book_q`, `user_q`, `borrowed_from`, `borrowed_to` và `group_by`.
- Chi tiết BB dùng route riêng `/admin/ledger-history/books/:bookId` hoặc `/admin/ledger-history/users/:userId`; các query đã áp dụng được giữ lại để reload và quay về summary. Không dùng popup chi tiết.
- Route dùng Header yêu cầu role admin; PHP `ledger_history.php` vẫn là nơi kiểm tra quyền trên mỗi request. Cần runtime Auth/API và database test để nghiệm thu tích hợp thật.

## Danh sách thể loại — WEB-016

- `/admin/categories`: tìm theo mã/tên, số đầu sách từ PHP/MySQL, ID giảm dần,
  phân trang 10/20. URL giữ `q`, `page`, `per_page` để reload/quay lại.
- Xóa dùng xác nhận trình duyệt trước request; Cancel không gọi API. OK gửi
  JSON `{id}` bằng API client chung; lỗi FK giữ danh sách và thông báo server.
  Xóa dòng cuối trang tự tải trang hợp lệ còn lại, giữ bộ lọc.
- AdminLayout dùng Header của Linh, không tự kiểm tra quyền thay PHP hoặc
  sao chép Auth. Khi #40 chưa tích hợp, route chỉ báo dependency; danh sách
  không được mount/gọi API qua một đường bỏ qua Auth.
- `/admin/categories/new`, tên `admin-category-create`, là form thêm của
  #17. `/admin/categories/:id/edit`, tên `admin-category-edit`, dành cho #18;
  chỉ hiện link sửa khi route thật được đăng ký, không dựng trang giả.
- Kiểm thử protected UI/API thật cần Auth #40 và cấu hình DB test riêng.
  Build/model tests không thay nghiệm thu quyền, cookie/CSRF và luồng đầy đủ.

## Thêm thể loại — WEB-017

`/admin/categories/new` dùng cùng AdminLayout/Header; không tạo hoặc sao chép
Auth. Form khởi tạo trống, nhập → PHP validate → xác nhận chỉ đọc → POST lưu
→ hoàn tất. “Sửa lại” không gọi API/ghi DB và giữ nguyên dữ liệu đã nhập.
Lỗi code/name/order nằm trên trường tương ứng; lỗi unique khi lưu đưa về
bước nhập, giữ giá trị. 403 CSRF giữ bước xác nhận/thông báo; 401 do client
chung xử lý. Nút bị khóa khi gửi, không retry ghi tự động.

`components/CategoryForm.vue` nhận `v-model` (code/name/sort_order), `errors`,
`busy` và phát `submit`; component không tự gọi API.
`CategoryEditorView.vue` giữ state ba bước trong bộ nhớ, dùng snapshot PHP
đã chuẩn hóa để xác nhận/lưu, không lưu form vào localStorage.

## Sửa thể loại — WEB-018

Liên kết **Sửa** trong danh sách mở `/admin/categories/:id/edit`. Cùng
AdminLayout và form ba bước với #17, nhưng tải giá trị theo ID, xác nhận rồi
gửi `action=update`. ID sai hoặc bản ghi không còn tồn tại thì quay về danh sách.
