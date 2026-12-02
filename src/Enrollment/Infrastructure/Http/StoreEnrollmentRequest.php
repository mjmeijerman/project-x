<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Infrastructure\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation only. Authorisation is the policy's job, one line further on.
 *
 * Learner and course: two identifiers and nothing else. The curriculum belongs to
 * Catalog and reaches Enrollment through the projection, never through a request
 * body, which is the difference between trusting a client and knowing the course.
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
            // The name the certificate will show, taken once and kept as a snapshot:
            // that is why it is part of the enrollment and not of the learner.
            'learner_name' => ['required', 'string', 'min:2', 'max:120'],
            'course_id' => ['required', 'uuid'],
        ];
    }
}
