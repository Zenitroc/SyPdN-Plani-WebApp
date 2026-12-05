# Historial de versiones - La PolliWeb

Este documento resume que incorporo cada version de la plataforma, desde la primera version estable hasta la version actual.

## v1.0
- Base inicial de la plataforma con frontend en `public/` y API PHP.
- Login con autenticacion JWT.
- Control de permisos por roles.
- Primeras pantallas operativas para cursos, estudiantes, grupos, entregas y parciales.
- Seleccion de curso/comision desde Home.

## v1.1.0
- Redisenio del login y mejora de la experiencia de acceso.
- Correcciones en el flujo de autenticacion.
- Ajustes en la carga masiva de estudiantes por CSV.

## v1.1.1
- Alta de asistencia a parciales y recuperatorios.
- Exportacion de asistencia a Excel y PDF.
- Incorporacion de la pantalla de planificacion.
- Primer centro de reportes y novedades.

## v1.1.2
- Panel de administracion de cursos.
- Asignacion de usuarios a cursos.
- Gestion centralizada de usuarios, perfiles y roles.
- Mejoras en permisos y visualizacion de roles.

## v1.1.3
- Preparacion de estructura para despliegue.
- Correcciones de rutas del frontend.
- Redirecciones iniciales mas estables.
- Flujo de solicitud de cuenta desde el login.

## v1.1.4
- Nuevo frente visual de la aplicacion.
- Tema claro/oscuro simplificado.
- Mejoras de navegacion y menu.
- Centro de novedades y recursos.

## v1.1.5
- Filtros avanzados en parciales.
- Filtro por tema, parcial e instancia.
- Seniales visuales para aprobaciones y estados.
- Nuevo metodo de importacion CSV compatible con datos SIU.

## v1.1.6
- Dashboard del curso con indicadores de seguimiento.
- Mejoras en vistas de resumen academico.
- Ajustes de accesibilidad visual y consistencia de componentes.

## v1.1.7
- Pantallas administrativas mas completas para cursos y usuarios.
- Mejoras en perfil de usuario.
- Correcciones de menu responsive.
- Ajustes de textos y tutorial guiado.

## v1.1.8
- Mejoras en asistencia: conteo en vivo de presentes, ausentes y entregas por tema.
- Resumen de adeudados actualizado segun los cambios marcados en pantalla.
- Exportaciones de asistencia con fila de totales en Excel y PDF.

## v1.1.9
- Cambio de marca visual a La PolliWeb.
- Titulos del navegador actualizados a Polliweb en todas las paginas.
- Login actualizado con version `v1.1.9`.
- Favicon incorporado en `public/favicon.ico`.
- Correccion del texto del menu responsive.

## v1.2.0
- Nuevo rol SemiSenior (carga y edición del curso, sin calificación final); los Senior existentes pasan a SemiSenior.
- Senior con acceso completo en sus cursos asignados (borrar estudiantes, calificación final, SIU, planificación y color), sin administración de usuarios ni cursos.
- Los roles se leen de la base en cada pedido: un cambio de rol rige sin volver a iniciar sesión.
- Parciales: vale la última nota rendida de cada tema; un ausente o no entregado no pisa un tema aprobado.
- TPs al 60% se consideran aprobados.
- Descarga de notas finales en Excel con formato `legajo: nota` para el SIU.
- Notas de versión destacadas en Novedades y aviso al iniciar sesión.
