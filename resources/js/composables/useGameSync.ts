import { router } from '@inertiajs/vue3';
import { useEchoPublic } from '@laravel/echo-vue';
import { onBeforeUnmount, onMounted } from 'vue';

/**
 * Keep a game page current. Reverb sends only "version N exists"; the page then fetches its own view,
 * so nothing private ever travels on the shared channel. A slow poll covers a dropped connection; with a `probe` prop (a page's
 * `{ version }`, cheap to build) the poll asks for that alone and fetches the rest only when the version has moved on.
 */
export function useGameSync(uuid: string, currentVersion: () => number, only: string[] = ['game', 'preview'], probe?: string) {
    const refresh = () => router.reload({ only: only });
    const check = () => {
        const onSuccess = (page: { props: Record<string, unknown> }) => {
            const seen = (page.props[probe ?? ''] as { version?: number } | undefined)?.version ?? 0;
            if (seen > currentVersion()) refresh();
        };
        router.reload({ only: [probe ?? ''], onSuccess });
    };

    useEchoPublic<{ version: number }>(`game.${uuid}`, '.GameUpdated', (e) => {
        if (e.version > currentVersion()) refresh();
    });

    let timer: ReturnType<typeof setInterval> | undefined;
    onMounted(() => {
        timer = setInterval(() => {
            if (document.visibilityState !== 'visible') return;
            if (probe) check();
            else refresh();
        }, 15000);
    });
    onBeforeUnmount(() => clearInterval(timer));
}
