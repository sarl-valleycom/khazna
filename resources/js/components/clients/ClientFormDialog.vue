<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import FormDialog from '@/components/kit/FormDialog.vue';
import { useClearErrorsOnEdit } from '@/composables/useClearErrorsOnEdit';
import { toCalendarDate } from '@/lib/format';

type Option = { value: string; label: string };

type Props = {
    client?: App.Data.ClientShowData | null;
    kinds: Option[];
    sources: Option[];
    languages: Option[];
    allTags: App.Data.TagData[];
    wilayas: string[];
    clientOptions: App.Data.ClientOptionData[];
    canEditLegal: boolean;
};

const props = withDefaults(defineProps<Props>(), { client: null });
const open = defineModel<boolean>('open', { default: false });

const form = useForm({
    name: '',
    kind: 'company',
    legal_name: '',
    phone: '',
    email: '',
    website: '',
    address: '',
    wilaya: '',
    city: '',
    preferred_language: 'fr',
    industry: '',
    source: '' as string,
    referred_by_client_id: '' as string,
    parent_id: '' as string,
    client_since: '',
    client_since_precision: 'day',
    nif: '',
    nis: '',
    rc: '',
    ai: '',
    rib: '',
    notes: '',
    tags: [] as string[],
});

useClearErrorsOnEdit(form);

const tagInput = ref('');
const today = toCalendarDate(new Date());
const editing = computed(() => props.client !== null);

// A number that could not be read is shown as it was typed (a valid one is shown
// formatted). The server keeps it as it is while it is sent back unchanged.
const oldPhone = computed(() => {
    const client = props.client;

    return client?.phone && client.phoneDisplay === client.phone
        ? client.phone
        : null;
});

const others = computed(() =>
    props.clientOptions.filter((option) => option.id !== props.client?.id),
);

watch(open, (value) => {
    if (!value) {
        return;
    }

    form.reset();
    form.clearErrors();
    tagInput.value = '';

    const client = props.client;

    if (!client) {
        return;
    }

    form.name = client.name;
    form.kind = client.kind;
    form.legal_name = client.legalName ?? '';
    form.phone = client.phoneDisplay ?? '';
    form.email = client.email ?? '';
    form.website = client.website ?? '';
    form.address = client.address ?? '';
    form.wilaya = client.wilaya ?? '';
    form.city = client.city ?? '';
    form.preferred_language = client.preferredLanguage;
    form.industry = client.industry ?? '';
    form.source = client.source ?? '';
    form.referred_by_client_id = client.referredBy
        ? String(client.referredBy.id)
        : '';
    form.parent_id = client.parent ? String(client.parent.id) : '';
    form.client_since = client.clientSince ?? '';
    form.client_since_precision = client.clientSincePrecision ?? 'day';
    form.nif = client.legal?.nif ?? '';
    form.nis = client.legal?.nis ?? '';
    form.rc = client.legal?.rc ?? '';
    form.ai = client.legal?.ai ?? '';
    form.rib = client.legal?.rib ?? '';
    form.notes = client.notes ?? '';
    form.tags = client.tags.map((tag) => tag.name);
});

function addTag() {
    const name = tagInput.value.trim();

    if (
        name !== '' &&
        !form.tags.some((tag) => tag.toLowerCase() === name.toLowerCase())
    ) {
        form.tags = [...form.tags, name];
    }

    tagInput.value = '';
}

function removeTag(name: string) {
    form.tags = form.tags.filter((tag) => tag !== name);
}

const legalFields = ['nif', 'nis', 'rc', 'ai', 'rib'] as const;

function submit() {
    form.transform((data) => {
        const company = data.kind === 'company';
        const payload: Record<string, unknown> = {
            ...data,
            source: data.source || null,
            // Hidden fields keep what was typed before; a hidden value is not the client's.
            referred_by_client_id:
                data.source === 'referral'
                    ? data.referred_by_client_id || null
                    : null,
            legal_name: company ? data.legal_name : null,
            parent_id: data.parent_id || null,
            client_since_precision: data.client_since
                ? data.client_since_precision
                : null,
        };

        for (const field of legalFields) {
            if (!props.canEditLegal) {
                delete payload[field];
            } else if (!company) {
                payload[field] = null;
            }
        }

        return payload;
    });

    if (props.client) {
        form.patch(`/clients/${props.client.id}`, {
            preserveScroll: true,
            onSuccess: () => (open.value = false),
        });
        return;
    }

    form.post('/clients', {
        onSuccess: () => (open.value = false),
    });
}

const selectClass =
    'flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';
</script>

<template>
    <FormDialog
        v-model:open="open"
        :title="editing ? 'Edit client' : 'New client'"
        description="Only the name is required. Fill what you know; the Data quality page lists what is missing."
        :processing="form.processing"
        :errors="form.errors"
        :inline-fields="[
            'name',
            'phone',
            'email',
            'website',
            'client_since',
            'client_since_precision',
            'referred_by_client_id',
            'parent_id',
            ...legalFields,
        ]"
        wide
        @submit="submit"
    >
        <p
            class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
        >
            Identity
        </p>
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-2">
                <Label for="client-name">Name</Label>
                <Input
                    id="client-name"
                    v-model="form.name"
                    autocomplete="off"
                />
                <InputError :message="form.errors.name" />
            </div>
            <div class="space-y-2">
                <Label for="client-kind">Kind</Label>
                <select
                    id="client-kind"
                    v-model="form.kind"
                    :class="selectClass"
                >
                    <option
                        v-for="kind in props.kinds"
                        :key="kind.value"
                        :value="kind.value"
                    >
                        {{ kind.label }}
                    </option>
                </select>
            </div>
            <div v-if="form.kind === 'company'" class="space-y-2">
                <Label for="client-legal-name">Legal name (optional)</Label>
                <Input
                    id="client-legal-name"
                    v-model="form.legal_name"
                    placeholder="SARL …"
                />
            </div>
            <div class="space-y-2">
                <Label for="client-parent">Part of a group (optional)</Label>
                <select
                    id="client-parent"
                    v-model="form.parent_id"
                    :class="selectClass"
                >
                    <option value="">None</option>
                    <option
                        v-for="option in others"
                        :key="option.id"
                        :value="String(option.id)"
                    >
                        {{ option.name }}
                    </option>
                </select>
                <InputError :message="form.errors.parent_id" />
            </div>
        </div>

        <p
            class="pt-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
        >
            How to reach them
        </p>
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-2">
                <Label for="client-phone">Main phone (optional)</Label>
                <Input
                    id="client-phone"
                    v-model="form.phone"
                    inputmode="tel"
                    placeholder="0550 12 34 56"
                />
                <p
                    v-if="oldPhone && form.phone === oldPhone"
                    class="text-xs text-amber-700 dark:text-amber-400"
                >
                    Saved before numbers were checked. It is kept as it is until
                    you change it.
                </p>
                <p v-else class="text-xs text-muted-foreground">
                    The company line, a landline or a mobile. People's own
                    numbers go in Contacts.
                </p>
                <InputError :message="form.errors.phone" />
            </div>
            <div class="space-y-2">
                <Label for="client-email">Email (optional)</Label>
                <Input id="client-email" v-model="form.email" type="email" />
                <InputError :message="form.errors.email" />
            </div>
            <div class="space-y-2">
                <Label for="client-website">Website (optional)</Label>
                <Input
                    id="client-website"
                    v-model="form.website"
                    placeholder="example.dz"
                />
                <InputError :message="form.errors.website" />
            </div>
            <div class="space-y-2">
                <Label for="client-language">Language for messages</Label>
                <select
                    id="client-language"
                    v-model="form.preferred_language"
                    :class="selectClass"
                >
                    <option
                        v-for="language in props.languages"
                        :key="language.value"
                        :value="language.value"
                    >
                        {{ language.label }}
                    </option>
                </select>
            </div>
            <div class="space-y-2">
                <Label for="client-wilaya">Wilaya (optional)</Label>
                <Input
                    id="client-wilaya"
                    v-model="form.wilaya"
                    list="client-wilayas"
                />
                <datalist id="client-wilayas">
                    <option
                        v-for="wilaya in props.wilayas"
                        :key="wilaya"
                        :value="wilaya"
                    />
                </datalist>
            </div>
            <div class="space-y-2">
                <Label for="client-city">City (optional)</Label>
                <Input id="client-city" v-model="form.city" />
            </div>
            <div class="space-y-2 sm:col-span-2">
                <Label for="client-address">Address (optional)</Label>
                <Input id="client-address" v-model="form.address" />
            </div>
        </div>

        <p
            class="pt-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
        >
            Relationship
        </p>
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-2">
                <Label for="client-since">Client since (optional)</Label>
                <!-- Native field: the year can be typed, often years back. -->
                <Input
                    id="client-since"
                    v-model="form.client_since"
                    type="date"
                    :max="today"
                />
                <InputError :message="form.errors.client_since" />
            </div>
            <div class="space-y-2">
                <Label for="client-since-precision">Known to the</Label>
                <select
                    id="client-since-precision"
                    v-model="form.client_since_precision"
                    :class="selectClass"
                    :disabled="!form.client_since"
                >
                    <option value="day">Day</option>
                    <option value="month">Month</option>
                    <option value="year">Year</option>
                </select>
                <InputError :message="form.errors.client_since_precision" />
            </div>
            <div class="space-y-2">
                <Label for="client-source"
                    >How they came to us (optional)</Label
                >
                <select
                    id="client-source"
                    v-model="form.source"
                    :class="selectClass"
                >
                    <option value="">Unknown</option>
                    <option
                        v-for="source in props.sources"
                        :key="source.value"
                        :value="source.value"
                    >
                        {{ source.label }}
                    </option>
                </select>
            </div>
            <div v-if="form.source === 'referral'" class="space-y-2">
                <Label for="client-referred-by">Referred by</Label>
                <select
                    id="client-referred-by"
                    v-model="form.referred_by_client_id"
                    :class="selectClass"
                >
                    <option value="">Someone else</option>
                    <option
                        v-for="option in others"
                        :key="option.id"
                        :value="String(option.id)"
                    >
                        {{ option.name }}
                    </option>
                </select>
                <InputError :message="form.errors.referred_by_client_id" />
            </div>
            <div class="space-y-2">
                <Label for="client-industry">Industry (optional)</Label>
                <Input id="client-industry" v-model="form.industry" />
            </div>
            <div class="space-y-2 sm:col-span-2">
                <Label for="client-tag">Tags</Label>
                <div class="flex flex-wrap items-center gap-1.5">
                    <span
                        v-for="tag in form.tags"
                        :key="tag"
                        class="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-xs"
                    >
                        {{ tag }}
                        <button
                            type="button"
                            :aria-label="`Remove tag ${tag}`"
                            @click="removeTag(tag)"
                        >
                            <X class="size-3" />
                        </button>
                    </span>
                    <Input
                        id="client-tag"
                        v-model="tagInput"
                        class="h-8 w-40"
                        list="client-all-tags"
                        placeholder="Add a tag"
                        @keydown.enter.prevent="addTag"
                        @blur="addTag"
                    />
                    <datalist id="client-all-tags">
                        <option
                            v-for="tag in props.allTags"
                            :key="tag.id"
                            :value="tag.name"
                        />
                    </datalist>
                </div>
            </div>
        </div>

        <template v-if="props.canEditLegal && form.kind === 'company'">
            <p
                class="pt-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
            >
                Legal identifiers
            </p>
            <div class="grid gap-4 sm:grid-cols-3">
                <div
                    v-for="field in legalFields"
                    :key="field"
                    class="space-y-2"
                >
                    <Label :for="`client-${field}`">{{
                        field.toUpperCase()
                    }}</Label>
                    <Input
                        :id="`client-${field}`"
                        v-model="form[field]"
                        :inputmode="field === 'rc' ? undefined : 'numeric'"
                    />
                    <InputError :message="form.errors[field]" />
                </div>
            </div>
        </template>

        <div class="space-y-2">
            <Label for="client-notes">About this client (optional)</Label>
            <textarea
                id="client-notes"
                v-model="form.notes"
                rows="3"
                class="flex min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            />
        </div>
    </FormDialog>
</template>
