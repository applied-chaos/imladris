<script setup lang="ts">
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Hash from '@/components/ui/Hash.vue';
import Icon from '@/components/ui/Icon.vue';
import MarkingBadge from '@/components/ui/MarkingBadge.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import * as states from '@/lib/states';
import type { ExportRow } from './rows';

/** `compact` drops the Requested by and Citations withheld columns (Timeline exports withhold no Citations); the requester moves under the format. */
defineProps<{ rows: ExportRow[]; caption: string; compact?: boolean }>();
</script>

<template>
    <DataTable :caption="caption">
        <template #head>
            <tr>
                <th scope="col">{{ compact ? 'Format' : 'Type' }}</th>
                <th v-if="!compact" scope="col">Requested by</th>
                <th scope="col">Ceiling</th>
                <th scope="col">Status</th>
                <th scope="col" class="num">Objects</th>
                <th scope="col" class="num">Left out</th>
                <th v-if="!compact" scope="col" class="num">Citations withheld</th>
                <th scope="col">SHA-256</th>
                <th scope="col" class="num">File</th>
            </tr>
        </template>
        <tr v-for="row in rows" :key="row.key">
            <td>{{ row.label }}<span class="sub"><Time :at="row.at" suffix /><template v-if="compact"> by {{ row.by }}</template><template v-if="row.sub"> · {{ row.sub }}</template></span></td>
            <td v-if="!compact"><Author :username="row.by" /></td>
            <td><MarkingBadge v-if="row.ceiling" kind="TLP" :value="row.ceiling" /><span v-else class="muted small">none</span></td>
            <td>
                <StateBadge :table="states.job" :state="row.status" />
                <span v-if="row.error" class="sub">{{ row.error }}</span>
            </td>
            <td class="num">{{ row.objects }}</td>
            <td class="num">{{ row.leftOut }}</td>
            <td v-if="!compact" class="num">{{ row.withheld }}</td>
            <td>
                <span v-if="row.sha256" class="copy"><Hash :value="row.sha256" :length="8" /><CopyButton :text="row.sha256" /></span>
                <span v-else class="muted">{{ row.status === 'failed' ? 'none' : 'pending' }}</span>
            </td>
            <td class="num">
                <a v-if="row.status === 'succeeded'" class="btn btn--sm" :href="`${row.url}/download`" download><Icon name="download" />Download<span class="sr"> {{ row.label }}</span></a>
                <Btn v-else size="sm" disabled>Download</Btn>
            </td>
        </tr>
    </DataTable>
</template>
