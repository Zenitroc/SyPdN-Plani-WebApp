import { useState } from 'react';
import { Icon } from '../../components/Icon';
import { Async, Badge, Button, Card, EmptyState, IconButton, PageHeader } from '../../components/ui';
import { useFeedback } from '../../context/FeedbackContext';
import { api, download } from '../../lib/api';
import { invalidate, useApi } from '../../lib/query';

type Backup = { name: string; size: number; created_at: string };
type BackupList = { backups: Backup[]; compressed: boolean; keep: number };
type Created = Backup & { tables: number; rows: number };

const size = (bytes: number): string => (bytes >= 1_048_576 ? `${(bytes / 1_048_576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);
const when = (value: string): string => {
  const date = new Date(value.replace(' ', 'T'));
  return Number.isNaN(date.getTime()) ? value : date.toLocaleString('es-AR', { day: '2-digit', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' });
};

/** Respaldos de la base de datos: se generan y quedan guardados en el servidor; se pueden descargar. Solo Administrador. */
export default function BackupsPage() {
  const { toast, confirm } = useFeedback();
  const list = useApi<BackupList>('/admin/backups', { staleMs: 0 });
  const [creating, setCreating] = useState(false);
  const [downloading, setDownloading] = useState('');

  const create = async () => {
    setCreating(true);
    try {
      const created = await api.post<Created>('/admin/backups/create');
      toast.success(`Respaldo generado: ${created.tables} tablas y ${created.rows.toLocaleString('es-AR')} registros (${size(created.size)}).`);
      invalidate('/admin/backups');
    } catch (reason) { toast.error(reason); }
    setCreating(false);
  };

  const save = async (backup: Backup) => {
    setDownloading(backup.name);
    try { await download(`/admin/backups/download?name=${encodeURIComponent(backup.name)}`, backup.name); } catch (reason) { toast.error(reason); }
    setDownloading('');
  };

  const remove = async (backup: Backup) => {
    if (!await confirm({ title: 'Eliminar respaldo', confirmLabel: 'Eliminar', message: `Se borra “${backup.name}” del servidor. Los datos de la plataforma no se tocan.` })) return;
    try {
      await api.post('/admin/backups/delete', { name: backup.name });
      toast.success('Respaldo eliminado.');
      invalidate('/admin/backups');
    } catch (reason) { toast.error(reason); }
  };

  return (
    <>
      <PageHeader eyebrow="Administración" title="Respaldos" description="Copias completas de los datos actuales (cursos, estudiantes, notas, usuarios y auditoría). Se guardan en el servidor y podés descargarlas."
        actions={<Button icon="archive" busy={creating} onClick={create}>Generar respaldo ahora</Button>} />

      <Card title="Respaldos guardados" actions={list.data && <Badge>{list.data.backups.length}</Badge>}>
        <Async query={list}>
          {data => (
            <>
              {data.backups.length ? data.backups.map(backup => (
                <div key={backup.name} className="backup-row">
                  <Icon name="archive" size={20} />
                  <div className="grow"><strong>{when(backup.created_at)}</strong><small>{backup.name} · {size(backup.size)}</small></div>
                  <Button variant="secondary" size="sm" icon="download" busy={downloading === backup.name} onClick={() => save(backup)}>Descargar</Button>
                  <IconButton icon="trash" label={`Eliminar ${backup.name}`} className="is-danger" onClick={() => remove(backup)} />
                </div>
              )) : <EmptyState icon="archive" title="Todavía no hay respaldos" description="Generá el primero con “Generar respaldo ahora”. Conviene hacerlo antes de cerrar el año o de hacer cambios grandes." />}
              <p className="muted" style={{ marginTop: 14, fontSize: '0.85rem' }}>
                {data.keep > 0 ? `Se conservan los últimos ${data.keep} respaldos; al generar uno nuevo se borran los más viejos. ` : 'No se borran respaldos automáticamente. '}
                Para restaurar uno hay que cargarlo en la base con <code>gunzip -c respaldo.sql.gz | mariadb -u usuario -p base</code>; no se restaura desde esta pantalla.
              </p>
            </>
          )}
        </Async>
      </Card>
    </>
  );
}
