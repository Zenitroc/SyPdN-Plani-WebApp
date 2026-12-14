import { useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { roleLabel } from '../lib/permissions';
import { homePathFor } from '../lib/nav';
import { Icon } from './Icon';
import { Button } from './ui';

/** Franja fija mientras el administrador mira la plataforma como otro rol: es solo lectura. */
export function ViewAsBanner() {
  const { viewAs, setViewAs, realRoles } = useAuth();
  const navigate = useNavigate();
  if (!viewAs) return null;

  const exit = () => { setViewAs(null); navigate(homePathFor(realRoles)); };
  return (
    <div className="view-as-banner" role="status">
      <Icon name="eye" size={18} />
      <span className="grow"><strong>Vista previa como {roleLabel(viewAs)}.</strong> Ves la plataforma con los permisos de ese rol, solo para mirar: no se puede modificar nada.</span>
      <Button variant="secondary" size="sm" icon="x" onClick={exit}>Salir de la vista previa</Button>
    </div>
  );
}
