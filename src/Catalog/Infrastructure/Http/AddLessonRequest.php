<?php

declare(strict_types=1);

namespace Credentia\Catalog\Infrastructure\Http;

use Illuminate\Foundation\Http\FormRequest;

final class AddLessonRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:255'],
        ];
    }
}
