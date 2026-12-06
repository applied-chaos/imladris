import { describe, expect, it } from 'vitest';
import { plainExcerpt } from './text';

describe('plainExcerpt', () => {
    it('strips markdown markers and collapses whitespace', () => {
        expect(plainExcerpt('## Heading\n\n- **bold** and `code`\n- [link](https://x.test)')).toBe(
            'Heading bold and code link',
        );
    });

    it('cuts long text on a word boundary with an ellipsis', () => {
        const text = 'word '.repeat(60);
        const out = plainExcerpt(text, 20);
        expect(out.endsWith('…')).toBe(true);
        expect(out.length).toBeLessThanOrEqual(21);
        expect(out).not.toMatch(/wor…$/);
    });

    it('leaves short text alone', () => {
        expect(plainExcerpt('short')).toBe('short');
    });
});
