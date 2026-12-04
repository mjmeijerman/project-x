<?php

declare(strict_types=1);

use Vakproef\Certification\Domain\CertificateReference;
use Vakproef\Certification\Domain\CertificateReferenceBytes;
use Vakproef\Certification\Domain\Exception\InvalidCertificateReference;
use Vakproef\Certification\Infrastructure\Persistence\RandomCertificateReferenceBytes;

/*
 * The reference is the interface: it is printed on the paper and it is the public URL,
 * so its format is pinned here and enforced everywhere else. What it must never become
 * is an ordinal - the sequence this replaced let anyone walk the public page and let the
 * digits themselves say how many certificates an instance had issued.
 */

/**
 * Hands back the bytes a test chose, so the drawing rule can be read without guessing.
 */
final class DrawnBytes implements CertificateReferenceBytes
{
    /** @var list<int> */
    private array $bytes;

    private int $drawn = 0;

    public function __construct(int ...$bytes)
    {
        $this->bytes = array_values($bytes);
    }

    public function byte(): int
    {
        $byte = $this->bytes[$this->drawn % count($this->bytes)];
        $this->drawn++;

        return $byte;
    }
}

/**
 * The eight characters of a reference, without the prefix and the grouping dashes.
 */
function referenceCharacters(string $reference): string
{
    return str_replace('-', '', substr($reference, strlen('CERT-0000-')));
}

it('prints the documented form from the bytes it is handed', function (): void {
    // Ten digits, then B C D F G H J K M N P Q R S T V W X Y Z: index 29 is Z, 15 is H.
    $reference = CertificateReference::generate(2026, new DrawnBytes(7, 15, 0, 29, 3, 3, 11, 20));

    expect($reference->toString())->toBe('CERT-2026-7H0Z-33CP')
        ->and((string) $reference)->toBe('CERT-2026-7H0Z-33CP')
        ->and($reference->year())->toBe(2026)
        ->and($reference->equals(CertificateReference::fromString('CERT-2026-7H0Z-33CP')))->toBeTrue()
        ->and($reference->equals(CertificateReference::generate(2026, new DrawnBytes(7, 15, 0, 29, 3, 3, 11, 21))))->toBeFalse();
});

it('throws away a byte it cannot fold without favouring a symbol', function (): void {
    // 240-255 would make the first sixteen symbols likelier than the rest: the draw above
    // is the same reference with three unusable bytes in front of it.
    $reference = CertificateReference::generate(2026, new DrawnBytes(255, 240, 7, 15, 0, 29, 3, 3, 11, 20));

    expect($reference->toString())->toBe('CERT-2026-7H0Z-33CP');
});

it('refuses a byte source that never draws anything usable, instead of hanging', function (): void {
    expect(fn (): CertificateReference => CertificateReference::generate(2026, new DrawnBytes(255)))
        ->toThrow(InvalidCertificateReference::class);
});

it('refuses something that is not a byte and a year nobody can print', function (): void {
    expect(fn (): CertificateReference => CertificateReference::generate(2026, new DrawnBytes(256)))
        ->toThrow(InvalidCertificateReference::class)
        ->and(fn (): CertificateReference => CertificateReference::generate(1000, new DrawnBytes(7)))
        ->toThrow(InvalidCertificateReference::class);
});

it('draws each reference from the CSPRNG, so two issues never agree', function (): void {
    $bytes = new RandomCertificateReferenceBytes;

    $first = CertificateReference::generate(2026, $bytes);
    $second = CertificateReference::generate(2026, $bytes);

    expect($first->toString())->not->toBe($second->toString())
        ->and($first->toString())->toMatch('/^CERT-2026-[0-9BCDFGHJKMNPQRSTVWXYZ]{4}-[0-9BCDFGHJKMNPQRSTVWXYZ]{4}$/');
});

it('draws a hundred references that are unique, well formed and free of A E I O U and L', function (): void {
    $bytes = new RandomCertificateReferenceBytes;
    $references = [];

    for ($i = 0; $i < 100; $i++) {
        $references[] = CertificateReference::generate(2026, $bytes)->toString();
    }

    // Asserted on the generated set, not on a constant: a later "let us just use full
    // base32" reintroduces the vowels and this goes red.
    $characters = array_map(referenceCharacters(...), $references);
    $vowelsAndConfusables = preg_match_all('/[AEIOUL]/', implode('', $characters));

    expect(array_unique($references))->toHaveCount(100)
        ->and($vowelsAndConfusables)->toBe(0)
        ->and(preg_match('/^CERT-2026-[0-9BCDFGHJKMNPQRSTVWXYZ]{4}-[0-9BCDFGHJKMNPQRSTVWXYZ]{4}$/', $references[0]))->toBe(1)
        // Not one of them can be read as a sequence number.
        ->and(array_filter($references, fn (string $reference): bool => preg_match('/^CERT-\d{4}-\d{6}$/', $reference) === 1))->toBe([]);
});

it('draws no ordinal: the references are not a running count in any base', function (): void {
    $bytes = new RandomCertificateReferenceBytes;
    $numbers = [];

    for ($i = 0; $i < 100; $i++) {
        $characters = referenceCharacters(CertificateReference::generate(2026, $bytes)->toString());

        // The eight characters read as one base-30 number: a counter, or a hash of one,
        // would move in one direction; a CSPRNG draw does not.
        $number = 0;

        foreach (str_split($characters) as $character) {
            $number = $number * 30 + strpos(CertificateReference::ALPHABET, $character);
        }

        $numbers[] = $number;
    }

    $ascending = $numbers;
    sort($ascending);

    // A counter - or a hash of one - would be strictly ascending here; a draw is not.
    expect($numbers)->not->toBe($ascending);
});

it('draws the characters from random_bytes, never from a counter or a hash of one', function (): void {
    $source = (string) file_get_contents((string) (new ReflectionClass(RandomCertificateReferenceBytes::class))->getFileName());

    expect($source)->toContain('random_bytes(')
        ->and($source)->not->toMatch('/\bmt_rand\b|\brand\(|\buniqid\b|\bmicrotime\b|\bhash\(|\bmd5\(|\bsha1\(|\bcrc32\b|\bstr_shuffle\b|\blcg_value\b/');
});

it('accepts a reference of the documented form, and a lowercase paste', function (): void {
    expect(CertificateReference::fromString('CERT-2026-7F6K-9QX2')->toString())->toBe('CERT-2026-7F6K-9QX2')
        ->and(CertificateReference::fromString('cert-2026-7f6k-9qx2')->toString())->toBe('CERT-2026-7F6K-9QX2')
        ->and(CertificateReference::fromString(' CERT-2026-7F6K-9QX2 ')->toString())->toBe('CERT-2026-7F6K-9QX2');
});

it('still resolves the number an already printed certificate carries', function (): void {
    // Rows issued before the reference existed keep their value: an employer's copy has
    // to keep resolving, and rewriting it would break a document someone holds.
    $legacy = CertificateReference::fromString('CERT-2026-000001');

    expect($legacy->toString())->toBe('CERT-2026-000001')
        ->and($legacy->year())->toBe(2026)
        ->and(CertificateReference::fromString('CERT-2026-000123')->equals($legacy))->toBeFalse();
});

it('refuses anything that is not one of our references', function (string $value): void {
    expect(fn (): CertificateReference => CertificateReference::fromString($value))
        ->toThrow(InvalidCertificateReference::class);
})->with([
    'a uuid' => '00000000-0000-4000-8000-000000000001',
    'a typo in the prefix' => 'CERT2026-7F6K-9QX2',
    'a group that is too short' => 'CERT-2026-7F6-9QX2',
    'no grouping' => 'CERT-2026-7F6K9QX2',
    'a vowel in a group' => 'CERT-2026-AEIO-U123',
    'the letter L' => 'CERT-2026-LK9X-2Q3B',
    'a short sequence' => 'CERT-2026-123',
    'a long sequence' => 'CERT-2026-0001234',
    'trailing junk' => 'CERT-2026-7F6K-9QX2?',
    'an empty string' => '',
]);
