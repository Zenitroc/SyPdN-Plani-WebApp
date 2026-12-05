/* ============================================================
   Migración: rol SEMISENIOR (diciembre 2026)

   - Crea el rol SEMISENIOR y actualiza las descripciones.
   - Pasa a SEMISENIOR a todos los usuarios que hoy son SENIOR.

   EJECUTAR UNA SOLA VEZ, inmediatamente después de desplegar la
   versión de la API que conoce el rol SEMISENIOR. Si se corre de
   nuevo, vuelve a bajar a SEMISENIOR a quienes se haya hecho SENIOR
   después.

   Uso:  mariadb -u <usuario> -p <base> < 2026-12-rol-semisenior.sql
   ============================================================ */

SET NAMES utf8mb4;
START TRANSACTION;

INSERT INTO `roles` (`code`,`description`) VALUES
  ('SENIOR','Acceso total en sus cursos, sin administración de usuarios ni cursos'),
  ('SEMISENIOR','Carga y edición del curso, sin calificación final')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

-- Los SENIOR actuales pasan a SEMISENIOR
INSERT IGNORE INTO `user_roles` (`user_id`,`role_id`)
SELECT ur.user_id, semi.id
FROM user_roles ur
JOIN roles senior ON senior.id = ur.role_id AND senior.code = 'SENIOR'
JOIN roles semi ON semi.code = 'SEMISENIOR';

DELETE ur FROM user_roles ur
JOIN roles senior ON senior.id = ur.role_id AND senior.code = 'SENIOR';

COMMIT;

-- Control: usuarios por rol
SELECT r.code, COUNT(ur.user_id) AS usuarios
FROM roles r LEFT JOIN user_roles ur ON ur.role_id = r.id
GROUP BY r.id, r.code ORDER BY r.id;
