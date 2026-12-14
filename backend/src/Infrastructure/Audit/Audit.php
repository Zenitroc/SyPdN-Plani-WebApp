<?php
declare(strict_types=1);

/*
 * Auditoría: deja asentado quién hizo qué, cuándo y sobre qué curso.
 *
 * - Todo pedido que modifica datos (POST) y termina bien se registra solo, desde el Router:
 *   se toma el usuario, la ruta, el curso y los datos enviados (sin contraseñas ni imágenes).
 * - Los módulos pueden enriquecer ese registro con audit_note(): un resumen en castellano
 *   ("Editó al usuario Ana Pérez") y los valores de antes/después.
 * - audit_write() sirve para eventos que no pasan por el Router (inicio de sesión, descargas).
 * - Nunca interrumpe la operación: si no puede escribir el registro, la acción igual se completa.
 * Solo el Gurú puede consultarlo (GET /api/admin/audit).
 */

/** Ruta => [categoría, acción, resumen]. Las rutas que no figuran se registran igual, con su ruta como resumen. */
const AUDIT_ROUTES = [
    '/api/estudiantes/guardar' => ['Estudiantes', 'Alta', 'Dio de alta a un estudiante'],
    '/api/estudiantes/editar' => ['Estudiantes', 'Edición', 'Editó a un estudiante'],
    '/api/estudiantes/eliminar' => ['Estudiantes', 'Baja', 'Eliminó estudiantes del curso'],
    '/api/estudiantes/reasignar-ids' => ['Estudiantes', 'Edición', 'Reasignó los números de lista'],
    '/api/estudiantes/bulk' => ['Estudiantes', 'Importación', 'Importó estudiantes'],
    '/api/grupos/crear' => ['Grupos', 'Alta', 'Creó un grupo'],
    '/api/grupos/editar' => ['Grupos', 'Edición', 'Editó un grupo'],
    '/api/grupos/asignar' => ['Grupos', 'Edición', 'Asignó estudiantes a un grupo'],
    '/api/grupos/eliminar' => ['Grupos', 'Baja', 'Eliminó un grupo'],
    '/api/entregas/crear' => ['Trabajos prácticos', 'Alta', 'Creó una entrega'],
    '/api/entregas/editar' => ['Trabajos prácticos', 'Edición', 'Editó una entrega'],
    '/api/entregas/devolver' => ['Trabajos prácticos', 'Edición', 'Marcó una entrega como devuelta'],
    '/api/entregas/calificar' => ['Trabajos prácticos', 'Calificación', 'Calificó una entrega'],
    '/api/entregas/eliminar' => ['Trabajos prácticos', 'Baja', 'Eliminó una entrega'],
    '/api/parciales/guardar' => ['Parciales', 'Calificación', 'Cargó notas de parcial'],
    '/api/asistencia/guardar' => ['Asistencia', 'Edición', 'Guardó la asistencia de un parcial'],
    '/api/asistencia/cerrar' => ['Asistencia', 'Cierre', 'Cerró la asistencia de un parcial'],
    '/api/notas-finales/guardar' => ['Calificación final', 'Calificación', 'Guardó la calificación final'],
    '/api/planificacion/guardar' => ['Planificación', 'Edición', 'Editó la planificación de una clase'],
    '/api/course-color/guardar' => ['Cursos', 'Edición', 'Cambió el color del curso'],
    '/api/courses/close' => ['Cursos', 'Cierre', 'Cambió el estado (abierto/cerrado) de un curso'],
    '/api/admin/courses/create' => ['Cursos', 'Alta', 'Creó un curso'],
    '/api/admin/courses/update' => ['Cursos', 'Edición', 'Editó un curso'],
    '/api/admin/courses/delete' => ['Cursos', 'Baja', 'Eliminó un curso'],
    '/api/admin/course-users/assign' => ['Docentes por curso', 'Alta', 'Asignó un docente a un curso'],
    '/api/admin/course-users/unassign' => ['Docentes por curso', 'Baja', 'Quitó un docente de un curso'],
    '/api/admin/users/create' => ['Usuarios', 'Alta', 'Creó un usuario'],
    '/api/admin/users/update' => ['Usuarios', 'Edición', 'Editó un usuario'],
    '/api/admin/users/delete' => ['Usuarios', 'Baja', 'Eliminó un usuario'],
    '/api/admin/backups/create' => ['Respaldos', 'Alta', 'Generó un respaldo'],
    '/api/admin/backups/delete' => ['Respaldos', 'Baja', 'Eliminó un respaldo'],
    '/api/reportes/resources/save' => ['Novedades', 'Edición', 'Guardó un recurso'],
    '/api/reportes/resources/delete' => ['Novedades', 'Baja', 'Eliminó un recurso'],
    '/api/reportes/news/save' => ['Novedades', 'Edición', 'Guardó una novedad'],
    '/api/reportes/news/delete' => ['Novedades', 'Baja', 'Eliminó una novedad'],
    '/api/reportes' => ['Tickets', 'Alta', 'Envió un reporte'],
    '/api/admin/tickets/status' => ['Tickets', 'Edición', 'Cambió el estado de un ticket'],
    '/api/me/update' => ['Perfil', 'Edición', 'Editó su perfil'],
    '/api/me/password' => ['Perfil', 'Edición', 'Cambió su contraseña'],
];

/** Pedidos que no son una modificación real y harían ruido en la bitácora. */
const AUDIT_IGNORED = ['/api/session/course'];

/** Claves cuyo contenido nunca se guarda en la bitácora. */
const AUDIT_SECRET_KEYS = '/pass|token|secret|photo|image|foto|hash/i';

/** @param array<string,mixed> $context */
function audit_state(?array $set = null): array
{
    static $state = [];
    if ($set !== null) $state = $set;
    return $state;
}

/** Lo llama el Router apenas autentica un pedido que modifica datos. */
function audit_begin(string $method, string $path): void
{
    if (in_array($path, AUDIT_IGNORED, true)) return;
    $first = audit_state() === [];
    audit_state([
        'method' => $method,
        'path' => $path,
        'body' => read_json(),
        'query' => $_GET,
        'notes' => [],
    ]);
    if ($first) register_shutdown_function('audit_finish');
}

/**
 * Enriquece el registro del pedido en curso. Todo es opcional:
 * summary, entity (categoría), action, entity_id, course_id, course_name y details (valores extra).
 *
 * @param array<string,mixed> $note
 */
function audit_note(array $note): void
{
    $state = audit_state();
    if ($state === []) return;
    $details = array_merge($state['notes']['details'] ?? [], $note['details'] ?? []);
    $state['notes'] = array_merge($state['notes'], $note);
    $state['notes']['details'] = $details;
    audit_state($state);
}

function audit_sanitize(mixed $value, int $depth = 0): mixed
{
    if (is_array($value)) {
        if ($depth >= 3) return '[…]';
        if (array_is_list($value) && count($value) > 25) return '[' . count($value) . ' elementos]';
        $out = [];
        foreach ($value as $key => $item) {
            $out[$key] = is_string($key) && preg_match(AUDIT_SECRET_KEYS, $key) ? '[omitido]' : audit_sanitize($item, $depth + 1);
        }
        return $out;
    }
    if (is_string($value) && mb_strlen($value) > 300) return mb_substr($value, 0, 300) . '…';
    return $value;
}

/** Se ejecuta al terminar el pedido: si salió bien, escribe el registro. */
function audit_finish(): void
{
    $state = audit_state();
    if ($state === []) return;
    $status = http_response_code() ?: 200;
    if ($status >= 400) return;

    try {
        $pdo = db();
        $user = auth_user();
        $notes = $state['notes'] ?? [];
        $body = is_array($state['body']) ? $state['body'] : [];
        $meta = AUDIT_ROUTES[$state['path']] ?? null;

        $courseId = (int) ($notes['course_id'] ?? $body['course_id'] ?? $state['query']['course_id'] ?? 0);
        $entityId = $notes['entity_id'] ?? null;
        if ($entityId === null) {
            foreach (['user_id', 'enrollment_id', 'assignment_id', 'group_id', 'id'] as $key) {
                if (!empty($body[$key]) && is_numeric($body[$key])) { $entityId = (int) $body[$key]; break; }
            }
        }

        audit_write([
            'user_id' => (int) ($user['id'] ?? 0) ?: null,
            'user_roles' => implode(',', $user['roles'] ?? []),
            'entity' => $notes['entity'] ?? ($meta[0] ?? 'Otros'),
            'action' => $notes['action'] ?? ($meta[1] ?? 'Modificación'),
            'summary' => $notes['summary'] ?? ($meta[2] ?? ($state['method'] . ' ' . $state['path'])),
            'entity_id' => $entityId,
            'course_id' => $courseId ?: null,
            'course_name' => $notes['course_name'] ?? null,
            'details' => ['datos' => audit_sanitize($body)] + ($notes['details'] ?? []),
            'method' => $state['method'],
            'path' => $state['path'],
            'status' => $status,
        ], $pdo);
    } catch (Throwable) {
        // La auditoría nunca debe romper la operación del usuario.
    }
}

/**
 * Escribe un registro. Completa nombre del usuario y del curso desde la base si no vienen dados.
 *
 * @param array<string,mixed> $entry
 */
function audit_write(array $entry, ?PDO $pdo = null): void
{
    try {
        $pdo ??= db();
        ensure_audit_schema($pdo);

        $userId = (int) ($entry['user_id'] ?? 0);
        $userName = $entry['user_name'] ?? null;
        if ($userName === null && $userId > 0) {
            $row = db_one($pdo, 'SELECT name, last_name, username FROM users WHERE id=?', [$userId]);
            if ($row) {
                $userName = trim(($row['name'] ?? '') . ' ' . ($row['last_name'] ?? '')) . ' (@' . $row['username'] . ')';
            }
        }

        $courseId = (int) ($entry['course_id'] ?? 0);
        $courseName = $entry['course_name'] ?? null;
        if ($courseName === null && $courseId > 0) {
            $row = db_one($pdo, 'SELECT name, code FROM courses WHERE id=?', [$courseId]);
            if ($row) $courseName = $row['name'] . ($row['code'] ? ' (' . $row['code'] . ')' : '');
        }

        $details = $entry['details'] ?? null;
        $json = $details === null || $details === [] ? null : json_encode($details, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        if ($json !== null && strlen($json) > 20000) $json = json_encode(['aviso' => 'Detalle demasiado extenso, no se guardó.']);

        $pdo->prepare('INSERT INTO audit_log
            (user_id, user_name, user_roles, action, entity, entity_id, course_id, course_name, summary, details, method, path, status, ip)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([
            $userId > 0 ? $userId : null,
            $userName !== null ? mb_substr((string) $userName, 0, 190) : null,
            $entry['user_roles'] ?? null,
            mb_substr((string) ($entry['action'] ?? 'Modificación'), 0, 48),
            isset($entry['entity']) ? mb_substr((string) $entry['entity'], 0, 48) : null,
            isset($entry['entity_id']) ? (int) $entry['entity_id'] : null,
            $courseId > 0 ? $courseId : null,
            $courseName !== null ? mb_substr((string) $courseName, 0, 120) : null,
            mb_substr((string) ($entry['summary'] ?? ''), 0, 500),
            $json,
            $entry['method'] ?? null,
            isset($entry['path']) ? mb_substr((string) $entry['path'], 0, 190) : null,
            $entry['status'] ?? 200,
            mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null,
        ]);
    } catch (Throwable) {
        // Ver audit_finish().
    }
}
