<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/loan_rule.php';

function ledger_validate_date(?string $value, string $field): ?string
{
    if ($value === null || $value === '') {
        return null;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        throw new ApiException(422, 'Invalid date filter.', [$field => 'Must be YYYY-MM-DD.']);
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$d || $d->format('Y-m-d') !== $value) {
        throw new ApiException(422, 'Invalid date filter.', [$field => 'Must be a valid date.']);
    }
    return $value;
}

function ledger_list(PDO $pdo, array $query): array
{
    $today = loan_rule_today();
    $bookQ = is_string($query['book_q'] ?? null) ? trim($query['book_q']) : '';
    $userQ = is_string($query['user_q'] ?? null) ? trim($query['user_q']) : '';

    $from = ledger_validate_date(is_string($query['borrowed_from'] ?? null) ? $query['borrowed_from'] : null, 'borrowed_from');
    $to = ledger_validate_date(is_string($query['borrowed_to'] ?? null) ? $query['borrowed_to'] : null, 'borrowed_to');
    if ($from !== null && $to !== null && $from > $to) {
        throw new ApiException(422, 'Invalid date range.', ['borrowed_from' => 'From date must not be after to date.']);
    }

    $allowedStatuses = ['borrowed', 'overdue', 'returned_on_time', 'returned_late'];
    $rawStatuses = $query['status'] ?? ['borrowed', 'overdue'];
    if (is_string($rawStatuses)) {
        $rawStatuses = $rawStatuses === '' ? [] : explode(',', $rawStatuses);
    }
    $statuses = array_values(array_intersect($allowedStatuses, is_array($rawStatuses) ? $rawStatuses : []));
    if ($statuses === []) {
        $statuses = ['borrowed', 'overdue'];
    }

    $band = is_string($query['overdue_band'] ?? null) ? trim($query['overdue_band']) : '';
    $allowedBands = ['1-3', '4-7', '8-14', '>14'];
    if ($band !== '' && !in_array($band, $allowedBands, true)) {
        throw new ApiException(422, 'Invalid overdue band.', ['overdue_band' => 'Invalid overdue band.']);
    }

    $page = max(1, (int) ($query['page'] ?? 1));
    $perPage = (int) ($query['per_page'] ?? 10);
    if (!in_array($perPage, [10, 20], true)) {
        $perPage = 10;
    }

    $where = ['1 = 1'];
    $params = [];

    if ($bookQ !== '') {
        $pat = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $bookQ) . '%';
        $where[] = "(b.name LIKE :book_name ESCAPE '!' OR b.isbn LIKE :book_isbn ESCAPE '!')";
        $params['book_name'] = $pat;
        $params['book_isbn'] = $pat;
    }
    if ($userQ !== '') {
        $pat = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $userQ) . '%';
        $where[] = "(u.name LIKE :user_name ESCAPE '!' OR u.user_code LIKE :user_code ESCAPE '!' OR u.email LIKE :user_email ESCAPE '!')";
        $params['user_name'] = $pat;
        $params['user_code'] = $pat;
        $params['user_email'] = $pat;
    }
    if ($from !== null) {
        $where[] = 'bt.borrowed_date >= :borrowed_from';
        $params['borrowed_from'] = $from;
    }
    if ($to !== null) {
        $where[] = 'bt.borrowed_date <= :borrowed_to';
        $params['borrowed_to'] = $to;
    }

    $statusClauses = [];
    if (in_array('borrowed', $statuses, true)) {
        $statusClauses[] = '(bt.return_actual_date IS NULL AND bt.return_plan_date >= :today_borrowed)';
        $params['today_borrowed'] = $today;
    }
    if (in_array('overdue', $statuses, true)) {
        $statusClauses[] = '(bt.return_actual_date IS NULL AND bt.return_plan_date < :today_overdue)';
        $params['today_overdue'] = $today;
    }
    if (in_array('returned_on_time', $statuses, true)) {
        $statusClauses[] = '(bt.return_actual_date IS NOT NULL AND bt.return_actual_date <= bt.return_plan_date)';
    }
    if (in_array('returned_late', $statuses, true)) {
        $statusClauses[] = '(bt.return_actual_date IS NOT NULL AND bt.return_actual_date > bt.return_plan_date)';
    }
    $where[] = '(' . implode(' OR ', $statusClauses) . ')';

    if ($band !== '') {
        $where[] = 'bt.return_actual_date IS NULL';
        if ($band === '1-3') {
            $where[] = 'DATEDIFF(:today_band, bt.return_plan_date) BETWEEN 1 AND 3';
        } elseif ($band === '4-7') {
            $where[] = 'DATEDIFF(:today_band, bt.return_plan_date) BETWEEN 4 AND 7';
        } elseif ($band === '8-14') {
            $where[] = 'DATEDIFF(:today_band, bt.return_plan_date) BETWEEN 8 AND 14';
        } else {
            $where[] = 'DATEDIFF(:today_band, bt.return_plan_date) >= 15';
        }
        $params['today_band'] = $today;
    }

    $whereSql = implode(' AND ', $where);
    $countSql = "SELECT COUNT(*)
                 FROM book_transactions bt
                 INNER JOIN books b ON b.id = bt.book_id
                 INNER JOIN users u ON u.id = bt.user_id
                 WHERE {$whereSql}";
    $cStmt = $pdo->prepare($countSql);
    $cStmt->execute($params);
    $total = (int) $cStmt->fetchColumn();

    $offset = ($page - 1) * $perPage;
    $sql = "SELECT bt.id, bt.book_id, bt.user_id, bt.borrowed_date, bt.return_plan_date,
                   bt.return_actual_date, bt.renew_count, bt.description,
                   b.name AS book_name, b.isbn AS book_isbn,
                   u.name AS user_name, u.user_code, u.type AS user_type
            FROM book_transactions bt
            INNER JOIN books b ON b.id = bt.book_id
            INNER JOIN users u ON u.id = bt.user_id
            WHERE {$whereSql}
            ORDER BY bt.return_plan_date ASC, bt.id ASC
            LIMIT {$perPage} OFFSET {$offset}";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $rulesByType = [];
    $items = [];
    foreach ($rows as $row) {
        $uType = (int) $row['user_type'];
        if (!isset($rulesByType[$uType])) {
            $rulesByType[$uType] = loan_rule_for_user_type($pdo, $uType);
        }
        $st = loan_transaction_status($row, $today);
        $canReturn = $row['return_actual_date'] === null;
        $canRenew = $canReturn
            && $row['return_plan_date'] >= $today
            && (int) $row['renew_count'] < $rulesByType[$uType]['max_renew'];

        $items[] = [
            'id' => (int) $row['id'],
            'book' => ['id' => (int) $row['book_id'], 'name' => $row['book_name'], 'isbn' => $row['book_isbn']],
            'user' => ['id' => (int) $row['user_id'], 'name' => $row['user_name'], 'user_code' => $row['user_code'], 'type' => $uType],
            'borrowed_date' => $row['borrowed_date'],
            'return_plan_date' => $row['return_plan_date'],
            'return_actual_date' => $row['return_actual_date'],
            'renew_count' => (int) $row['renew_count'],
            'description' => $row['description'],
            'status' => $st['status'],
            'overdue_days' => $st['overdue_days'],
            'late_days' => $st['late_days'],
            'new_return_plan_date' => $canRenew ? loan_add_days($row['return_plan_date'], $rulesByType[$uType]['renew_days']) : null,
            'allowed_actions' => ['can_return' => $canReturn, 'can_renew' => $canRenew],
        ];
    }

    return [
        'items' => $items,
        'pagination' => [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => max(1, (int) ceil($total / $perPage)),
        ],
    ];
}

function ledger_return(PDO $pdo, int $adminId, int $txId): array
{
    if ($txId <= 0) {
        throw new ApiException(422, 'Invalid transaction id.', ['id' => 'Transaction id is required.']);
    }
    $today = loan_rule_today();

    $stmt = $pdo->prepare(
        'UPDATE book_transactions
         SET return_actual_date = :today, return_admin_id = :admin_id
         WHERE id = :id AND return_actual_date IS NULL'
    );
    $stmt->execute(['today' => $today, 'admin_id' => $adminId, 'id' => $txId]);

    if ($stmt->rowCount() === 0) {
        $chk = $pdo->prepare('SELECT id, return_actual_date FROM book_transactions WHERE id = :id LIMIT 1');
        $chk->execute(['id' => $txId]);
        $row = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new ApiException(404, 'Transaction not found.');
        }
        throw new ApiException(422, 'Transaction was already returned.');
    }

    return ['id' => $txId, 'return_actual_date' => $today];
}

/**
 * Shared renewal function for both #27 (admin ledger) and #28 (user my_books).
 */
function ledger_renew(PDO $pdo, int $txId, ?int $expectedUserId = null): array
{
    if ($txId <= 0) {
        throw new ApiException(422, 'Invalid transaction id.', ['id' => 'Transaction id is required.']);
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'SELECT bt.id, bt.user_id, bt.return_plan_date, bt.return_actual_date, bt.renew_count, u.type AS user_type
             FROM book_transactions bt
             INNER JOIN users u ON u.id = bt.user_id
             WHERE bt.id = :id
             FOR UPDATE'
        );
        $stmt->execute(['id' => $txId]);
        $tx = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$tx) {
            throw new ApiException(404, 'Transaction not found.');
        }
        if ($expectedUserId !== null && (int) $tx['user_id'] !== $expectedUserId) {
            throw new ApiException(403, 'Forbidden.');
        }

        $today = loan_rule_today();
        $check = loan_can_renew($pdo, $tx, (int) $tx['user_type'], $today);
        if (!$check['allowed']) {
            throw new ApiException(422, 'Cannot renew transaction: ' . $check['reason'] . '.');
        }

        $upd = $pdo->prepare(
            'UPDATE book_transactions
             SET return_plan_date = :new_plan, renew_count = renew_count + 1
             WHERE id = :id
               AND return_actual_date IS NULL
               AND renew_count = :old_renew
               AND return_plan_date = :old_plan'
        );
        $upd->execute([
            'new_plan' => $check['new_return_plan_date'],
            'id' => $txId,
            'old_renew' => (int) $tx['renew_count'],
            'old_plan' => $tx['return_plan_date'],
        ]);
        if ($upd->rowCount() === 0) {
            throw new ApiException(409, 'Transaction state changed concurrently.');
        }

        $pdo->commit();
        return [
            'id' => $txId,
            'return_plan_date' => $check['new_return_plan_date'],
            'renew_count' => (int) $tx['renew_count'] + 1,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
