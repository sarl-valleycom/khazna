<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type Props = {
    title: string;
    description?: string;
    submitLabel?: string;
    cancelLabel?: string;
    processing?: boolean;
    errors?: Record<string, string>;
    /** Fields whose error the form shows next to the field itself, so it is not repeated below. */
    inlineFields?: string[];
    submitDisabled?: boolean;
    wide?: boolean;
};

const props = withDefaults(defineProps<Props>(), {
    description: undefined,
    submitLabel: 'Save',
    cancelLabel: 'Cancel',
    processing: false,
    errors: () => ({}),
    inlineFields: () => [],
    submitDisabled: false,
    wide: false,
});

const open = defineModel<boolean>('open', { default: false });
const emits = defineEmits<{ submit: [] }>();

// A message about what the user has since changed is stale: hide it on the first edit
// and show errors again when a new response brings them back.
const edited = ref(false);

watch(
    () => props.errors,
    () => (edited.value = false),
    { deep: true },
);
watch(
    () => props.processing,
    (processing) => {
        if (processing) {
            edited.value = false;
        }
    },
);

const messages = computed(() =>
    edited.value
        ? []
        : Object.entries(props.errors).filter(
              ([field]) => !props.inlineFields.includes(field),
          ),
);

function onSubmit() {
    if (props.processing || props.submitDisabled) {
        return;
    }

    emits('submit');
}
</script>

<template>
    <Dialog v-model:open="open">
        <!--
            Never taller than the screen. The title stays at the top and the buttons at the
            bottom; only the fields in between scroll, so Save is always in sight.
        -->
        <DialogContent
            class="flex max-h-[calc(100dvh-2rem)] flex-col gap-0 overflow-hidden p-0"
            :class="wide ? 'sm:max-w-2xl' : 'sm:max-w-lg'"
        >
            <form
                class="flex min-h-0 flex-1 flex-col"
                @submit.prevent="onSubmit"
                @input="edited = true"
                @change="edited = true"
            >
                <DialogHeader class="shrink-0 px-6 pt-6 pr-12 pb-4">
                    <DialogTitle>{{ title }}</DialogTitle>
                    <DialogDescription v-if="description">
                        {{ description }}
                    </DialogDescription>
                </DialogHeader>

                <div class="min-h-0 flex-1 space-y-4 overflow-y-auto px-6 pb-4">
                    <slot />

                    <p
                        v-for="[field, message] in messages"
                        :key="field"
                        class="text-sm text-destructive"
                    >
                        {{ message }}
                    </p>
                </div>

                <DialogFooter class="shrink-0 border-t px-6 py-4">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="processing"
                        @click="open = false"
                    >
                        {{ cancelLabel }}
                    </Button>
                    <Button
                        type="submit"
                        :disabled="processing || submitDisabled"
                    >
                        {{ processing ? 'Working…' : submitLabel }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
