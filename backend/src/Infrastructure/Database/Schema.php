<?php
declare(strict_types=1);

/*
 * Cambios de esquema que la API aplica sola, una vez, si la base es anterior (igual que hacen los
 * módulos de TPs, parciales y asistencia con sus tablas). Todo es aditivo: no toca datos existentes.
 * Los mismos cambios están en docs/migraciones/2026-12-cursos-cerrados-auditoria.sql por si se
 * prefiere aplicarlos a mano.
 */

/** Columnas nuevas de `courses`: año (opcional) y marca de curso cerrado. */
function ensure_course_lifecycle_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) return;

    $st = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS
                       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'courses'
                         AND COLUMN_NAME IN ('year', 'closed_at', 'closed_by')");
    $present = array_column($st->fetchAll(), 'COLUMN_NAME');

    // `year` admite NULL: los cursos existentes quedan sin año y la base actual sigue funcionando igual.
    if (!in_array('year', $present, true)) {
        $pdo->exec('ALTER TABLE courses ADD COLUMN `year` SMALLINT UNSIGNED NULL DEFAULT NULL AFTER `term`');
    }
    if (!in_array('closed_at', $present, true)) {
        $pdo->exec('ALTER TABLE courses ADD COLUMN `closed_at` DATETIME NULL DEFAULT NULL');
    }
    if (!in_array('closed_by', $present, true)) {
        $pdo->exec('ALTER TABLE courses ADD COLUMN `closed_by` BIGINT UNSIGNED NULL DEFAULT NULL');
    }
    $done = true;
}

/**
 * Bitácora de auditoría. Sin claves foráneas a propósito: el registro debe sobrevivir a que se
 * borre el usuario o el curso, por eso guarda también el nombre de ambos tal como eran.
 */
function ensure_audit_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS audit_log (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        user_id BIGINT UNSIGNED NULL,
        user_name VARCHAR(190) NULL,
        user_roles VARCHAR(120) NULL,
        action VARCHAR(48) NOT NULL,
        entity VARCHAR(48) NULL,
        entity_id BIGINT UNSIGNED NULL,
        course_id BIGINT UNSIGNED NULL,
        course_name VARCHAR(120) NULL,
        summary VARCHAR(500) NOT NULL,
        details MEDIUMTEXT NULL,
        method VARCHAR(8) NULL,
        path VARCHAR(190) NULL,
        status SMALLINT NULL,
        ip VARCHAR(45) NULL,
        PRIMARY KEY (id),
        KEY ix_audit_date (created_at),
        KEY ix_audit_user (user_id, created_at),
        KEY ix_audit_course (course_id, created_at),
        KEY ix_audit_action (action, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    $done = true;
}

/**
 * Tickets: los reportes que envía el equipo docente (fallos, solicitudes, ideas) para que el
 * administrador los gestione. Sin claves foráneas: conservan quién y qué curso eran aunque se borren.
 */
function ensure_tickets_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS tickets (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        user_id BIGINT UNSIGNED NULL,
        user_name VARCHAR(190) NULL,
        user_username VARCHAR(255) NULL,
        user_email VARCHAR(190) NULL,
        course_id BIGINT UNSIGNED NULL,
        course_name VARCHAR(120) NULL,
        type VARCHAR(16) NOT NULL DEFAULT 'otro',
        area VARCHAR(80) NULL,
        message TEXT NOT NULL,
        link TEXT NULL,
        image MEDIUMTEXT NULL,
        status ENUM('ABIERTO','RESUELTO') NOT NULL DEFAULT 'ABIERTO',
        resolved_at DATETIME NULL,
        resolved_by BIGINT UNSIGNED NULL,
        resolved_by_name VARCHAR(190) NULL,
        PRIMARY KEY (id),
        KEY ix_ticket_status (status, created_at),
        KEY ix_ticket_user (user_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    $done = true;
}
