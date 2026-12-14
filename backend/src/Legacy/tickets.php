<?php
declare(strict_types=1);

// Tickets: reemplazan al reporte por correo. Cualquier usuario crea uno (POST /api/reportes) y ve el estado de
// los suyos; el administrador los lista y los marca como resueltos o los reabre.

function ticket_user_label(array $row): string {
  return trim(($row['name'] ?? '') . ' ' . ($row['last_name'] ?? '')) ?: (string)($row['username'] ?? '');
}

function register_ticket_routes(): void {
  // Crear un ticket (cualquier usuario autenticado)
  route('POST', '/api/reportes', function (): void {
    $user = auth_user();
    $in = read_json();
    $type = strtolower(trim((string)($in['type'] ?? 'otro')));
    $message = trim((string)($in['message'] ?? ''));
    $link = trim((string)($in['link'] ?? ''));
    $area = trim((string)($in['area'] ?? ''));
    $courseId = (int)($in['course_id'] ?? 0);
    $image = $in['image'] ?? null;

    if (!in_array($type, array_keys(AcademicCatalog::REPORT_TYPES), true)) $type = 'otro';
    if ($message === '') json_error('Mensaje requerido', 422);
    if (mb_strlen($message) > 5000) json_error('El mensaje es demasiado largo', 422);

    if ($image !== null && $image !== '') {
      if (!preg_match('/^data:image\/[a-z0-9.+-]+;base64,(.*)$/i', (string)$image, $m)) json_error('Formato de imagen inválido', 422);
      $bin = base64_decode($m[1], true);
      if ($bin === false) json_error('Imagen inválida', 422);
      if (strlen($bin) > AcademicCatalog::MAX_IMAGE_BYTES) json_error('La imagen supera el límite de 200KB', 422);
    } else {
      $image = null;
    }

    $pdo = db();
    ensure_tickets_schema($pdo);
    $userId = (int)($user['id'] ?? 0);
    $row = db_one($pdo, 'SELECT name, last_name, username, email, personal_email FROM users WHERE id=?', [$userId]) ?? [];

    $courseName = null;
    if ($courseId > 0) {
      $course = db_one($pdo, 'SELECT name, code FROM courses WHERE id=?', [$courseId]);
      if ($course) $courseName = $course['name'] . ($course['code'] ? ' (' . $course['code'] . ')' : '');
      else $courseId = 0;
    }

    $pdo->prepare('INSERT INTO tickets (user_id, user_name, user_username, user_email, course_id, course_name, type, area, message, link, image)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?)')->execute([
      $userId ?: null,
      ticket_user_label($row) ?: null,
      $row['username'] ?? null,
      $row['email'] ?? ($row['personal_email'] ?? null),
      $courseId ?: null,
      $courseName,
      $type,
      $area !== '' ? mb_substr($area, 0, 80) : null,
      $message,
      $link !== '' ? $link : null,
      $image,
    ]);
    $id = (int)$pdo->lastInsertId();
    audit_note(['summary' => 'Envió un reporte (' . (AcademicCatalog::REPORT_TYPES[$type] ?? $type) . ')', 'entity' => 'Tickets', 'entity_id' => $id]);
    json_ok(['ok' => true, 'id' => $id]);
  });

  // Los tickets del propio usuario, con su estado
  route('GET', '/api/tickets/mine', function (): void {
    $pdo = db();
    ensure_tickets_schema($pdo);
    $st = $pdo->prepare('SELECT id, created_at, type, area, course_name, message, status, resolved_at FROM tickets WHERE user_id=? ORDER BY id DESC LIMIT 30');
    $st->execute([(int)(auth_user()['id'] ?? 0)]);
    json_ok($st->fetchAll());
  });

  // Listado para el administrador
  route('GET', '/api/admin/tickets', function (): void {
    $pdo = db();
    require_role(auth_user(), ROLES_ADMIN);
    ensure_tickets_schema($pdo);

    $where = [];
    $params = [];
    $status = strtoupper(trim((string)($_GET['status'] ?? '')));
    if (in_array($status, ['ABIERTO', 'RESUELTO'], true)) { $where[] = 'status=?'; $params[] = $status; }
    $type = trim((string)($_GET['type'] ?? ''));
    if ($type !== '') { $where[] = 'type=?'; $params[] = $type; }
    $q = trim((string)($_GET['q'] ?? ''));
    if ($q !== '') {
      $like = '%' . addcslashes($q, '%_\\') . '%';
      $where[] = '(message LIKE ? OR user_name LIKE ? OR user_username LIKE ? OR course_name LIKE ? OR area LIKE ?)';
      array_push($params, $like, $like, $like, $like, $like);
    }
    $clause = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 30)));
    $offset = max(0, (int)($_GET['offset'] ?? 0));

    $count = $pdo->prepare('SELECT COUNT(*) FROM tickets' . $clause);
    $count->execute($params);

    // La imagen no viaja en el listado (pesa): se pide aparte al abrir el ticket.
    $st = $pdo->prepare('SELECT id, created_at, user_id, user_name, user_username, user_email, course_id, course_name, type, area, message, link,
                                (image IS NOT NULL) AS has_image, status, resolved_at, resolved_by_name
                         FROM tickets' . $clause . ' ORDER BY (status=\'ABIERTO\') DESC, id DESC LIMIT ' . $limit . ' OFFSET ' . $offset);
    $st->execute($params);

    $counts = ['ABIERTO' => 0, 'RESUELTO' => 0];
    foreach ($pdo->query('SELECT status, COUNT(*) AS n FROM tickets GROUP BY status')->fetchAll() as $row) $counts[$row['status']] = (int)$row['n'];

    json_ok(['tickets' => $st->fetchAll(), 'total' => (int)$count->fetchColumn(), 'counts' => $counts]);
  });

  route('GET', '/api/admin/tickets/image', function (): void {
    $pdo = db();
    require_role(auth_user(), ROLES_ADMIN);
    ensure_tickets_schema($pdo);
    $row = db_one($pdo, 'SELECT image FROM tickets WHERE id=?', [(int)($_GET['id'] ?? 0)]);
    if (!$row || !$row['image']) json_error('Sin imagen', 404);
    json_ok(['image' => $row['image']]);
  });

  // Marcar como resuelto o volver a abrir
  route('POST', '/api/admin/tickets/status', function (): void {
    $pdo = db();
    $user = auth_user();
    require_role($user, ROLES_ADMIN);
    ensure_tickets_schema($pdo);

    $in = read_json();
    $id = (int)($in['id'] ?? 0);
    $status = strtoupper(trim((string)($in['status'] ?? '')));
    if ($id <= 0 || !in_array($status, ['ABIERTO', 'RESUELTO'], true)) json_error('id y status válidos requeridos', 422);
    $ticket = db_one($pdo, 'SELECT id, user_name, type, status FROM tickets WHERE id=?', [$id]);
    if (!$ticket) json_error('Ticket no encontrado', 404);

    if ($status === 'RESUELTO') {
      $me = db_one($pdo, 'SELECT name, last_name, username FROM users WHERE id=?', [(int)$user['id']]) ?? [];
      $pdo->prepare('UPDATE tickets SET status=?, resolved_at=NOW(), resolved_by=?, resolved_by_name=? WHERE id=?')
          ->execute([$status, (int)$user['id'], ticket_user_label($me) ?: null, $id]);
    } else {
      $pdo->prepare('UPDATE tickets SET status=?, resolved_at=NULL, resolved_by=NULL, resolved_by_name=NULL WHERE id=?')->execute([$status, $id]);
    }
    audit_note([
      'summary' => ($status === 'RESUELTO' ? 'Marcó como resuelto' : 'Reabrió') . " el ticket #$id" . ($ticket['user_name'] ? ' de ' . $ticket['user_name'] : ''),
      'entity' => 'Tickets', 'action' => $status === 'RESUELTO' ? 'Resolución' : 'Reapertura', 'entity_id' => $id,
    ]);
    json_ok(['updated' => true]);
  });
}
