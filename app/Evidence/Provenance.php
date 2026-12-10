<?php

declare(strict_types=1);

namespace App\Evidence;

use App\Timeline\Track;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What the registrant claims about an acquisition; the job proves the digest and size or fails the Item. */
final readonly class Provenance
{
    public function __construct(
        public string $source,
        public string $originalPath,
        public string $collector,
        public CarbonInterface $acquiredAt,
        public string $sha256,
        public int $size,
        public Sensitivity $sensitivity = Sensitivity::Standard,
        public ?string $derivedFrom = null,
        public ?Track $defaultTrack = null,
    ) {}

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'source' => ['required', 'string', 'max:255'],
            'original_path' => ['required', 'string', 'max:1000'],
            'collector' => ['required', 'string', 'max:255'],
            'acquired_at' => ['required', 'date'],
            'sha256' => ['required', 'string', 'regex:/^[A-Fa-f0-9]{64}$/'],
            'size' => ['required', 'integer', 'min:1'],
            'sensitivity' => ['sometimes', Rule::enum(Sensitivity::class)],
            'derived_from' => ['sometimes', 'nullable', 'string', 'max:64'],
            'track' => ['sometimes', 'nullable', Rule::enum(Track::class)],
        ];
    }

    /** Call after the request validated against `rules()`. */
    public static function fromRequest(Request $request): self
    {
        return new self(
            trim($request->string('source')->toString()),
            $request->string('original_path')->toString(),
            trim($request->string('collector')->toString()),
            CarbonImmutable::parse($request->string('acquired_at')->toString()),
            strtolower($request->string('sha256')->toString()),
            $request->integer('size'),
            Sensitivity::tryFrom($request->string('sensitivity')->toString()) ?? Sensitivity::Standard,
            $request->filled('derived_from') ? trim($request->string('derived_from')->toString()) : null,
            Track::tryFrom($request->string('track')->toString()),
        );
    }
}
