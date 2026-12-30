<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/loan_rule.php';

function lend_search_readers(PDO $pdo, string $q): array
{
    $q = trim($q);
    $sql = 'SELECT id, name, type, user_code, email, status
            FROM users
            WHERE status = 1';
    $params = [];
    if ($q !== '') {
        $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
        $sql .= " AND (name LIKE :q_name ESCAPE '!' OR user_code LIKE :q_code ESCAPE '!' OR email LIKE :q_email ESCAPE '!')";
        $params['q_name'] = $pattern;
        $params['q_code'] = $pattern;
        $params['q_email'] = $pattern;
    }
    $sql .= ' ORDER BY name ASC LIMIT 20';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function lend_search_books(PDO $pdo, string $q): array
{
    $q = trim($q);
    $sql = 'SELECT b.id, b.isbn, b.name, b.author, b.shelf, b.quantity,
                   (b.quantity - COUNT(bt.id)) AS available_quantity
            FROM books b
            LEFT JOIN book_transactions bt
                   ON bt.book_id = b.id AND bt.return_actual_date IS NULL
            WHERE 1 = 1';
    $params = [];
    if ($q !== '') {
        $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
        $sql .= " AND (b.name LIKE :q_name ESCAPE '!' OR b.author LIKE :q_author ESCAPE '!' OR b.isbn LIKE :q_isbn ESCAPE '!')";
        $params['q_name'] = $pattern;
        $params['q_author'] = $pattern;
        $params['q_isbn'] = $pattern;
    }
    $sql .= ' GROUP BY b.id, b.isbn, b.name, b.author, b.shelf, b.quantity
              HAVING available_quantity > 0
              ORDER BY b.name ASC LIMIT 20';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function lend_reader_summary(PDO $pdo, int $userId): array
{
    if ($userId <= 0) {
        throw new ApiException(422, 'Invalid reader.', ['user_id' => 'Reader is required.']);
    }

    $stmt = $pdo->prepare('SELECT id, name, type, user_code, email, status FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        throw new ApiException(404, 'Reader not found.', ['user_id' => 'Reader not found.']);
    }

    $today = loan_rule_today();
    $rule = loan_rule_for_user_type($pdo, (int) $user['type']);
    $counts = loan_user_counts($pdo, $userId, $today);

    return [
        'user' => [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'type' => (int) $user['type'],
            'user_code' => $user['user_code'],
            'email' => $user['email'],
            'status' => (int) $user['status'],
        ],
        'rule' => $rule,
        'open_count' => $counts['open_count'],
        'overdue_count' => $counts['overdue_count'],
        'borrowed_date' => $today,
        'max_return_plan_date' => loan_add_days($today, $rule['loan_days']),
    ];
}

function lend_validate_fields(array $input, string $today, int $loanDays): array
{
    $errors = [];
    $userId = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT);
    $bookId = filter_var($input['book_id'] ?? null, FILTER_VALIDATE_INT);
    if ($userId === false || $userId <= 0) {
        $errors['user_id'] = 'Reader is required.';
    }
    if ($bookId === false || $bookId <= 0) {
        $errors['book_id'] = 'Book is required.';
    }

    $returnPlanDate = $input['return_plan_date'] ?? '';
    $maxDate = loan_add_days($today, $loanDays);
    if (!is_string($returnPlanDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $returnPlanDate)) {
        $errors['return_plan_date'] = 'Return plan date must be YYYY-MM-DD.';
    } else {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $returnPlanDate);
        if (!$d || $d->format('Y-m-d') !== $returnPlanDate) {
            $errors['return_plan_date'] = 'Return plan date is invalid.';
        } elseif ($returnPlanDate <= $today || $returnPlanDate > $maxDate) {
            $errors['return_plan_date'] = "Return plan date must be after {$today} and not exceed {$maxDate}.";
        }
    }

    $description = $input['description'] ?? '';
    if (!is_string($description)) {
        $errors['description'] = 'Description must be text.';
    } else {
        $description = trim($description);
        if (!mb_check_encoding($description, 'UTF-8') || mb_strlen($description, 'UTF-8') > 500) {
            $errors['description'] = 'Description must not exceed 500 characters.';
        }
    }

    if ($errors !== []) {
        throw new ApiException(422, 'Validation failed.', $errors);
    }

    return [
        'user_id' => (int) $userId,
        'book_id' => (int) $bookId,
        'return_plan_date' => $returnPlanDate,
        'description' => $description,
    ];
}

function lend_assert_eligible(PDO $pdo, int $userId, int $bookId, array $user, array $book, string $today): array
{
    if ((int) $user['status'] !== 1) {
        throw new ApiException(422, 'Reader is not active.', ['user_id' => 'Reader account is not active.']);
    }

    $eligibility = loan_can_borrow($pdo, $userId, (int) $user['type'], $bookId, $today);
    if (!$eligibility['allowed']) {
        $map = [
            'overdue_books' => ['user_id' => 'Reader has overdue books.'],
            'quota_exceeded' => ['user_id' => 'Reader has reached the maximum book quota.'],
            'duplicate_book' => ['book_id' => 'Reader is already borrowing this book.'],
        ];
        $err = $map[$eligibility['reason']] ?? ['user_id' => 'Reader is not eligible to borrow.'];
        throw new ApiException(422, 'Reader is not eligible to borrow.', $err);
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM book_transactions WHERE book_id = :book_id AND return_actual_date IS NULL');
    $stmt->execute(['book_id' => $bookId]);
    $openBookCount = (int) $stmt->fetchColumn();
    if (((int) $book['quantity'] - $openBookCount) <= 0) {
        throw new ApiException(422, 'Book is out of stock.', ['book_id' => 'No available copies left.']);
    }

    return $eligibility['rule'];
}

function lend_validate(PDO $pdo, array $input): array
{
    $userId = (int) ($input['user_id'] ?? 0);
    $bookId = (int) ($input['book_id'] ?? 0);
    if ($userId <= 0 || $bookId <= 0) {
        lend_validate_fields($input, loan_rule_today(), 1);
    }

    $uStmt = $pdo->prepare('SELECT id, name, type, user_code, status FROM users WHERE id = :id LIMIT 1');
    $uStmt->execute(['id' => $userId]);
    $user = $uStmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        throw new ApiException(422, 'Reader not found.', ['user_id' => 'Reader not found.']);
    }

    $bStmt = $pdo->prepare('SELECT id, name, author, isbn, shelf, quantity FROM books WHERE id = :id LIMIT 1');
    $bStmt->execute(['id' => $bookId]);
    $book = $bStmt->fetch(PDO::FETCH_ASSOC);
    if (!$book) {
        throw new ApiException(422, 'Book not found.', ['book_id' => 'Book not found.']);
    }

    $today = loan_rule_today();
    $rule = lend_assert_eligible($pdo, $userId, $bookId, $user, $book, $today);
    $clean = lend_validate_fields($input, $today, $rule['loan_days']);

    return [
        'user' => $user,
        'book' => $book,
        'rule' => $rule,
        'borrowed_date' => $today,
        'return_plan_date' => $clean['return_plan_date'],
        'description' => $clean['description'],
    ];
}

function lend_create(PDO $pdo, int $adminId, array $input): array
{
    $userId = (int) ($input['user_id'] ?? 0);
    $bookId = (int) ($input['book_id'] ?? 0);
    if ($userId <= 0 || $bookId <= 0) {
        lend_validate_fields($input, loan_rule_today(), 1);
    }

    $pdo->beginTransaction();
    try {
        // Lock order: user -> book FOR UPDATE
        $uStmt = $pdo->prepare('SELECT id, name, type, user_code, status FROM users WHERE id = :id FOR UPDATE');
        $uStmt->execute(['id' => $userId]);
        $user = $uStmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            throw new ApiException(422, 'Reader not found.', ['user_id' => 'Reader not found.']);
        }

        $bStmt = $pdo->prepare('SELECT id, name, author, isbn, shelf, quantity FROM books WHERE id = :id FOR UPDATE');
        $bStmt->execute(['id' => $bookId]);
        $book = $bStmt->fetch(PDO::FETCH_ASSOC);
        if (!$book) {
            throw new ApiException(422, 'Book not found.', ['book_id' => 'Book not found.']);
        }

        $today = loan_rule_today();
        $rule = lend_assert_eligible($pdo, $userId, $bookId, $user, $book, $today);
        $clean = lend_validate_fields($input, $today, $rule['loan_days']);

        $ins = $pdo->prepare(
            'INSERT INTO book_transactions
                (book_id, user_id, borrowed_date, return_plan_date, return_actual_date, renew_count, lend_admin_id, description)
             VALUES
                (:book_id, :user_id, :borrowed_date, :return_plan_date, NULL, 0, :lend_admin_id, :description)'
        );
        $ins->execute([
            'book_id' => $clean['book_id'],
            'user_id' => $clean['user_id'],
            'borrowed_date' => $today,
            'return_plan_date' => $clean['return_plan_date'],
            'lend_admin_id' => $adminId,
            'description' => $clean['description'],
        ]);

        $txId = (int) $pdo->lastInsertId();
        $pdo->commit();

        return [
            'transaction_id' => $txId,
            'borrowed_date' => $today,
            'return_plan_date' => $clean['return_plan_date'],
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
