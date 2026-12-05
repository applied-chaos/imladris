<?php

declare(strict_types=1);

namespace App\Observations\Merge;

use App\Observations\Kind;

final class HostedParticipant extends ReferrersParticipant
{
    public function __construct()
    {
        parent::__construct([Kind::Service, Kind::File, Kind::Mutex, Kind::RegistryKey, Kind::Process], 'host');
    }

    public function name(): string
    {
        return 'references';
    }

    public function label(): string
    {
        return 'Services, Files, Mutexes, Registry Keys and Processes on the Host';
    }

    /** @return list<Kind> */
    public function kinds(): array
    {
        return [Kind::Host];
    }

    public function order(): int
    {
        return 20;
    }
}
