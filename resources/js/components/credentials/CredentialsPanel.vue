<script setup lang="ts">
import { ref } from 'vue';
import {
    ExternalLink,
    Eye,
    Handshake,
    KeyRound,
    Lock,
    Pencil,
    Plus,
    RefreshCw,
    ShieldX,
    Trash2,
} from '@lucide/vue';
import ChangeSecretDialog from '@/components/credentials/ChangeSecretDialog.vue';
import CredentialFormDialog from '@/components/credentials/CredentialFormDialog.vue';
import RemoveCredentialDialog from '@/components/credentials/RemoveCredentialDialog.vue';
import RevealDialog from '@/components/credentials/RevealDialog.vue';
import EmptyState from '@/components/kit/EmptyState.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDate } from '@/lib/format';

/**
 * The Credentials tab of a client or service (VLT-05). Lists what each access is, never its
 * secret. Without vault access, only how many there are (scenario 3).
 */
type Props = {
    vault: App.Data.VaultPanelData;
    clientId: number;
    /** On a service page. */
    serviceId?: number | null;
    /** The service ended: its credentials are to hand over or remove (VLT-15). */
    serviceEnded?: boolean;
};

const props = withDefaults(defineProps<Props>(), {
    serviceId: null,
    serviceEnded: false,
});

const formOpen = ref(false);
const editing = ref<App.Data.CredentialData | null>(null);
const selected = ref<App.Data.CredentialData | null>(null);
const revealOpen = ref(false);
const handover = ref(false);
const secretOpen = ref(false);
const removeOpen = ref(false);
const removeHandedOver = ref(false);
// Credentials shown to hand over in this visit: only their removal is pre-marked as a handover.
const handedOver = ref<number[]>([]);

function add() {
    editing.value = null;
    formOpen.value = true;
}

function edit(credential: App.Data.CredentialData) {
    editing.value = credential;
    formOpen.value = true;
}

function reveal(credential: App.Data.CredentialData, forHandover = false) {
    selected.value = credential;
    handover.value = forHandover;
    revealOpen.value = true;
}

function changeSecret(credential: App.Data.CredentialData) {
    selected.value = credential;
    secretOpen.value = true;
}

function revealed(credential: App.Data.CredentialData) {
    if (handover.value && !handedOver.value.includes(credential.id)) {
        handedOver.value = [...handedOver.value, credential.id];
    }
}

function remove(credential: App.Data.CredentialData) {
    selected.value = credential;
    removeHandedOver.value = handedOver.value.includes(credential.id);
    removeOpen.value = true;
}

/**
 * Only a web address becomes a link. The server refuses other schemes, but an address saved
 * before that check could still be javascript: or data:, and must not be clickable.
 */
function isWebAddress(url: string | null): url is string {
    return url !== null && /^https?:\/\//i.test(url);
}

function plural(count: number): string {
    return count === 1 ? '1 credential' : `${count} credentials`;
}
</script>

<template>
    <div class="space-y-4">
        <div
            v-if="!props.vault.configured"
            class="flex gap-2 rounded-md border border-warning-border bg-warning-soft p-3 text-sm text-warning"
        >
            <ShieldX class="mt-0.5 size-4 shrink-0" />
            <p>
                The vault is not configured on this server: secrets cannot be
                stored or revealed until the owner sets its key.
            </p>
        </div>

        <Card v-if="!props.vault.canUse">
            <CardContent
                class="flex items-center gap-2 pt-6 text-sm text-muted-foreground"
            >
                <Lock class="size-4" />
                <span v-if="props.vault.count > 0"
                    >{{ plural(props.vault.count) }} (no access)</span
                >
                <span v-else>No credentials.</span>
            </CardContent>
        </Card>

        <template v-else>
            <div
                v-if="
                    props.serviceEnded && (props.vault.credentials ?? []).length
                "
                class="flex gap-2 rounded-md border border-info-border bg-info-soft p-3 text-sm text-info"
            >
                <Handshake class="mt-0.5 size-4 shrink-0" />
                <p>
                    This service ended and Khazna still holds
                    {{ plural((props.vault.credentials ?? []).length) }} for it.
                    Hand each one over to the client through the channel agreed
                    with them, then remove it. There is no bulk export.
                </p>
            </div>

            <Card>
                <CardHeader
                    class="flex flex-row items-center justify-between space-y-0"
                >
                    <CardTitle class="flex items-center gap-2"
                        ><KeyRound class="size-4" /> Credentials</CardTitle
                    >
                    <Button
                        size="sm"
                        :disabled="!props.vault.configured"
                        @click="add"
                        ><Plus class="size-4" /> Add</Button
                    >
                </CardHeader>
                <CardContent
                    v-if="(props.vault.credentials ?? []).length"
                    class="p-0"
                >
                    <ul class="divide-y">
                        <li
                            v-for="credential in props.vault.credentials ?? []"
                            :key="credential.id"
                            class="flex flex-col gap-2 p-3 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <div class="min-w-0 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-medium">{{
                                        credential.label
                                    }}</span>
                                    <Badge variant="neutral">{{
                                        credential.kindLabel
                                    }}</Badge>
                                    <Badge
                                        v-if="credential.sensitivity === 'high'"
                                        variant="warning"
                                        >High</Badge
                                    >
                                    <Badge
                                        v-if="credential.rotationDue"
                                        variant="danger"
                                        >Change due</Badge
                                    >
                                    <Badge
                                        v-if="credential.expired"
                                        variant="danger"
                                        >Expired</Badge
                                    >
                                </div>
                                <p
                                    class="flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted-foreground"
                                >
                                    <span v-if="credential.username">{{
                                        credential.username
                                    }}</span>
                                    <a
                                        v-if="isWebAddress(credential.url)"
                                        :href="credential.url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex max-w-64 items-center gap-1 truncate underline-offset-2 hover:underline"
                                        >{{ credential.url
                                        }}<ExternalLink class="size-3 shrink-0"
                                    /></a>
                                    <span
                                        v-else-if="credential.url"
                                        class="max-w-64 truncate"
                                        >{{ credential.url }}</span
                                    >
                                    <span
                                        v-if="
                                            props.serviceId === null &&
                                            credential.serviceName
                                        "
                                        >{{ credential.serviceName }}</span
                                    >
                                    <span>{{ credential.ownerLabel }}</span>
                                    <span v-if="credential.rotatedAt"
                                        >Secret from
                                        {{
                                            formatDate(credential.rotatedAt)
                                        }}</span
                                    >
                                    <span v-if="credential.rotationDueOn"
                                        >Change by
                                        {{
                                            formatDate(credential.rotationDueOn)
                                        }}</span
                                    >
                                    <span v-if="credential.expiresOn"
                                        >Expires
                                        {{
                                            formatDate(credential.expiresOn)
                                        }}</span
                                    >
                                </p>
                            </div>
                            <div class="flex shrink-0 flex-wrap gap-1">
                                <Button
                                    v-if="props.serviceEnded"
                                    size="sm"
                                    variant="outline"
                                    :disabled="!props.vault.configured"
                                    @click="reveal(credential, true)"
                                    ><Handshake class="size-4" /> Hand
                                    over</Button
                                >
                                <Button
                                    v-else
                                    size="sm"
                                    variant="outline"
                                    :disabled="!props.vault.configured"
                                    @click="reveal(credential)"
                                    ><Eye class="size-4" /> Reveal</Button
                                >
                                <Button
                                    size="icon-sm"
                                    variant="ghost"
                                    :aria-label="`Edit ${credential.label}`"
                                    @click="edit(credential)"
                                    ><Pencil class="size-4"
                                /></Button>
                                <Button
                                    size="icon-sm"
                                    variant="ghost"
                                    :disabled="!props.vault.configured"
                                    :aria-label="`Change the secret of ${credential.label}`"
                                    title="Change secret"
                                    @click="changeSecret(credential)"
                                    ><RefreshCw class="size-4"
                                /></Button>
                                <Button
                                    size="icon-sm"
                                    variant="ghost"
                                    class="text-destructive"
                                    :aria-label="`Remove ${credential.label}`"
                                    @click="remove(credential)"
                                    ><Trash2 class="size-4"
                                /></Button>
                            </div>
                        </li>
                    </ul>
                </CardContent>
                <CardContent v-else class="p-0">
                    <EmptyState
                        title="No credentials yet"
                        description="Control panels, admin panels, SFTP accounts, transfer codes. Accounts that would affect many clients stay in the password manager: add a secure note saying where."
                    />
                </CardContent>
            </Card>
        </template>

        <CredentialFormDialog
            v-if="props.vault.canUse"
            v-model:open="formOpen"
            :client-id="props.clientId"
            :service-id="props.serviceId"
            :vault="props.vault"
            :credential="editing"
        />
        <RevealDialog
            v-if="selected"
            v-model:open="revealOpen"
            :credential="selected"
            :handover="handover"
            @revealed="selected && revealed(selected)"
        />
        <ChangeSecretDialog
            v-if="selected"
            v-model:open="secretOpen"
            :credential="selected"
        />
        <RemoveCredentialDialog
            v-if="selected"
            v-model:open="removeOpen"
            :credential="selected"
            :handed-over="removeHandedOver"
        />
    </div>
</template>
