<?php
declare(strict_types=1);

// Respaldos de la base de datos: solo Gurú. La lógica del volcado está en Infrastructure/Backup/Backup.php.
function register_backup_routes(): void {
  route('GET', '/api/admin/backups', function (): void {
    require_role(auth_user(), ROLES_ADMIN);
    json_ok([
      'backups' => backup_list(),
      'compressed' => function_exists('gzopen'),
      'keep' => (int) (getenv('BACKUP_KEEP') !== false && getenv('BACKUP_KEEP') !== '' ? getenv('BACKUP_KEEP') : 30),
    ]);
  });

  route('POST', '/api/admin/backups/create', function (): void {
    require_role(auth_user(), ROLES_ADMIN);
    try {
      $backup = backup_create();
    } catch (Throwable $error) {
      json_error('No se pudo generar el respaldo: ' . $error->getMessage(), 500);
    }
    audit_note(['summary' => 'Generó el respaldo ' . $backup['name'], 'details' => ['respaldo' => $backup]]);
    json_ok($backup);
  });

  route('GET', '/api/admin/backups/download', function (): void {
    require_role(auth_user(), ROLES_ADMIN);
    $name = (string) ($_GET['name'] ?? '');
    $path = backup_path($name);
    if ($path === null) json_error('Respaldo no encontrado', 404);

    audit_write([
      'user_id' => (int) (auth_user()['id'] ?? 0),
      'user_roles' => implode(',', auth_user()['roles'] ?? []),
      'entity' => 'Respaldos',
      'action' => 'Descarga',
      'summary' => 'Descargó el respaldo ' . $name,
      'method' => 'GET',
      'path' => '/api/admin/backups/download',
      'status' => 200,
    ]);

    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: no-store');
    readfile($path);
    exit;
  });

  route('POST', '/api/admin/backups/delete', function (): void {
    require_role(auth_user(), ROLES_ADMIN);
    $in = read_json();
    $name = (string) ($in['name'] ?? '');
    $path = backup_path($name);
    if ($path === null) json_error('Respaldo no encontrado', 404);
    if (!@unlink($path)) json_error('No se pudo borrar el respaldo', 500);
    audit_note(['summary' => 'Eliminó el respaldo ' . $name]);
    json_ok(['deleted' => true]);
  });
}
