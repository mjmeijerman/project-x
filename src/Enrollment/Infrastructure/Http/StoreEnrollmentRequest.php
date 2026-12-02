<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Infrastructure\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation only. Authorisation is the policy's job, one line further on.
 *
 * The curriculum and its prerequisites are supplied by the caller until Catalog
 * owns course curricula (PR 5); after that this request shrinks to learner + course.
 */
final class StoreEnrollmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'learner_id' => ['required', 'uuid'],
            'course_id' => ['required', 'uuid'],
            'curriculum' => ['required', 'array', 'min:1'],
            'curriculum.*' => ['required', 'uuid', 'distinct'],
            'prerequisites' => ['sometimes', 'array'],
            'prerequisites.*.lesson_id' => ['required', 'uuid'],
            'prerequisites.*.required_lesson_ids' => ['required', 'array'],
            'prerequisites.*.required_lesson_ids.*' => ['required', 'uuid'],
        ];
    }
}
