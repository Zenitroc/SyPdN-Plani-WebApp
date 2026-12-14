<?php
declare(strict_types=1);

final class CourseController
{
    public function __construct(private CourseService $service) {}

    public function register(): void
    {
        route('GET', '/api/courses', fn() => $this->index());
        route('GET', '/api/courses/{id}', fn(array $params) => $this->show($params));
        route('POST', '/api/courses/close', fn() => $this->close());
    }

    private function index(): void
    {
        $courses = $this->service->listFor(auth_user(), (string) ($_GET['scope'] ?? 'mine'));
        json_ok(array_map(static fn(Course $course): array => $course->toArray(), $courses));
    }

    private function close(): void
    {
        $in = read_json();
        $id = filter_var($in['course_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) json_error('course_id requerido', 422);
        $course = $this->service->setClosed(auth_user(), $id, (bool) ($in['closed'] ?? true));
        json_ok(['data' => $course->toArray()]);
    }

    private function show(array $params): void
    {
        $id = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) json_error('Identificador de curso inválido', 422);
        json_ok(['data' => $this->service->getFor(auth_user(), $id)->toArray()]);
    }
}
