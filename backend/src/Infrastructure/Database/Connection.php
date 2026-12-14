<?php
// Helper seguro para 1 fila
if (!function_exists('db_one')) {
  function db_one(PDO $pdo, string $sql, array $params = []): ?array
  {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
  }
}

/** Abre una conexión nueva (los respaldos usan una propia para recorrer tablas grandes sin cargarlas en memoria). */
function db_connect(array $extraOptions = []): PDO
{
  $host = getenv('DB_HOST') ?: 'localhost';
  $name = getenv('DB_NAME') ?: 'spn';
  $user = getenv('DB_USER') ?: 'root';
  $pass = getenv('DB_PASS') ?: '';
  $dsn = "mysql:host=$host;dbname=$name;charset=utf8mb4";

  return new PDO($dsn, $user, $pass, $extraOptions + [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
}

function db(): PDO
{
  static $pdo = null;

  if ($pdo)
    return $pdo;

  $pdo = db_connect();
  return $pdo;
}
