-- WEB-031 / SUB-02: run against an isolated schema seeded from schema.sql and seed.sql.
-- Optional: set @t4_book_id before sourcing to compare stock and loan history during the demo.
-- All violation counts should be zero. This script changes no application data.
SET SESSION time_zone = '+07:00';
SET TRANSACTION ISOLATION LEVEL REPEATABLE READ;
START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY;

-- Compare counts with the fresh seed only before running the demo.
SELECT DATABASE() AS audit_database, CURRENT_USER() AS audit_account,
       VERSION() AS server_version, @@session.time_zone AS session_timezone;
SELECT (SELECT COUNT(*) FROM admins) AS admins,
       (SELECT COUNT(*) FROM users) AS users,
       (SELECT COUNT(*) FROM categories) AS categories,
       (SELECT COUNT(*) FROM books) AS books,
       (SELECT COUNT(*) FROM loan_rules) AS rules,
       (SELECT COUNT(*) FROM book_transactions) AS loans,
       (SELECT COUNT(*) FROM information_schema.referential_constraints
        WHERE constraint_schema = DATABASE()) AS foreign_keys;

WITH open_loans AS (
    SELECT book_id, COUNT(*) AS borrowed
    FROM book_transactions WHERE return_actual_date IS NULL GROUP BY book_id
)
SELECT 'negative_stock' AS check_name, COUNT(*) AS violations
FROM books b JOIN open_loans o ON o.book_id = b.id WHERE b.quantity < o.borrowed
UNION ALL
SELECT 'quantity_outside_no6_no7', COUNT(*) FROM books WHERE quantity NOT BETWEEN 1 AND 999
UNION ALL
SELECT 'isbn_outside_no6_no7', COUNT(*) FROM books
WHERE isbn IS NOT NULL AND isbn NOT REGEXP '^[0-9]{10}([0-9]{3})?$'
UNION ALL
SELECT 'books_without_category', COUNT(*) FROM books b
LEFT JOIN categories c ON c.id = b.category_id WHERE c.id IS NULL
UNION ALL
SELECT 'readers_without_loan_rule', COUNT(*) FROM users u
LEFT JOIN loan_rules r ON r.user_type = u.type WHERE r.id IS NULL
UNION ALL
SELECT 'loans_without_parent', COUNT(*) FROM book_transactions t
LEFT JOIN books b ON b.id = t.book_id
LEFT JOIN users u ON u.id = t.user_id
LEFT JOIN admins lender ON lender.id = t.lend_admin_id
LEFT JOIN admins receiver ON receiver.id = t.return_admin_id
WHERE b.id IS NULL OR u.id IS NULL OR lender.id IS NULL
   OR (t.return_admin_id IS NOT NULL AND receiver.id IS NULL)
UNION ALL
SELECT 'loan_dates_or_return_admin', COUNT(*) FROM book_transactions
WHERE return_plan_date <= borrowed_date OR return_actual_date < borrowed_date
   OR (return_actual_date IS NULL) <> (return_admin_id IS NULL)
UNION ALL
SELECT 'cover_not_basename', COUNT(*) FROM books
WHERE cover <> '' AND cover NOT REGEXP '^[A-Za-z0-9_-]+[.](jpg|jpeg|png)$'
UNION ALL
SELECT 'avatar_not_basename', COUNT(*) FROM users
WHERE avatar <> '' AND avatar NOT REGEXP '^[A-Za-z0-9_-]+[.](jpg|jpeg|png|gif)$';

SELECT COALESCE(SUM(return_actual_date IS NULL), 0) AS open_loans,
       COALESCE(SUM(return_actual_date IS NULL AND return_plan_date < CURDATE()), 0) AS overdue_open,
       COALESCE(SUM(return_actual_date IS NOT NULL), 0) AS returned_loans,
       COALESCE(SUM(renew_count > 0), 0) AS renewed_loans
FROM book_transactions;

SELECT b.id, b.quantity, COUNT(t.id) AS borrowed,
       CAST(b.quantity AS SIGNED) - COUNT(t.id) AS available
FROM books b
LEFT JOIN book_transactions t ON t.book_id = b.id AND t.return_actual_date IS NULL
WHERE b.id = @t4_book_id
GROUP BY b.id, b.quantity;

SELECT id, user_id, borrowed_date, return_plan_date, return_actual_date,
       renew_count, lend_admin_id, return_admin_id
FROM book_transactions
WHERE book_id = @t4_book_id
ORDER BY id;

COMMIT;
