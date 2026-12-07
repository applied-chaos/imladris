export interface FootnoteRun {
    first: number;
    last: number;
}

/** Footnote numbers as runs of consecutive numbers, so `1, 2, 3, 7` reads `1–3, 7`. */
export function footnoteRuns(numbers: number[]): FootnoteRun[] {
    const sorted = [...new Set(numbers)].sort((a, b) => a - b);
    const runs: FootnoteRun[] = [];
    for (const n of sorted) {
        const last = runs.at(-1);
        if (last !== undefined && last.last === n - 1) {
            last.last = n;
        } else {
            runs.push({ first: n, last: n });
        }
    }
    return runs;
}
