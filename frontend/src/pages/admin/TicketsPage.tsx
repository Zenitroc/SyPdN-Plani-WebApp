import { useEffect, useState } from 'react';
import { Icon } from '../../components/Icon';
import { Async, Avatar, Badge, Button, Card, EmptyState, PageHeader, SearchInput, Tabs, cx } from '../../components/ui';
import { useCatalog } from '../../context/catalog';
import { useFeedback } from '../../context/FeedbackContext';
import { api } from '../../lib/api';
import { invalidate, useApi } from '../../lib/query';

type Ticket = {
  id: number; created_at: string; user_id: number | null; user_name: string | null; user_username: string | null; user_email: string | null;
  course_id: number | null; course_name: string | null; type: string; area: string | null; message: string; link: string | null;
  has_image: number; status: 'ABIERTO' | 'RESUELTO'; resolved_at: string | null; resolved_by_name: string | null;
};
type Data = { tickets: Ticket[]; total: number; counts: { ABIERTO: number; RESUELTO: number } };
type View = 'ABIERTO' | 'RESUELTO' | 'ALL';

const TYPE_TONE: Record<string, 'danger' | 'info' | 'brand' | 'neutral'> = { bug: 'danger', solicitud: 'info', idea: 'brand' };
const when = (value: string): string => {
  const date = new Date(value.replace(' ', 'T'));
  return Number.isNaN(date.getTime()) ? value : date.toLocaleString('es-AR', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
};

/** Tickets de los reportes del equipo (solo Administrador): se marcan como resueltos o se reabren. */
export default function TicketsPage() {
  const catalog = useCatalog();
  const [view, setView] = useState<View>('ABIERTO');
  const [type, setType] = useState('');
  const [text, setText] = useState('');
  const [q, setQ] = useState('');
  useEffect(() => {
    const timer = window.setTimeout(() => setQ(text.trim()), 350);
    return () => window.clearTimeout(timer);
  }, [text]);

  const params = new URLSearchParams({ limit: '100' });
  if (view !== 'ALL') params.set('status', view);
  if (type) params.set('type', type);
  if (q) params.set('q', q);
  const query = useApi<Data>(`/admin/tickets?${params}`, { staleMs: 5_000 });
  const counts = query.data?.counts;

  return (
    <>
      <PageHeader eyebrow="Administración" title="Tickets" description="Los reportes que envía el equipo docente: quién los generó, qué pasó y en qué estado están." />
      <Card>
        <Tabs<View> value={view} onChange={setView} tabs={[
          { value: 'ABIERTO', label: 'Pendientes', icon: 'clock', count: counts?.ABIERTO },
          { value: 'RESUELTO', label: 'Resueltos', icon: 'check', count: counts?.RESUELTO },
          { value: 'ALL', label: 'Todos', icon: 'mail' },
        ]} />
        <div className="toolbar" style={{ margin: '14px 0 4px' }}>
          <SearchInput value={text} onChange={setText} placeholder="Buscar por mensaje, usuario, curso o pantalla…" />
          <select className="select" aria-label="Tipo de reporte" value={type} onChange={event => setType(event.target.value)}>
            <option value="">Todos los tipos</option>
            {Object.entries(catalog.report_types).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
          </select>
        </div>
        <Async query={query}>
          {data => data.tickets.length ? (
            <div>
              {data.tickets.map(ticket => <TicketCard key={ticket.id} ticket={ticket} types={catalog.report_types} />)}
              {data.total > data.tickets.length && <p className="muted" style={{ marginTop: 12 }}>Se muestran los primeros {data.tickets.length} de {data.total}; usá los filtros para acotar.</p>}
            </div>
          ) : <EmptyState icon="mail" title={view === 'ABIERTO' && !q && !type ? 'No hay tickets pendientes' : 'Ningún ticket coincide'} description={view === 'ABIERTO' && !q && !type ? 'Cuando alguien envíe un reporte aparece acá.' : undefined} />}
        </Async>
      </Card>
    </>
  );
}

function TicketCard({ ticket, types }: { ticket: Ticket; types: Record<string, string> }) {
  const { toast } = useFeedback();
  const [busy, setBusy] = useState(false);
  const [image, setImage] = useState<string | null>(null);
  const resolved = ticket.status === 'RESUELTO';

  const change = async () => {
    setBusy(true);
    try {
      await api.post('/admin/tickets/status', { id: ticket.id, status: resolved ? 'ABIERTO' : 'RESUELTO' });
      toast.success(resolved ? 'Ticket reabierto.' : 'Ticket marcado como resuelto.');
      invalidate('/admin/tickets');
    } catch (reason) { toast.error(reason); }
    setBusy(false);
  };

  const showImage = async () => {
    try { setImage((await api.get<{ image: string }>(`/admin/tickets/image?id=${ticket.id}`)).image); } catch (reason) { toast.error(reason); }
  };

  return (
    <article className={cx('ticket-card', resolved && 'is-resolved')}>
      <div className="ticket-head">
        <Avatar name={ticket.user_name || ticket.user_username || '?'} size={34} />
        <div className="grow">
          <strong>{ticket.user_name || 'Usuario eliminado'}</strong>{ticket.user_username && <small className="muted"> @{ticket.user_username}</small>}
        </div>
        <Badge tone={TYPE_TONE[ticket.type] ?? 'neutral'}>{types[ticket.type] ?? ticket.type}</Badge>
        <Badge tone={resolved ? 'success' : 'warning'} icon={resolved ? 'check' : 'clock'}>{resolved ? 'Resuelto' : 'Pendiente'}</Badge>
      </div>
      <p className="ticket-message">{ticket.message}</p>
      {ticket.link && <a className="muted" href={ticket.link} target="_blank" rel="noreferrer noopener"><Icon name="link" size={13} /> {ticket.link}</a>}
      {ticket.has_image ? (image ? <img className="ticket-image" src={image} alt="Captura adjunta al ticket" /> : <div><Button variant="ghost" size="sm" icon="image" onClick={showImage}>Ver captura</Button></div>) : null}
      <div className="ticket-meta">
        <span><Icon name="clock" size={13} /> {when(ticket.created_at)}</span>
        {ticket.area && <span>Pantalla: {ticket.area}</span>}
        {ticket.course_name && <span><Icon name="book" size={13} /> {ticket.course_name}</span>}
        {ticket.user_email && <span><Icon name="mail" size={13} /> {ticket.user_email}</span>}
        {resolved && ticket.resolved_at && <span>Resuelto el {when(ticket.resolved_at)}{ticket.resolved_by_name ? ` por ${ticket.resolved_by_name}` : ''}</span>}
        <span className="grow" />
        <Button variant={resolved ? 'ghost' : 'secondary'} size="sm" icon={resolved ? 'refresh' : 'check'} busy={busy} onClick={change}>{resolved ? 'Reabrir' : 'Marcar como resuelto'}</Button>
      </div>
    </article>
  );
}
