/** Record codes (RL, VD and LK have no page: the server redirects them to the record they hang off). A ticket that adds a page adds its prefix here. */

const sectionOf: Record<string, string> = {
    EV: 'evidence',
    FD: 'findings',
    RL: 'observations',
    VD: 'observations',
    LK: 'observations',
    CA: 'actions',
    IN: 'indicators',
};
const observationPrefixes = [
    'HO',
    'IP',
    'DN',
    'NW',
    'SV',
    'FI',
    'UA',
    'ID',
    'TA',
    'EX',
    'SW',
    'MX',
    'XC',
    'RK',
    'UR',
    'EA',
    'EM',
    'AS',
    'NT',
    'PR',
];

export function incidentPath(incident: string, section = ''): string {
    return `/incidents/${incident}${section === '' ? '' : `/${section}`}`;
}

/** `/incidents/INC-0001/findings/FD-001` for `FD-001`; the Incident root when the code has no page. */
export function pathFor(incident: string, code: string): string {
    const prefix = /^([A-Z]+)-\d+$/.exec(code)?.[1];
    if (prefix === undefined) {
        return incidentPath(incident);
    }
    // Events have no page of their own: the Timeline search matches their code. A Clock Skew belongs to a Host
    // the code does not name, so it has no page either.
    if (prefix === 'EVT') {
        return `${incidentPath(incident, 'timeline')}?text=${code}`;
    }
    const section =
        sectionOf[prefix] ?? (observationPrefixes.includes(prefix) ? 'observations' : undefined);
    return section === undefined
        ? incidentPath(incident)
        : incidentPath(incident, `${section}/${code}`);
}
