<?php
declare(strict_types=1);

function history_date_range(array $query): array
{
    $from = $query['borrowed_from'] ?? null;
    $to = $query['borrowed_to'] ?? null;

    if ($from === null || $from === '') {
        $from = (new DateTimeImmutable('today'))->modify('-12 months')->format('Y-m-d');
    } else {
        if (!is_string($from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            throw new ApiException(422, 'Invalid date range.', ['borrowed_from' => 'Must be a valid YYYY-MM-DD date.']);
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        $errors = DateTimeImmutable::getLastErrors();
        if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $from) {
            throw new ApiException(422, 'Invalid date range.', ['borrowed_from' => 'Must be a valid YYYY-MM-DD date.']);
        }
    }

    if ($to === null || $to === '') {
        $to = (new DateTimeImmutable('today'))->format('Y-m-d');
    } else {
        if (!is_string($to) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            throw new ApiException(422, 'Invalid date range.', ['borrowed_to' => 'Must be a valid YYYY-MM-DD date.']);
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $to);
        $errors = DateTimeImmutable::getLastErrors();
        if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $to) {
            throw new ApiException(422, 'Invalid date range.', ['borrowed_to' => 'Must be a valid YYYY-MM-DD date.']);
        }
    }

    if ($from > $to) {
        throw new ApiException(422, 'Invalid date range.', ['borrowed_from' => 'From date must not be after to date.']);
    }
    return [$from, $to];
}

function history_search_text(array $query, string $field): string
{
    $value = $query[$field] ?? '';
    if (!is_string($value) || mb_strlen(trim($value), 'UTF-8') > 100) {
        throw new ApiException(422, 'Invalid filter.', [$field => 'Must not exceed 100 characters.']);
    }
    return trim($value);
}

function history_book_summary(PDO $pdo, string $bookQuery, string $from, string $to): array
{
    $sql = "
        SELECT b.id, b.name, c.name AS category_name,
               COUNT(bt.id) AS loan_count,
               SUM(bt.return_actual_date IS NULL) AS open_count,
               SUM(bt.return_actual_date IS NOT NULL
                   AND bt.return_actual_date > bt.return_plan_date) AS late_count,
               MAX(bt.borrowed_date) AS last_borrowed
        FROM books b
        INNER JOIN categories c ON c.id = b.category_id
        INNER JOIN book_transactions bt ON bt.book_id = b.id
        WHERE bt.borrowed_date BETWEEN :from_date AND :to_date";
    $params = ['from_date' => $from, 'to_date' => $to];
    if ($bookQuery !== '') {
        $sql .= " AND (b.name LIKE :book_q ESCAPE '!' OR b.isbn LIKE :book_q ESCAPE '!')";
        $params['book_q'] = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $bookQuery) . '%';
    }
    $sql .= " GROUP BY b.id, b.name, c.name
              ORDER BY loan_count DESC, b.id ASC";
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    $rows = $statement->fetchAll();
    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['loan_count'] = (int) $row['loan_count'];
        $row['open_count'] = (int) $row['open_count'];
        $row['late_count'] = (int) $row['late_count'];
    }
    unset($row);
    return $rows;
}

function history_user_summary(PDO $pdo, string $userQuery, string $from, string $to): array
{
    $sql = "
        SELECT u.id, u.user_code, u.name, u.type,
               COUNT(bt.id) AS loan_count,
               SUM(bt.return_actual_date IS NULL) AS open_count,
               SUM(bt.return_actual_date IS NOT NULL
                   AND bt.return_actual_date > bt.return_plan_date) AS late_count,
               MAX(bt.borrowed_date) AS last_borrowed
        FROM users u
        INNER JOIN book_transactions bt ON bt.user_id = u.id
        WHERE bt.borrowed_date BETWEEN :from_date AND :to_date";
    $params = ['from_date' => $from, 'to_date' => $to];
    if ($userQuery !== '') {
        $sql .= " AND (u.user_code LIKE :user_q ESCAPE '!' OR u.name LIKE :user_q ESCAPE '!')";
        $params['user_q'] = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $userQuery) . '%';
    }
    $sql .= " GROUP BY u.id, u.user_code, u.name, u.type
              ORDER BY loan_count DESC, u.id ASC";
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    $rows = $statement->fetchAll();
    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['type'] = (int) $row['type'];
        $row['loan_count'] = (int) $row['loan_count'];
        $row['open_count'] = (int) $row['open_count'];
        $row['late_count'] = (int) $row['late_count'];
    }
    unset($row);
    return $rows;
}

function history_detail(PDO $pdo, array $query, string $from, string $to): array
{
    $bookId = filter_var($query['book_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $userId = filter_var($query['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($bookId === false && $userId === false) {
        throw new ApiException(422, 'Detail identifier is required.', ['detail' => 'Provide book_id or user_id.']);
    }
    if ($bookId !== false && $userId !== false) {
        throw new ApiException(422, 'Use only one detail identifier.', ['detail' => 'Provide book_id or user_id, not both.']);
    }

    $sql = "
        SELECT bt.id, bt.book_id, b.name AS book_name, bt.user_id,
               u.user_code, u.name AS user_name, bt.borrowed_date,
               bt.return_plan_date, bt.return_actual_date, bt.renew_count, bt.description
        FROM book_transactions bt
        INNER JOIN books b ON b.id = bt.book_id
        INNER JOIN users u ON u.id = bt.user_id
        WHERE bt.borrowed_date BETWEEN :from_date AND :to_date";
    $params = ['from_date' => $from, 'to_date' => $to];
    if ($bookId !== false) {
        $sql .= ' AND bt.book_id = :entity_id';
    } else {
        $sql .= ' AND bt.user_id = :entity_id';
    }
    $params['entity_id'] = $bookId !== false ? $bookId : $userId;
    $sql .= ' ORDER BY bt.borrowed_date DESC, bt.id DESC';
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    $today = (new DateTimeImmutable('today'))->format('Y-m-d');
    $rows = $statement->fetchAll();
    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['book_id'] = (int) $row['book_id'];
        $row['user_id'] = (int) $row['user_id'];
        $row['renew_count'] = (int) $row['renew_count'];
        $actual = $row['return_actual_date'];
        $planned = $row['return_plan_date'];
        if ($actual === null) {
            if ($today <= $planned) {
                $row['status'] = 'Đang mượn';
            } else {
                $days = (new DateTimeImmutable($today))->diff(new DateTimeImmutable($planned))->days;
                $row['status'] = 'Quá hạn ' . $days . ' ngày';
            }
        } elseif ($actual <= $planned) {
            $row['status'] = 'Đã trả';
        } else {
            $days = (new DateTimeImmutable($actual))->diff(new DateTimeImmutable($planned))->days;
            $row['status'] = 'Trả muộn ' . $days . ' ngày';
        }
    }
    unset($row);
    return $rows;
}
