<?php

declare(strict_types=1);

namespace App\Vulnerabilities;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum CvssVersion: string
{
    case V30 = '3.0';
    case V31 = '3.1';
    case V40 = '4.0';

    /**
     * The base metrics a vector of this version must carry, in vector order, each with the values it may take.
     *
     * @return array<string, list<string>>
     */
    public function metrics(): array
    {
        return match ($this) {
            self::V30, self::V31 => [
                'AV' => ['N', 'A', 'L', 'P'], 'AC' => ['L', 'H'], 'PR' => ['N', 'L', 'H'], 'UI' => ['N', 'R'],
                'S' => ['U', 'C'], 'C' => ['H', 'L', 'N'], 'I' => ['H', 'L', 'N'], 'A' => ['H', 'L', 'N'],
            ],
            self::V40 => [
                'AV' => ['N', 'A', 'L', 'P'], 'AC' => ['L', 'H'], 'AT' => ['N', 'P'], 'PR' => ['N', 'L', 'H'], 'UI' => ['N', 'P', 'A'],
                'VC' => ['H', 'L', 'N'], 'VI' => ['H', 'L', 'N'], 'VA' => ['H', 'L', 'N'],
                'SC' => ['H', 'L', 'N'], 'SI' => ['H', 'L', 'N'], 'SA' => ['H', 'L', 'N'],
            ],
        };
    }
}
