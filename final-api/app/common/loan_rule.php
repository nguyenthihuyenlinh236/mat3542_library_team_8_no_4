<?php
declare(strict_types=1);

/**
 * Return today's business date (YYYY-MM-DD) in the configured application timezone.
 */
function loan_rule_today(): string
{
    return (new DateTimeImmutable('today'))->format('Y-m-d');
}

/**
 * Fetch the active loan rule for a user type from the database.
 * Never hardcodes limits; throws ApiException when the rule is missing or invalid.
 */
function loan_rule_for_user_type(PDO $pdo, int $userType): array
{
    if (!in_array($userType, [1, 2], true)) {
        throw new ApiException(422, 'Invalid user type for loan rule.', [
            'user_type' => 'User type must be 1 (teacher) or 2 (student).',
        ]);
    }

    $stmt = $pdo->prepare(
        'SELECT user_type, max_books, loan_days, renew_days, max_renew
         FROM loan_rules
         WHERE user_type = :user_type
         LIMIT 1'
    );
    $stmt->execute(['user_type' => $userType]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        throw new ApiException(422, 'Loan rule is not configured for this user type.', [
            'user_type' => 'Missing loan rule in database.',
        ]);
    }

    return [
        'user_type' => (int) $row['user_type'],
        'max_books' => (int) $row['max_books'],
        'loan_days' => (int) $row['loan_days'],
        'renew_days' => (int) $row['renew_days'],
        'max_renew' => (int) $row['max_renew'],
    ];
}

/**
 * Count a user's currently open loans and overdue open loans.
 */
function loan_user_counts(PDO $pdo, int $userId, ?string $today = null): array
{
    $today = $today ?? loan_rule_today();
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS open_count,
                COALESCE(SUM(CASE WHEN return_plan_date < :today THEN 1 ELSE 0 END), 0) AS overdue_count
         FROM book_transactions
         WHERE user_id = :user_id
           AND return_actual_date IS NULL'
    );
    $stmt->execute([
        'user_id' => $userId,
        'today' => $today,
    ]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return [
        'open_count' => (int) ($row['open_count'] ?? 0),
        'overdue_count' => (int) ($row['overdue_count'] ?? 0),
    ];
}

/**
 * Check whether the user already has an unreturned copy of the given book.
 */
function loan_has_open_book(PDO $pdo, int $userId, int $bookId): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1
         FROM book_transactions
         WHERE user_id = :user_id
           AND book_id = :book_id
           AND return_actual_date IS NULL
         LIMIT 1'
    );
    $stmt->execute([
        'user_id' => $userId,
        'book_id' => $bookId,
    ]);

    return (bool) $stmt->fetchColumn();
}

/**
 * Compute a due date by adding $days to a YYYY-MM-DD base date.
 */
function loan_add_days(string $baseDate, int $days): string
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $baseDate);
    if (!$date || $date->format('Y-m-d') !== $baseDate) {
        throw new ApiException(422, 'Invalid business date.', [
            'date' => 'Date must be a valid YYYY-MM-DD value.',
        ]);
    }

    return $date->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
}

/**
 * Evaluate whether a user is eligible to borrow a book under current DB rules.
 */
function loan_can_borrow(PDO $pdo, int $userId, int $userType, int $bookId, ?string $today = null): array
{
    $today = $today ?? loan_rule_today();
    $rule = loan_rule_for_user_type($pdo, $userType);
    $counts = loan_user_counts($pdo, $userId, $today);
    $hasDuplicate = loan_has_open_book($pdo, $userId, $bookId);

    $reason = null;
    if ($counts['overdue_count'] > 0) {
        $reason = 'overdue_books';
    } elseif ($counts['open_count'] >= $rule['max_books']) {
        $reason = 'quota_exceeded';
    } elseif ($hasDuplicate) {
        $reason = 'duplicate_book';
    }

    return [
        'allowed' => $reason === null,
        'reason' => $reason,
        'rule' => $rule,
        'open_count' => $counts['open_count'],
        'overdue_count' => $counts['overdue_count'],
        'has_duplicate' => $hasDuplicate,
        'due_date' => loan_add_days($today, $rule['loan_days']),
    ];
}

/**
 * Evaluate whether a transaction can be renewed under the user's current DB rule.
 */
function loan_can_renew(PDO $pdo, array $transaction, int $userType, ?string $today = null): array
{
    $today = $today ?? loan_rule_today();
    $rule = loan_rule_for_user_type($pdo, $userType);

    $returnActual = $transaction['return_actual_date'] ?? null;
    $returnPlan = (string) ($transaction['return_plan_date'] ?? '');
    $renewCount = (int) ($transaction['renew_count'] ?? 0);

    $reason = null;
    if ($returnActual !== null && $returnActual !== '') {
        $reason = 'already_returned';
    } elseif ($returnPlan < $today) {
        $reason = 'overdue';
    } elseif ($renewCount >= $rule['max_renew']) {
        $reason = 'max_renew_reached';
    }

    return [
        'allowed' => $reason === null,
        'reason' => $reason,
        'rule' => $rule,
        'new_return_plan_date' => $reason === null ? loan_add_days($returnPlan, $rule['renew_days']) : null,
    ];
}

/**
 * Derive transaction status and late/overdue days without storing redundant state.
 */
function loan_transaction_status(array $transaction, ?string $today = null): array
{
    $today = $today ?? loan_rule_today();
    $planDate = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $transaction['return_plan_date']);
    $actualRaw = $transaction['return_actual_date'] ?? null;

    if ($actualRaw !== null && $actualRaw !== '') {
        $actualDate = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $actualRaw);
        $lateDays = ($planDate && $actualDate && $actualDate > $planDate)
            ? (int) $planDate->diff($actualDate)->days
            : 0;
        return [
            'status' => $lateDays > 0 ? 'returned_late' : 'returned_on_time',
            'late_days' => $lateDays,
            'overdue_days' => 0,
        ];
    }

    $todayDate = DateTimeImmutable::createFromFormat('!Y-m-d', $today);
    $overdueDays = ($planDate && $todayDate && $todayDate > $planDate)
        ? (int) $planDate->diff($todayDate)->days
        : 0;

    return [
        'status' => $overdueDays > 0 ? 'overdue' : 'borrowed',
        'late_days' => 0,
        'overdue_days' => $overdueDays,
    ];
}
