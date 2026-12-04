/** The browser side of Reverb: one Echo connection, private channel `incident.{code}`, event `audit.recorded`. */
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { api } from './api';
import type { Backfill, Connection, LiveEntry, Transport } from './live';
import { useShared } from './shared';

interface Connectable {
    connector: {
        pusher: {
            connection: {
                state: string;
                bind(event: string, fn: (e: { current: string }) => void): void;
                unbind(event: string, fn: (e: { current: string }) => void): void;
            };
        };
    };
}

let instance: Echo<'reverb'> | null = null;

/** Null when the server shares no Reverb settings (live updates off, pages still work). */
export function echo(
    settings: App.Data.ReverbClientData | null = useShared().props.reverb,
): Echo<'reverb'> | null {
    if (instance !== null) {
        return instance;
    }
    if (settings === null) {
        return null;
    }
    const tls = settings.scheme === 'https';
    const port = settings.port;
    (window as unknown as { Pusher: typeof Pusher }).Pusher = Pusher;
    instance = new Echo({
        broadcaster: 'reverb',
        key: settings.key,
        wsHost: settings.host,
        wsPort: port,
        wssPort: port,
        forceTLS: tls,
        enabledTransports: ['ws', 'wss'],
        authEndpoint: '/broadcasting/auth',
        authorizer: (channel: { name: string }) => ({
            authorize: (
                socketId: string,
                callback: (
                    error: Error | null,
                    data: { auth: string; channel_data?: string; shared_secret?: string } | null,
                ) => void,
            ) => {
                api.post<{ auth: string; channel_data?: string; shared_secret?: string }>(
                    '/broadcasting/auth',
                    {
                        socket_id: socketId,
                        channel_name: channel.name,
                    },
                )
                    .then((data) => callback(null, data))
                    .catch((error: Error) => callback(error, null));
            },
        }),
    });
    return instance;
}

function toState(state: string): Connection {
    return state === 'connected'
        ? 'live'
        : state === 'connecting' || state === 'initialized'
          ? 'connecting'
          : 'offline';
}

/** Forget the cached client (tests only). */
export function resetEcho(): void {
    instance = null;
}

export const echoTransport: Transport = {
    subscribe(code, handlers) {
        const client = echo();
        if (client === null) {
            handlers.state('offline');
            return () => undefined;
        }
        const connection = (client as unknown as Connectable).connector.pusher.connection;
        const onState = (e: { current: string }): void => handlers.state(toState(e.current));
        connection.bind('state_change', onState);
        handlers.state(toState(connection.state));
        const channel = client.private(`incident.${code}`);
        channel.listen('.audit.recorded', (entry: LiveEntry) => handlers.entry(entry));
        return () => {
            connection.unbind('state_change', onState);
            client.leave(`incident.${code}`);
        };
    },
};

interface AuditRow {
    sequence: number;
    entity_type: string;
    action: string;
}

export const apiBackfill: Backfill = {
    async after(code, after) {
        const rows = await api.get<AuditRow[]>(
            `/api/incidents/${code}/audit?after=${after}&limit=200`,
        );
        return rows.map((r) => ({
            record_type: r.entity_type,
            code: null,
            action: r.action,
            sequence: r.sequence,
        }));
    },
    async latest(code) {
        const rows = await api.get<AuditRow[]>(`/api/incidents/${code}/audit?limit=1`);
        return rows[0]?.sequence ?? 0;
    },
    async review(code) {
        return (await api.get<App.Data.ReviewQueueData>(`/api/incidents/${code}/review`)).counts
            .all;
    },
};
