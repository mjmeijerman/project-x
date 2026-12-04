<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Checklist;

/**
 * The identity of one item of a lesson's checklist, derived from its own text.
 *
 * A tick belongs to a learner, so it cannot be stored in the markdown every learner
 * reads; it is stored against something the item carries. The position in the list is
 * the obvious candidate and the wrong one: an author who inserts a new item above the
 * others would move every tick below it to a different sentence. The text does not move.
 *
 * So the key is the first 8 hex characters of the SHA-256 of the normalised text. Eight
 * characters are 32 bits: a collision inside one lesson's list needs thousands of items,
 * and the consequence would be two items ticking together - the same behaviour two
 * *identical* items already have, which the aggregate documents.
 *
 * Rewording an item therefore starts that item unticked, and only that item: the stored
 * row for the old key stays behind, unread, which is the silent loss the model accepts
 * over a tick that lands on a sentence nobody ticked.
 */
final readonly class ChecklistItemKey
{
    private const LENGTH = 8;

    private function __construct(private string $key) {}

    /**
     * Markdown notation is not content: an author who wraps a word in **bold** wrote the
     * word, so the asterisks come off before the hash.
     */
    public static function fromText(string $text): self
    {
        $normalised = self::normalise($text);

        if ($normalised === '') {
            throw new \InvalidArgumentException('A checklist item without text has no key.');
        }

        return new self(substr(hash('sha256', $normalised), 0, self::LENGTH));
    }

    /**
     * A key read back from storage, where it is an 8-character hex string.
     */
    public static function fromString(string $key): self
    {
        if (preg_match('/^[0-9a-f]{'.self::LENGTH.'}$/', $key) !== 1) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a checklist item key.', $key));
        }

        return new self($key);
    }

    public function toString(): string
    {
        return $this->key;
    }

    public function equals(self $other): bool
    {
        return $this->key === $other->key;
    }

    private static function normalise(string $text): string
    {
        // The characters that mean something to markdown and nothing to a reader. A
        // hyphen counts: a reworded item may lose one, or gain one, without saying
        // anything different.
        $plain = preg_replace('/[`*_~#>|!+()\[\]{}@\\\\\/]/u', ' ', $text) ?? $text;
        $plain = str_replace('-', ' ', $plain);

        return trim(preg_replace('/\s+/u', ' ', mb_strtolower($plain, 'UTF-8')) ?? '');
    }
}
