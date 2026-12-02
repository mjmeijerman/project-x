<?php

declare(strict_types=1);

namespace Credentia\Catalog\Application\Query;

/**
 * The read model a controller answers with: no aggregate, no Eloquent model.
 */
final readonly class CourseView
{
    /**
     * @param  list<array{id: string, title: string, position: int}>  $lessons
     * @param  list<array{lesson_id: string, required_lesson_ids: list<string>}>  $prerequisites
     */
    public function __construct(
        public string $id,
        public string $code,
        public string $title,
        public string $status,
        public array $lessons,
        public array $prerequisites,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'title' => $this->title,
            'status' => $this->status,
            'lessons' => $this->lessons,
            'prerequisites' => $this->prerequisites,
        ];
    }
}
