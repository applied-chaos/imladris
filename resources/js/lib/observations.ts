import type { Tone } from '@/components/ui/Badge.vue';
import { formatUtc } from '@/lib/format';

export const methodLabels: Record<App.Observations.ExtractionMethod, string> = {
    parser: 'Parser',
    manual: 'Typed up',
    model: 'Model',
};

export const methodTones: Record<App.Observations.ExtractionMethod, Tone> = {
    parser: 'plain',
    manual: 'plain',
    model: 'info',
};

/** What to call an Observation in a list: the summary, else its OCSF class, else its kind. */
export function observationTitle(observation: App.Data.ObservationData): string {
    if (observation.purged) {
        return 'Content purged by an Administrator';
    }
    if (observation.content_withheld) {
        return 'Content withheld: it cites Restricted Evidence you may not read';
    }
    return observation.summary ?? observation.class_name ?? observation.kind;
}

/** The time to show for an Observation: its interval after any Clock-skew Correction, never filled in when unknown. */
export function occurredText(time: App.Data.ObservationTimeData): string {
    const earliest = time.effective_earliest;
    const latest = time.effective_latest;
    if (earliest === null && latest === null) {
        return 'Time unknown';
    }
    if (earliest === latest && earliest !== null) {
        return formatUtc(earliest);
    }
    return `${earliest === null ? '…' : formatUtc(earliest)} to ${latest === null ? '…' : formatUtc(latest)}`;
}

/** The Evidence page for a citation, opened on the cited range. */
export function citationHref(incident: string, citation: App.Data.ObservationCitationData): string {
    return `/incidents/${incident}/evidence/${citation.evidence_reference}?range=${encodeURIComponent(citation.reference)}`;
}

/** What a Clock-skew Correction did to a time, for a marker's title; null when the time is as stored. */
export function skewText(time: App.Data.ObservationTimeData): string | null {
    const { skew } = time;
    if (skew === null) {
        return null;
    }
    const minutes = Math.abs(skew.offset_seconds) / 60;
    const direction = skew.offset_seconds < 0 ? 'earlier' : 'later';
    const partly = skew.partial ? ' at one end only' : '';
    return `Skew corrected by ${minutes} min ${direction}${partly} (${skew.source}): ${skew.rationale}`;
}

/** The badge text for a skew marker: a time corrected at only one end says so. */
export function skewLabel(skew: App.Data.SkewMarkerData): string {
    return skew.partial ? 'Partly corrected' : 'Skew corrected';
}
