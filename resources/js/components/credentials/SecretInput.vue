<script setup lang="ts">
import { WandSparkles } from '@lucide/vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { generatePassword } from '@/lib/password';

/**
 * A secret being typed (VLT-06, VLT-08): write-only, never prefilled. One line with a
 * generator for a password, a key or code; several lines for keys, codes and notes.
 */
type Props = {
    id: string;
    multiline?: boolean;
};

const props = withDefaults(defineProps<Props>(), { multiline: false });
const model = defineModel<string>({ default: '' });

function generate() {
    model.value = generatePassword(20);
}
</script>

<template>
    <textarea
        v-if="props.multiline"
        :id="props.id"
        v-model="model"
        rows="5"
        autocomplete="off"
        spellcheck="false"
        class="flex min-h-28 w-full rounded-md border border-input bg-transparent px-3 py-2 font-mono text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
    />
    <div v-else class="flex gap-2">
        <PasswordInput
            :id="props.id"
            v-model="model"
            class="font-mono"
            autocomplete="new-password"
            spellcheck="false"
        />
        <Button
            type="button"
            variant="outline"
            class="shrink-0"
            title="Generate a random 20-character password"
            @click="generate"
        >
            <WandSparkles class="size-4" /> Generate
        </Button>
    </div>
</template>
