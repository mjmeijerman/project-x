<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Appearance;

use Throwable;
use Vakproef\Shared\Domain\Appearance\Appearance;
use Vakproef\Shared\Domain\Appearance\AppearanceRepository;
use Vakproef\Shared\Domain\Exception\InvalidTheme;
use Vakproef\Shared\Domain\Theme\ThemeTokens;

/**
 * The appearance row of this instance, read on every render.
 *
 * No row, an unreadable schema or a row that no longer validates all mean the same
 * thing to a page: render the shipped values. A broken skin is a cosmetic bug; a
 * landing page that answers 500 because the shared schema is slow is not.
 */
final readonly class EloquentAppearanceRepository implements AppearanceRepository
{
    public function load(string $instance): ?Appearance
    {
        try {
            /** @var AppearanceRecord|null $record */
            $record = AppearanceRecord::query()->where('instance', $instance)->first();
        } catch (Throwable) {
            return null;
        }

        if ($record === null) {
            return null;
        }

        try {
            return Appearance::reconstitute($record->instance, ThemeTokens::fromArray([
                'brand' => $record->brand,
                'logo' => $record->logo,
                'icon' => $record->icon,
                'primary' => $record->primary,
                'secondary' => $record->secondary,
                'accent' => $record->accent,
                'success' => $record->success,
                'warning' => $record->warning,
                'danger' => $record->danger,
                'font_stack' => $record->font_stack,
                'radius' => $record->radius,
                'density' => $record->density,
                'mode' => $record->mode,
                'logo_height' => $record->logo_height,
                'per_mode' => $record->per_mode ?? [],
            ]));
        } catch (InvalidTheme) {
            // A row that predates a rule (or was written by hand) never reaches CSS:
            // the validated shipped set renders instead, and the difference is a
            // deploy, not a page that paints #zzz.
            return null;
        }
    }

    public function save(Appearance $appearance): void
    {
        $tokens = $appearance->tokens()->toArray();

        AppearanceRecord::query()->updateOrCreate(
            ['instance' => $appearance->instance()],
            [
                'brand' => $tokens['brand'],
                'logo' => $tokens['logo'],
                'icon' => $tokens['icon'],
                'primary' => $tokens['primary'],
                'secondary' => $tokens['secondary'],
                'accent' => $tokens['accent'],
                'success' => $tokens['success'],
                'warning' => $tokens['warning'],
                'danger' => $tokens['danger'],
                'font_stack' => $tokens['font_stack'],
                'radius' => $tokens['radius'],
                'density' => $tokens['density'],
                'mode' => $tokens['mode'],
                'logo_height' => $tokens['logo_height'],
                'per_mode' => $tokens['per_mode'],
            ],
        );
    }
}
