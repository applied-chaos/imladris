import { beforeEach, describe, expect, it } from 'vitest';
import { recallList, rememberList } from './listMemory';

describe('listMemory', () => {
    beforeEach(() => sessionStorage.clear());

    it('returns what was remembered', () => {
        rememberList('imports', '/incidents/INC-0001/imports?status=failed', 240);
        expect(recallList('imports')).toEqual({
            url: '/incidents/INC-0001/imports?status=failed',
            scroll: 240,
        });
    });

    it('treats a missing or damaged entry as none', () => {
        expect(recallList('imports')).toBeNull();
        sessionStorage.setItem('list-memory:imports', '{"url":1}');
        expect(recallList('imports')).toBeNull();
        sessionStorage.setItem('list-memory:imports', 'nope');
        expect(recallList('imports')).toBeNull();
    });
});
