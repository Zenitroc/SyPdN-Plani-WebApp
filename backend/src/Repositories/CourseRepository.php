<?php
declare(strict_types=1);

final class CourseRepository
{
    private const COLUMNS = 'id, code, name, term, is_active, `year`, closed_at';
    // Los más recientes primero; los cursos sin año (los anteriores a este campo) van al final.
    private const ORDER = '`year` IS NULL, `year` DESC, name';

    public function __construct(private PDO $pdo) {}

    /** Agrega las columnas de año y cierre si la base es anterior; se hace al usarlas, no en cada pedido. */
    private function ready(): void { ensure_course_lifecycle_schema($this->pdo); }

    public function all(): array
    {
        $this->ready();
        return $this->mapMany($this->pdo->query('SELECT ' . self::COLUMNS . ' FROM courses ORDER BY ' . self::ORDER)->fetchAll());
    }

    public function forUser(int $userId): array
    {
        $this->ready();
        $statement = $this->pdo->prepare('SELECT c.id, c.code, c.name, c.term, c.is_active, c.`year`, c.closed_at FROM courses c JOIN user_courses uc ON uc.course_id=c.id WHERE uc.user_id=? ORDER BY c.`year` IS NULL, c.`year` DESC, c.name');
        $statement->execute([$userId]);
        return $this->mapMany($statement->fetchAll());
    }

    public function find(int $id): ?Course
    {
        $this->ready();
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM courses WHERE id=?');
        $statement->execute([$id]);
        $row = $statement->fetch();
        return $row ? $this->map($row) : null;
    }

    /** Cierra o reabre un curso. Cerrado = solo lectura y oculto de las listas habituales; no se borra nada. */
    public function setClosed(int $id, bool $closed, int $userId): void
    {
        $this->ready();
        if ($closed) {
            $this->pdo->prepare('UPDATE courses SET closed_at=NOW(), closed_by=? WHERE id=?')->execute([$userId, $id]);
        } else {
            $this->pdo->prepare('UPDATE courses SET closed_at=NULL, closed_by=NULL WHERE id=?')->execute([$id]);
        }
    }

    private function mapMany(array $rows): array { return array_map(fn(array $row): Course => $this->map($row), $rows); }
    private function map(array $row): Course
    {
        return new Course(
            (int) $row['id'], (string) $row['code'], (string) $row['name'], (string) $row['term'], (bool) $row['is_active'],
            $row['year'] !== null ? (int) $row['year'] : null,
            $row['closed_at'] !== null ? (string) $row['closed_at'] : null,
        );
    }
}
