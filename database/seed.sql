-- WEB-004: Synthetic demo data for the six-table library schema.
-- All email addresses use example.test and all passwords are demo-only hashes.

SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE book_transactions;
TRUNCATE TABLE books;
TRUNCATE TABLE users;
TRUNCATE TABLE loan_rules;
TRUNCATE TABLE categories;
TRUNCATE TABLE admins;
SET FOREIGN_KEY_CHECKS = 1;

INSERT INTO admins (id, login_id, password, actived_flag) VALUES
    (1, 'admin_demo', '$2y$10$TMJM372HvLWs6ZPDaUyUr.d3ufHiM744VnewsBEdZFE7jH78vzSgm', 1),
    (2, 'admin_backup', '$2y$10$XDFGISuGdRkAtPZEPv5M4ucZ05Gn7MPM0hrPRe6bgm4c.GAAO8rv.', 1);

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
     activation_token, token_expired, reset_requested, reset_requested_at)
VALUES
    (1, 2, 'Demo Reader One', 'SV-DEMO-01', '', 'Synthetic student account.',
     'reader1@example.test', '$2y$10$XDFGISuGdRkAtPZEPv5M4ucZ05Gn7MPM0hrPRe6bgm4c.GAAO8rv.', 1,
     '', NULL, 0, NULL),
    (2, 2, 'Demo Reader Two', 'SV-DEMO-02', '', 'Synthetic student account with an open loan.',
     'reader2@example.test', '$2y$10$XDFGISuGdRkAtPZEPv5M4ucZ05Gn7MPM0hrPRe6bgm4c.GAAO8rv.', 1,
     '', NULL, 0, NULL),
    (3, 1, 'Demo Teacher One', 'GV-DEMO-01', '', 'Synthetic teacher account.',
     'teacher1@example.test', '$2y$10$XDFGISuGdRkAtPZEPv5M4ucZ05Gn7MPM0hrPRe6bgm4c.GAAO8rv.', 1,
     '', NULL, 0, NULL),
    (4, 2, 'Demo Locked Reader', 'SV-DEMO-03', '', 'Synthetic locked account.',
     'locked@example.test', '$2y$10$XDFGISuGdRkAtPZEPv5M4ucZ05Gn7MPM0hrPRe6bgm4c.GAAO8rv.', 2,
     '', NULL, 0, NULL),
    (5, 1, 'Demo Pending Reader', NULL, '', 'Synthetic account awaiting activation.',
     'pending@example.test', '$2y$10$XDFGISuGdRkAtPZEPv5M4ucZ05Gn7MPM0hrPRe6bgm4c.GAAO8rv.', 0,
     '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef',
     DATE_ADD(NOW(), INTERVAL 12 HOUR), 0, NULL);

INSERT INTO books
    (id, category_id, isbn, name, author, publisher, publish_year, shelf, quantity, cover, description)
VALUES
    (1, 1, '9780132350884', 'Clean Code Demo', 'Robert C. Martin', 'Demo Press', 2008, 'A1-01', 3, '', 'Synthetic seed title.'),
    (2, 1, '9781491950357', 'Learning PHP Demo', 'Demo Author One', 'Demo Press', 2021, 'A1-02', 4, '', 'Synthetic seed title.'),
    (3, 2, '9780134494166', 'Microeconomics Demo', 'Demo Author Two', 'Demo Press', 2020, 'B1-01', 2, '', 'Synthetic seed title.'),
    (4, 3, '9780199535569', 'English Practice Demo', 'Demo Author Three', 'Demo Press', 2019, 'C1-01', 2, '', 'Synthetic seed title.'),
    (5, 4, '9780141185064', 'Literature Reader Demo', 'Demo Author Four', 'Demo Press', 2018, 'D1-01', 5, '', 'Synthetic seed title.'),
    (6, 5, '9781107617146', 'Physics Basics Demo', 'Demo Author Five', 'Demo Press', 2017, 'E1-01', 4, '', 'Synthetic seed title.'),
    (7, 6, '9780321837348', 'Data Structures Demo', 'Demo Author Six', 'Demo Press', 2016, 'F1-01', 3, '', 'Synthetic seed title.'),
    (8, 1, '9781617294945', 'The Last Copy Demo', 'Demo Author Seven', 'Demo Press', 2022, 'A1-03', 1, '', 'Synthetic seed title; quantity is one for last-copy tests.');

INSERT INTO book_transactions
    (id, book_id, user_id, borrowed_date, return_plan_date, return_actual_date,
     renew_count, lend_admin_id, return_admin_id, description)
VALUES
    -- Four non-overlapping overdue bands: 1-3, 4-7, 8-14 and over 14 days.
    (1, 1, 1, DATE_SUB(CURDATE(), INTERVAL 30 DAY), DATE_SUB(CURDATE(), INTERVAL 2 DAY), NULL,
     0, 1, NULL, 'Synthetic overdue band 1-3.'),
    (2, 2, 2, DATE_SUB(CURDATE(), INTERVAL 35 DAY), DATE_SUB(CURDATE(), INTERVAL 5 DAY), NULL,
     0, 1, NULL, 'Synthetic overdue band 4-7.'),
    (3, 3, 3, DATE_SUB(CURDATE(), INTERVAL 40 DAY), DATE_SUB(CURDATE(), INTERVAL 10 DAY), NULL,
     0, 2, NULL, 'Synthetic overdue band 8-14.'),
    (4, 4, 4, DATE_SUB(CURDATE(), INTERVAL 55 DAY), DATE_SUB(CURDATE(), INTERVAL 20 DAY), NULL,
     0, 2, NULL, 'Synthetic overdue band over 14; locked reader fixture.'),
    -- Returned on time and returned late.
    (5, 5, 1, DATE_SUB(CURDATE(), INTERVAL 44 DAY), DATE_SUB(CURDATE(), INTERVAL 30 DAY),
     DATE_SUB(CURDATE(), INTERVAL 30 DAY), 0, 1, 2, 'Synthetic returned on time.'),
    (6, 6, 2, DATE_SUB(CURDATE(), INTERVAL 35 DAY), DATE_SUB(CURDATE(), INTERVAL 21 DAY),
     DATE_SUB(CURDATE(), INTERVAL 18 DAY), 0, 1, 1, 'Synthetic returned three days late.'),
    -- Open renewed loan and the last-copy fixture.
    (7, 7, 3, DATE_SUB(CURDATE(), INTERVAL 10 DAY), DATE_ADD(CURDATE(), INTERVAL 20 DAY), NULL,
     1, 2, NULL, 'Synthetic loan already renewed once.'),
    (8, 8, 2, DATE_SUB(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL 11 DAY), NULL,
     0, 1, NULL, 'Synthetic last-copy open loan.');
