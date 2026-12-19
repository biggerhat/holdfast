import type { LiveEvent, LiveLayout, LiveState, LiveStatus } from '@/types/live';
import { onBeforeUnmount, ref, shallowRef } from 'vue';

/** The cookie Laravel sets for CSRF, read for the one JSON post the page makes (the rest goes over the socket). */
const xsrf = () => decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '');

/**
 * A connection to a live room: sign in over HTTP for a token, open the websocket, say hello, and from then on keep the latest
 * state and what just happened. The page draws from `state` and sends intents with `send`.
 */
export function useLiveRoom(socket: { url: string | null; port: number }) {
    const status = ref<LiveStatus>('idle');
    const error = ref('');
    const seat = ref(0);
    const layout = shallowRef<LiveLayout | null>(null);
    const state = shallowRef<LiveState | null>(null);
    const rtt = ref(0);
    /** every event of the last few seconds, newest last, for the feed and the flashes */
    const feed = ref<{ at: number; event: LiveEvent }[]>([]);
    let ws: WebSocket | null = null;
    let timer: ReturnType<typeof setInterval> | undefined;

    const take = (s: LiveState) => {
        state.value = s;
        if (s.events.length) {
            const now = performance.now();
            feed.value = [...feed.value, ...s.events.map((event) => ({ at: now, event }))].slice(-40);
        }
    };

    const join = async (name: string, room: string) => {
        error.value = '';
        status.value = 'connecting';
        try {
            const res = await fetch(route('live.join'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
                body: JSON.stringify({ name, room }),
            });
            if (!res.ok) throw new Error('Could not join.');
            const { token } = (await res.json()) as { token: string };
            const url = socket.url ?? `${location.protocol === 'https:' ? 'wss' : 'ws'}://${location.hostname}:${socket.port}`;
            ws = new WebSocket(url);
            ws.onopen = () => ws?.send(JSON.stringify({ t: 'hello', token }));
            ws.onmessage = (m) => {
                const msg = JSON.parse(m.data as string);
                if (msg.t === 'welcome') {
                    seat.value = msg.seat;
                    layout.value = msg.layout;
                    take(msg);
                    status.value = 'live';
                    timer = setInterval(() => ws?.send(JSON.stringify({ t: 'ping', c: Math.round(performance.now()) })), 2000);
                } else if (msg.t === 'state') take(msg);
                else if (msg.t === 'pong') rtt.value = Math.max(0, Math.round(performance.now()) - msg.c);
                else if (msg.t === 'error') error.value = msg.text;
            };
            ws.onclose = () => {
                clearInterval(timer);
                if (status.value !== 'idle') status.value = 'closed';
            };
            ws.onerror = () => {
                error.value ||= 'Could not reach the game server.';
            };
        } catch (e) {
            error.value = e instanceof Error ? e.message : 'Could not join.';
            status.value = 'closed';
        }
    };

    const send = (intent: Record<string, unknown>) => {
        if (ws?.readyState === WebSocket.OPEN) ws.send(JSON.stringify(intent));
    };
    const leave = () => {
        status.value = 'idle';
        clearInterval(timer);
        ws?.close();
        ws = null;
        state.value = null;
        seat.value = 0;
    };
    onBeforeUnmount(leave);

    return { status, error, seat, layout, state, rtt, feed, join, send, leave };
}
