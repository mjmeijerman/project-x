<?php

declare(strict_types=1);

namespace Credentia\Certification\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * One row per year: how many certificate numbers that year already handed out.
 *
 * @property int $year
 * @property int $next_number
 */
final class CertificateSequenceRecord extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $connection = 'certification';

    protected $table = 'certificate_sequences';

    protected $primaryKey = 'year';

    protected $keyType = 'int';

    /** @var list<string> */
    protected $guarded = [];
}
