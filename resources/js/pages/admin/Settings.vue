<script setup lang="ts">
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import PageHeader from '@/components/kit/PageHeader.vue';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Settings', href: '/settings' }] },
});

const props = defineProps<{ page: App.Data.SettingsPageData }>();

const form = useForm({
    week_start: props.page.weekStart,
    reminder_template: props.page.reminderTemplate,
    currency_label: props.page.currencyLabel,
    salary_due_day: props.page.salaryDueDay,
    milestone_payment_term_days: props.page.milestonePaymentTermDays,
    renewal_ladder: { ...props.page.renewalLadder },
    renewal_templates: JSON.parse(
        JSON.stringify(props.page.renewalTemplates),
    ) as Record<string, Record<string, string>>,
    store_target_api_month: props.page.storeTargetApiMonth,
    store_target_api_day: props.page.storeTargetApiDay,
    suspension_after_days: props.page.suspensionAfterDays,
    monitor_quiet_days: props.page.monitorQuietDays,
});

const phases: Record<string, string> = {
    before: 'Before the renewal date',
    today: 'On the renewal date',
    after: 'After the renewal date',
};

const languages: Record<string, string> = { fr: 'French', ar: 'Arabic' };

const months = Array.from({ length: 12 }, (_, index) => ({
    value: index + 1,
    label: new Intl.DateTimeFormat('en-GB', { month: 'long' }).format(
        new Date(2000, index, 1),
    ),
}));

const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);

function submit() {
    form.patch('/settings', {
        preserveScroll: true,
        // The Save button is at the bottom; the field at fault may be out of sight.
        onError: () =>
            toast.error('Settings not saved. See the message under the field.'),
    });
}
</script>

<template>
    <Head title="Settings" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <PageHeader
            title="Settings"
            description="Company-wide defaults. Changes are written to the audit log."
        />

        <form
            class="max-w-2xl space-y-5 rounded-xl border bg-card p-5"
            @submit.prevent="submit"
        >
            <div class="space-y-2">
                <Label>Week starts on</Label>
                <Select v-model="form.week_start">
                    <SelectTrigger class="max-w-48">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="(label, value) in props.page
                                .weekStartOptions"
                            :key="value"
                            :value="value"
                        >
                            {{ label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <p class="text-xs text-muted-foreground">
                    Used by the triage "This week" tab.
                </p>
                <InputError :message="form.errors.week_start" />
            </div>

            <div class="space-y-2">
                <Label for="currency-label">Currency label</Label>
                <Input
                    id="currency-label"
                    v-model="form.currency_label"
                    maxlength="10"
                />
                <InputError :message="form.errors.currency_label" />
            </div>

            <div class="space-y-2">
                <Label for="salary-due-day">Salary due day</Label>
                <Input
                    id="salary-due-day"
                    v-model.number="form.salary_due_day"
                    type="number"
                    min="1"
                    max="28"
                />
                <p class="text-xs text-muted-foreground">
                    The day of the following month each salary falls due.
                </p>
                <InputError :message="form.errors.salary_due_day" />
            </div>

            <div class="space-y-2">
                <Label for="milestone-term"
                    >Milestone payment term (days)</Label
                >
                <Input
                    id="milestone-term"
                    v-model.number="form.milestone_payment_term_days"
                    type="number"
                    min="0"
                    max="365"
                />
                <p class="text-xs text-muted-foreground">
                    How many days after delivery a milestone falls due. 0 means
                    the day it is delivered.
                </p>
                <InputError
                    :message="form.errors.milestone_payment_term_days"
                />
            </div>

            <div class="space-y-2">
                <Label for="reminder-template">WhatsApp reminder</Label>
                <textarea
                    id="reminder-template"
                    v-model="form.reminder_template"
                    rows="4"
                    class="flex min-h-24 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                />
                <p class="text-xs text-muted-foreground">
                    The payment reminder of a due. Placeholders: {client},
                    {amount}, {contract}, {date}.
                </p>
                <p
                    v-if="form.errors.reminder_template"
                    class="text-sm text-destructive"
                >
                    {{ form.errors.reminder_template }}
                </p>
            </div>

            <div class="space-y-1 border-t pt-5">
                <h2 class="text-base font-semibold">Renewals</h2>
                <p class="text-xs text-muted-foreground">
                    When a client is contacted about a renewal, and what the
                    WhatsApp message says.
                </p>
            </div>

            <div
                v-for="(label, cycle) in props.page.renewalCycles"
                :key="cycle"
                class="space-y-2"
            >
                <Label :for="`ladder-${cycle}`"
                    >{{ label }} notice ladder</Label
                >
                <Input
                    :id="`ladder-${cycle}`"
                    v-model="form.renewal_ladder[cycle]"
                    class="max-w-80 font-mono"
                />
                <p
                    v-if="errors[`renewal_ladder.${cycle}`]"
                    class="text-sm text-destructive"
                >
                    {{ errors[`renewal_ladder.${cycle}`] }}
                </p>
            </div>
            <p class="-mt-3 text-xs text-muted-foreground">
                Days around the renewal date, negative before it. A renewal is
                to contact once a step is reached and nobody has contacted the
                client since.
            </p>

            <div
                v-for="(phaseLabel, phase) in phases"
                :key="phase"
                class="space-y-2"
            >
                <p class="text-sm font-medium">{{ phaseLabel }}</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div
                        v-for="(languageLabel, language) in languages"
                        :key="language"
                        class="space-y-1"
                    >
                        <Label
                            :for="`template-${phase}-${language}`"
                            class="text-xs text-muted-foreground"
                            >{{ languageLabel }}</Label
                        >
                        <textarea
                            :id="`template-${phase}-${language}`"
                            v-model="form.renewal_templates[phase][language]"
                            rows="4"
                            :dir="language === 'ar' ? 'rtl' : 'ltr'"
                            class="flex min-h-24 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        />
                        <p
                            v-if="
                                errors[`renewal_templates.${phase}.${language}`]
                            "
                            class="text-sm text-destructive"
                        >
                            {{
                                errors[`renewal_templates.${phase}.${language}`]
                            }}
                        </p>
                    </div>
                </div>
            </div>
            <p class="-mt-3 text-xs text-muted-foreground">
                Placeholders: {client}, {services}, {amount}, {renewal_date},
                {paid_through}. The client's or contact's language picks the
                message; other languages get the French one.
            </p>

            <div class="space-y-1 border-t pt-5">
                <h2 class="text-base font-semibold">Services</h2>
            </div>

            <div class="space-y-2">
                <Label for="target-api-day"
                    >Google Play target API deadline</Label
                >
                <div class="flex gap-2">
                    <Input
                        id="target-api-day"
                        v-model.number="form.store_target_api_day"
                        type="number"
                        min="1"
                        max="31"
                        class="w-20"
                    />
                    <Select v-model="form.store_target_api_month">
                        <SelectTrigger class="w-40" aria-label="Month">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="month in months"
                                :key="month.value"
                                :value="month.value"
                            >
                                {{ month.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <p class="text-xs text-muted-foreground">
                    Every year. Changing it moves the open deadlines of every
                    Android app.
                </p>
                <p
                    v-if="form.errors.store_target_api_day"
                    class="text-sm text-destructive"
                >
                    {{ form.errors.store_target_api_day }}
                </p>
                <InputError :message="form.errors.store_target_api_month" />
            </div>

            <div class="space-y-2">
                <Label for="suspension-days"
                    >Suspension proposal after (days unpaid)</Label
                >
                <Input
                    id="suspension-days"
                    v-model.number="form.suspension_after_days"
                    type="number"
                    min="1"
                    max="365"
                    class="max-w-32"
                />
                <p class="text-xs text-muted-foreground">
                    A service shows on the unpaid list once its due is this
                    late. Nothing is suspended automatically.
                </p>
                <InputError :message="form.errors.suspension_after_days" />
            </div>

            <div class="space-y-2">
                <Label for="quiet-days">Quiet days for a new monitor</Label>
                <Input
                    id="quiet-days"
                    v-model.number="form.monitor_quiet_days"
                    type="number"
                    min="0"
                    max="60"
                    class="max-w-32"
                />
                <p class="text-xs text-muted-foreground">
                    A new monitor notifies nobody for this many days, so false
                    alarms can be fixed first.
                </p>
                <InputError :message="form.errors.monitor_quiet_days" />
            </div>

            <Button type="submit" :disabled="form.processing">
                {{ form.processing ? 'Saving…' : 'Save settings' }}
            </Button>
        </form>
    </div>
</template>
