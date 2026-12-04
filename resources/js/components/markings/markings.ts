export type Tlp = App.Records.Tlp;
export type Pap = App.Records.Pap;
export type MarkingKind = 'TLP' | 'PAP';

/** The value union of each kind, so `Marking<'TLP'>` is a `Tlp`. */
export interface MarkingValues {
    TLP: Tlp;
    PAP: Pap;
}
export type MarkingValue = MarkingValues[MarkingKind];

export interface MarkingOption<V extends string = string> {
    value: V;
    hint: string;
}

/** Hints keyed by the generated unions: a new case in `App\Records\Tlp` fails to compile until it has copy. */
const TLP_HINTS: Record<Tlp, string> = {
    CLEAR: 'Disclosure is not limited',
    GREEN: 'Community-wide',
    AMBER: 'Limited to the organisation and clients',
    'AMBER+STRICT': 'Organisation only, not clients',
    RED: 'Named recipients only',
};

const PAP_HINTS: Record<Pap, string> = {
    CLEAR: 'No restriction on use',
    GREEN: 'Active actions allowed',
    AMBER: 'Passive actions only',
    RED: 'No action against the source',
};

/** Loosest to strictest, the order `App\Records\Tlp::rank()` uses; the server sends no rank. */
export const TLP_ORDER: readonly Tlp[] = ['CLEAR', 'GREEN', 'AMBER', 'AMBER+STRICT', 'RED'];
export const PAP_ORDER: readonly Pap[] = ['CLEAR', 'GREEN', 'AMBER', 'RED'];

export const tlpOptions: MarkingOption<Tlp>[] = TLP_ORDER.map((value) => ({
    value,
    hint: TLP_HINTS[value],
}));
export const papOptions: MarkingOption<Pap>[] = PAP_ORDER.map((value) => ({
    value,
    hint: PAP_HINTS[value],
}));

export function optionsFor<K extends MarkingKind>(kind: K): MarkingOption<MarkingValues[K]>[];
export function optionsFor(kind: MarkingKind): MarkingOption[] {
    return kind === 'TLP' ? tlpOptions : papOptions;
}

export function hint(kind: MarkingKind, value: string): string {
    return optionsFor(kind).find((option) => option.value === value)?.hint ?? '';
}

export function rank(kind: MarkingKind, value: string): number {
    return optionsFor(kind).findIndex((option) => option.value === value);
}

/** True when moving from `current` to `next` makes the marking less strict. */
export function loosens(kind: MarkingKind, current: string, next: string): boolean {
    return rank(kind, next) < rank(kind, current);
}

/** The Export Ceiling hints, shorter than the picker's. */
export const CEILING_HINTS: Record<Tlp, string> = {
    CLEAR: 'Not limited',
    GREEN: 'Community',
    AMBER: 'Organisation and clients',
    'AMBER+STRICT': 'Organisation only',
    RED: 'Named recipients',
};

export function asTlp(value: unknown, fallback: Tlp): Tlp {
    return TLP_ORDER.find((tlp) => tlp === value) ?? fallback;
}

export function asPap(value: unknown, fallback: Pap): Pap {
    return PAP_ORDER.find((pap) => pap === value) ?? fallback;
}
