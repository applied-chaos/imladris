import { describe, expect, it } from 'vitest';
import { excerpt } from './text';

describe('excerpt', () => {
    it('strips markdown markers and collapses whitespace', () => {
        expect(excerpt('## Heading\n\n- **bold** and `code`\n- [link](https://x.test)')).toBe(
            'Heading bold and code link',
        );
    });

    it('cuts long text on a word boundary with an ellipsis', () => {
        const text = 'word '.repeat(60);
        const out = excerpt(text, 20);
        expect(out.endsWith('…')).toBe(true);
        expect(out.length).toBeLessThanOrEqual(21);
        expect(out).not.toMatch(/wor…$/);
    });

    it('leaves short text alone', () => {
        expect(excerpt('short')).toBe('short');
    });
});
