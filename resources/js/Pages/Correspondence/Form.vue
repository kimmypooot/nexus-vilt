<script setup>
import { computed, ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import ErrorSummary from '@cscro8/ui/Components/Feedback/ErrorSummary.vue';
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
import Checkbox from '@cscro8/ui/Components/Forms/Checkbox.vue';
import { useUnsavedChanges } from '@cscro8/ui/Composables/useUnsavedChanges';

const props = defineProps({ mode: String, item: Object, options: Object });
const isEdit = props.mode === 'edit';
const i = props.item ?? {};

const form = useForm({
    direction: i.direction ?? 'incoming',
    document_type_id: i.document_type_id ?? '',
    subject: i.subject ?? '',
    particulars: i.particulars ?? '',
    sender: i.sender ?? '',
    sender_mobile: i.sender_mobile ?? '',
    sender_email: i.sender_email ?? '',
    recipient: i.recipient ?? '',
    agency_id: i.agency_id ?? '',
    date_received: i.date_received ?? new Date().toISOString().slice(0, 10),
    time_received: i.time_received ?? '',
    received_by: i.received_by ?? '',
    action_officer: i.action_officer ?? '',
    date_due: i.date_due ?? '',
    status: i.status ?? 'open',
    date_released: i.date_released ?? '',
    remarks: i.remarks ?? '',
    attachment: [],
});
useUnsavedChanges(form);

const incoming = computed(() => form.direction === 'incoming');

// "Not provided": clear the field and leave it out of validation.
const noMobile = ref(false);
const noEmail = ref(false);
watch(noMobile, (v) => v && (form.sender_mobile = ''));
watch(noEmail, (v) => v && (form.sender_email = ''));

// Live control-number preview. Read-only on the server: it never advances the sequence.
const preview = ref(null);
let seq = 0;
watch(() => form.document_type_id, async (typeId) => {
    preview.value = null;
    if (isEdit || !typeId) return;
    const mine = ++seq;
    try {
        const res = await fetch(`/correspondence/next-number?document_type_id=${encodeURIComponent(typeId)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const data = res.ok ? await res.json() : null;
        if (mine === seq && data?.ok) preview.value = data.preview;
    } catch { /* leave the "issued on save" note */ }
}, { immediate: true });

const files = ref([]);
const pickFiles = (e) => {
    files.value = [...e.target.files];
    form.attachment = files.value;
};

const submit = (saveAdd = false) => {
    const opts = { forceFormData: true };
    if (isEdit) {
        // PHP reads multipart only on POST, so a file upload is spoofed as PUT.
        form.transform((d) => ({ ...d, _method: 'put' })).post(`/correspondence/${i.id}`, opts);
    } else {
        form.transform((d) => ({ ...d, save_add: saveAdd ? 1 : 0 })).post('/correspondence', opts);
    }
};
const back = isEdit ? `/correspondence/${i.id}` : '/correspondence';
const err = (k) => form.errors[k] ?? null;
const sizeOf = (b) => (b >= 1048576 ? `${(b / 1048576).toFixed(1)} MB` : `${Math.round(b / 1024)} KB`);
</script>

<template>
    <AppLayout>
        <Head :title="isEdit ? `Edit ${i.control_no}` : 'New document'" />
        <PageHeader
            :title="isEdit ? 'Edit Document' : 'Add New Document'"
            :description="isEdit ? `Update the record for ${i.control_no}.` : 'Register an incoming or outgoing document. Fields marked * are required.'"
            :breadcrumbs="[{ label: 'Documents Tracking', href: '/correspondence' }, { label: isEdit ? i.control_no : 'New document' }]"
        />

        <form class="mt-4 space-y-4" novalidate @submit.prevent="submit(false)">
            <ErrorSummary :errors="form.errors" title="This document could not be saved." />

            <Card title="Document Information">
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormGroup id="doc-direction" label="Direction" required>
                        <Select id="doc-direction" v-model="form.direction" :options="[{ value: 'incoming', label: 'Incoming' }, { value: 'outgoing', label: 'Outgoing' }]" required />
                    </FormGroup>
                    <FormGroup id="doc-type" label="Document type" helper-text="Sets the control-number series (e.g. LOR, COR).">
                        <Select id="doc-type" v-model="form.document_type_id" placeholder="— Select document type —" :options="options.documentTypes" />
                    </FormGroup>
                    <div class="sm:col-span-2">
                        <p class="text-sm font-medium">Document No.</p>
                        <Badge v-if="isEdit" tone="info" title="Control numbers never change once issued">{{ i.control_no }}</Badge>
                        <template v-else>
                            <Badge :tone="preview ? 'info' : 'neutral'">{{ preview ?? 'Auto-generated on save' }}</Badge>
                            <p v-if="preview" class="mt-1 text-xs text-text-muted">Preview of the next available number — confirmed when you save.</p>
                        </template>
                    </div>
                    <div class="sm:col-span-2">
                        <TextInput id="doc-subject" v-model="form.subject" label="Document title / subject" required :error="err('subject')" :invalid="!!err('subject')" placeholder="Short description of the communication" />
                    </div>
                    <div class="sm:col-span-2">
                        <FormGroup id="doc-particulars" label="Particulars" :error="err('particulars')">
                            <Textarea id="doc-particulars" v-model="form.particulars" :rows="3" />
                        </FormGroup>
                    </div>
                </div>
            </Card>

            <Card :title="incoming ? 'Sender Information' : 'Recipient Information'">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div v-if="incoming" class="sm:col-span-2">
                        <TextInput id="doc-sender" v-model="form.sender" label="Name of sender / signatory" required :error="err('sender')" :invalid="!!err('sender')" placeholder="Person or office that sent it" />
                    </div>
                    <template v-if="incoming">
                        <div>
                            <TextInput id="doc-sender-mobile" v-model="form.sender_mobile" type="tel" label="Mobile number" :disabled="noMobile" :error="err('sender_mobile')" :invalid="!!err('sender_mobile')" placeholder="0917 123 4567" helper-text="Philippine format — e.g. 09171234567 or +639171234567." />
                            <Checkbox id="doc-mobile-np" v-model="noMobile" label="Not provided" class="mt-1" />
                        </div>
                        <div>
                            <TextInput id="doc-sender-email" v-model="form.sender_email" type="email" label="Email address" :disabled="noEmail" :error="err('sender_email')" :invalid="!!err('sender_email')" placeholder="name@example.com" />
                            <Checkbox id="doc-email-np" v-model="noEmail" label="Not provided" class="mt-1" />
                        </div>
                    </template>
                    <div v-else class="sm:col-span-2">
                        <TextInput id="doc-recipient" v-model="form.recipient" label="Recipient" required :error="err('recipient')" :invalid="!!err('recipient')" placeholder="Person or office it is addressed to" />
                    </div>
                    <div class="sm:col-span-2">
                        <FormGroup id="doc-agency" label="Office / agency">
                            <Select id="doc-agency" v-model="form.agency_id" placeholder="— None / not applicable —" :options="options.agencies" />
                        </FormGroup>
                    </div>
                </div>
            </Card>

            <Card title="Receiving & Processing">
                <div class="grid gap-4 sm:grid-cols-2">
                    <TextInput id="doc-date-received" v-model="form.date_received" type="date" label="Date received" required :error="err('date_received')" :invalid="!!err('date_received')" />
                    <TextInput id="doc-time-received" v-model="form.time_received" type="time" label="Time received" :error="err('time_received')" />
                    <FormGroup id="doc-received-by" label="Received by" :error="err('received_by')">
                        <Select id="doc-received-by" v-model="form.received_by" placeholder="— Select action officer —" :options="options.officers" :invalid="!!err('received_by')" />
                    </FormGroup>
                    <TextInput id="doc-action-officer" v-model="form.action_officer" label="Action officer" placeholder="Assigned officer" />
                    <TextInput id="doc-date-due" v-model="form.date_due" type="date" label="Date due" helper-text="Documents past this date are flagged overdue automatically." />
                    <FormGroup id="doc-status" label="Initial status">
                        <Select id="doc-status" v-model="form.status" :options="options.statuses" />
                    </FormGroup>
                    <TextInput id="doc-date-released" v-model="form.date_released" type="date" label="Date released / completed" />
                    <div class="sm:col-span-2">
                        <FormGroup id="doc-remarks" label="Remarks">
                            <Textarea id="doc-remarks" v-model="form.remarks" :rows="2" />
                        </FormGroup>
                    </div>
                </div>
            </Card>

            <Card title="File Attachments">
                <FormGroup id="doc-files" label="Choose file(s) to upload" :error="err('attachment') ?? err('attachment.0') ?? err('attachment.1') ?? err('attachment.2')" :helper-text="`Up to 3 files per save · PDF, JPG, PNG only · 10 MB maximum each.${isEdit ? ' Existing attachments are managed on the document page.' : ''}`">
                    <input id="doc-files" type="file" multiple accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" class="form-control" @change="pickFiles" />
                </FormGroup>
                <ul class="mt-2 text-sm" aria-live="polite">
                    <li v-for="f in files" :key="f.name">{{ f.name }} ({{ sizeOf(f.size) }})</li>
                </ul>
            </Card>

            <div class="flex flex-wrap justify-end gap-2">
                <Button variant="ghost" :href="back">Cancel</Button>
                <Button v-if="!isEdit" variant="secondary" :loading="form.processing" @click="submit(true)">Save &amp; Add Another</Button>
                <Button type="submit" :loading="form.processing">{{ isEdit ? 'Save changes' : 'Save Document' }}</Button>
            </div>
        </form>
    </AppLayout>
</template>
