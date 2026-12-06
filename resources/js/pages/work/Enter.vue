<script setup lang="ts">
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

// Codes are 4 digits. Ones made before are 6 and still work until the owner
// makes a new one, so Continue waits for a whole code of either length.
const CODE_LENGTHS = [4, 6];

const form = useForm({ code: '' });

const ready = computed(() =>
    CODE_LENGTHS.includes(form.code.replace(/\D/g, '').length),
);

function submit() {
    form.post('/work/enter', {
        onFinish: () => form.reset('code'),
    });
}
</script>

<template>
    <Head title="Check in" />

    <div class="flex min-h-[70svh] items-center justify-center">
        <Card class="w-full max-w-sm">
            <CardHeader>
                <CardTitle class="text-center text-xl">
                    Enter your code
                </CardTitle>
                <p class="text-center text-sm text-muted-foreground">
                    The 4-digit code the owner gave you (or your old 6-digit
                    one).
                </p>
            </CardHeader>
            <CardContent>
                <form class="space-y-4" @submit.prevent="submit">
                    <div class="space-y-2">
                        <Label for="code" class="sr-only">Code</Label>
                        <Input
                            id="code"
                            v-model="form.code"
                            v-focus
                            type="password"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            maxlength="12"
                            placeholder="----"
                            class="h-14 text-center text-2xl tracking-[0.5em]"
                        />
                        <InputError :message="form.errors.code" />
                    </div>
                    <Button
                        type="submit"
                        class="h-12 w-full text-base"
                        :disabled="form.processing || !ready"
                    >
                        Continue
                    </Button>
                </form>
            </CardContent>
        </Card>
    </div>
</template>
