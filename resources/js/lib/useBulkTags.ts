import { computed, ref } from 'vue';
import { toast } from '@/components/ui/toast';
import { api } from '@/lib/api';
import { tagNameError } from '@/lib/tags';

export function useBulkTags(incident: string) {
    const tag = ref('');
    const colour = ref<App.Tags.TagColour | null>(null);
    const available = ref<App.Data.TagData[]>([]);
    const listId = `bulk-tags-${Math.random().toString(36).slice(2, 8)}`;
    const known = computed(() => available.value.some((t) => t.name === tag.value.trim()));

    api.get<App.Data.TagData[]>(`/api/incidents/${incident}/tags`)
        .then((tags) => {
            available.value = tags;
        })
        .catch(() => undefined);

    function validName(): string | null {
        const name = tag.value.trim();
        const problem = tagNameError(name);
        if (problem !== null) {
            toast(problem, 'bad');
            return null;
        }
        return name;
    }

    return { tag, colour, available, listId, known, validName };
}
