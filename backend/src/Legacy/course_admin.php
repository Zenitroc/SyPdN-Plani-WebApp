<?php
/** El año del curso es opcional: vacío o null lo deja sin año (así no se rompen los cursos ya cargados). */
function parse_course_year(mixed $value): ?int {
  if ($value === null || $value === '') return null;
  $year = filter_var($value, FILTER_VALIDATE_INT);
  if ($year === false || $year < 1990 || $year > 2200) json_error('El año debe estar entre 1990 y 2200', 422);
  return $year;
}

function register_course_admin_routes(): void {
  route('GET', '/api/admin/courses', function (): void {
    $pdo = db();
    $u = auth_user();
    require_role($u, ROLES_ADMIN);
    ensure_course_lifecycle_schema($pdo);
    $q = $pdo->query("SELECT id, code, name, term, `year`, is_active, closed_at, COALESCE(plan_url, '') AS plan_url
                      FROM courses ORDER BY `year` IS NULL, `year` DESC, name");
    json_ok($q->fetchAll());
  });

  route('POST', '/api/admin/courses/create', function (): void {
    $pdo = db();
    $u = auth_user();
    require_role($u, ROLES_ADMIN);

    $in = read_json();
    $code = trim((string)($in['code'] ?? ''));
    $name = trim((string)($in['name'] ?? ''));
    $term = trim((string)($in['term'] ?? ''));
    $isActive = isset($in['is_active']) ? (int)(bool)$in['is_active'] : 1;
    $planUrl = trim((string)($in['plan_url'] ?? ''));
    $year = parse_course_year($in['year'] ?? null);

    if ($code === '' || $name === '') {
      json_error('code y name requeridos', 422);
    }

    ensure_course_lifecycle_schema($pdo);
    $dupe = db_one($pdo, 'SELECT id FROM courses WHERE code=?', [$code]);
    if ($dupe) json_error('Ya existe un curso con ese código', 409);

    $st = $pdo->prepare('INSERT INTO courses (code, name, term, `year`, is_active, plan_url) VALUES (?,?,?,?,?,?)');
    $st->execute([$code, $name, $term !== '' ? $term : null, $year, $isActive, $planUrl !== '' ? $planUrl : null]);
    $id = (int)$pdo->lastInsertId();
    audit_note(['summary' => "Creó el curso $name ($code)", 'entity_id' => $id, 'course_id' => $id, 'course_name' => $name]);
    json_ok([
      'id' => $id,
      'code' => $code,
      'name' => $name,
      'term' => $term,
      'year' => $year,
      'is_active' => $isActive,
      'plan_url' => $planUrl,
    ]);
  });

  route('POST', '/api/admin/courses/update', function (): void {
    $pdo = db();
    $u = auth_user();
    require_role($u, ROLES_ADMIN);

    $in = read_json();
    $courseId = (int)($in['course_id'] ?? 0);
    if ($courseId <= 0) json_error('course_id requerido', 422);

    ensure_course_lifecycle_schema($pdo);
    $before = db_one($pdo, 'SELECT id, code, name, term, `year`, is_active, plan_url FROM courses WHERE id=?', [$courseId]);
    if (!$before) json_error('Curso no encontrado', 404);

    $fields = [];
    $params = [];
    if (array_key_exists('year', $in)) {
      $fields[] = '`year`=?';
      $params[] = parse_course_year($in['year']);
    }
    if (array_key_exists('code', $in)) {
      $code = trim((string)$in['code']);
      if ($code === '') json_error('code inválido', 422);
      $fields[] = 'code=?';
      $params[] = $code;
    }
    if (array_key_exists('name', $in)) {
      $name = trim((string)$in['name']);
      if ($name === '') json_error('name inválido', 422);
      $fields[] = 'name=?';
      $params[] = $name;
    }
    if (array_key_exists('term', $in)) {
      $term = trim((string)$in['term']);
      $fields[] = 'term=?';
      $params[] = $term !== '' ? $term : null;
    }
    if (array_key_exists('is_active', $in)) {
      $fields[] = 'is_active=?';
      $params[] = (int)(bool)$in['is_active'];
    }
    if (array_key_exists('plan_url', $in)) {
      $planUrl = trim((string)$in['plan_url']);
      $fields[] = 'plan_url=?';
      $params[] = $planUrl !== '' ? $planUrl : null;
    }

    if (!$fields) json_error('Sin cambios para guardar', 422);

    $params[] = $courseId;
    $st = $pdo->prepare('UPDATE courses SET ' . implode(',', $fields) . ' WHERE id=?');
    $st->execute($params);

    $after = db_one($pdo, 'SELECT id, code, name, term, `year`, is_active, plan_url FROM courses WHERE id=?', [$courseId]);
    $changed = array_keys(array_filter($before, static fn($value, $key) => (string)($after[$key] ?? '') !== (string)$value, ARRAY_FILTER_USE_BOTH));
    audit_note([
      'summary' => 'Editó el curso ' . $before['name'] . ($changed ? ' (' . implode(', ', $changed) . ')' : ''),
      'entity_id' => $courseId,
      'course_id' => $courseId,
      'details' => ['antes' => $before, 'después' => $after],
    ]);
    json_ok(['updated' => true, 'course_id' => $courseId]);
  });

  route('POST', '/api/admin/courses/delete', function (): void {
    $pdo = db();
    $u = auth_user();
    require_role($u, ROLES_ADMIN);

    $in = read_json();
    $courseId = (int)($in['course_id'] ?? 0);
    $confirm = strtoupper(trim((string)($in['confirm'] ?? '')));
    if ($courseId <= 0) json_error('course_id requerido', 422);
    if ($confirm !== 'ELIMINAR') json_error('confirm inválido', 422);

    $before = db_one($pdo, 'SELECT id, code, name, term, is_active FROM courses WHERE id=?', [$courseId]);
    if (!$before) json_error('Curso no encontrado', 404);
    $counts = db_one($pdo, 'SELECT (SELECT COUNT(*) FROM enrollments WHERE course_id=?) AS inscripciones,
                                   (SELECT COUNT(*) FROM `groups` WHERE course_id=?) AS grupos,
                                   (SELECT COUNT(*) FROM assignments WHERE course_id=?) AS entregas', [$courseId, $courseId, $courseId]);

    $st = $pdo->prepare('DELETE FROM courses WHERE id=?');
    $st->execute([$courseId]);
    audit_note([
      'summary' => 'Eliminó el curso ' . $before['name'] . ' (' . $before['code'] . ') con todo su contenido',
      'entity_id' => $courseId,
      'course_id' => $courseId,
      'course_name' => $before['name'] . ' (' . $before['code'] . ')',
      'details' => ['curso' => $before, 'contenido_borrado' => $counts],
    ]);
    json_ok(['deleted' => true, 'course_id' => $courseId]);
  });


  route('GET', '/api/admin/course-users', function (): void {
    $pdo = db();
    $u = auth_user();
    require_role($u, ROLES_ADMIN);

    $courseId = (int)($_GET['course_id'] ?? 0);
    if ($courseId <= 0) json_error('course_id requerido', 422);

    $st = $pdo->prepare('SELECT u.id, u.name, u.username,
                                GROUP_CONCAT(r.code ORDER BY r.code SEPARATOR \',\') AS roles
                         FROM users u
                         JOIN user_courses uc ON uc.user_id=u.id
                         LEFT JOIN user_roles ur ON ur.user_id=u.id
                         LEFT JOIN roles r ON r.id=ur.role_id
                         WHERE uc.course_id=?
                         GROUP BY u.id
                         ORDER BY u.name');
    $st->execute([$courseId]);
    $rows = $st->fetchAll();
    foreach ($rows as &$row) {
      $row['roles'] = $row['roles'] !== null && $row['roles'] !== ''
        ? array_values(array_filter(explode(',', $row['roles'])))
        : [];
    }
    unset($row);
    json_ok($rows);
  });

  route('POST', '/api/admin/course-users/assign', function (): void {
    $pdo = db();
    $u = auth_user();
    require_role($u, ROLES_ADMIN);

    $in = read_json();
    $courseId = (int)($in['course_id'] ?? 0);
    $userId = (int)($in['user_id'] ?? 0);
    if ($courseId <= 0 || $userId <= 0) json_error('course_id y user_id requeridos', 422);

    $existsCourse = db_one($pdo, 'SELECT id, name FROM courses WHERE id=?', [$courseId]);
    if (!$existsCourse) json_error('Curso no encontrado', 404);

    $existsUser = db_one($pdo, 'SELECT id, name FROM users WHERE id=?', [$userId]);
    if (!$existsUser) json_error('Usuario no encontrado', 404);

    $already = db_one($pdo, 'SELECT 1 FROM user_courses WHERE user_id=? AND course_id=?', [$userId, $courseId]);
    if (!$already) {
      $st = $pdo->prepare('INSERT INTO user_courses (user_id, course_id) VALUES (?,?)');
      $st->execute([$userId, $courseId]);
    }
    audit_note(['summary' => 'Asignó a ' . $existsUser['name'] . ' al curso ' . $existsCourse['name'], 'entity_id' => $userId, 'course_id' => $courseId]);
    json_ok(['assigned' => true]);
  });

  route('POST', '/api/admin/course-users/unassign', function (): void {
    $pdo = db();
    $u = auth_user();
    require_role($u, ROLES_ADMIN);

    $in = read_json();
    $courseId = (int)($in['course_id'] ?? 0);
    $userId = (int)($in['user_id'] ?? 0);
    if ($courseId <= 0 || $userId <= 0) json_error('course_id y user_id requeridos', 422);

    $who = db_one($pdo, 'SELECT name FROM users WHERE id=?', [$userId]);
    $what = db_one($pdo, 'SELECT name FROM courses WHERE id=?', [$courseId]);
    $st = $pdo->prepare('DELETE FROM user_courses WHERE user_id=? AND course_id=?');
    $st->execute([$userId, $courseId]);
    audit_note(['summary' => 'Quitó a ' . ($who['name'] ?? "usuario #$userId") . ' del curso ' . ($what['name'] ?? "#$courseId"), 'entity_id' => $userId, 'course_id' => $courseId]);
    json_ok(['unassigned' => true]);
  });
}