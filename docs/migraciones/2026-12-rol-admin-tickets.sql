/* ============================================================
   Migración: rol ADMIN y tickets (diciembre 2026)

   - Crea el rol ADMIN (administración: usuarios, cursos, respaldos, auditoría y tickets)
     y actualiza la descripción del rol GURU.
   - Da el rol ADMIN a los usuarios que hoy son GURU, para que nadie se quede sin poder
     administrar. Después, desde Usuarios, se le quita ADMIN a quien no corresponda.
   - Crea la tabla `tickets` (reemplaza al reporte por correo).

   ES OPCIONAL: la API crea la tabla y el rol sola, y mientras no haya ningún ADMIN el primer
   Gurú que inicia sesión lo recibe. Es idempotente.

   Uso:  mariadb -u <usuario> -p <base> < 2026-12-rol-admin-tickets.sql
   ============================================================ */

SET NAMES utf8mb4;

INSERT INTO `roles` (`code`,`description`) VALUES
  ('ADMIN','Administración: usuarios, cursos, respaldos, auditoría y tickets'),
  ('GURU','Acceso total a los cursos, novedades y recursos')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

INSERT IGNORE INTO `user_roles` (`user_id`,`role_id`)
SELECT ur.user_id, admin.id
FROM user_roles ur
JOIN roles guru ON guru.id = ur.role_id AND guru.code = 'GURU'
JOIN roles admin ON admin.code = 'ADMIN';


/* Tickets: reportes del equipo docente, que gestiona el rol ADMIN. */
CREATE TABLE IF NOT EXISTS `tickets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `user_name` varchar(190) DEFAULT NULL,
  `user_username` varchar(255) DEFAULT NULL,
  `user_email` varchar(190) DEFAULT NULL,
  `course_id` bigint(20) unsigned DEFAULT NULL,
  `course_name` varchar(120) DEFAULT NULL,
  `type` varchar(16) NOT NULL DEFAULT 'otro',
  `area` varchar(80) DEFAULT NULL,
  `message` text NOT NULL,
  `link` text DEFAULT NULL,
  `image` mediumtext DEFAULT NULL,
  `status` enum('ABIERTO','RESUELTO') NOT NULL DEFAULT 'ABIERTO',
  `resolved_at` datetime DEFAULT NULL,
  `resolved_by` bigint(20) unsigned DEFAULT NULL,
  `resolved_by_name` varchar(190) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_ticket_status` (`status`,`created_at`),
  KEY `ix_ticket_user` (`user_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SELECT r.code, COUNT(ur.user_id) AS usuarios
FROM roles r LEFT JOIN user_roles ur ON ur.role_id = r.id
GROUP BY r.id, r.code ORDER BY r.id;
