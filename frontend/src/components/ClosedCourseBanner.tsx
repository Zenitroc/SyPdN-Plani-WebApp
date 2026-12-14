import { Icon } from './Icon';
import { Button } from './ui';
import { useAuth } from '../context/AuthContext';
import { useCourse } from '../context/CourseContext';
import { useFeedback } from '../context/FeedbackContext';
import { api } from '../lib/api';
import { invalidate } from '../lib/query';

/** Aviso fijo sobre las pantallas de un curso cerrado: se puede consultar todo, pero no modificar. */
export function ClosedCourseBanner() {
  const { course, readOnly } = useCourse();
  const { can } = useAuth();
  const { toast } = useFeedback();
  if (!course?.closed) return null;

  const reopen = async () => {
    try {
      await api.post('/courses/close', { course_id: course.id, closed: false });
      toast.success('Curso reabierto.');
      invalidate('/courses');
    } catch (reason) { toast.error(reason); }
  };

  return (
    <div className="closed-banner" role="status">
      <Icon name="lock" size={18} />
      <span className="grow">
        <strong>Curso cerrado.</strong>{' '}
        {readOnly ? 'Podés consultar toda su información, pero no modificarla.' : 'Está en solo lectura para el resto del equipo; como Gurú, vos todavía podés editarlo.'}
      </span>
      {can('courses.close') && <Button variant="secondary" size="sm" icon="eye" onClick={reopen}>Reabrir curso</Button>}
    </div>
  );
}
