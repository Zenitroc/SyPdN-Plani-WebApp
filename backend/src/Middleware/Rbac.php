<?php
declare(strict_types=1);

/* Normaliza roles desde distintos formatos:
   - ['GURU','SENIOR']
   - 'GURU'
   - [ ['code'=>'GURU'], ['code'=>'AYUDANTE'] ]
*/
function normalize_roles(mixed $roles): array {
  if (is_string($roles)) return [$roles];
  if (!is_array($roles)) return [];
  // array de strings
  if ($roles && is_string(reset($roles))) return $roles;
  // array de objetos/arreglos con 'code'
  $out = [];
  foreach ($roles as $r) {
    if (is_array($r) && isset($r['code']) && is_string($r['code'])) $out[] = $r['code'];
  }
  return $out;
}

function user_has_role(array $user, string $role): bool {
  $roles = normalize_roles($user['roles'] ?? []);
  return in_array($role, $roles, true);
}

/*
 * Roles:
 *  - ADMIN: la administración de la plataforma (usuarios, cursos, respaldos, auditoría y tickets). No trabaja dentro de los cursos.
 *  - GURU: acceso total en todos los cursos, más novedades, recursos y el padrón de todos los estudiantes.
 *  - SENIOR: todo lo del Gurú pero solo en sus cursos asignados (incluye borrar, calificación final y SIU).
 *  - SEMISENIOR: carga y edición del curso, sin borrar estudiantes ni ver la calificación final.
 *  - AYUDANTE: edición acotada (TPs y conformidad de grupos).
 */
const ROLES_COURSE_FULL = ['GURU', 'SENIOR'];
/** Quién administra la plataforma: usuarios, cursos, respaldos, auditoría y tickets. */
const ROLES_ADMIN = ['ADMIN'];
/** Roles que el sistema conoce, de mayor a menor alcance, con su descripción por defecto. */
const KNOWN_ROLES = [
  'ADMIN' => 'Administración: usuarios, cursos, respaldos, auditoría y tickets',
  'GURU' => 'Acceso total a los cursos, novedades y recursos',
  'SENIOR' => 'Acceso total en sus cursos, sin administración de usuarios ni cursos',
  'SEMISENIOR' => 'Carga y edición del curso, sin calificación final',
  'AYUDANTE' => 'Operaciones acotadas',
];

/**
 * Crea los roles conocidos que falten en la tabla `roles` (no toca los existentes ni a los usuarios).
 * Así se pueden asignar aunque la base sea anterior a algún rol nuevo.
 */
function ensure_known_roles(PDO $pdo): void {
  static $done = false;
  if ($done) return;
  $st = $pdo->prepare('INSERT IGNORE INTO roles (code, description) VALUES (?, ?)');
  foreach (KNOWN_ROLES as $code => $description) $st->execute([$code, $description]);
  $done = true;
}
const ROLES_COURSE_EDIT = ['GURU', 'SENIOR', 'SEMISENIOR'];

/** Requiere que $user tenga alguno de $allowed. */
function require_role(array $user, array $allowed): void {
  foreach ($allowed as $r) if (user_has_role($user, $r)) return;
  json_error('Forbidden (role)', 403);
}

/** === Solo Gurú === */
if (!function_exists('ensure_guru')) {
  function ensure_guru(): void {
    if (!function_exists('current_user')) json_error('Solo permitido para Gurú', 403);
    $u = current_user();
    if (!is_array($u)) json_error('Solo permitido para Gurú', 403);
    // Usa la firma correcta de require_role
    require_role($u, ['GURU']);
  }
}
