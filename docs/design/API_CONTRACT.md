# API dùng chung

Giữ JSON và helper của starter; các route dưới đây là hợp đồng logic đã duyệt để ba người không lệch nhau. Chốt đường dẫn thực tế ở #1, không tạo thêm tầng routing nếu không cần. Chi tiết form/validation theo đặc tả.
## Quy ước
- JSON starter {success,code,message,data,errors}; errors object keyed by DB/form field; 200/201 success; 400 malformed, 401 unauth,403 wrong role/CSRF,404 missing,409 conflict,422 validation,429 rate limit,500 sanitized; 503 mail unavailable proposed. GET list returns data.items + data.pagination {page,per_page,total,total_pages}, default10 and allowed10/20 except returned history fixed10 and No13 group list per spec (no forced pagination). Query q trim UTF8<=100; sort stable tie id; dates YYYY-MM-DD. Required filters blank=all unless default ledger; no client-derived quantity, status or due. JSON writes except multipart form for file upload. Server validate endpoint POST action=validate, final POST action=create/update; no side-effect validation; credentials and X-CSRF-Token. No password hash/activation token in DTOs. All role actions server authorized. Routes with .php named per spec (ledger.php, ledger_history.php, opac.php, my_books.php, user/activate.php) may delegate to starter controller/model.
## Public
- POST auth.php action=login {login,password};
- GET auth.php action=session returns role/id/name/avatar/login_at/csrf_token or guest;
- POST auth.php action=logout;
- POST user/forgot.php {email};
- POST user/register.php action=validate/create multipart fields email,password,password_confirmation,name,avatar?;
- GET user/activate.php?token (atomic consume then UI result/redirect; no token exposure);
- GET opac.php {q,category_id,available_only,page,per_page} or id detail. Public OPAC DTO book identity, cover/name/author/category/publisher/year/shelf/isbn/description, quantity,available,expected_available_date; no reader data.
## Admin
- GET categories.php {q,page,per_page} or id;
- POST validate/create/update/delete {id?,code,name,sort_order};
- GET books.php {category_id,q,availability[],page,per_page} or id;
- GET books.php?action=categories returns `{id,name}[]` ordered by `sort_order`, then name and ID for the book form.
- POST validate/create/update/delete (multipart where applicable) {id?,category_id,isbn,name,author,publisher,publish_year,shelf,quantity,cover?,description};
- No6: `books.php?action=validate` and `action=create` accept multipart, require Admin and CSRF. Validate returns normalized fields and `category_name` without saving; create returns `{id}` (201). Missing category or existing ISBN during validation returns field error 422; a competing insert that wins the ISBN returns 409.
- No7: `GET books.php?id=…` returns editable book fields and cover basename. Multipart `validate` with `id` and `update` with `id` check the selected book and exclude it from the ISBN check. Update returns `{id}` (200, including no-op). Invalid ID is 422, missing book is 404, and quantity below current open loans is 422 (`quantity`). Update locks the book before counting open loans; no new cover preserves the current basename.
- GET users.php {type,status,q,reset_requested,page,per_page} or id;
- POST validate/create/update/lock/unlock/delete/reset {id?,name,type,user_code,email,password?,description,avatar?}; DTOs exclude password/token. GET lend.php action=readers/books/reader_summary {q,id?};
- POST lend.php action=validate/create {user_id,book_id,return_plan_date,description?}, response transaction id and server dates. GET ledger.php {book_q,user_q,status[],overdue_band,borrowed_from,borrowed_to,page,per_page};
- POST ledger.php action=return/renew {id};
- GET ledger_history.php {book_q,user_q,borrowed_from,borrowed_to,group_by,book_id?/user_id?};
- GET dashboard.php (four counts, oldest_overdue list). Ledger DTO transaction, book/reader summary, dates, renew_count, derived status/overdue_days, allowed actions; admin id from session. User: GET profile.php;
- POST profile.php action=update multipart {name,avatar?} or change_password {current_password,new_password,password_confirmation};
- GET my_books.php {page} (summary, open, returned pagination);
- POST my_books.php action=renew {id}, never accept user_id. Exact public URL/base, field keys and form constraints documented before feature branches.
