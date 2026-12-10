import { describe, expect, it } from 'vitest';
import sprite from '../../../../public/icons.svg?raw';
import { iconIds } from './icons';

describe('iconIds', () => {
    it('names only symbols the sprite draws', () => {
        const drawn = new Set(
            [...sprite.matchAll(/<symbol id="([^"]+)"/g)].map((match) => match[1]),
        );
        expect(iconIds.filter((id) => !drawn.has(id))).toEqual([]);
    });
});
