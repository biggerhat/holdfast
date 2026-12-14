import type { BoardPiece, PieceOptions, SkirmishAbility } from '@/types/skirmish';
import { computed, ref, watch, type ComputedRef } from 'vue';

/** A piece the player may command: what the board draws, plus its ability and its options on their turn. */
export interface CommandPiece extends BoardPiece {
    cd: number;
    ability: SkirmishAbility | null;
    options: PieceOptions | null;
}

/**
 * Choosing and commanding pieces on the Skirmish board, shared by Skirmish and Expedition fights: pick one of your own,
 * click a cyan tile to walk, a red ring to attack, or the ability button and then a ring to aim it.
 */
export function useSkirmishControls(opts: {
    pieces: ComputedRef<CommandPiece[]>;
    you: ComputedRef<number | null>;
    myTurn: ComputedRef<boolean>;
    /** the piece already acting this turn, if any */
    acting: ComputedRef<number | null>;
    /** changes whenever the server sends a new state */
    version: ComputedRef<unknown>;
    send: (action: Record<string, string | number | null>) => void;
}) {
    const selected = ref<number | null>(null);
    const aiming = ref(false);
    watch(
        () => [opts.acting.value, opts.myTurn.value, opts.version.value],
        () => {
            selected.value = opts.myTurn.value ? opts.acting.value : null;
            aiming.value = false;
        },
        { immediate: true },
    );
    const chosen = computed(() => (selected.value === null ? null : (opts.pieces.value[selected.value] ?? null)));
    const options = computed(() => chosen.value?.options ?? null);
    const reach = computed(() => (options.value && !aiming.value ? options.value.reach : []));
    const targets = computed(() => (!options.value ? [] : aiming.value ? (options.value.ability ?? []) : options.value.attack));

    const onTile = (hex: string) => {
        if (!opts.myTurn.value) return;
        const here = opts.pieces.value.find((p) => p.hex === hex);
        if (chosen.value && targets.value.includes(hex)) {
            opts.send({ type: aiming.value ? 'ability' : 'attack', piece: chosen.value.i, target: hex });
            return;
        }
        if (chosen.value && reach.value.includes(hex)) {
            opts.send({ type: 'move', piece: chosen.value.i, to: hex });
            return;
        }
        if (here && here.seat === opts.you.value && here.options && !here.options.cannot) {
            selected.value = here.i;
            aiming.value = false;
            return;
        }
        if (opts.acting.value === null) selected.value = null;
    };
    const useAbility = () => {
        if (!chosen.value?.ability || !options.value?.ability) return;
        if (chosen.value.ability.target === 'self') opts.send({ type: 'ability', piece: chosen.value.i });
        else aiming.value = !aiming.value;
    };
    const cancel = () => {
        aiming.value = false;
        if (opts.acting.value === null) selected.value = null;
    };

    return { selected, aiming, chosen, options, reach, targets, onTile, useAbility, cancel };
}
