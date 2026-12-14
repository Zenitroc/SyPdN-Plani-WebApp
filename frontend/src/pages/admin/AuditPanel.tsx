import { useEffect, useState } from 'react';
import { Icon } from '../../components/Icon';
import { Async, Badge, Button, Card, EmptyState, Field, SearchInput } from '../../components/ui';
import { fullName, plural } from '../../lib/format';
import { roleLabel } from '../../lib/permissions';
import { useApi } from '../../lib/query';

type Entry = {
  id: number; created_at: string; user_id: number | null; user_name: string | null; user_roles: string | null;
  action: string; entity: string | null; entity_id: number | null; course_id: number | null; course_name: string | null;
  summary: string; details: Record<string, unknown> | null; method: string | null; path: string | null; ip: string | null;
};
type AuditData = { entries: Entry[]; total: number; entities: string[] };
type UserOption = { id: number; name: string; last_name: string | null; username: string };
type CourseOption = { id: number; name: string; code: string; year: number | null };

const PAGE_SIZE = 40;

const TONE: Record<string, 'success' | 'danger' | 'info' | 'brand' | 'neutral'> = {
  Alta: 'success', Baja: 'danger', 'Edición': 'info', 'Calificación': 'brand', 'Inicio de sesión': 'neutral',
};

const when = (value: string): string => {
  const date = new Date(value.replace(' ', 'T'));
  return Number.isNaN(date.getTime()) ? value : date.toLocaleString('es-AR', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
};

/** Bitácora de auditoría (solo Administrador): quién modificó qué, cuándo y en qué curso. */
export function AuditPanel({ initialUserId = null }: { initialUserId?: number | null }) {
  const users = useApi<UserOption[]>('/admin/users', { staleMs: 5 * 60_000 });
  const courses = useApi<CourseOption[]>('/admin/courses', { staleMs: 5 * 60_000 });
  const [userId, setUserId] = useState(initialUserId ? String(initialUserId) : '');
  const [courseId, setCourseId] = useState('');
  const [entity, setEntity] = useState('');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [text, setText] = useState('');
  const [q, setQ] = useState('');
  const [page, setPage] = useState(0);
  const [open, setOpen] = useState<number | null>(null);

  // La búsqueda por texto espera a que se deje de tipear.
  useEffect(() => {
    const timer = window.setTimeout(() => setQ(text.trim()), 350);
    return () => window.clearTimeout(timer);
  }, [text]);
  useEffect(() => setPage(0), [userId, courseId, entity, from, to, q]);

  const params = new URLSearchParams({ limit: String(PAGE_SIZE), offset: String(page * PAGE_SIZE) });
  if (userId) params.set('user_id', userId);
  if (courseId) params.set('course_id', courseId);
  if (entity) params.set('entity', entity);
  if (from) params.set('from', from);
  if (to) params.set('to', to);
  if (q) params.set('q', q);
  const query = useApi<AuditData>(`/admin/audit?${params}`, { staleMs: 5_000 });

  const filtered = Boolean(userId || courseId || entity || from || to || q);
  const clear = () => { setUserId(''); setCourseId(''); setEntity(''); setFrom(''); setTo(''); setText(''); };

  return (
    <Card title="Registro de actividad" actions={query.data && <Badge>{plural(query.data.total, 'registro', 'registros')}</Badge>}>
      <p className="muted" style={{ marginBottom: 14 }}>
        Cada alta, edición, baja, calificación o cambio de acceso queda registrado con quién lo hizo y cuándo. Los registros no se pueden modificar y se conservan aunque se borre el usuario o el curso.
      </p>
      <div className="audit-filters">
        <Field label="Usuario">
          <select className="select" value={userId} onChange={event => setUserId(event.target.value)}>
            <option value="">Todos</option>
            {(users.data ?? []).map(user => <option key={user.id} value={user.id}>{fullName(user) || user.username} (@{user.username})</option>)}
          </select>
        </Field>
        <Field label="Curso">
          <select className="select" value={courseId} onChange={event => setCourseId(event.target.value)}>
            <option value="">Todos</option>
            {(courses.data ?? []).map(course => <option key={course.id} value={course.id}>{[course.year, course.name].filter(Boolean).join(' · ')}</option>)}
          </select>
        </Field>
        <Field label="Tipo">
          <select className="select" value={entity} onChange={event => setEntity(event.target.value)}>
            <option value="">Todos</option>
            {(query.data?.entities ?? []).map(item => <option key={item} value={item}>{item}</option>)}
          </select>
        </Field>
        <Field label="Desde"><input className="input" type="date" value={from} max={to || undefined} onChange={event => setFrom(event.target.value)} /></Field>
        <Field label="Hasta"><input className="input" type="date" value={to} min={from || undefined} onChange={event => setTo(event.target.value)} /></Field>
      </div>
      <div className="toolbar" style={{ marginBottom: 6 }}>
        <SearchInput value={text} onChange={setText} placeholder="Buscar en el detalle (nombre, legajo, curso…)" />
        {filtered && <Button variant="ghost" size="sm" icon="x" onClick={clear}>Limpiar filtros</Button>}
      </div>

      <Async query={query}>
        {data => data.entries.length ? (
          <>
            <ul className="audit-list">
              {data.entries.map(entry => {
                const expanded = open === entry.id;
                return (
                  <li key={entry.id} className="audit-item">
                    <div className="audit-head">
                      <Badge tone={TONE[entry.action] ?? 'neutral'}>{entry.action}</Badge>
                      {entry.entity && <Badge>{entry.entity}</Badge>}
                      <span className="grow">{entry.summary}</span>
                      {entry.details && (
                        <Button variant="ghost" size="sm" icon={expanded ? 'chevron-down' : 'chevron-right'} onClick={() => setOpen(expanded ? null : entry.id)}>Detalle</Button>
                      )}
                    </div>
                    <div className="audit-meta">
                      <span><Icon name="clock" size={13} /> {when(entry.created_at)}</span>
                      <span><Icon name="user" size={13} /> {entry.user_name ?? 'Usuario desconocido'}{entry.user_roles ? ` · ${entry.user_roles.split(',').map(roleLabel).join(', ')}` : ''}</span>
                      {entry.course_name && <span><Icon name="book" size={13} /> {entry.course_name}</span>}
                      {entry.ip && <span>IP {entry.ip}</span>}
                    </div>
                    {expanded && entry.details && <pre className="audit-details">{JSON.stringify(entry.details, null, 2)}</pre>}
                  </li>
                );
              })}
            </ul>
            <div className="audit-pager">
              <span className="muted">{page * PAGE_SIZE + 1}–{page * PAGE_SIZE + data.entries.length} de {data.total}</span>
              <span className="toolbar">
                <Button variant="secondary" size="sm" icon="chevron-left" disabled={page === 0} onClick={() => setPage(page - 1)}>Más nuevos</Button>
                <Button variant="secondary" size="sm" disabled={(page + 1) * PAGE_SIZE >= data.total} onClick={() => setPage(page + 1)}>Más viejos <Icon name="chevron-right" size={16} /></Button>
              </span>
            </div>
          </>
        ) : <EmptyState icon="clock" title={filtered ? 'Ningún registro coincide con los filtros' : 'Todavía no hay actividad registrada'} description={filtered ? undefined : 'Las modificaciones que se hagan a partir de ahora aparecen acá.'} />}
      </Async>
    </Card>
  );
}
