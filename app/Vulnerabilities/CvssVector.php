<?php

declare(strict_types=1);

namespace App\Vulnerabilities;

/**
 * A CVSS base vector parsed into its version and metrics. Only the base metrics of 3.0, 3.1 and 4.0 are accepted, each exactly once
 * and in order. The 3.x base score is computed from the FIRST specification, so it can never disagree with the vector; 4.0 needs
 * the macrovector lookup tables, which are not vendored, so a 4.0 vector has no score here rather than an invented one.
 */
final readonly class CvssVector
{
    private const array ATTACK_VECTOR = ['N' => 0.85, 'A' => 0.62, 'L' => 0.55, 'P' => 0.2];

    private const array COMPLEXITY = ['L' => 0.77, 'H' => 0.44];

    private const array INTERACTION = ['N' => 0.85, 'R' => 0.62];

    private const array IMPACT = ['H' => 0.56, 'L' => 0.22, 'N' => 0.0];

    /** @param array<string, string> $metrics by metric abbreviation, in vector order */
    private function __construct(public CvssVersion $version, public array $metrics) {}

    public static function parse(string $vector): ?self
    {
        $parts = explode('/', trim($vector));
        $prefix = array_shift($parts);
        $version = str_starts_with($prefix, 'CVSS:') ? CvssVersion::tryFrom(substr($prefix, 5)) : null;
        if ($version === null) {
            return null;
        }

        $metrics = [];
        foreach ($parts as $part) {
            $pair = explode(':', $part);
            if (count($pair) !== 2 || isset($metrics[$pair[0]])) {
                return null;
            }
            $metrics[$pair[0]] = $pair[1];
        }
        $allowed = $version->metrics();
        if (array_keys($metrics) !== array_keys($allowed)) {
            return null;
        }
        foreach ($metrics as $name => $value) {
            if (! in_array($value, $allowed[$name], true)) {
                return null;
            }
        }

        return new self($version, $metrics);
    }

    public function vector(): string
    {
        $pairs = [];
        foreach ($this->metrics as $name => $value) {
            $pairs[] = $name.':'.$value;
        }

        return 'CVSS:'.$this->version->value.'/'.implode('/', $pairs);
    }

    /** The base score, or null for a 4.0 vector. */
    public function baseScore(): ?float
    {
        if ($this->version === CvssVersion::V40) {
            return null;
        }

        $changed = $this->metrics['S'] === 'C';
        $privileges = match ($this->metrics['PR']) {
            'N' => 0.85,
            'L' => $changed ? 0.68 : 0.62,
            default => $changed ? 0.5 : 0.27,
        };
        $exploitability = 8.22 * self::ATTACK_VECTOR[$this->metrics['AV']] * self::COMPLEXITY[$this->metrics['AC']] * $privileges * self::INTERACTION[$this->metrics['UI']];
        $iss = 1 - (1 - self::IMPACT[$this->metrics['C']]) * (1 - self::IMPACT[$this->metrics['I']]) * (1 - self::IMPACT[$this->metrics['A']]);
        $impact = $changed ? 7.52 * ($iss - 0.029) - 3.25 * (($iss - 0.02) ** 15) : 6.42 * $iss;
        if ($impact <= 0) {
            return 0.0;
        }

        return $this->roundUp(min($changed ? 1.08 * ($impact + $exploitability) : $impact + $exploitability, 10));
    }

    public function severity(): ?CvssSeverity
    {
        $score = $this->baseScore();

        return $score === null ? null : CvssSeverity::of($score);
    }

    /** 3.1 rounds up on integers to dodge floating point error; 3.0 rounds the float up. */
    private function roundUp(float $value): float
    {
        if ($this->version === CvssVersion::V30) {
            return ceil($value * 10) / 10;
        }
        $integer = (int) round($value * 100000);

        return $integer % 10000 === 0 ? $integer / 100000 : (floor($integer / 10000) + 1) / 10;
    }
}
