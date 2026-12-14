<?php
declare(strict_types=1);

// Consulta de la bitácora de auditoría: solo Gurú. El registro se escribe en Infrastructure/Audit/Audit.php.
function register_audit_routes(): void {
  route('GET', '/api/admin/audit', function (): void {
    $pdo = db();
    require_role(auth_user(), ROLES_ADMIN);
    ensure_audit_schema($pdo);

    $where = [];
    $params = [];
    $userId = (int) ($_GET['user_id'] ?? 0);
    if ($userId > 0) { $where[] = 'user_id=?'; $params[] = $userId; }
    $courseId = (int) ($_GET['course_id'] ?? 0);
    if ($courseId > 0) { $where[] = 'course_id=?'; $params[] = $courseId; }
    $entity = trim((string) ($_GET['entity'] ?? ''));
    if ($entity !== '') { $where[] = 'entity=?'; $params[] = $entity; }
    $from = (string) ($_GET['from'] ?? '');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $where[] = 'created_at >= ?'; $params[] = $from . ' 00:00:00'; }
    $to = (string) ($_GET['to'] ?? '');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $where[] = 'created_at < DATE_ADD(?, INTERVAL 1 DAY)'; $params[] = $to; }
    $q = trim((string) ($_GET['q'] ?? ''));
    if ($q !== '') {
      $like = '%' . addcslashes($q, '%_\\') . '%';
      $where[] = '(summary LIKE ? OR user_name LIKE ? OR course_name LIKE ? OR details LIKE ?)';
      array_push($params, $like, $like, $like, $like);
    }
    $clause = $where ? ' WHERE ' . implode(' AND ', $where) : '';

    $limit = max(1, min(200, (int) ($_GET['limit'] ?? 50)));
    $offset = max(0, (int) ($_GET['offset'] ?? 0));

    $count = $pdo->prepare('SELECT COUNT(*) FROM audit_log' . $clause);
    $count->execute($params);
    $total = (int) $count->fetchColumn();

    $st = $pdo->prepare('SELECT id, created_at, user_id, user_name, user_roles, action, entity, entity_id, course_id, course_name, summary, details, method, path, ip
                         FROM audit_log' . $clause . ' ORDER BY id DESC LIMIT ' . $limit . ' OFFSET ' . $offset);
    $st->execute($params);
    $entries = $st->fetchAll();
    foreach ($entries as &$entry) {
      $entry['details'] = $entry['details'] !== null ? json_decode((string) $entry['details'], true) : null;
    }
    unset($entry);

    json_ok([
      'entries' => $entries,
      'total' => $total,
      // Opciones para los filtros: salen de la propia bitácora, así incluyen usuarios y cursos ya borrados.
      'entities' => array_column($pdo->query('SELECT DISTINCT entity FROM audit_log WHERE entity IS NOT NULL ORDER BY entity')->fetchAll(), 'entity'),
    ]);
  });
}
