/* ============================================================
   Migración: año del curso, cursos cerrados y auditoría (diciembre 2026)

   - courses.year      año del curso (opcional; los cursos existentes quedan en NULL).
   - courses.closed_at curso cerrado = solo lectura y oculto de las listas habituales.
   - courses.closed_by quién lo cerró.
   - audit_log         bitácora de quién hizo qué.

   ES OPCIONAL: la API aplica estos mismos cambios sola la primera vez que los necesita
   (si el usuario de la base tiene permiso de ALTER/CREATE). Ejecutarla a mano sirve si
   ese usuario no puede alterar tablas. Es idempotente: se puede correr más de una vez.

   Uso:  mariadb -u <usuario> -p <base> < 2026-12-cursos-cerrados-auditoria.sql
   ============================================================ */

SET NAMES utf8mb4;

ALTER TABLE `courses`
  ADD COLUMN IF NOT EXISTS `year` SMALLINT UNSIGNED NULL DEFAULT NULL AFTER `term`,
  ADD COLUMN IF NOT EXISTS `closed_at` DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `closed_by` BIGINT UNSIGNED NULL DEFAULT NULL;

CREATE TABLE IF NOT EXISTS `audit_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `user_name` varchar(190) DEFAULT NULL,
  `user_roles` varchar(120) DEFAULT NULL,
  `action` varchar(48) NOT NULL,
  `entity` varchar(48) DEFAULT NULL,
  `entity_id` bigint(20) unsigned DEFAULT NULL,
  `course_id` bigint(20) unsigned DEFAULT NULL,
  `course_name` varchar(120) DEFAULT NULL,
  `summary` varchar(500) NOT NULL,
  `details` mediumtext DEFAULT NULL,
  `method` varchar(8) DEFAULT NULL,
  `path` varchar(190) DEFAULT NULL,
  `status` smallint(6) DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_audit_date` (`created_at`),
  KEY `ix_audit_user` (`user_id`,`created_at`),
  KEY `ix_audit_course` (`course_id`,`created_at`),
  KEY `ix_audit_action` (`action`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
