import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import HealthSummary from './HealthSummary.vue';

const report = (valkey: App.Health.CheckStatus): App.Data.HealthReport => ({
    status: valkey,
    checks: { database: 'ok', valkey, queue: valkey },
});

describe('HealthSummary', () => {
    it('says everything is reachable when all checks pass', () => {
        const wrapper = mount(HealthSummary, { props: { report: report('ok') } });
        expect(wrapper.get('[data-testid=health]').text()).toBe('All dependencies reachable');
    });

    it('names each failing check', () => {
        const wrapper = mount(HealthSummary, { props: { report: report('failing') } });
        expect(wrapper.get('[data-testid=health]').text()).toBe('Failing: valkey, queue');
    });
});
