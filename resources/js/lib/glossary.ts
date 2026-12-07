/** GLOSSARY.md definitions as plain text; `glossary.test.ts` fails when a copy drifts from the file. */
export const glossary = {
    Stance: 'Whether a Citation supports or refutes the claim it is attached to.',
    Supported:
        'A Finding is Supported when every chain of its citations ends in Evidence, with no cycle and no unsupported or rejected link along the way.',
    TLP: 'A Traffic Light Protocol 2.0 marking (CLEAR, GREEN, AMBER, AMBER+STRICT, RED) stating with whom information may be shared outside imladris. It governs export, not access within an Incident; that is Restricted Evidence.',
    PAP: 'A Permissible Actions Protocol marking (CLEAR, GREEN, AMBER, RED) stating what may be done with information, such as whether an Observation may be sent to a third party during Enrichment.',
    'Export Ceiling':
        'The highest TLP an export may contain; records marked above it are left out, and the export says how many.',
    'Review State':
        'Whether a claim made by an Author has been checked: proposed, accepted or rejected. Claims made by an agent start proposed; claims made by a human start accepted. Every record an agent creates is a claim, Observations and Clock Skews included. A person can accept an Observation or Clock Skew without a Citation; the other claims need to be Supported.',
} as const;

export type GlossaryTerm = keyof typeof glossary;
