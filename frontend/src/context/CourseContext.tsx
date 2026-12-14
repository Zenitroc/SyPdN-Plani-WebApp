import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { useAuth } from './AuthContext';
import { useApi } from '../lib/query';
import { seesAllCourses } from '../lib/permissions';

export type Course = {
  id: number;
  code: string;
  name: string;
  term: string;
  is_active: boolean;
  /** Año del curso; vacío en los cursos anteriores a este dato. */
  year: number | null;
  /** Cerrado = oculto de las listas habituales y en solo lectura (salvo para el Gurú). */
  closed: boolean;
  color: string;
};

/** Quién ve qué: el Gurú puede mirar solo sus cursos asignados o todos los de la plataforma. */
export type CourseScope = 'mine' | 'all';

type CourseValue = {
  /** Cursos abiertos: los de uso diario (selector de la barra lateral). */
  courses: Course[];
  /** Todos los que puede ver, abiertos y cerrados (para filtrar por cursos cerrados). */
  allCourses: Course[];
  course: Course | null;
  courseId: number | null;
  /** El curso seleccionado está cerrado y quien mira no es Gurú: no puede modificar nada. */
  readOnly: boolean;
  scope: CourseScope;
  /** Solo el Gurú puede alternar; el resto siempre ve sus cursos. */
  setScope: (scope: CourseScope) => void;
  canChooseScope: boolean;
  selectCourse: (id: number) => void;
  loading: boolean;
  error: Error | null;
  reload: () => void;
};

const CourseContext = createContext<CourseValue | null>(null);
const STORAGE_KEY = 'spn_selected_course_id';
const SCOPE_KEY = 'spn_course_scope';

export function CourseProvider({ children }: { children: ReactNode }) {
  const { user, setCourseClosed } = useAuth();
  const canChooseScope = seesAllCourses(user?.roles);
  const [chosenScope, setChosenScope] = useState<CourseScope>(() => (localStorage.getItem(SCOPE_KEY) === 'mine' ? 'mine' : 'all'));
  const scope: CourseScope = canChooseScope ? chosenScope : 'mine';
  const list = useApi<Omit<Course, 'color'>[]>(user ? `/courses?scope=${scope}` : null, { staleMs: 60_000 });
  const colors = useApi<{ colors: { course_id: number; color_hex: string }[] }>(user ? `/courses/colors?scope=${scope}` : null, { staleMs: 60_000 });
  const [selectedId, setSelectedId] = useState<number | null>(() => Number(localStorage.getItem(STORAGE_KEY)) || null);

  const allCourses = useMemo<Course[]>(() => {
    const colorById = new Map((colors.data?.colors ?? []).map(row => [Number(row.course_id), row.color_hex]));
    return (list.data ?? []).map(course => ({
      ...course,
      id: Number(course.id),
      is_active: Boolean(course.is_active),
      year: course.year == null ? null : Number(course.year),
      closed: Boolean(course.closed),
      color: colorById.get(Number(course.id)) || '',
    }));
  }, [list.data, colors.data]);
  const courses = useMemo(() => allCourses.filter(item => !item.closed), [allCourses]);

  // Si el curso guardado ya no está disponible, se toma el primero activo (entre los abiertos).
  const course = useMemo(
    () => allCourses.find(item => item.id === selectedId) ?? courses.find(item => item.is_active) ?? courses[0] ?? null,
    [allCourses, courses, selectedId],
  );

  useEffect(() => {
    if (course) localStorage.setItem(STORAGE_KEY, String(course.id));
  }, [course]);

  const readOnly = Boolean(course?.closed) && !user?.roles.includes('GURU');
  useEffect(() => {
    setCourseClosed(Boolean(course?.closed));
    return () => setCourseClosed(false);
  }, [course?.closed, setCourseClosed]);

  const setScope = useCallback((next: CourseScope) => {
    localStorage.setItem(SCOPE_KEY, next);
    setChosenScope(next);
  }, []);
  const selectCourse = useCallback((id: number) => setSelectedId(id), []);
  const reload = useCallback(() => { void list.reload(); void colors.reload(); }, [list.reload, colors.reload]);

  const value = useMemo(
    () => ({ courses, allCourses, course, courseId: course?.id ?? null, readOnly, scope, setScope, canChooseScope, selectCourse, loading: list.loading, error: list.error, reload }),
    [courses, allCourses, course, readOnly, scope, setScope, canChooseScope, selectCourse, list.loading, list.error, reload],
  );
  return <CourseContext.Provider value={value}>{children}</CourseContext.Provider>;
}

export function useCourse(): CourseValue {
  const value = useContext(CourseContext);
  if (!value) throw new Error('useCourse debe usarse dentro de <CourseProvider>');
  return value;
}
