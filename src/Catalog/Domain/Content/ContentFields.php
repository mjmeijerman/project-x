<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Content;

use Vakproef\Catalog\Domain\Exception\UnknownContentField;

/**
 * Which localised fields exist, and which of them a published course must have.
 *
 * The list is the contract between the panel, the seeder and the publish rule: a field
 * nobody declares cannot be written, and a field declared required cannot ship empty.
 */
final class ContentFields
{
    public const COURSE = 'course';

    public const LESSON = 'lesson';

    public const QUESTION = 'question';

    public const OPTION = 'question_option';

    /**
     * @var array<string, array{allowed: list<string>, required: list<string>}>
     */
    private const TYPES = [
        self::COURSE => [
            'allowed' => ['title', 'summary'],
            'required' => ['title', 'summary'],
        ],
        self::LESSON => [
            'allowed' => ['title', 'body', 'objectives', 'done_when'],
            'required' => ['title', 'body'],
        ],
        self::QUESTION => [
            'allowed' => ['prompt', 'explanation'],
            'required' => ['prompt', 'explanation'],
        ],
        self::OPTION => [
            'allowed' => ['label'],
            'required' => ['label'],
        ],
    ];

    private function __construct() {}

    public static function assertWritable(string $type, string $field): void
    {
        if (! isset(self::TYPES[$type]) || ! in_array($field, self::TYPES[$type]['allowed'], true)) {
            throw UnknownContentField::named($type, $field);
        }
    }

    /**
     * @return list<string>
     */
    public static function required(string $type): array
    {
        if (! isset(self::TYPES[$type])) {
            throw UnknownContentField::named($type, '');
        }

        return self::TYPES[$type]['required'];
    }

    /**
     * @return list<string>
     */
    public static function types(): array
    {
        return array_keys(self::TYPES);
    }
}
