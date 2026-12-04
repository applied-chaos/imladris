/** Record codes and where their pages live. A ticket that adds a page adds its prefix here. */

const sectionOf: Record<string, string> = {
    EV: 'evidence',
    FD: 'findings',
    EVT: 'timeline',
    CS: 'timeline',
    RL: 'observations',
    VD: 'observations',
    LK: 'observations',
};
const observationPrefixes = ['HO', 'IP', 'DN', 'NW', 'SV', 'FI', 'UA', 'ID', 'TA', 'EX'];

export function incidentPath(incident: string, section = ''): string {
    return `/incidents/${incident}${section === '' ? '' : `/${section}`}`;
}

/** `/incidents/INC-0001/findings/FD-001` for `FD-001`; the code itself when the prefix is unknown. */
export function pathFor(incident: string, code: string): string {
    const prefix = /^([A-Z]+)-\d+$/.exec(code)?.[1];
    if (prefix === undefined) {
        return incidentPath(incident);
    }
    const section =
        sectionOf[prefix] ?? (observationPrefixes.includes(prefix) ? 'observations' : undefined);
    return section === undefined
        ? incidentPath(incident)
        : incidentPath(incident, `${section}/${code}`);
}
