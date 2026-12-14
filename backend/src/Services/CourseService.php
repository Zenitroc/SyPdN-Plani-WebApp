<?php
declare(strict_types=1);

final class CourseService
{
    public function __construct(private CourseRepository $courses) {}

    public function listFor(array $user, string $scope): array
    {
        // En "ver como" el administrador no tiene cursos asignados: se le muestran todos.
        if (!empty($user['view_as'])) return $this->courses->all();
        if ($scope === 'all') {
            require_role($user, ['GURU']);
            return $this->courses->all();
        }
        return $this->courses->forUser((int) $user['id']);
    }

    /** Cierra (oculta y deja en solo lectura) o reabre un curso. Gurú, o Senior en sus cursos. */
    public function setClosed(array $user, int $courseId, bool $closed): Course
    {
        require_role($user, [...ROLES_COURSE_FULL, ...ROLES_ADMIN]);
        // Quien administra puede cerrar o reabrir cualquier curso; Senior, solo los suyos.
        if (!user_has_role($user, 'ADMIN')) ensure_course_access($courseId, true);
        $course = $this->courses->find($courseId);
        if ($course === null) json_error('Curso no encontrado', 404);
        $this->courses->setClosed($courseId, $closed, (int) $user['id']);
        audit_note([
            'summary' => ($closed ? 'Cerró y ocultó' : 'Reabrió') . ' el curso ' . $course->name,
            'action' => $closed ? 'Cierre' : 'Reapertura',
            'course_id' => $courseId,
        ]);
        return $this->courses->find($courseId);
    }

    public function getFor(array $user, int $courseId): Course
    {
        ensure_course_access($courseId);
        $course = $this->courses->find($courseId);
        if ($course === null) json_error('Curso no encontrado', 404);
        return $course;
    }
}
