// Notas de versión que se anuncian en Novedades y, al iniciar sesión, en un aviso emergente.
// Para anunciar otra versión: agregarla al principio de RELEASES con su fecha de vencimiento del aviso.

export type ReleaseItem = { icon: string; title: string; text: string };

export type Release = {
  id: string;
  title: string;
  summary: string;
  /** Fecha de publicación (AAAA-MM-DD). */
  date: string;
  /** El aviso al iniciar sesión deja de aparecer desde este día (AAAA-MM-DD, hora local). */
  popupUntil: string;
  items: ReleaseItem[];
};

export const RELEASES: Release[] = [
  {
    id: '2027-admin-tickets',
    title: 'Rol Administrador y tickets',
    summary: 'La administración pasa a un rol propio y los reportes dejan de ir por mail: ahora son tickets que se gestionan en la plataforma.',
    date: '2026-12-14',
    popupUntil: '2027-02-15',
    items: [
      { icon: 'shield', title: 'Nuevo rol: Administrador', text: 'Se encarga de los usuarios, los cursos, los respaldos, la auditoría y los tickets. El Gurú sigue con todos los cursos, las novedades, los recursos y el padrón de todos los estudiantes.' },
      { icon: 'eye', title: 'Ver como otro rol (Administrador)', text: 'Desde el menú de tu cuenta, “Ver la plataforma como…” te deja mirar todo con los permisos de Gurú, Senior, SemiSenior o Ayudante. Es una vista previa de solo lectura: no se puede modificar nada hasta que salgas de ella.' },
      { icon: 'mail', title: 'Los reportes ahora son tickets', text: 'Al enviar un reporte queda registrado como ticket, con tu usuario, el tipo, la pantalla y el curso (opcionales), un enlace y una captura. En “Enviar reporte” ves el estado de los tuyos: pendiente o resuelto.' },
    ],
  },
  {
    id: '2027-cursos-cerrados',
    title: 'Cierre de cursos, año y auditoría',
    summary: 'Ya podés instalar PolliWeb como app en el celular. Además, cierre de cursos, año y, para quien administra, auditoría y respaldos.',
    date: '2026-12-14',
    popupUntil: '2027-02-01',
    items: [
      { icon: 'download', title: 'Ahora hay app: instalá PolliWeb en tu celular', text: 'Android: abrí PolliWeb en Chrome, tocá el menú ⋮ y elegí “Instalar app” (o “Agregar a pantalla principal”). iPhone/iPad: abrila en Safari, tocá Compartir y después “Agregar a inicio”. Queda un ícono en tu pantalla principal y se abre como una app.' },
      { icon: 'lock', title: 'Cerrar y ocultar cursos', text: 'El Gurú, los Senior (en sus cursos) y el Administrador pueden cerrar un curso desde “Mis cursos”. Queda oculto y en solo lectura: toda la información se conserva, pero nadie (salvo el Gurú) puede modificarla. Para verlo, usá el filtro “Cerrados”; para volver a editarlo, reabrilo.' },
      { icon: 'calendar', title: 'Año en los cursos', text: 'Los cursos ahora pueden tener año (es opcional) y se ordenan del más reciente al más viejo. Los cursos que ya existían quedan sin año hasta que lo cargues.' },
      { icon: 'book', title: 'El Gurú ve sus propios cursos', text: 'En “Mis cursos”, el Gurú puede alternar entre “Mis cursos” (los que tiene asignados) y “Todos”.' },
      { icon: 'clock', title: 'Auditoría (Administrador)', text: 'En Usuarios, la pestaña “Auditoría” registra quién hizo cada alta, edición, baja o calificación, cuándo y en qué curso. Se puede filtrar por usuario, curso, tipo y fechas.' },
      { icon: 'archive', title: 'Respaldos (Administrador)', text: 'En Administración > Respaldos se genera una copia completa de los datos actuales, que queda guardada en el servidor y se puede descargar.' },
    ],
  },
  {
    id: '2026-12-roles',
    title: 'Actualización de diciembre',
    summary: 'Nuevo rol SemiSenior, Senior con más alcance en sus cursos, notas de parciales más justas y un nuevo formato para cargar en el SIU.',
    date: '2026-12-05',
    popupUntil: '2027-01-01',
    items: [
      { icon: 'users', title: 'Nuevo rol: SemiSenior', text: 'Carga y edita todo el curso (estudiantes, grupos, TPs, parciales y asistencia), pero no ve la calificación final ni borra estudiantes. Quienes eran Senior pasan a SemiSenior.' },
      { icon: 'shield', title: 'Senior con acceso completo a su curso', text: 'En los cursos que tiene asignados puede hacer lo mismo que el Gurú: borrar estudiantes, poner la nota final, marcar la carga en el SIU, cambiar la planificación y el color del curso. Crear o editar usuarios y cursos sigue siendo del Gurú.' },
      { icon: 'download', title: 'Nuevo formato para el SIU', text: 'En Calificación final, el botón “Exportar” ahora despliega las opciones: “Formato SIU” genera una fila por estudiante, “legajo:nota”, lista para cargar en la plataforma; también está la planilla completa en Excel (.xlsx) o CSV, ahora con el legajo.' },
      { icon: 'exam', title: 'Vale la última nota de cada tema', text: 'Si en un recuperatorio la nota baja, queda la nueva. La excepción: un ausente o un “no entregó” no pisa un tema que ya estaba aprobado.' },
      { icon: 'check', title: 'TPs al 60% aprobados', text: 'Un 60% de TPs aprobados ahora se ve en verde y cuenta como aprobado en Calificación final.' },
    ],
  },
];

const today = (): string => {
  const now = new Date();
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
};

/** Las versiones cuyo aviso todavía corresponde mostrar (más nueva primero): una nueva no tapa a la anterior. */
export const activeReleases = (): Release[] => RELEASES.filter(release => today() < release.popupUntil);

export const formatReleaseDate = (date: string): string =>
  new Date(`${date}T12:00:00`).toLocaleDateString('es-AR', { day: 'numeric', month: 'long', year: 'numeric' });

// El aviso aparece una vez por inicio de sesión (no al recargar la página) y se puede silenciar.
const PENDING_KEY = 'spn_release_popup_pending';
const dismissedKey = (id: string) => `spn_release_popup_dismissed_${id}`;

export const releasePopup = {
  /** Se llama al iniciar sesión: el próximo render de la app muestra el aviso. */
  arm: () => sessionStorage.setItem(PENDING_KEY, '1'),
  /** Consume la marca: devuelve las versiones a mostrar (las que no se silenciaron). */
  take: (): Release[] => {
    if (sessionStorage.getItem(PENDING_KEY) !== '1') return [];
    sessionStorage.removeItem(PENDING_KEY);
    return activeReleases().filter(release => localStorage.getItem(dismissedKey(release.id)) !== '1');
  },
  dismissForever: (id: string) => localStorage.setItem(dismissedKey(id), '1'),
};
