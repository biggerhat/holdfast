<script setup lang="ts">
import { useAccountName } from '@/composables/useAccountName';

/**
 * The name a player takes to a game: a signed-in player plays under their account name (shown, not asked), a guest is asked.
 * `v-model` holds the guest's typed name; the server uses the account name whenever there is one.
 */
const model = defineModel<string>({ required: true });
defineProps<{
    label?: string;
    placeholder?: string;
    inputClass?: string;
    testid?: string;
    error?: string;
    autofocus?: boolean;
    maxlength?: number;
}>();
const { account } = useAccountName();
</script>

<template>
    <p v-if="account" class="text-sm text-slate-300" data-testid="player-name-account">
        Playing as <span class="font-semibold text-slate-100">{{ account }}</span>
    </p>
    <label v-else class="block text-sm text-slate-300">
        <span class="mb-1 block">{{ label ?? 'Your name' }}</span>
        <input
            v-model="model"
            type="text"
            :maxlength="maxlength ?? 40"
            :placeholder="placeholder"
            :autofocus="autofocus"
            :class="inputClass ?? 'mt-1 w-full rounded-md border border-slate-700 bg-slate-950 px-3 py-2'"
            :data-testid="testid"
        />
        <span v-if="error" class="text-rose-300">{{ error }}</span>
    </label>
</template>
