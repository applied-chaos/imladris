export type Tlp = App.Records.Tlp;
export type Pap = App.Records.Pap;
export type MarkingKind = 'TLP' | 'PAP';

export interface MarkingOption {
    value: string;
    hint: string;
}

/** Loosest to strictest, the order `App\Records\Tlp::rank()` uses. */
export const TLP_OPTIONS: MarkingOption[] = [
    { value: 'CLEAR', hint: 'Disclosure is not limited' },
    { value: 'GREEN', hint: 'Community-wide' },
    { value: 'AMBER', hint: 'Limited to the organisation and clients' },
    { value: 'AMBER+STRICT', hint: 'Organisation only, not clients' },
    { value: 'RED', hint: 'Named recipients only' },
];

export const PAP_OPTIONS: MarkingOption[] = [
    { value: 'CLEAR', hint: 'No restriction on use' },
    { value: 'GREEN', hint: 'Active actions allowed' },
    { value: 'AMBER', hint: 'Passive actions only' },
    { value: 'RED', hint: 'No action against the source' },
];

export function optionsFor(kind: MarkingKind): MarkingOption[] {
    return kind === 'TLP' ? TLP_OPTIONS : PAP_OPTIONS;
}

export function rank(kind: MarkingKind, value: string): number {
    return optionsFor(kind).findIndex((option) => option.value === value);
}

/** True when moving from `current` to `next` makes the marking less strict. */
export function loosens(kind: MarkingKind, current: string, next: string): boolean {
    return rank(kind, next) < rank(kind, current);
}

/** The Export Ceiling hints, shorter than the picker's. */
export const CEILING_HINTS: Record<string, string> = {
    CLEAR: 'Not limited',
    GREEN: 'Community',
    AMBER: 'Organisation and clients',
    'AMBER+STRICT': 'Organisation only',
    RED: 'Named recipients',
};
