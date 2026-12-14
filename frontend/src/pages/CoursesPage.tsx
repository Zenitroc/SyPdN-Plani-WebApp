import { useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { courseMeta } from '../components/CourseSwitcher';
import { Icon } from '../components/Icon';
import { Badge, Button, EmptyState, ErrorState, IconButton, PageHeader, SearchInput, Segmented, Skeleton, cx } from '../components/ui';
import { useAuth } from '../context/AuthContext';
import { useCourse, type Course, type CourseScope } from '../context/CourseContext';
import { useFeedback } from '../context/FeedbackContext';
import { api } from '../lib/api';
import { fullName, matches, plural } from '../lib/format';
import { HOME_PATH } from '../lib/nav';
import { invalidate } from '../lib/query';

const DEFAULT_COLOR = '#f26a1b';
const COLOR_SAVE_DELAY_MS = 600;

export default function CoursesPage() {
  const { user, can } = useAuth();
  const { courses, allCourses, course: current, selectCourse, scope, setScope, canChooseScope, loading, error, reload } = useCourse();
  const { toast, confirm } = useFeedback();
  const navigate = useNavigate();
  const [query, setQuery] = useState('');
  // Los cursos cerrados quedan ocultos: hay que pedirlos con el filtro para verlos.
  const [view, setView] = useState<'open' | 'closed'>('open');
  const closedCount = allCourses.filter(item => item.closed).length;
  const pool = view === 'closed' ? allCourses.filter(item => item.closed) : courses;
  const visible = pool.filter(item => matches(query, item.name, item.code, item.term, item.year));

  // La API ya los entrega del año más reciente al más viejo; se agrupan por año si hay más de uno.
  const groups = visible.reduce<{ year: number | null; items: Course[] }[]>((acc, item) => {
    const last = acc[acc.length - 1];
    if (last && last.year === item.year) last.items.push(item);
    else acc.push({ year: item.year, items: [item] });
    return acc;
  }, []);
  const showHeadings = groups.length > 1 || (groups.length === 1 && groups[0].year !== null);

  const toggleClosed = async (item: Course) => {
    const closing = !item.closed;
    const accepted = await confirm({
      title: closing ? `Cerrar “${item.name}”` : `Reabrir “${item.name}”`,
      confirmLabel: closing ? 'Cerrar curso' : 'Reabrir curso',
      tone: 'primary',
      message: closing
        ? 'El curso se oculta de la lista y queda en solo lectura: toda su información se conserva, pero nadie (salvo el Gurú) podrá modificarla. Para verlo de nuevo, usá el filtro “Cerrados”.'
        : 'El curso vuelve a la lista de cursos abiertos y se puede volver a editar.',
    });
    if (!accepted) return;
    try {
      await api.post('/courses/close', { course_id: item.id, closed: closing });
      toast.success(closing ? 'Curso cerrado y oculto.' : 'Curso reabierto.');
      invalidate('/courses');
    } catch (reason) { toast.error(reason); }
  };

  const open = (item: Course) => {
    selectCourse(item.id);
    navigate(HOME_PATH);
  };

  // El selector nativo emite un cambio por cada movimiento: se guarda cuando el usuario deja de arrastrar.
  const colorTimer = useRef(0);
  const saveColor = (item: Course, color: string) => {
    clearTimeout(colorTimer.current);
    colorTimer.current = window.setTimeout(async () => {
      try {
        await api.post('/course-color/guardar', { course_id: item.id, color_hex: color.toUpperCase() });
        invalidate('/courses/colors');
      } catch (reason) { toast.error(reason); }
    }, COLOR_SAVE_DELAY_MS);
  };

  return (
    <>
      <PageHeader eyebrow="Inicio" title={`Hola, ${user?.name || fullName(user) || 'docente'}`}
        description="Elegí el curso con el que querés trabajar. Queda seleccionado para todas las pantallas."
        actions={can('admin') && <Link className="btn btn-secondary" to="/app/admin/courses"><Icon name="settings" size={16} /><span>Administrar cursos</span></Link>} />

      <div className="toolbar">
        <SearchInput value={query} onChange={setQuery} placeholder="Buscar por nombre, código, comisión o año…" />
        <Segmented<'open' | 'closed'> label="Estado de los cursos" value={view} onChange={setView}
          options={[{ value: 'open', label: 'Abiertos' }, { value: 'closed', label: closedCount ? `Cerrados (${closedCount})` : 'Cerrados' }]} />
        {canChooseScope && (
          <Segmented<CourseScope> label="Qué cursos ver" value={scope} onChange={setScope}
            options={[{ value: 'mine', label: 'Mis cursos' }, { value: 'all', label: 'Todos' }]} />
        )}
        <span className="toolbar-count">{plural(visible.length, 'curso', 'cursos')}</span>
      </div>

      {error && !courses.length ? <ErrorState error={error} onRetry={reload} /> : loading ? (
        <div className="course-grid">{[0, 1, 2].map(item => <div key={item} className="course-card"><Skeleton width="40%" /><Skeleton width="75%" height={20} /><Skeleton width="55%" /></div>)}</div>
      ) : !visible.length ? (
        <EmptyState mascot title={pool.length ? 'Ningún curso coincide con la búsqueda' : view === 'closed' ? 'No hay cursos cerrados' : scope === 'mine' && canChooseScope ? 'Todavía no tenés cursos asignados' : 'Todavía no tenés cursos abiertos'}
          description={pool.length ? 'Probá con otro nombre o código.' : view === 'closed' ? 'Los cursos que cierres aparecen acá, con toda su información.' : canChooseScope ? 'Podés ver todos los cursos de la plataforma con el filtro “Todos”.' : 'Pedile al administrador que te asigne a tu comisión.'} />
      ) : (
        <div className="course-groups">
          {groups.map(group => (
            <section key={group.year ?? 'none'} className="course-group">
              {showHeadings && <h2 className="course-group-title">{group.year ?? 'Sin año'}</h2>}
              <div className="course-grid">
                {group.items.map((item, index) => {
                  const selected = item.id === current?.id;
                  return (
                    <article key={item.id} className={cx('course-card', selected && 'is-current', item.closed && 'is-closed')} style={{ '--course': item.color || DEFAULT_COLOR, animationDelay: `${Math.min(index, 8) * 50}ms` } as React.CSSProperties}>
                      <header>
                        <span className="course-card-mark">{item.name.slice(0, 1).toUpperCase()}</span>
                        <div className="course-card-badges">
                          {selected && <Badge tone="brand" icon="check">Actual</Badge>}
                          {item.closed && <Badge tone="neutral" icon="lock">Cerrado</Badge>}
                          {!item.is_active && <Badge tone="warning">Inactivo</Badge>}
                        </div>
                      </header>
                      <div>
                        <h3>{item.name}</h3>
                        <p className="muted">{courseMeta({ code: item.code, term: item.term }) || 'Sin código'}</p>
                      </div>
                      <footer>
                        {can('courses.color') && (
                          <label className="color-input" title="Color del curso">
                            <Icon name="palette" size={15} />
                            {/* La clave reinicia el selector cuando llega o cambia el color guardado. */}
                            <input type="color" key={item.color} defaultValue={item.color || DEFAULT_COLOR} aria-label={`Color de ${item.name}`}
                              onChange={event => saveColor(item, event.target.value)} />
                          </label>
                        )}
                        {can('courses.close') && (
                          <IconButton icon={item.closed ? 'eye' : 'lock'} label={item.closed ? `Reabrir ${item.name}` : `Cerrar y ocultar ${item.name}`} onClick={() => toggleClosed(item)} />
                        )}
                        <Button variant={selected ? 'soft' : 'primary'} size="sm" icon="arrow-right" onClick={() => open(item)}>{selected ? 'Abrir' : item.closed ? 'Consultar' : 'Seleccionar'}</Button>
                      </footer>
                    </article>
                  );
                })}
              </div>
            </section>
          ))}
        </div>
      )}
    </>
  );
}
