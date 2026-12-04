<?php

declare(strict_types=1);

namespace Vakproef\Certification\Domain;

/**
 * Where a reference's characters come from: one byte per draw, 0-255.
 *
 * A port, so the drawing rule (the alphabet, the rejection, the grouping) can be tested
 * with bytes a test chooses, and so the one place that talks to the operating system is
 * one line a reviewer can read. The production implementation is random_bytes: never
 * mt_rand, never uniqid, never a hash of a counter.
 */
interface CertificateReferenceBytes
{
    public function byte(): int;
}
