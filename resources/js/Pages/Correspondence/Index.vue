<script setup>
import { computed, reactive, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import PageHeader from '@cscro8/ui/Components/UI/PageHeader.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import Badge from '@cscro8/ui/Components/UI/Badge.vue';
import StatTile from '@cscro8/ui/Components/UI/StatTile.vue';
import Table from '@cscro8/ui/Components/UI/Table.vue';
import EmptyState from '@cscro8/ui/Components/UI/EmptyState.vue';
import Pagination from '@cscro8/ui/Components/UI/Pagination.vue';
import Alert from '@cscro8/ui/Components/Feedback/Alert.vue';
import Icon from '@cscro8/ui/Components/UI/Icon.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import Select from '@cscro8/ui/Components/Forms/Select.vue';
import Checkbox from '@cscro8/ui/Components/Forms/Checkbox.vue';
import { statusLabel, statusTone } from '../../Utils/status';

const props = defineProps({
    documents: Object,
    filters: Object,
    counters: Object,
    offices: Object,
    noOffice: Boolean,
    canFile: Boolean,
    options: Object,
});

const page = usePage();
const can = (code) => page.props.auth.user.permissions.includes(code);
const canAdd = computed(() => can('correspondence.add') && props.canFile);

const f = reactive({ ...props.filters });
const filterKeys = ['q', 'direction', 'document_type_id', 'status', 'agency_id', 'overdue', 'office'];
const activeCount = computed(() => filterKeys.filter((k) => f[k]).length);
const officeOptions = computed(() => Object.entries(props.offices).map(([value, label]) => ({ value, label })));

// Live search: refetch only what the filters change, replacing the history entry.
let timer;
const apply = (delay = 0) => {
    clearTimeout(timer);
    timer = setTimeout(() => {
        const query = Object.fromEntries(Object.entries({ ...f }).filter(([, v]) => v !== '' && v !== null && v !== false));
        router.get('/correspondence', query, { preserveState: true, preserveScroll: true, replace: true, only: ['documents', 'filters'] });
    }, delay);
};
watch(() => f.q, () => apply(300));
watch(() => [f.direction, f.document_type_id, f.status, f.agency_id, f.overdue, f.office], () => apply());

const clear = () => { filterKeys.forEach((k) => (f[k] = '')); };

// Header links keep every filter and flip the direction of the column they sort by.
const sortHref = (key) => {
    const dir = f.sort === key && f.dir !== 'asc' ? 'asc' : 'desc';
    const query = new URLSearchParams(Object.entries({ ...f, sort: key, dir }).filter(([, v]) => v !== '' && v !== false));
    return `/correspondence?${query}`;
};
const ariaSort = (key) => (f.sort === key ? (f.dir === 'asc' ? 'ascending' : 'descending') : 'none');
const tileHref = (q) => `/correspondence?${new URLSearchParams({ ...q, ...(f.office ? { office: f.office } : {}) })}`;
</script>

<template>
    <AppLayout>
        <Head title="Documents Tracking" />
        <PageHeader title="Documents Tracking" description="Track incoming and outgoing correspondence, legal opinions, eligibility documents, and other official records.">
            <template v-if="canAdd" #actions>
                <Button href="/correspondence/create" icon="plus">New Document</Button>
            </template>
        </PageHeader>

        <EmptyState
            v-if="noOffice"
            title="No field office is set on your account."
            description="Documents Tracking is kept per field office, so there is nothing to show for an account that belongs to none. An administrator can set your field office under Administration → Users, or grant you access to every office."
        />

        <template v-else>
            <ul class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-4" role="list">
                <li><Link :href="tileHref({})" :aria-label="`${counters.total} total documents — view all`"><StatTile label="Total Documents" :value="counters.total" icon="documentText" /></Link></li>
                <li><Link :href="tileHref({ status: 'open' })" :aria-label="`${counters.open} open documents — view list`"><StatTile label="Open" :value="counters.open" icon="clock" tone="warning" /></Link></li>
                <li><Link :href="tileHref({ overdue: 1 })" :aria-label="`${counters.overdue} overdue documents — view list`"><StatTile label="Overdue" :value="counters.overdue" icon="exclamation" tone="warning" /></Link></li>
                <li><Link :href="tileHref({ status: 'completed' })" :aria-label="`${counters.completed} completed documents — view list`"><StatTile label="Completed" :value="counters.completed" icon="checkCircle" tone="success" /></Link></li>
            </ul>

            <Alert v-if="counters.overdue" tone="danger" class="mt-4">
                <strong>{{ counters.overdue }} overdue</strong> {{ counters.overdue === 1 ? 'record' : 'records' }} — past the due date and not yet completed or closed.
                <Link :href="tileHref({ overdue: 1 })" class="font-medium underline">View overdue →</Link>
            </Alert>

            <Card class="mt-4" title="Search & Filters" :description="activeCount ? `${activeCount} active` : null">
                <form class="space-y-3" role="search" @submit.prevent="apply()">
                    <TextInput id="corr-q" v-model="f.q" type="search" label="Search" autocomplete="off" placeholder="Search Control No., Subject, Sender, Recipient…" />
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label class="mb-1 block text-sm font-medium" for="corr-f-direction">Direction</label>
                            <Select id="corr-f-direction" v-model="f.direction" placeholder="All Directions" :options="[{ value: 'incoming', label: 'Incoming' }, { value: 'outgoing', label: 'Outgoing' }]" />
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium" for="corr-f-type">Document Type</label>
                            <Select id="corr-f-type" v-model="f.document_type_id" placeholder="All Types" :options="options.documentTypes" />
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium" for="corr-f-status">Status</label>
                            <Select id="corr-f-status" v-model="f.status" placeholder="All Statuses" :options="options.statuses" />
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium" for="corr-f-agency">Agency</label>
                            <Select id="corr-f-agency" v-model="f.agency_id" placeholder="All Agencies" :options="options.agencies" />
                        </div>
                        <div v-if="officeOptions.length > 1">
                            <label class="mb-1 block text-sm font-medium" for="corr-f-office">Field Office</label>
                            <Select id="corr-f-office" v-model="f.office" placeholder="All Field Offices" :options="officeOptions" />
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <Checkbox id="corr-overdue" :model-value="!!f.overdue" @update:model-value="f.overdue = $event ? '1' : ''" label="Show overdue documents only" />
                        <Button v-if="activeCount" variant="ghost" size="sm" @click="clear">Clear filters</Button>
                    </div>
                </form>
            </Card>

            <Card class="mt-4" title="Documents List" :description="`Showing ${documents.total} document${documents.total === 1 ? '' : 's'}`" aria-live="polite">
                <EmptyState
                    v-if="!documents.data.length"
                    icon="documentText"
                    :title="activeCount ? 'No documents match these filters.' : 'No documents recorded yet.'"
                    :description="activeCount ? 'Try clearing the search term, or choosing a different status or agency.' : 'Documents you log will appear here.'"
                />
                <template v-else>
                    <Table sticky>
                        <caption class="sr-only">Documents, sortable by column.</caption>
                        <thead>
                            <tr>
                                <th :aria-sort="ariaSort('control')"><Link :href="sortHref('control')" preserve-scroll>Control No.</Link></th>
                                <th>Type</th>
                                <th>Direction</th>
                                <th :aria-sort="ariaSort('received')"><Link :href="sortHref('received')" preserve-scroll>Received</Link></th>
                                <th>Subject</th>
                                <th>From / To</th>
                                <th :aria-sort="ariaSort('due')"><Link :href="sortHref('due')" preserve-scroll>Due</Link></th>
                                <th :aria-sort="ariaSort('status')"><Link :href="sortHref('status')" preserve-scroll>Status</Link></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="d in documents.data" :key="d.id">
                                <td><Link :href="`/correspondence/${d.id}`" class="font-medium text-link hover:underline">{{ d.control_no }}</Link></td>
                                <td>{{ d.document_type_name ?? '—' }}</td>
                                <td class="whitespace-nowrap"><Icon :name="d.direction === 'incoming' ? 'arrowLeft' : 'arrowRight'" class="inline h-4 w-4" /> {{ d.direction === 'incoming' ? 'Incoming' : 'Outgoing' }}</td>
                                <td class="whitespace-nowrap">{{ d.date_received }}</td>
                                <td>{{ d.subject }}</td>
                                <td>{{ d.party }}<template v-if="d.agency_name"> · {{ d.agency_name }}</template></td>
                                <td class="whitespace-nowrap" :class="{ 'font-medium text-danger-fg': d.overdue }">{{ d.date_due ?? '—' }}</td>
                                <td class="space-x-1 whitespace-nowrap">
                                    <Badge :tone="statusTone[d.status] ?? 'neutral'" pill dot>{{ statusLabel[d.status] ?? d.status }}</Badge>
                                    <Badge v-if="d.overdue" tone="danger" pill>Overdue</Badge>
                                </td>
                            </tr>
                        </tbody>
                    </Table>
                    <Pagination class="mt-3" :prev-url="documents.prev_page_url" :next-url="documents.next_page_url" :current-page="documents.current_page" :last-page="documents.last_page" label="Documents pages" />
                </template>
            </Card>
        </template>
    </AppLayout>
</template>
