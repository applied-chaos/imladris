<?php

declare(strict_types=1);

namespace App\Vulnerabilities;

/** What recording an Instance did: `created` when the Instance is new, `linked` when it was newly tied to the Incident. Neither means a repeat. */
final readonly class InstanceLink
{
    public function __construct(public VulnerabilityInstance $instance, public bool $created, public bool $linked) {}
}
