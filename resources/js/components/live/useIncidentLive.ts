import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, provide, watch } from 'vue';
import { apiBackfill, echoTransport } from '@/lib/echo';
import { LiveFeed, liveKey } from '@/lib/live';

/** Called once by IncidentLayout: opens the feed for the current Incident, provides it, closes it on leave. */
export function useIncidentLive(code: () => string): LiveFeed {
    const feed = new LiveFeed(code(), echoTransport, apiBackfill);
    provide(liveKey, feed);
    const off = router.on('success', () => feed.acknowledge());

    onMounted(() => void feed.start());
    watch(code, (next) => void feed.retarget(next));
    onBeforeUnmount(() => {
        off();
        feed.close();
    });
    return feed;
}
