<?php

declare(strict_types=1);

namespace Credentia\Catalog\Infrastructure\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation only. Authorisation is the policy's job, one line further on.
 *
 * The code format is checked here as well as in CourseCode: a client that sends
 * "!!!" gets a 422 that names the field, while the domain keeps the rule for
 * callers that do not come through HTTP.
 */
final class StoreCourseRequest extends FormRequest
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
            'code' => ['required', 'string', 'regex:/^[A-Za-z0-9][A-Za-z0-9-]{1,31}$/'],
            'title' => ['required', 'string', 'max:255'],
        ];
    }
}
