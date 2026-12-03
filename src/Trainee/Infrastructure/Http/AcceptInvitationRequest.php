<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Validation only: the length and the confirmation are the form's business, while
 * "may this token still be used" is the aggregate's.
 */
final class AcceptInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'confirmed', Password::min(12)],
        ];
    }
}
