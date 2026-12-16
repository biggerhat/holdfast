import type { CardDef } from '@/types/game';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/** Every card by id: sent once with the page (an Inertia once-prop), not with each game update. */
export function useCards() {
    const page = usePage<{ cards?: Record<string, CardDef> }>();
    return computed(() => page.props.cards ?? {});
}
