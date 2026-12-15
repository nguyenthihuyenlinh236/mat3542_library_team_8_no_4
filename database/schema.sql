-- WEB-004: Library database schema.
-- MySQL 8.4 / InnoDB / utf8mb4. This file does not create or select a database.
-- Destructive: drops the six tables. Run only on a disposable demo/test database, never production.

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS book_transactions;
DROP TABLE IF EXISTS books;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS loan_rules;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS admins;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE admins (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    login_id VARCHAR(20) NOT NULL,
    password VARCHAR(255) NOT NULL,
    actived_flag TINYINT UNSIGNED NOT NULL DEFAULT 1,
    updated DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admins_login_id (login_id),
    CONSTRAINT chk_admins_actived_flag CHECK (actived_flag IN (0, 1))
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE categories (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(10) NOT NULL,
    name VARCHAR(50) NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    updated DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categories_code (code),
    UNIQUE KEY uq_categories_name (name),
    CONSTRAINT chk_categories_sort_order CHECK (sort_order BETWEEN 0 AND 999)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE loan_rules (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_type TINYINT UNSIGNED NOT NULL,
    max_books TINYINT UNSIGNED NOT NULL,
    loan_days SMALLINT UNSIGNED NOT NULL,
    renew_days SMALLINT UNSIGNED NOT NULL,
    max_renew TINYINT UNSIGNED NOT NULL,
    updated DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_loan_rules_user_type (user_type),
    CONSTRAINT chk_loan_rules_user_type CHECK (user_type IN (1, 2)),
    CONSTRAINT chk_loan_rules_limits CHECK (
        max_books > 0 AND loan_days > 0 AND renew_days > 0 AND max_renew >= 0
    )
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    type TINYINT UNSIGNED NOT NULL DEFAULT 1,
    name VARCHAR(250) NOT NULL,
    user_code VARCHAR(15) NULL,
    avatar VARCHAR(250) NOT NULL DEFAULT '',
    description TEXT NOT NULL,
    email VARCHAR(100) NOT NULL,
    password VARCHAR(255) NOT NULL,
    status TINYINT UNSIGNED NOT NULL DEFAULT 0,
    activation_token VARCHAR(64) NOT NULL DEFAULT '',
    token_expired DATETIME NULL,
    last_login DATETIME NULL,
    reset_requested TINYINT UNSIGNED NOT NULL DEFAULT 0,
    reset_requested_at DATETIME NULL,
    updated DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_user_code (user_code),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_type_status (type, status),
    KEY idx_users_status_created (status, created),
    KEY idx_users_reset_requested (reset_requested),
    CONSTRAINT fk_users_type_rule FOREIGN KEY (type) REFERENCES loan_rules (user_type)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT chk_users_type CHECK (type IN (1, 2)),
    CONSTRAINT chk_users_status CHECK (status IN (0, 1, 2)),
    CONSTRAINT chk_users_reset_requested CHECK (reset_requested IN (0, 1))
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE books (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_id INT UNSIGNED NOT NULL,
    isbn VARCHAR(13) NULL,
    name VARCHAR(250) NOT NULL,
    author VARCHAR(250) NOT NULL,
    publisher VARCHAR(100) NOT NULL,
    publish_year SMALLINT UNSIGNED NULL,
    shelf VARCHAR(20) NOT NULL,
    quantity SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    cover VARCHAR(250) NOT NULL DEFAULT '',
    description TEXT NOT NULL,
    updated DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_books_isbn (isbn),
    KEY idx_books_category (category_id),
    KEY idx_books_name (name),
    KEY idx_books_author (author),
    CONSTRAINT fk_books_category FOREIGN KEY (category_id) REFERENCES categories (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT chk_books_isbn CHECK (isbn IS NULL OR isbn REGEXP '^[0-9]{10}([0-9]{3})?$'),
    -- The application must enforce the moving upper bound (the current year); CHECK expressions stay deterministic.
    CONSTRAINT chk_books_publish_year CHECK (
        publish_year IS NULL OR publish_year BETWEEN 1900 AND 9999
    ),
    CONSTRAINT chk_books_quantity CHECK (quantity > 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE book_transactions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    book_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    borrowed_date DATE NOT NULL,
    return_plan_date DATE NOT NULL,
    return_actual_date DATE NULL,
    renew_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
    lend_admin_id INT UNSIGNED NOT NULL,
    return_admin_id INT UNSIGNED NULL,
    description VARCHAR(500) NOT NULL DEFAULT '',
    updated DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_book_transactions_book_open (book_id, return_actual_date),
    KEY idx_book_transactions_user_open (user_id, return_actual_date),
    KEY idx_book_transactions_due (return_actual_date, return_plan_date),
    KEY idx_book_transactions_borrowed_date (borrowed_date),
    KEY idx_book_transactions_lend_admin (lend_admin_id),
    KEY idx_book_transactions_return_admin (return_admin_id),
    CONSTRAINT fk_book_transactions_book FOREIGN KEY (book_id) REFERENCES books (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_book_transactions_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_book_transactions_lend_admin FOREIGN KEY (lend_admin_id) REFERENCES admins (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_book_transactions_return_admin FOREIGN KEY (return_admin_id) REFERENCES admins (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT chk_book_transactions_dates CHECK (
        return_plan_date > borrowed_date
        AND (return_actual_date IS NULL OR return_actual_date >= borrowed_date)
    ),
    CONSTRAINT chk_book_transactions_renew_count CHECK (renew_count >= 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
