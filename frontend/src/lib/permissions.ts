// Qué rol puede hacer qué. Es el único lugar del front donde se nombran roles:
// las pantallas preguntan por capacidades (`can('students.edit')`), no por roles.
// Refleja los `require_role` de la API; si cambian allá, se ajusta acá.
// ADMIN: la administración (usuarios, cursos, respaldos, auditoría, tickets); no trabaja dentro de los cursos.
// GURU: todo en todos los cursos, más novedades, recursos y el padrón de todos los estudiantes.
// SENIOR: todo lo del curso, pero solo en sus cursos asignados. SEMISENIOR: carga y edición, sin borrar ni
// calificación final. AYUDANTE: acotado.
const COURSE_FULL = ['GURU', 'SENIOR'] as const;
const COURSE_EDIT = ['GURU', 'SENIOR', 'SEMISENIOR'] as const;
const COURSE_ANY = ['GURU', 'SENIOR', 'SEMISENIOR', 'AYUDANTE'] as const;

export const CAPABILITIES = {
  'students.edit': COURSE_EDIT,
  'students.delete': COURSE_FULL,
  'groups.edit': COURSE_EDIT,
  'groups.conformity': [...COURSE_EDIT, 'AYUDANTE'],
  'assignments.edit': [...COURSE_EDIT, 'AYUDANTE'],
  'partials.edit': COURSE_EDIT,
  'attendance.close': COURSE_EDIT,
  'finals.view': COURSE_FULL,
  'finals.siu': COURSE_FULL,
  'planning.edit': COURSE_FULL,
  'news.edit': ['GURU'],
  'courses.color': COURSE_FULL,
  'courses.close': [...COURSE_FULL, 'ADMIN'],
  'finals.edit': COURSE_FULL,
  /** Trabaja dentro de los cursos (ve el menú de curso). */
  'course.work': COURSE_ANY,
  /** Ve los cursos de toda la plataforma, no solo los asignados. */
  'courses.all': ['GURU'],
  'students.global': ['GURU'],
  admin: ['ADMIN'],
} as const satisfies Record<string, readonly string[]>;

export type Capability = keyof typeof CAPABILITIES;

/**
 * Lo que deja de poder hacerse en un curso cerrado (queda en solo lectura). El Gurú no queda
 * alcanzado, igual que en la API; cerrar y reabrir siguen disponibles.
 */
export const LOCKED_WHEN_CLOSED: readonly Capability[] = [
  'students.edit', 'students.delete', 'groups.edit', 'groups.conformity', 'assignments.edit', 'partials.edit',
  'attendance.close', 'finals.edit', 'finals.siu', 'planning.edit', 'courses.color',
];

export const hasCapability = (roles: readonly string[] | undefined, capability: Capability, courseClosed = false): boolean => {
  if (courseClosed && !roles?.includes('GURU') && LOCKED_WHEN_CLOSED.includes(capability)) return false;
  return (CAPABILITIES[capability] as readonly string[]).some(role => roles?.includes(role));
};

/** Quien tiene acceso total a los cursos los ve todos, no solo los asignados. */
export const seesAllCourses = (roles: readonly string[] | undefined): boolean => hasCapability(roles, 'courses.all');

/** Roles conocidos, de mayor a menor alcance: nombre para mostrar y qué permite cada uno. */
export const ROLE_INFO = [
  { code: 'ADMIN', label: 'Administrador', summary: 'Administra la plataforma: usuarios, cursos, respaldos, auditoría y tickets. No trabaja dentro de los cursos.' },
  { code: 'GURU', label: 'Gurú', summary: 'Todo, en todos los cursos. Maneja novedades y recursos, y ve el padrón de todos los estudiantes.' },
  { code: 'SENIOR', label: 'Senior', summary: 'Todo lo del Gurú en los cursos, pero solo en los suyos: borrar estudiantes, nota final y SIU, planificación y color.' },
  { code: 'SEMISENIOR', label: 'SemiSenior', summary: 'Carga y edita el curso (estudiantes, grupos, TPs, parciales, asistencia). Sin calificación final ni borrar estudiantes.' },
  { code: 'AYUDANTE', label: 'Ayudante', summary: 'Edición acotada: trabajos prácticos y conformidad de grupos.' },
] as const;

export const roleLabel = (code: string): string => ROLE_INFO.find(role => role.code === code)?.label ?? code;
