<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Infrastructure\Http;

use Illuminate\Foundation\Http\FormRequest;

final class CompleteLessonRequest extends FormRequest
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
        return [];
    }
}
