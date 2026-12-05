// Qué rol puede hacer qué. Es el único lugar del front donde se nombran roles:
// las pantallas preguntan por capacidades (`can('students.edit')`), no por roles.
// Refleja los `require_role` de la API; si cambian allá, se ajusta acá.
// GURU: todo, en todos los cursos. SENIOR: todo lo del curso, pero solo en sus cursos asignados
// (sin administración). SEMISENIOR: carga y edición, sin borrar ni calificación final. AYUDANTE: acotado.
const COURSE_FULL = ['GURU', 'SENIOR'] as const;
const COURSE_EDIT = ['GURU', 'SENIOR', 'SEMISENIOR'] as const;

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
  admin: ['GURU'],
} as const satisfies Record<string, readonly string[]>;

export type Capability = keyof typeof CAPABILITIES;

export const hasCapability = (roles: readonly string[] | undefined, capability: Capability): boolean =>
  (CAPABILITIES[capability] as readonly string[]).some(role => roles?.includes(role));

/** Los roles con acceso total ven todos los cursos, no solo los asignados. */
export const seesAllCourses = (roles: readonly string[] | undefined): boolean => hasCapability(roles, 'admin');

/** Roles conocidos, de mayor a menor alcance: nombre para mostrar y qué permite cada uno. */
export const ROLE_INFO = [
  { code: 'GURU', label: 'Gurú', summary: 'Todo, en todos los cursos. Administra usuarios, cursos y novedades.' },
  { code: 'SENIOR', label: 'Senior', summary: 'Todo lo del Gurú pero solo en sus cursos: borrar estudiantes, nota final y SIU, planificación y color.' },
  { code: 'SEMISENIOR', label: 'SemiSenior', summary: 'Carga y edita el curso (estudiantes, grupos, TPs, parciales, asistencia). Sin calificación final ni borrar estudiantes.' },
  { code: 'AYUDANTE', label: 'Ayudante', summary: 'Edición acotada: trabajos prácticos y conformidad de grupos.' },
] as const;

export const roleLabel = (code: string): string => ROLE_INFO.find(role => role.code === code)?.label ?? code;
