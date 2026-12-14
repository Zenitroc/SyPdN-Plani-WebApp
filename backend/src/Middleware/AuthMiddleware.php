<?php
declare(strict_types=1);

function get_auth_header(): string {
  // 1) Cabeceras comunes
  $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
  if ($hdr === '' && isset($_SERVER['Authorization'])) $hdr = (string)$_SERVER['Authorization'];
  if ($hdr === '' && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) $hdr = (string)$_SERVER['REDIRECT_HTTP_AUTHORIZATION'];

  // 2) Fallback a getallheaders()
  if ($hdr === '' && function_exists('getallheaders')) {
    foreach (getallheaders() as $k => $v) {
      if (strcasecmp($k, 'Authorization') === 0) { $hdr = (string)$v; break; }
    }
  }
  return trim($hdr);
}

function auth_require(): void {
  $hdr = get_auth_header();
  if (!preg_match('/Bearer\s+(.+)/i', $hdr, $m)) {
    json_error('Missing token', 401);
  }
  $secret = getenv('JWT_SECRET') ?: 'CAMBIA_ESTE_SECRETO_LARGO';
  try {
    $payload = jwt_decode(trim($m[1]), $secret);
  } catch (Throwable $e) {
    json_error('Invalid token: '.$e->getMessage(), 401);
  }

  // Los roles vigentes se leen de la base, igual que la asignación a cursos (CourseGuard):
  // así un cambio de rol rige de inmediato y un token viejo no conserva permisos que ya no tiene.
  // Algunas rutas vuelven a llamar a auth_require(): la consulta se hace una vez por pedido.
  static $rolesByUser = [];
  $userId = (int)($payload['sub'] ?? 0);
  if (!array_key_exists($userId, $rolesByUser)) {
    try {
      $rs = db()->prepare('SELECT r.code FROM roles r JOIN user_roles ur ON ur.role_id=r.id WHERE ur.user_id=?');
      $rs->execute([$userId]);
      $rolesByUser[$userId] = array_column($rs->fetchAll(), 'code');
    } catch (Throwable $e) {
      json_error('No se pudieron verificar los permisos', 500);
    }
  }
  $roles = $rolesByUser[$userId];

  // "Ver como": quien administra puede mirar la plataforma con los permisos de otro rol. Solo vale
  // para el ADMIN real (el rol sale de la base, no del token) y el Router lo deja en solo lectura.
  $viewAs = null;
  $requested = strtoupper(trim((string)($_SERVER['HTTP_X_VIEW_AS'] ?? '')));
  if ($requested !== '' && in_array('ADMIN', $roles, true) && $requested !== 'ADMIN' && array_key_exists($requested, KNOWN_ROLES)) {
    $viewAs = $requested;
    $roles = [$requested];
  }

  // Guardar usuario en contexto global
  $GLOBALS['auth_user'] = [
    'id'         => $userId,
    'name'       => $payload['name'] ?? '',
    'roles'      => $roles,
    'view_as'    => $viewAs,
    'course_ids' => $payload['course_ids'] ?? [],
  ];
  // espejo opcional por compat
  $GLOBALS['AUTH_USER'] = $GLOBALS['auth_user'];
}

function auth_user(): array {
  return $GLOBALS['auth_user'] ?? [];
}

// Alias uniforme para el resto del código
if (!function_exists('current_user')) {
  function current_user(): array {
    return auth_user();
  }
}
