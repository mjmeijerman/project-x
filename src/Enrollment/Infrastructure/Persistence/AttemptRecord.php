<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $enrollment_id
 * @property string $owner_type
 * @property string $owner_id
 * @property array<string, string> $answers
 * @property int $score_basis_points
 * @property bool $passed
 * @property string $recorded_at
 */
final class AttemptRecord extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $connection = 'enrollment';

    protected $table = 'enrollment_attempts';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $guarded = [];

    /** @var array<string, string> */
    protected $casts = [
        'answers' => 'array',
        'passed' => 'boolean',
    ];
}
