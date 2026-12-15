-- WEB-004: Synthetic demo data for the six-table library schema.
-- All email addresses use example.test and all passwords are demo-only hashes.
-- Destructive: truncates the six tables. Run only on a disposable demo/test database, never production.

SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE book_transactions;
TRUNCATE TABLE books;
TRUNCATE TABLE users;
TRUNCATE TABLE loan_rules;
TRUNCATE TABLE categories;
TRUNCATE TABLE admins;
SET FOREIGN_KEY_CHECKS = 1;

-- Demo-only WEB-009 login: admin_demo / LibraryDemo123! (never use in production).
-- Demo-only WEB-009 login: reader6@example.test / ReaderDemo123! (never use in production).
INSERT INTO admins (id, login_id, password, actived_flag) VALUES
    (1, 'admin_demo', '$2y$10$Nz3WQOUPFHBpjFnL1X3mZ.Dp9bHZwjQVnpMT4pI3UccwNcUIOzRai', 1),
    (2, 'admin_backup', '$2y$10$XDFGISuGdRkAtPZEPv5M4ucZ05Gn7MPM0hrPRe6bgm4c.GAAO8rv.', 1),
    (3, 'admin_locked', '$2y$10$Nz3WQOUPFHBpjFnL1X3mZ.Dp9bHZwjQVnpMT4pI3UccwNcUIOzRai', 0);

INSERT INTO categories (id, code, name, sort_order) VALUES
    (1, 'CNTT', 'Cong nghe thong tin', 10),
    (2, 'KT', 'Kinh te', 20),
    (3, 'NN', 'Ngoai ngu', 30),
    (4, 'VH', 'Van hoc', 40),
    (5, 'KHTN', 'Khoa hoc tu nhien', 50),
    (6, 'GT', 'Giao trinh', 60);

INSERT INTO loan_rules (id, user_type, max_books, loan_days, renew_days, max_renew) VALUES
    (1, 1, 10, 30, 7, 1),
    (2, 2, 5, 14, 7, 1);

INSERT INTO users
    (id, type, name, user_code, avatar, description, email, password, status,
     activation_token, token_expired, reset_requested, reset_requested_at, created)
VALUES
    (1, 2, 'Demo Reader One', 'S000000001', '', 'Synthetic student account.',
     'reader1@example.test', '$2y$10$XDFGISuGdRkAtPZEPv5M4ucZ05Gn7MPM0hrPRe6bgm4c.GAAO8rv.', 1,
     '', NULL, 0, NULL, NOW()),
    (2, 2, 'Demo Reader Two', 'S000000002', '', 'Synthetic student account with an open loan.',
     'reader2@example.test', '$2y$10$XDFGISuGdRkAtPZEPv5M4ucZ05Gn7MPM0hrPRe6bgm4c.GAAO8rv.', 1,
     '', NULL, 0, NULL, NOW()),
    (3, 1, 'Demo Teacher One', 'T000000001', '', 'Synthetic teacher account.',
     'teacher1@example.test', '$2y$10$XDFGISuGdRkAtPZEPv5M4ucZ05Gn7MPM0hrPRe6bgm4c.GAAO8rv.', 1,
     '', NULL, 0, NULL, NOW()),
    (4, 2, 'Demo Locked Reader', 'SLOCK0001', '', 'Synthetic locked account.',
     'locked@example.test', '$2y$10$XDFGISuGdRkAtPZEPv5M4ucZ05Gn7MPM0hrPRe6bgm4c.GAAO8rv.', 2,
     '', NULL, 0, NULL, NOW()),
    (5, 1, 'Demo Pending Reader', NULL, '', 'Synthetic account awaiting activation.',
     'pending@example.test', '$2y$10$XDFGISuGdRkAtPZEPv5M4ucZ05Gn7MPM0hrPRe6bgm4c.GAAO8rv.', 0,
     '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef',
     DATE_ADD(NOW(), INTERVAL 24 HOUR), 0, NULL, NOW()),
    (6, 2, 'Demo Available Reader One', 'SDEMO0001', '', 'Active synthetic reader with no overdue loans.',
     'reader6@example.test', '$2y$10$MR6nqkDB5GRKksDQkJ1upOd0CYZZVxhk6jQONJC4h/bAIhQX9GqVC', 1,
     '', NULL, 0, NULL, NOW()),
    (7, 2, 'Demo Available Reader Two', 'SDEMO0002', '', 'Active synthetic reader for concurrent lending tests.',
     'reader7@example.test', '$2y$10$XDFGISuGdRkAtPZEPv5M4ucZ05Gn7MPM0hrPRe6bgm4c.GAAO8rv.', 1,
     '', NULL, 0, NULL, NOW());

INSERT INTO books
    (id, category_id, isbn, name, author, publisher, publish_year, shelf, quantity, cover, description)
VALUES
    (1, 1, '9780132350884', 'Clean Code Demo', 'Robert C. Martin', 'Demo Press', 2008, 'A1-01', 1, '', 'Synthetic seed title.'),
    (2, 1, '9781491950357', 'Learning PHP Demo', 'Demo Author One', 'Demo Press', 2021, 'A1-02', 1, '', 'Synthetic seed title.'),
    (3, 2, '9780134494166', 'Microeconomics Demo', 'Demo Author Two', 'Demo Press', 2020, 'B1-01', 2, '', 'Synthetic seed title.'),
    (4, 3, '9780199535569', 'English Practice Demo', 'Demo Author Three', 'Demo Press', 2019, 'C1-01', 1, '', 'Synthetic seed title.'),
    (5, 4, '9780141185064', 'Literature Reader Demo', 'Demo Author Four', 'Demo Press', 2018, 'D1-01', 5, '', 'Synthetic seed title.'),
    (6, 5, '9781107617146', 'Physics Basics Demo', 'Demo Author Five', 'Demo Press', 2017, 'E1-01', 4, '', 'Synthetic seed title.'),
    (7, 6, '9780321837348', 'Data Structures Demo', 'Demo Author Six', 'Demo Press', 2016, 'F1-01', 3, '', 'Synthetic seed title.'),
    (8, 1, '9781617294945', 'The Last Copy Demo', 'Demo Author Seven', 'Demo Press', NULL, 'A1-03', 2, '', 'Synthetic seed title; one available copy for concurrent-lending tests.');

INSERT INTO book_transactions
    (id, book_id, user_id, borrowed_date, return_plan_date, return_actual_date,
     renew_count, lend_admin_id, return_admin_id, description)
VALUES
    -- Four non-overlapping overdue bands: 1-3, 4-7, 8-14 and over 14 days.
    (1, 1, 1, DATE_SUB(CURDATE(), INTERVAL 35 DAY), DATE_SUB(CURDATE(), INTERVAL 21 DAY), NULL,
     0, 1, NULL, 'Synthetic overdue over 14 days; student loan is 14 days.'),
    (2, 2, 2, DATE_SUB(CURDATE(), INTERVAL 16 DAY), DATE_SUB(CURDATE(), INTERVAL 2 DAY), NULL,
     0, 1, NULL, 'Synthetic overdue 1-3 days; this was not overdue when loan 8 was made.'),
    (3, 3, 3, DATE_SUB(CURDATE(), INTERVAL 40 DAY), DATE_SUB(CURDATE(), INTERVAL 10 DAY), NULL,
     0, 2, NULL, 'Synthetic overdue band 8-14; teacher loan is 30 days.'),
    (4, 4, 4, DATE_SUB(CURDATE(), INTERVAL 40 DAY), DATE_SUB(CURDATE(), INTERVAL 26 DAY), NULL,
     0, 2, NULL, 'Synthetic overdue over 14 days; locked reader fixture.'),
    -- Returned on time and returned late.
    (5, 5, 1, DATE_SUB(CURDATE(), INTERVAL 44 DAY), DATE_SUB(CURDATE(), INTERVAL 30 DAY),
     DATE_SUB(CURDATE(), INTERVAL 30 DAY), 0, 1, 2, 'Synthetic returned on time.'),
    (6, 6, 2, DATE_SUB(CURDATE(), INTERVAL 35 DAY), DATE_SUB(CURDATE(), INTERVAL 21 DAY),
     DATE_SUB(CURDATE(), INTERVAL 18 DAY), 0, 1, 1, 'Synthetic returned three days late.'),
    -- Open renewed loan and the last-copy fixture.
    (7, 7, 3, DATE_SUB(CURDATE(), INTERVAL 10 DAY), DATE_ADD(CURDATE(), INTERVAL 27 DAY), NULL,
     1, 2, NULL, 'Synthetic loan already renewed once.'),
    (8, 8, 2, DATE_SUB(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL 11 DAY), NULL,
     0, 1, NULL, 'Synthetic valid loan while loan 2 was not yet overdue; one copy remains available.'),
    (9, 5, 3, DATE_SUB(CURDATE(), INTERVAL 32 DAY), DATE_SUB(CURDATE(), INTERVAL 2 DAY), NULL,
     0, 1, NULL, 'Synthetic overdue band 1-3; teacher loan is 30 days.'),
    (10, 6, 1, DATE_SUB(CURDATE(), INTERVAL 21 DAY), DATE_SUB(CURDATE(), INTERVAL 7 DAY), NULL,
     0, 1, NULL, 'Synthetic overdue band 4-7; student loan is 14 days.');
