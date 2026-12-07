type Inherits = { readonly tlp_inherited: boolean; readonly pap_inherited: boolean };

/** Whether any row carries its own TLP or PAP; a list hides its Markings column otherwise. */
export function anyOwnMarking(rows: readonly Inherits[]): boolean {
    return rows.some((row) => !row.tlp_inherited || !row.pap_inherited);
}
