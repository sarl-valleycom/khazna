<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Copy, Eye, KeyRound, ShieldX } from '@lucide/vue';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { HttpError, postJson } from '@/lib/http';

/**
 * Reveals one secret (VLT-09, VLT-11). The value comes from a JSON call, never from page
 * props, so it is never in the history state. It stays on screen for 30 seconds with a copy
 * button, then it is cleared from this component's state. On opening it first asks what is
 * missing (two-factor authentication, a recent password), which logs nothing, and starts on
 * that step; then the reason when one is needed, then the reveal.
 */
type Props = {
    credential: App.Data.CredentialData;
    /** Revealed to hand it over to the client (VLT-16): the reason is set to "handover". */
    handover?: boolean;
};

type Step = 'reason' | 'password' | 'twoFactor' | 'loading' | 'shown' | 'error';

const props = withDefaults(defineProps<Props>(), { handover: false });
const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ revealed: [] }>();

const step = ref<Step>('loading');
const reason = ref('');
const reasonError = ref<string | null>(null);
const password = ref('');
const passwordError = ref<string | null>(null);
const confirming = ref(false);
const message = ref('');
const link = ref<string | null>(null);
// The secret: only here, only while shown.
const value = ref<string | null>(null);
const secondsLeft = ref(0);
let timer: ReturnType<typeof setInterval> | null = null;
// Bumped each time the dialog opens, closes or changes credential: an answer to an older
// request is dropped, so one credential's secret never shows under another's name.
let generation = 0;

const needsReason = computed(
    () => props.credential.sensitivity === 'high' || props.handover,
);

function clear() {
    value.value = null;
    password.value = '';

    if (timer !== null) {
        clearInterval(timer);
        timer = null;
    }
}

watch(
    [open, () => props.credential.id],
    ([isOpen]) => {
        generation += 1;
        clear();
        reasonError.value = null;
        passwordError.value = null;
        message.value = '';
        link.value = null;

        if (!isOpen) {
            return;
        }

        reason.value = props.handover ? 'handover' : '';
        void check();
    },
    { immediate: true },
);

onBeforeUnmount(clear);

/**
 * What stands in the way, before anything is typed. Only a real reveal goes into the
 * access log: opening the dialog without 2FA or a recent password records nothing.
 */
async function check() {
    const request = generation;
    step.value = 'loading';

    try {
        await postJson(`/credentials/${props.credential.id}/reveal`, {
            check: true,
        });
    } catch (error) {
        if (request === generation && open.value) {
            refused(error);
        }

        return;
    }

    if (request === generation && open.value) {
        await proceed();
    }
}

/** Two-factor authentication and the password are in order: the reason if one is needed, then the secret. */
async function proceed() {
    if (needsReason.value && reason.value.trim() === '') {
        step.value = 'reason';

        return;
    }

    await reveal();
}

async function reveal() {
    const request = generation;
    step.value = 'loading';
    reasonError.value = null;

    try {
        const answer = await postJson<{ value: string; showSeconds: number }>(
            `/credentials/${props.credential.id}/reveal`,
            { reason: reason.value.trim() || null },
        );

        if (request !== generation || !open.value) {
            return;
        }

        show(answer.value, answer.showSeconds);
    } catch (error) {
        if (request !== generation || !open.value) {
            return;
        }

        refused(error);
    }
}

/** Each refusal says what to do: set up 2FA, confirm the password, or give a reason. */
function refused(error: unknown) {
    if (!(error instanceof HttpError)) {
        step.value = 'error';
        message.value = 'Something went wrong. Please try again.';

        return;
    }

    const code = error.data.code;

    if (error.status === 423 || code === 'password') {
        step.value = 'password';
    } else if (code === 'two_factor') {
        step.value = 'twoFactor';
        message.value = error.message;
        link.value =
            typeof error.data.link === 'string'
                ? error.data.link
                : '/settings/security';
    } else if (error.status === 422 || code === 'reason') {
        step.value = 'reason';
        reasonError.value = error.message;
    } else {
        step.value = 'error';
        message.value = error.message;
    }
}

function show(secret: string, seconds: number) {
    // Never two countdowns: an old one would keep closing the dialog.
    clear();
    value.value = secret;
    secondsLeft.value = seconds;
    step.value = 'shown';
    emit('revealed');
    timer = setInterval(() => {
        secondsLeft.value -= 1;

        if (secondsLeft.value <= 0) {
            hide();
        }
    }, 1000);
}

function hide() {
    clear();
    open.value = false;
}

async function confirmPassword() {
    if (password.value === '' || confirming.value) {
        return;
    }

    const request = generation;
    confirming.value = true;
    passwordError.value = null;

    try {
        await postJson('/user/confirm-password', { password: password.value });
        password.value = '';

        if (request === generation && open.value) {
            await proceed();
        }
    } catch (error) {
        if (request !== generation) {
            return;
        }

        passwordError.value =
            error instanceof HttpError
                ? error.message
                : 'Something went wrong. Please try again.';
    } finally {
        confirming.value = false;
    }
}

function submitReason() {
    if (reason.value.trim() === '') {
        reasonError.value = 'Say why you need this secret.';

        return;
    }

    void reveal();
}

async function copy() {
    if (value.value === null) {
        return;
    }

    try {
        await navigator.clipboard.writeText(value.value);
        toast.success('Copied. Paste it where it is needed, then clear it.');
    } catch {
        toast.error('Could not copy: select the text and copy it instead.');
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2">
                    <KeyRound class="size-4" />
                    {{ props.credential.label }}
                </DialogTitle>
                <DialogDescription>
                    {{ props.credential.kindLabel }}
                    <template v-if="props.credential.username">
                        · {{ props.credential.username }}</template
                    >
                    <template v-if="props.handover">
                        · to hand over to the client</template
                    >
                </DialogDescription>
            </DialogHeader>

            <form
                v-if="step === 'reason'"
                class="space-y-2"
                @submit.prevent="submitReason"
            >
                <Label for="reveal-reason">Why do you need it?</Label>
                <textarea
                    id="reveal-reason"
                    v-model="reason"
                    rows="2"
                    maxlength="500"
                    class="flex min-h-16 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    placeholder="For example: fixing the contact form for the client"
                />
                <p class="text-xs text-muted-foreground">
                    This credential is marked high sensitivity: the reason goes
                    into the vault access log.
                </p>
                <InputError :message="reasonError ?? undefined" />
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                        >Cancel</Button
                    >
                    <Button type="submit"><Eye class="size-4" /> Reveal</Button>
                </DialogFooter>
            </form>

            <form
                v-else-if="step === 'password'"
                class="space-y-2"
                @submit.prevent="confirmPassword"
            >
                <Label for="reveal-password">Confirm your password</Label>
                <PasswordInput
                    id="reveal-password"
                    v-model="password"
                    autocomplete="current-password"
                    autofocus
                />
                <p class="text-xs text-muted-foreground">
                    Revealing a secret needs your password from the last 15
                    minutes.
                </p>
                <InputError :message="passwordError ?? undefined" />
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        :disabled="password === '' || confirming"
                    >
                        {{ confirming ? 'Checking…' : 'Confirm and reveal' }}
                    </Button>
                </DialogFooter>
            </form>

            <div v-else-if="step === 'twoFactor'" class="space-y-3">
                <div
                    class="flex gap-2 rounded-md border border-warning-border bg-warning-soft p-3 text-sm text-warning"
                >
                    <ShieldX class="mt-0.5 size-4 shrink-0" />
                    <p>{{ message }}</p>
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                        >Close</Button
                    >
                    <Button as-child>
                        <a :href="link ?? '/settings/security'"
                            >Set up two-factor authentication</a
                        >
                    </Button>
                </DialogFooter>
            </div>

            <div
                v-else-if="step === 'shown' && value !== null"
                class="space-y-3"
            >
                <pre
                    class="max-h-64 overflow-auto rounded-md border bg-muted p-3 font-mono text-sm break-all whitespace-pre-wrap select-all"
                    data-testid="revealed-secret"
                    >{{ value }}</pre>
                <p class="text-xs text-muted-foreground" aria-live="polite">
                    Hidden in {{ secondsLeft }} s. This reveal is in the vault
                    access log.
                </p>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="hide"
                        >Hide now</Button
                    >
                    <Button type="button" @click="copy"
                        ><Copy class="size-4" /> Copy</Button
                    >
                </DialogFooter>
            </div>

            <div v-else-if="step === 'error'" class="space-y-3">
                <p class="text-sm text-destructive">{{ message }}</p>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                        >Close</Button
                    >
                </DialogFooter>
            </div>

            <p v-else class="py-4 text-sm text-muted-foreground">Checking…</p>
        </DialogContent>
    </Dialog>
</template>
