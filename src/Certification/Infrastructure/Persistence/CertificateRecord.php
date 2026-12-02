<?php

declare(strict_types=1);

namespace Credentia\Certification\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * The certificate as it is stored, in this context's own schema.
 *
 * @property string $id
 * @property string $number
 * @property string $learner_id
 * @property string $learner_name
 * @property string $course_id
 * @property string|null $course_title
 * @property string $issued_at
 * @property string|null $revoked_at
 * @property string|null $revoke_reason
 */
final class CertificateRecord extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $connection = 'certification';

    protected $table = 'certificates';

    protected $primaryKey = 'id';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $guarded = [];
}
