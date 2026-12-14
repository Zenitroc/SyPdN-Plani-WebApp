<?php
/** Fecha de cierre del curso, o null si está abierto (o no existe). */
function course_closed_at(int $courseId): ?string {
  $pdo = db();
  ensure_course_lifecycle_schema($pdo);
  $st = $pdo->prepare('SELECT closed_at FROM courses WHERE id=?');
  $st->execute([$courseId]);
  $value = $st->fetchColumn();
  return $value === false || $value === null ? null : (string)$value;
}

/**
 * Exige acceso al curso. Un curso cerrado conserva todo su contenido pero queda en solo lectura:
 * los pedidos que modifican datos se rechazan (423) salvo para el Gurú. Las consultas (GET) siguen igual.
 * $allowWhenClosed lo usan solo las rutas que deben poder actuar sobre un curso cerrado
 * (reabrirlo, o elegirlo para consultarlo).
 */
function ensure_course_access(int $courseId, bool $allowWhenClosed = false): void {
  $u = auth_user();
  // En "ver como" el administrador puede abrir cualquier curso (solo para mirar: no se permite escribir).
  if (!empty($u['view_as'])) return;
  $isGuru = in_array('GURU', $u['roles'] ?? [], true);
  if (!$isGuru) {
    // Se consulta la asignación vigente y no la lista del token: así asignar o quitar
    // a un docente de un curso rige de inmediato, sin esperar a que vuelva a iniciar sesión.
    $st = db()->prepare('SELECT 1 FROM user_courses WHERE user_id=? AND course_id=?');
    $st->execute([(int)($u['id'] ?? 0), $courseId]);
    if (!$st->fetchColumn()) {
      json_error('Forbidden (course)', 403);
    }
  }
  if ($isGuru || $allowWhenClosed) return;

  $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
  if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) return;
  if (course_closed_at($courseId) !== null) {
    json_error('Este curso está cerrado: solo se puede consultar. Un Senior o el Gurú pueden reabrirlo.', 423);
  }
}
