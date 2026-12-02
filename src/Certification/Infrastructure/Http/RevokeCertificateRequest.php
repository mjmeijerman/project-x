<?php

declare(strict_types=1);

namespace Credentia\Certification\Infrastructure\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A revocation without a reason is a revocation nobody can explain later, so the
 * reason is required here as well as in the aggregate.
 */
final class RevokeCertificateRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }
}
