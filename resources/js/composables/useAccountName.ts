import type { SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/** The signed-in player's account name, or null for a guest (who is asked for one). */
export function useAccountName() {
    const page = usePage<SharedData>();
    const account = computed(() => page.props.auth?.user?.name ?? null);
    /** can a game start under this typed name? (a signed-in player always can) */
    const named = (typed: string) => account.value !== null || typed.trim() !== '';

    return { account, named };
}
