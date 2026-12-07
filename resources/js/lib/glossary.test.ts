import { describe, expect, it } from 'vitest';
import source from '../../../GLOSSARY.md?raw';
import { glossary } from './glossary';

/** Each `**Term**:` entry of GLOSSARY.md as plain text, without its `_Avoid_` line. */
function entries(): Map<string, string> {
    const text: string = source;
    const out = new Map<string, string>();
    for (const block of text.split(/\n(?=\*\*[^*\n]+\*\*:\n)/)) {
        const match = /^\*\*([^*\n]+)\*\*:\n([\s\S]*)$/.exec(block.trim());
        if (match?.[1] === undefined || match[2] === undefined) {
            continue;
        }
        const body = match[2]
            .split('\n')
            .filter(
                (line) =>
                    line.trim() !== '' && !line.startsWith('_Avoid_') && !line.startsWith('#'),
            )
            .join(' ')
            .replace(/\*\*|`/g, '')
            .trim();
        out.set(match[1], body);
    }
    return out;
}

describe('glossary', () => {
    it('reads the same as GLOSSARY.md for every term it carries', () => {
        const source = entries();
        for (const [term, text] of Object.entries(glossary)) {
            expect(source.get(term), term).toBe(text);
        }
    });
});
