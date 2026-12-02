<?php

declare(strict_types=1);

namespace Credentia\Shared\Application\Translation;

/**
 * Turns a nested lang file into the dot keys the translator and the override table
 * use: ["completed" => ["title" => "Afgerond"]] in enrollment.php becomes
 * "enrollment.completed.title" => "Afgerond".
 */
final class KeyFlattener
{
    /**
     * @param  array<array-key, mixed>  $values
     * @return array<string, string>
     */
    public function flatten(array $values, string $prefix = ''): array
    {
        $flat = [];

        foreach ($values as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_array($value)) {
                $flat += $this->flatten($value, $path);

                continue;
            }

            $flat[$path] = is_scalar($value) ? (string) $value : '';
        }

        return $flat;
    }
}
