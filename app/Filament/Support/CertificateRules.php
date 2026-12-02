<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Credentia\Certification\Domain\Certificate;
use Credentia\Certification\Domain\CertificateRepository;
use Credentia\Certification\Infrastructure\Persistence\CertificateRecord;
use Credentia\Shared\Domain\Id;

/**
 * What the certificate aggregate allows, asked instead of guessed.
 *
 * The panel hides the revoke action on a certificate that is already revoked, and the
 * answer comes from Certificate::canBeRevoked(); the refusal an attempt would get is
 * the same rule, in the same place.
 *
 * Cached per render, keyed by the record's revoked_at, so a re-render after a revoke
 * asks the aggregate again instead of trusting the row it drew a moment ago.
 */
final class CertificateRules
{
    /** @var array<string, Certificate|null> */
    private array $loaded = [];

    public function __construct(private readonly CertificateRepository $certificates) {}

    public function canBeRevoked(CertificateRecord $record): bool
    {
        return $this->for($record)?->canBeRevoked() ?? false;
    }

    private function for(CertificateRecord $record): ?Certificate
    {
        $key = $record->id.':'.$record->revoked_at;

        if (! array_key_exists($key, $this->loaded)) {
            $this->loaded[$key] = $this->certificates->get(Id::fromString($record->id));
        }

        return $this->loaded[$key];
    }
}
