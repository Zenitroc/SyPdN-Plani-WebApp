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
