<script setup>
import { computed } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import FormGroup from '@cscro8/ui/Components/Forms/FormGroup.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import Textarea from '@cscro8/ui/Components/Forms/Textarea.vue';
import { confirm } from '@cscro8/ui/Composables/useDialog';
import { isTerminal, statusLabel, statusTone } from '../../Utils/status';

const props = defineProps({ item: Object, attachments: Array, statuses: Object, officeName: String });
const page = usePage();
const can = (code) => page.props.auth.user.permissions.includes(code);
const i = props.item;

const incoming = i.direction === 'incoming';
const party = incoming ? 'Sender' : 'Recipient';
const partyValue = (incoming ? i.sender : i.recipient) || '—';
const mobile = incoming ? (i.sender_mobile ?? '').trim() : '';
const email = incoming ? (i.sender_email ?? '').trim() : '';
const telHref = mobile ? `tel:${mobile.replace(/(?!^\+)\D/g, '')}` : '';

// Progress: milestones read only from dates already on the record.
const milestones = computed(() => {
    const m = [
        { label: 'Received', when: i.date_received + (i.time_received ? ` at ${i.time_received}` : ''), state: i.date_received ? 'done' : 'pending' },
        { label: 'Logged', when: i.created_at, by: i.created_by_name, state: 'done' },
    ];
    if (i.date_due) m.push({ label: 'Due', when: i.date_due, state: i.overdue ? 'overdue' : isTerminal(i.status) ? 'done' : 'upcoming' });
    m.push({ label: i.status === 'closed' ? 'Closed' : 'Released / completed', when: i.date_released, state: i.date_released || isTerminal(i.status) ? 'done' : 'upcoming' });
    return m;
});
const stepTone = { done: 'success', overdue: 'danger', upcoming: 'neutral', pending: 'neutral' };
const stepText = { done: 'completed', overdue: 'overdue', upcoming: 'not yet reached', pending: 'not recorded' };

// Rows of [label, value, spansRow] pairs; optional fields appear only when filled.
const printRows = [
    [['Document No.', i.control_no], ['Direction', incoming ? 'Incoming' : 'Outgoing']],
    [['Subject', i.subject, true]],
    [[party, partyValue], ['Agency / Office', i.agency_name]],
    [['Date received', i.date_received], ['Received by', i.received_by]],
    [['Status', statusLabel[i.status] ?? i.status], ['Action officer', i.action_officer]],
    [['Date due', i.date_due ? i.date_due + (i.overdue ? ' (OVERDUE)' : '') : null], ['Date released', i.date_released]],
    ...(i.particulars ? [[['Particulars', i.particulars, true]]] : []),
    ...(i.remarks ? [[['Remarks', i.remarks, true]]] : []),
];

const update = useForm({ status: i.status, action_officer: i.action_officer ?? '', date_due: i.date_due ?? '', date_released: i.date_released ?? '', remarks: i.remarks ?? '' });
const statusOptions = Object.entries(props.statuses).map(([value, label]) => ({ value, label }));

const sz = (b) => (b >= 1048576 ? `${(b / 1048576).toFixed(2)} MB` : `${(b / 1024).toFixed(1)} KB`);
const ext = (n) => n.split('.').pop().toUpperCase();

const print = () => window.print();

const destroy = async () => {
    if (await confirm({ title: 'Delete this document record?', text: 'This removes the document record from the register. An administrator can restore it.', confirmText: 'Yes, delete record', tone: 'danger' })) {
        router.delete(`/correspondence/${i.id}`);
    }
};
const removeFile = async (a) => {
    if (await confirm({ title: 'Remove this attachment?', text: 'The file is removed from this document record.', confirmText: 'Yes, remove file', tone: 'danger' })) {
        router.delete(`/correspondence/${i.id}/attachment/${a.id}`, { preserveScroll: true });
    }
};
</script>

<template>
    <AppLayout>
        <Head :title="i.control_no" />

        <div class="print:hidden">
        <Alert v-if="i.overdue" tone="danger" class="mb-4">
            This document is <strong>overdue</strong> — the due date was {{ i.date_due }} and it is still {{ statusLabel[i.status] }}.
        </Alert>

        <PageHeader :title="i.control_no" :description="i.subject" :breadcrumbs="[{ label: 'Documents Tracking', href: '/correspondence' }, { label: i.control_no }]">
            <template #actions>
                <Button v-if="can('correspondence.edit')" :href="`/correspondence/${i.id}/edit`" icon="pencil">Edit</Button>
                <Button variant="outline" icon="printer" class="print:hidden" @click="print">Print</Button>
                <Button v-if="can('correspondence.delete')" variant="danger" icon="trash" @click="destroy">Delete</Button>
            </template>
            <div class="flex flex-wrap items-center gap-2">
                <Badge :tone="statusTone[i.status] ?? 'neutral'" pill dot>{{ statusLabel[i.status] ?? i.status }}</Badge>
                <Badge v-if="i.overdue" tone="danger" pill>Overdue</Badge>
                <Badge>{{ i.document_type_name ?? 'Document' }}</Badge>
                <span class="text-sm text-text-muted">{{ incoming ? 'Incoming' : 'Outgoing' }}</span>
            </div>
        </PageHeader>

        <div class="mt-4 grid gap-4 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                <Card title="Document Information">
                    <dl class="grid gap-x-4 gap-y-2 sm:grid-cols-[10rem_1fr]">
                        <dt class="text-text-muted">Document number</dt><dd class="font-semibold">{{ i.control_no }}</dd>
                        <dt class="text-text-muted">Document type</dt><dd>{{ i.document_type_name ?? 'Document' }}</dd>
                        <dt class="text-text-muted">Direction</dt><dd>{{ incoming ? 'Incoming' : 'Outgoing' }}</dd>
                        <dt class="text-text-muted">Subject</dt><dd>{{ i.subject }}</dd>
                        <template v-if="i.particulars"><dt class="text-text-muted">Particulars</dt><dd class="whitespace-pre-line">{{ i.particulars }}</dd></template>
                        <dt class="text-text-muted">Date received</dt><dd>{{ i.date_received }}<template v-if="i.time_received"> at {{ i.time_received }}</template></dd>
                        <dt class="text-text-muted">Date created</dt><dd>{{ i.created_at ?? '—' }}</dd>
                        <dt class="text-text-muted">Created by</dt><dd>{{ i.created_by_name ?? '—' }}</dd>
                        <dt class="text-text-muted">Field office</dt><dd>{{ officeName ?? 'Unassigned' }}</dd>
                    </dl>
                </Card>

                <Card title="Attachments">
                    <EmptyState v-if="!attachments.length" compact title="No attachments yet." description="Files attached to this document will be listed here." />
                    <ul v-else class="divide-y divide-border" role="list">
                        <li v-for="a in attachments" :key="a.id" class="flex flex-wrap items-center gap-3 py-2">
                            <Icon :name="a.mime_type.includes('pdf') ? 'documentText' : 'eye'" class="h-5 w-5 text-text-muted" />
                            <div class="min-w-0 flex-1">
                                <a class="font-medium text-link hover:underline" :href="`/correspondence/${i.id}/attachment/${a.id}`" target="_blank" rel="noopener">{{ a.original_name }}</a>
                                <p class="text-xs text-text-muted">{{ ext(a.original_name) }} · {{ sz(a.file_size) }} · {{ a.uploaded_at }} · by {{ a.uploaded_by_name ?? '—' }}</p>
                            </div>
                            <div class="flex gap-2 print:hidden">
                                <Button size="sm" variant="outline" :href="`/correspondence/${i.id}/attachment/${a.id}`" external>View</Button>
                                <Button size="sm" variant="outline" :href="`/correspondence/${i.id}/attachment/${a.id}?download=1`" external>Download</Button>
                                <Button v-if="can('correspondence.edit')" size="sm" variant="ghost" @click="removeFile(a)">Delete</Button>
                            </div>
                        </li>
                    </ul>
                </Card>
            </div>

            <aside class="space-y-4" :aria-label="`Progress, ${party.toLowerCase()} and tracking`">
                <Card title="Progress">
                    <ol class="space-y-3">
                        <li v-for="m in milestones" :key="m.label" class="flex items-start gap-2">
                            <Badge :tone="stepTone[m.state]" pill>{{ m.state === 'done' ? '✓' : m.state === 'overdue' ? '!' : '○' }}</Badge>
                            <span>
                                <span class="block font-medium">{{ m.label }}<span class="sr-only"> — {{ stepText[m.state] }}</span></span>
                                <span class="text-sm text-text-muted">{{ m.when || '—' }}<template v-if="m.by"> · by {{ m.by }}</template></span>
                            </span>
                        </li>
                    </ol>
                </Card>

                <Card :title="party">
                    <dl class="grid gap-x-4 gap-y-2 sm:grid-cols-[8rem_1fr] lg:grid-cols-1">
                        <dt class="text-text-muted">{{ party }}</dt><dd class="font-semibold">{{ partyValue }}</dd>
                        <dt class="text-text-muted">Agency / Office</dt><dd>{{ i.agency_name ?? '—' }}</dd>
                        <template v-if="mobile"><dt class="text-text-muted">Contact number</dt><dd><a class="text-link hover:underline" :href="telHref"><Icon name="phone" class="inline h-4 w-4" /> {{ mobile }}</a></dd></template>
                        <template v-if="email"><dt class="text-text-muted">Email address</dt><dd><a class="text-link hover:underline" :href="`mailto:${email}`"><Icon name="envelope" class="inline h-4 w-4" /> {{ email }}</a></dd></template>
                    </dl>
                </Card>

                <Card title="Status & Tracking">
                    <dl class="grid gap-x-4 gap-y-2 sm:grid-cols-[8rem_1fr] lg:grid-cols-1">
                        <dt class="text-text-muted">Action officer</dt><dd>{{ i.action_officer || '—' }}</dd>
                        <dt class="text-text-muted">Received by</dt><dd>{{ i.received_by || '—' }}</dd>
                        <dt class="text-text-muted">Date due</dt><dd :class="{ 'font-medium text-danger-fg': i.overdue }">{{ i.date_due ?? '—' }}<template v-if="i.overdue"> · Overdue</template></dd>
                        <dt class="text-text-muted">Date released</dt><dd>{{ i.date_released ?? '—' }}</dd>
                        <template v-if="i.remarks"><dt class="text-text-muted">Remarks</dt><dd class="whitespace-pre-line">{{ i.remarks }}</dd></template>
                    </dl>
                </Card>
            </aside>
        </div>

        <Card v-if="can('correspondence.edit')" class="mt-4 print:hidden" title="Update Action">
            <form class="space-y-4" @submit.prevent="update.post(`/correspondence/${i.id}/status`, { preserveScroll: true })">
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormGroup id="corr-status-sel" label="Status" :error="update.errors.status">
                        <Select id="corr-status-sel" v-model="update.status" :options="statusOptions" />
                    </FormGroup>
                    <TextInput id="corr-officer" v-model="update.action_officer" label="Action officer" placeholder="Name of officer handling this" />
                    <TextInput id="corr-due" v-model="update.date_due" type="date" label="Date due" />
                    <!-- Release date only matters once the document is completed or closed. -->
                    <TextInput v-if="isTerminal(update.status)" id="corr-released" v-model="update.date_released" type="date" label="Date released / completed" />
                    <div class="sm:col-span-2">
                        <FormGroup id="corr-remarks" label="Remarks"><Textarea id="corr-remarks" v-model="update.remarks" :rows="2" /></FormGroup>
                    </div>
                </div>
                <div class="flex justify-end"><Button type="submit" :loading="update.processing">Update Action</Button></div>
            </form>
        </Card>
        </div>

        <!-- Printable DOCUMENT RECORD: the only thing that prints. -->
        <section class="hidden print:block" aria-label="Document record">
            <header class="mb-4 flex items-end justify-between border-b-2 border-black pb-2">
                <div><strong>CIVIL SERVICE COMMISSION</strong><br>{{ officeName ?? '' }}</div>
                <div class="text-lg font-bold">DOCUMENT RECORD</div>
            </header>
            <table class="w-full border-collapse text-sm">
                <tbody>
                    <tr v-for="row in printRows" :key="row[0][0]">
                        <template v-for="[label, value, wide] in row" :key="label">
                            <th class="border border-black bg-gray-100 p-1.5 text-left align-top">{{ label }}</th>
                            <td class="border border-black p-1.5 align-top whitespace-pre-line" :colspan="wide ? 3 : 1">{{ value || '—' }}</td>
                        </template>
                    </tr>
                </tbody>
            </table>
            <p class="mt-4 text-xs">Generated by FO Nexus · {{ new Date().toLocaleString() }}</p>
        </section>
    </AppLayout>
</template>
