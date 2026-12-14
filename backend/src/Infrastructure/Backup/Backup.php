<?php
declare(strict_types=1);

/*
 * Respaldos de la base: un volcado SQL completo (estructura, datos y triggers) que se guarda en el
 * servidor y se puede descargar. Está hecho en PHP puro (no depende de mysqldump) y recorre las tablas
 * por partes, así que no carga la base entera en memoria.
 *
 * Para restaurar uno:  gunzip -c spn_backup_AAAAMMDD_HHMMSS.sql.gz | mariadb -u <usuario> -p <base>
 *
 * Variables de entorno (opcionales):
 *   BACKUP_DIR   carpeta donde se guardan (por defecto backend/storage/backups; conviene un volumen persistente)
 *   BACKUP_KEEP  cuántos respaldos conservar; al crear uno nuevo se borran los más viejos (por defecto 30; 0 = todos)
 */

const BACKUP_NAME_PATTERN = '/^spn_backup_\d{8}_\d{6}\.sql(\.gz)?$/';
const BACKUP_BATCH_BYTES = 400_000;

function backup_dir(): string
{
    $dir = rtrim((string) (getenv('BACKUP_DIR') ?: dirname(__DIR__, 3) . '/storage/backups'), '/\\');
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException('No se pudo crear la carpeta de respaldos. Revisá BACKUP_DIR y sus permisos.');
    }
    if (!is_writable($dir)) {
        throw new RuntimeException('La carpeta de respaldos no tiene permiso de escritura.');
    }
    // Si por error quedara dentro de una carpeta publicada, que al menos Apache no la sirva.
    $guard = $dir . '/.htaccess';
    if (!is_file($guard)) @file_put_contents($guard, "Require all denied\n");
    return $dir;
}

/** @return list<array{name:string,size:int,created_at:string}> más nuevos primero */
function backup_list(): array
{
    $dir = backup_dir();
    $items = [];
    foreach (scandir($dir) ?: [] as $name) {
        if (!preg_match(BACKUP_NAME_PATTERN, $name)) continue;
        $path = $dir . '/' . $name;
        $items[] = ['name' => $name, 'size' => (int) filesize($path), 'created_at' => date('Y-m-d H:i:s', (int) filemtime($path))];
    }
    usort($items, static fn(array $a, array $b): int => strcmp($b['name'], $a['name']));
    return $items;
}

/** Ruta de un respaldo existente a partir de su nombre; null si el nombre no es válido o no existe. */
function backup_path(string $name): ?string
{
    if (!preg_match(BACKUP_NAME_PATTERN, $name)) return null;
    $path = backup_dir() . '/' . $name;
    return is_file($path) ? $path : null;
}

function backup_quote_value(PDO $pdo, mixed $value): string
{
    if ($value === null) return 'NULL';
    if (is_int($value)) return (string) $value;
    return $pdo->quote((string) $value);
}

/**
 * Genera un respaldo nuevo y devuelve sus datos.
 *
 * @return array{name:string,size:int,created_at:string,tables:int,rows:int}
 */
function backup_create(): array
{
    @set_time_limit(0);
    $dir = backup_dir();
    $useGzip = function_exists('gzopen');
    $name = 'spn_backup_' . date('Ymd_His') . ($useGzip ? '.sql.gz' : '.sql');
    $final = $dir . '/' . $name;
    $partial = $final . '.part';

    $handle = $useGzip ? gzopen($partial, 'wb6') : fopen($partial, 'wb');
    if (!$handle) throw new RuntimeException('No se pudo escribir el respaldo.');
    $write = static function (string $text) use ($handle, $useGzip): void {
        $ok = $useGzip ? gzwrite($handle, $text) : fwrite($handle, $text);
        if ($ok === false) throw new RuntimeException('Falló la escritura del respaldo (¿disco lleno?).');
    };

    $tables = 0;
    $rows = 0;
    try {
        $meta = db();
        // Conexión propia y sin búfer: las filas llegan de a una y no se acumulan en memoria.
        $stream = db_connect([PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false]);
        $database = (string) $meta->query('SELECT DATABASE()')->fetchColumn();

        $write("-- Respaldo de SyPdN\n-- Base: $database\n-- Fecha: " . date('Y-m-d H:i:s') . "\n\n");
        $write("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

        $names = array_map(static fn(array $row): string => (string) reset($row), $meta->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll());
        foreach ($names as $table) {
            $tables++;
            $quoted = '`' . str_replace('`', '``', $table) . '`';
            $create = $meta->query("SHOW CREATE TABLE $quoted")->fetch();
            $write("-- Tabla $quoted\nDROP TABLE IF EXISTS $quoted;\n" . ($create['Create Table'] ?? '') . ";\n\n");

            $result = $stream->query("SELECT * FROM $quoted");
            $columns = null;
            $batch = '';
            while (($row = $result->fetch()) !== false) {
                if ($columns === null) {
                    $columns = implode(',', array_map(static fn(string $c): string => '`' . str_replace('`', '``', $c) . '`', array_keys($row)));
                }
                $values = '(' . implode(',', array_map(static fn($v): string => backup_quote_value($stream, $v), $row)) . ')';
                $batch .= ($batch === '' ? "INSERT INTO $quoted ($columns) VALUES\n" : ",\n") . $values;
                $rows++;
                if (strlen($batch) >= BACKUP_BATCH_BYTES) {
                    $write($batch . ";\n");
                    $batch = '';
                }
            }
            if ($batch !== '') $write($batch . ";\n");
            $write("\n");
            $result->closeCursor();
        }

        // Los triggers van al final para que no se disparen al cargar los datos.
        $triggers = $meta->query('SHOW TRIGGERS')->fetchAll();
        if ($triggers) {
            $write("DELIMITER $$\n");
            foreach ($triggers as $trigger) {
                $triggerName = '`' . str_replace('`', '``', (string) $trigger['Trigger']) . '`';
                $definition = $meta->query("SHOW CREATE TRIGGER $triggerName")->fetch();
                $statement = $definition['SQL Original Statement'] ?? null;
                if ($statement) $write("DROP TRIGGER IF EXISTS $triggerName$$\n$statement$$\n");
            }
            $write("DELIMITER ;\n\n");
        }

        $write("SET FOREIGN_KEY_CHECKS=1;\nSET UNIQUE_CHECKS=1;\n-- Fin del respaldo\n");
    } catch (Throwable $error) {
        $useGzip ? gzclose($handle) : fclose($handle);
        @unlink($partial);
        throw $error;
    }

    $useGzip ? gzclose($handle) : fclose($handle);
    if (!rename($partial, $final)) {
        @unlink($partial);
        throw new RuntimeException('No se pudo guardar el respaldo.');
    }
    backup_prune();

    return ['name' => $name, 'size' => (int) filesize($final), 'created_at' => date('Y-m-d H:i:s', (int) filemtime($final)), 'tables' => $tables, 'rows' => $rows];
}

/** Borra los respaldos más viejos que excedan BACKUP_KEEP. */
function backup_prune(): void
{
    $keep = (int) (getenv('BACKUP_KEEP') !== false && getenv('BACKUP_KEEP') !== '' ? getenv('BACKUP_KEEP') : 30);
    if ($keep <= 0) return;
    foreach (array_slice(backup_list(), $keep) as $old) {
        $path = backup_path($old['name']);
        if ($path) @unlink($path);
    }
}
