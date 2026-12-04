<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Log in to your account',
        description: 'Type your 4-digit code, or use your email and password',
    },
});

defineProps<{
    status?: string;
    canResetPassword: boolean;
}>();

type Tab = 'code' | 'password';

const CODE_LENGTH = 4;

const tabs: { value: Tab; label: string }[] = [
    { value: 'code', label: 'Code' },
    { value: 'password', label: 'Email & password' },
];

const page = usePage();
const tab = ref<Tab>('code');
const code = ref('');

const codeIsComplete = (): boolean =>
    new RegExp(`^\\d{${CODE_LENGTH}}$`).test(code.value);

async function choose(value: Tab, clearErrors: () => void): Promise<void> {
    tab.value = value;
    code.value = '';
    clearErrors();

    await nextTick();
    document.getElementById(value === 'code' ? 'code' : 'email')?.focus();
}

/**
 * Keeps digits only, typed or pasted ("12 34" becomes 1234), and logs in as soon
 * as the fourth one is there.
 */
function onCodeInput(
    event: Event,
    processing: boolean,
    submit: () => void,
): void {
    const input = event.target as HTMLInputElement;
    const digits = input.value.replace(/\D/g, '').slice(0, CODE_LENGTH);

    // The field itself too: the form reads it before Vue renders the change.
    input.value = digits;
    code.value = digits;

    if (!processing && codeIsComplete()) {
        submit();
    }
}
</script>

<template>
    <Head title="Log in" />

    <div
        v-if="status"
        class="mb-4 text-center text-sm font-medium text-success"
    >
        {{ status }}
    </div>

    <div
        v-if="page.props.flash?.error"
        role="alert"
        class="mb-4 text-center text-sm font-medium text-destructive"
    >
        {{ page.props.flash.error }}
    </div>

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        @error="code = ''"
        v-slot="{ errors, processing, clearErrors, submit }"
        class="flex flex-col gap-6"
    >
        <div
            role="tablist"
            aria-label="Log in with"
            class="grid grid-cols-2 gap-1 rounded-lg bg-muted p-1"
        >
            <button
                v-for="option in tabs"
                :id="`login-tab-${option.value}`"
                :key="option.value"
                type="button"
                role="tab"
                :aria-selected="tab === option.value"
                :aria-controls="`login-panel-${option.value}`"
                :data-test="`login-tab-${option.value}`"
                :class="
                    cn(
                        'rounded-md px-3 py-1.5 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                        tab === option.value &&
                            'bg-background text-foreground shadow-sm',
                    )
                "
                @click="choose(option.value, clearErrors)"
            >
                {{ option.label }}
            </button>
        </div>

        <div
            v-if="tab === 'code'"
            id="login-panel-code"
            role="tabpanel"
            aria-labelledby="login-tab-code"
            class="grid gap-2"
        >
            <Label for="code">4-digit code</Label>
            <Input
                id="code"
                v-model="code"
                v-focus
                name="code"
                type="password"
                inputmode="numeric"
                :pattern="`[0-9]{${CODE_LENGTH}}`"
                title="4 digits"
                required
                autocomplete="off"
                placeholder="••••"
                class="h-14 text-center text-3xl tracking-[0.75em]"
                data-test="login-code"
                @input="onCodeInput($event, processing, submit)"
            />
            <InputError :message="errors.code ?? errors.email" />
            <p class="text-xs text-muted-foreground">
                Make your code in Settings › Security. No code yet, or forgot
                it? Use your email and password.
            </p>
        </div>

        <div
            v-else
            id="login-panel-password"
            role="tabpanel"
            aria-labelledby="login-tab-password"
            class="grid gap-6"
        >
            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    required
                    :tabindex="1"
                    autocomplete="email"
                    placeholder="email@example.com"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <div class="flex items-center justify-between">
                    <Label for="password">Password</Label>
                    <TextLink
                        v-if="canResetPassword"
                        :href="request()"
                        class="text-sm"
                        :tabindex="5"
                    >
                        Forgot your password?
                    </TextLink>
                </div>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    :tabindex="2"
                    autocomplete="current-password"
                    placeholder="Password"
                />
                <InputError :message="errors.password" />
            </div>
        </div>

        <div class="flex items-center justify-between">
            <Label for="remember" class="flex items-center space-x-3">
                <Checkbox id="remember" name="remember" :tabindex="3" />
                <span>Remember me</span>
            </Label>
        </div>

        <Button
            type="submit"
            class="w-full"
            :tabindex="4"
            :disabled="processing || (tab === 'code' && !codeIsComplete())"
            data-test="login-button"
        >
            <Spinner v-if="processing" />
            Log in
        </Button>
    </Form>
</template>
