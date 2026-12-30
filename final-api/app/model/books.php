<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/upload.php';

final class BookModel
{
    public function __construct(private PDO $db) {}

    public function search(?int $categoryId, string $keyword, array $availability, array $pagination): array
    {
        $conditions = [];
        $params = [];
        if ($categoryId !== null) {
            $conditions[] = 'b.category_id = ?';
            $params[] = $categoryId;
        }
        if ($keyword !== '') {
            $pattern = '%' . strtr($keyword, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $conditions[] = "(b.name LIKE ? ESCAPE '!' OR b.author LIKE ? ESCAPE '!' OR b.isbn LIKE ? ESCAPE '!'
                OR b.publisher LIKE ? ESCAPE '!')";
            array_push($params, $pattern, $pattern, $pattern, $pattern);
        }
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $stockFilter = match ($availability) {
            ['available'] => ' WHERE available_quantity > 0',
            ['unavailable'] => ' WHERE available_quantity = 0',
            default => '',
        };

        // The total and page use the same statement snapshot and stock formula.
        // The left join retains the total even when the requested page is empty.
        $statement = $this->db->prepare(
            "WITH inventory AS (
                SELECT b.id, b.category_id, b.name, b.author, b.isbn, b.shelf, b.cover, b.quantity,
                    c.name AS category_name,
                    (SELECT COUNT(*) FROM book_transactions t
                        WHERE t.book_id = b.id AND t.return_actual_date IS NULL) AS borrowed_quantity
                FROM books b JOIN categories c ON c.id = b.category_id $where
            ), stock AS (
                SELECT inventory.*, CAST(quantity AS SIGNED) - borrowed_quantity AS available_quantity
                FROM inventory
            ), matches AS (SELECT * FROM stock $stockFilter)
            SELECT book_page.*, totals.total
            FROM (SELECT COUNT(*) AS total FROM matches) totals
            LEFT JOIN (SELECT * FROM matches ORDER BY id DESC LIMIT ? OFFSET ?) book_page ON TRUE
            ORDER BY book_page.id DESC"
        );
        foreach ($params as $index => $value) {
            $statement->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->bindValue(count($params) + 1, $pagination['per_page'], PDO::PARAM_INT);
        $statement->bindValue(count($params) + 2, $pagination['offset'], PDO::PARAM_INT);
        $statement->execute();

        $items = [];
        $total = 0;
        while ($row = $statement->fetch()) {
            $total = (int) $row['total'];
            if ($row['id'] !== null) {
                unset($row['total']);
                $items[] = $row;
            }
        }
        return [
            'items' => $items,
            'pagination' => [
                'page' => $pagination['page'],
                'per_page' => $pagination['per_page'],
                'total' => $total,
                'total_pages' => max(1, (int) ceil($total / $pagination['per_page'])),
            ],
            'categories' => $this->categories(),
        ];
    }

    public function categories(): array
    {
        return $this->db->query('SELECT id, name FROM categories ORDER BY sort_order, name, id')->fetchAll();
    }

    public function categoryName(int $id): ?string
    {
        $query = $this->db->prepare('SELECT name FROM categories WHERE id = ?');
        $query->execute([$id]);
        $name = $query->fetchColumn();
        return $name === false ? null : $name;
    }

    public function isbnExists(string $isbn, ?int $exceptId): bool
    {
        $query = $this->db->prepare('SELECT 1 FROM books WHERE isbn = ?' . ($exceptId === null ? '' : ' AND id <> ?'));
        $query->execute($exceptId === null ? [$isbn] : [$isbn, $exceptId]);
        return $query->fetchColumn() !== false;
    }

    public function find(int $id): array
    {
        $query = $this->db->prepare(
            'SELECT id, category_id, isbn, name, author, publisher, publish_year, shelf, quantity, cover, description
             FROM books WHERE id = ?'
        );
        $query->execute([$id]);
        return $query->fetch() ?: throw new ApiException(404, 'Không tìm thấy sách.');
    }

    public function requireQuantity(int $id, int $quantity): void
    {
        $query = $this->db->prepare('SELECT COUNT(*) FROM book_transactions WHERE book_id = ? AND return_actual_date IS NULL');
        $query->execute([$id]);
        $borrowed = (int) $query->fetchColumn();
        if ($quantity < $borrowed) {
            throw new ApiException(422, 'Vui lòng kiểm tra dữ liệu.', [
                'quantity' => "Đang có $borrowed cuốn được mượn, số lượng không được nhỏ hơn $borrowed.",
            ]);
        }
    }

    public function create(array $values, ?array $cover): int
    {
        $id = save_image_upload($cover, 'cover', null, function (?string $basename) use ($values): ?int {
            $this->db->beginTransaction();
            return $this->writeBook(
                'INSERT INTO books (category_id, isbn, name, author, publisher, publish_year, shelf, quantity, cover, description)
                 VALUES (:category_id, :isbn, :name, :author, :publisher, :publish_year, :shelf, :quantity, :cover, :description)',
                $values + ['cover' => $basename ?? ''],
            );
        });
        return $this->confirmedBookId($id);
    }

    public function update(int $id, array $values, ?array $cover): void
    {
        $this->db->beginTransaction();
        $replacement = null;
        try {
            // Same book lock as lending. Do not take a user lock or open a
            // consistent-read snapshot before obtaining the book lock.
            $oldCover = $this->lockCover($id);
            $this->requireQuantity($id, $values['quantity']);
            // Keep both names if commit is uncertain. Only this method knows
            // when it is safe to remove the superseded cover.
            $savedId = save_image_upload($cover, 'cover', null,
                function (?string $basename) use ($id, $values, $oldCover, &$replacement): ?int {
                    $replacement = $basename;
                    return $this->writeBook(
                        'UPDATE books SET category_id = :category_id, isbn = :isbn, name = :name, author = :author,
                         publisher = :publisher, publish_year = :publish_year, shelf = :shelf, quantity = :quantity,
                         cover = :cover, description = :description WHERE id = :id',
                        $values + ['id' => $id, 'cover' => $basename ?? $oldCover],
                        $id,
                    );
                });
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        $this->confirmedBookId($savedId);
        if ($replacement !== null && $oldCover !== '' && $oldCover !== $replacement) {
            $this->cleanupCover($id, $oldCover);
        }
    }

    private function writeBook(string $sql, array $params, ?int $id = null): ?int
    {
        try {
            // InnoDB enforces the category FK and ISBN UNIQUE at the write.
            $statement = $this->db->prepare($sql);
            $statement->execute($params);
            $id ??= (int) $this->db->lastInsertId();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        try {
            return $this->db->commit() ? $id : null;
        } catch (PDOException) {
            // Do not ask the helper to unlink a possibly committed new file.
            return null;
        }
    }

    private function confirmedBookId(?int $id): int
    {
        if ($id === null) {
            error_log('Book commit unconfirmed, reconcile book and cover');
            throw new ApiException(500, 'Chưa xác minh được kết quả lưu. Hãy kiểm tra trước khi thử lại.');
        }
        return $id;
    }

    private function lockCover(int $id): string
    {
        $query = $this->db->prepare('SELECT cover FROM books WHERE id = ? FOR UPDATE');
        $query->execute([$id]);
        $cover = $query->fetchColumn();
        return $cover === false ? throw new ApiException(404, 'Không tìm thấy sách.') : $cover;
    }

    private function cleanupCover(int $id, string $cover): void
    {
        try {
            remove_uploaded_image($cover, 'cover');
        } catch (UploadFailure) {
            error_log('Cover cleanup failed after commit for book ' . $id);
        }
    }

    public function delete(int $id): void
    {
        $this->db->beginTransaction();
        try {
            // Lend locks user then book. Deletion locks only the book, never a user.
            $cover = $this->lockCover($id);
            $history = $this->db->prepare('SELECT 1 FROM book_transactions WHERE book_id = ? LIMIT 1');
            $history->execute([$id]);
            if ($history->fetchColumn() !== false) {
                throw self::hasHistory();
            }
            // The foreign key still enforces RESTRICT at DELETE time.
            $delete = $this->db->prepare('DELETE FROM books WHERE id = ?');
            $delete->execute([$id]);
            if (!$this->db->commit()) {
                throw new RuntimeException('Book deletion commit failed');
            }
        } catch (Throwable $failure) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($failure instanceof PDOException && (int) ($failure->errorInfo[1] ?? 0) === 1451) {
                throw self::hasHistory();
            }
            throw $failure;
        }
        if ($cover !== '') {
            $this->cleanupCover($id, $cover);
        }
    }

    private static function hasHistory(): ApiException
    {
        return new ApiException(409, 'Sách đã có lịch sử mượn, không thể xóa.');
    }
}
