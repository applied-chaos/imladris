import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, provide, watch } from 'vue';
import { apiBackfill, echoTransport } from '@/lib/echo';
import { LiveFeed, liveKey } from '@/lib/live';

/** A partial reload (`only`/`except`) refreshes some props, so the pending-changes banner must stay. */
export function isFullVisit(visit: {
    only: readonly string[];
    except: readonly string[];
}): boolean {
    return visit.only.length === 0 && visit.except.length === 0;
}

/** Called once by IncidentLayout: opens the feed for the current Incident, provides it, closes it on leave. */
export function useIncidentLive(code: () => string): LiveFeed {
    const feed = new LiveFeed(code(), echoTransport, apiBackfill);
    provide(liveKey, feed);
    let full = false;
    const offBefore = router.on('before', (event) => {
        full = isFullVisit(event.detail.visit);
    });
    const offSuccess = router.on('success', () => {
        if (full) {
            feed.acknowledge();
        }
    });

    onMounted(() => void feed.start());
    watch(code, (next) => void feed.retarget(next));
    onBeforeUnmount(() => {
        offBefore();
        offSuccess();
        feed.close();
    });
    return feed;
}
