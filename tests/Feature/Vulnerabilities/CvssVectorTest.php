<?php

declare(strict_types=1);

use App\Vulnerabilities\CvssSeverity;
use App\Vulnerabilities\CvssVector;
use App\Vulnerabilities\CvssVersion;

it('computes the 3.x base score and severity the specification gives', function (string $vector, float $score, CvssSeverity $severity): void {
    $parsed = CvssVector::parse($vector);

    expect($parsed)->not->toBeNull()
        ->and($parsed?->baseScore())->toBe($score)
        ->and($parsed?->severity())->toBe($severity)
        ->and($parsed?->vector())->toBe($vector);
})->with([
    'network, no privileges, full impact' => ['CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H', 9.8, CvssSeverity::Critical],
    'scope changed, full impact' => ['CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:C/C:H/I:H/A:H', 10.0, CvssSeverity::Critical],
    'local, low privileges, confidentiality only' => ['CVSS:3.1/AV:L/AC:L/PR:L/UI:N/S:U/C:H/I:N/A:N', 5.5, CvssSeverity::Medium],
    'scope changed, low impact' => ['CVSS:3.1/AV:N/AC:L/PR:L/UI:N/S:C/C:L/I:L/A:N', 6.4, CvssSeverity::Medium],
    'user interaction, high complexity' => ['CVSS:3.1/AV:N/AC:H/PR:N/UI:R/S:U/C:L/I:L/A:N', 4.2, CvssSeverity::Medium],
    'no impact' => ['CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:N/I:N/A:N', 0.0, CvssSeverity::None],
    'version 3.0' => ['CVSS:3.0/AV:N/AC:L/PR:N/UI:R/S:C/C:L/I:L/A:N', 6.1, CvssSeverity::Medium],
]);

// Scores from FIRST's reference calculator (github.com/FIRSTdotorg/cvss-v4-calculator) run over the same vectors.
it('computes the 4.0 base score and severity FIRST\'s reference calculator gives', function (string $vector, float $score, CvssSeverity $severity): void {
    $parsed = CvssVector::parse($vector);

    expect($parsed?->version)->toBe(CvssVersion::V40)
        ->and($parsed?->baseScore())->toBe($score)
        ->and($parsed?->severity())->toBe($severity)
        ->and($parsed?->vector())->toBe($vector);
})->with([
    'network, no privileges, full vulnerable-system impact' => ['CVSS:4.0/AV:N/AC:L/AT:N/PR:N/UI:N/VC:H/VI:H/VA:H/SC:N/SI:N/SA:N', 9.3, CvssSeverity::Critical],
    'everything at its worst' => ['CVSS:4.0/AV:N/AC:L/AT:N/PR:N/UI:N/VC:H/VI:H/VA:H/SC:H/SI:H/SA:H', 10.0, CvssSeverity::Critical],
    'no impact' => ['CVSS:4.0/AV:P/AC:H/AT:P/PR:H/UI:A/VC:N/VI:N/VA:N/SC:N/SI:N/SA:N', 0.0, CvssSeverity::None],
    'local, subsequent-system impact' => ['CVSS:4.0/AV:L/AC:L/AT:N/PR:L/UI:N/VC:L/VI:N/VA:L/SC:H/SI:L/SA:L', 6.2, CvssSeverity::Medium],
    'high privileges, subsequent-system availability' => ['CVSS:4.0/AV:N/AC:L/AT:N/PR:H/UI:N/VC:L/VI:N/VA:L/SC:H/SI:L/SA:H', 6.3, CvssSeverity::Medium],
    'active user interaction' => ['CVSS:4.0/AV:N/AC:L/AT:N/PR:N/UI:A/VC:L/VI:H/VA:N/SC:L/SI:L/SA:N', 7.0, CvssSeverity::High],
]);

it('refuses vectors that are not exactly one version\'s base metrics', function (string $vector): void {
    expect(CvssVector::parse($vector))->toBeNull();
})->with([
    'no prefix' => 'AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H',
    'unknown version' => 'CVSS:2.0/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H',
    'missing metric' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H',
    'duplicate metric' => 'CVSS:3.1/AV:N/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H',
    'metrics out of order' => 'CVSS:3.1/AC:L/AV:N/PR:N/UI:N/S:U/C:H/I:H/A:H',
    'bad value' => 'CVSS:3.1/AV:X/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H',
    'temporal metric' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H/E:P',
    'a 3.1 metric in a 4.0 vector' => 'CVSS:4.0/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H',
    'empty' => '',
]);
