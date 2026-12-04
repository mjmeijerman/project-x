<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Appearance;

use Illuminate\Database\Eloquent\Model;

/**
 * The saved appearance of one instance, in the shared schema.
 *
 * One row per instance and no tenancy column (ADR-0004): the instance column names
 * whose look this is, and the database is already one customer's. Nothing here is
 * free-form — every colour column holds `#rrggbb`, checked by ThemeTokens before the
 * row is written and again by the value object before a page renders.
 *
 * @property int $id
 * @property string $instance
 * @property string $brand
 * @property string|null $logo
 * @property string|null $icon
 * @property string $primary
 * @property string $secondary
 * @property string $accent
 * @property string $success
 * @property string $warning
 * @property string $danger
 * @property string $font_stack
 * @property int $radius
 * @property string $density
 * @property string $mode
 * @property int $logo_height
 * @property array<string, array<string, string>>|null $per_mode
 */
final class AppearanceRecord extends Model
{
    protected $connection = 'shared';

    protected $table = 'appearance';

    /** @var list<string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'radius' => 'integer',
            'logo' => 'string',
            'icon' => 'string',
            'logo_height' => 'integer',
            // The per-mode overrides: mode => token => #rrggbb, validated by
            // ThemeTokens on the way in and again on the way out.
            'per_mode' => 'array',
        ];
    }
}
