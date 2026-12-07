import { type ComputedRef, computed, type Ref, ref } from 'vue';
import { api } from '@/lib/api';
import type { FilterField } from './suggest';

const cache = new Map<string, Promise<FilterField[]>>();

/** Drops cached field lists (tests; a new Tag or member shows on the next page load anyway). */
export function forgetFilterFields(): void {
    cache.clear();
}

function fetchFields(incident: string, list: App.Filters.FilterList): Promise<FilterField[]> {
    const key = `${incident}:${list}`;
    let pending = cache.get(key);
    if (pending === undefined) {
        pending = api
            .get<App.Data.FilterFieldsData>(
                `/api/incidents/${incident}/filters/fields?list=${list}`,
            )
            .then((data) => data.fields)
            .catch((error: unknown) => {
                cache.delete(key);
                throw error;
            });
        cache.set(key, pending);
    }
    return pending;
}

/** The list's fields from its server registry, fetched on the first `load()`; `extra` adds values the page already knows. */
export function useFilterFields(
    incident: () => string,
    list: () => App.Filters.FilterList,
    extra: () => Record<string, readonly string[]> | undefined,
): { fields: ComputedRef<FilterField[]>; failed: Ref<boolean>; load: () => Promise<void> } {
    const loaded = ref<FilterField[]>([]);
    const failed = ref(false);
    const fields = computed(() => {
        const more = extra() ?? {};
        return loaded.value.map((f) => {
            const add = (more[f.name] ?? []).filter((v) => !f.values.includes(v));
            return add.length === 0 ? f : { ...f, values: [...add, ...f.values] };
        });
    });

    async function load(): Promise<void> {
        try {
            loaded.value = await fetchFields(incident(), list());
            failed.value = false;
        } catch {
            failed.value = true;
        }
    }

    return { fields, failed, load };
}
