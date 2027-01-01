<?php
declare(strict_types=1);

class CategoryModel
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function search(string $keyword, array $pagination): array
    {
        $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $keyword) . '%';
        $where = " WHERE c.code LIKE :code ESCAPE '!' OR c.name LIKE :name ESCAPE '!'";

        $count = $this->db->prepare('SELECT COUNT(*) FROM categories c' . $where);
        $count->execute(['code' => $pattern, 'name' => $pattern]);
        $total = (int) $count->fetchColumn();

        $statement = $this->db->prepare(
            'SELECT c.id, c.code, c.name, c.sort_order, '
            . '(SELECT COUNT(*) FROM books b WHERE b.category_id = c.id) AS book_count '
            . 'FROM categories c' . $where . ' ORDER BY c.id DESC LIMIT :limit OFFSET :offset'
        );
        $statement->bindValue(':code', $pattern, PDO::PARAM_STR);
        $statement->bindValue(':name', $pattern, PDO::PARAM_STR);
        $statement->bindValue(':limit', $pagination['per_page'], PDO::PARAM_INT);
        $statement->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $statement->execute();

        return [
            'items' => array_map([$this, 'normalize'], $statement->fetchAll(PDO::FETCH_ASSOC)),
            'pagination' => [
                'page' => $pagination['page'],
                'per_page' => $pagination['per_page'],
                'total' => $total,
                'total_pages' => max(1, (int) ceil($total / $pagination['per_page'])),
            ],
        ];
    }

    public function find(int $id): ?array
    {
        $statement = $this->db->prepare('SELECT id, code, name, sort_order FROM categories WHERE id = :id');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $this->normalize($row);
    }

    public function delete(int $id): string
    {
        $statement = $this->db->prepare('DELETE FROM categories WHERE id = :id');
        try {
            $statement->execute(['id' => $id]);
        } catch (PDOException $exception) {
            // Let InnoDB enforce RESTRICT atomically, including concurrent book inserts.
            if ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                && (int) ($exception->errorInfo[1] ?? 0) === 1451) {
                return 'has_books';
            }
            throw $exception;
        }
        return $statement->rowCount() > 0 ? 'deleted' : 'missing';
    }

    public function duplicateFields(string $code, string $name, ?int $exceptId = null): array
    {
        $params = ['code' => $code, 'name' => $name];
        $exceptCode = $exceptName = '';
        if ($exceptId !== null) {
            $exceptCode = ' AND id <> :code_id';
            $exceptName = ' AND id <> :name_id';
            $params += ['code_id' => $exceptId, 'name_id' => $exceptId];
        }
        $statement = $this->db->prepare(
            'SELECT EXISTS(SELECT 1 FROM categories WHERE code = :code' . $exceptCode . ') AS code_taken, '
            . 'EXISTS(SELECT 1 FROM categories WHERE name = :name' . $exceptName . ') AS name_taken'
        );
        $statement->execute($params);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return ['code' => (bool) $row['code_taken'], 'name' => (bool) $row['name_taken']];
    }

    public function create(array $values): int
    {
        // UNIQUE constraints are the final authority when another writer saves
        // after the validation request. Let the controller map duplicate errors.
        $statement = $this->db->prepare(
            'INSERT INTO categories (code, name, sort_order) VALUES (:code, :name, :sort_order)'
        );
        $statement->execute($values);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $values): bool
    {
        $statement = $this->db->prepare(
            'UPDATE categories SET code = :code, name = :name, sort_order = :sort_order WHERE id = :id'
        );
        $statement->execute(['id' => $id] + $values);
        // MySQL counts changed rows, so a no-op is not evidence the ID vanished.
        return $statement->rowCount() > 0 || $this->find($id) !== null;
    }

    private function normalize(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['sort_order'] = (int) $row['sort_order'];
        if (isset($row['book_count'])) {
            $row['book_count'] = (int) $row['book_count'];
        }
        return $row;
    }
}
