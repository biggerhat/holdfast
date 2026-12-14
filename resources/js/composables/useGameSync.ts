import { router } from '@inertiajs/vue3';
import { useEchoPublic } from '@laravel/echo-vue';
import { onBeforeUnmount, onMounted } from 'vue';

/**
 * Keep a game page current. Reverb sends only "version N exists"; the page then fetches its own view,
 * so nothing private ever travels on the shared channel. A slow poll covers a dropped connection.
 */
export function useGameSync(uuid: string, currentVersion: () => number, only: string[] = ['game', 'preview']) {
    const refresh = () => router.reload({ only: only });

    useEchoPublic<{ version: number }>(`game.${uuid}`, '.GameUpdated', (e) => {
        if (e.version > currentVersion()) refresh();
    });

    let timer: ReturnType<typeof setInterval> | undefined;
    onMounted(() => {
        timer = setInterval(() => {
            if (document.visibilityState === 'visible') refresh();
        }, 15000);
    });
    onBeforeUnmount(() => clearInterval(timer));
}
