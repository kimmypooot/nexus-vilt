<?php

namespace App\Http\Controllers;

use App\Http\Requests\CorrespondenceRequest;
use App\Models\Correspondence;
use App\Models\CorrespondenceAttachment;
use App\Support\Audit;
use App\Support\ControlNumber;
use App\Support\CorrespondenceScope;
use App\Support\Lookups;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CorrespondenceController extends Controller
{
    /** Sort whitelist: user input never reaches SQL. */
    private const SORT = [
        'control' => 'correspondence.control_no',
        'received' => 'correspondence.date_received',
        'due' => 'correspondence.date_due',
        'status' => 'correspondence.status',
    ];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $office = CorrespondenceScope::chosenOffice($user, $request->query('office'));
        $f = $request->only(['q', 'direction', 'document_type_id', 'status', 'agency_id', 'year', 'overdue', 'sort', 'dir']);

        $base = Correspondence::query()->when($office, fn ($q) => $q->where('correspondence.field_office_id', $office));

        $list = (clone $base)->withNames()
            ->when(in_array($f['direction'] ?? '', ['incoming', 'outgoing'], true), fn ($q) => $q->where('correspondence.direction', $f['direction']))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('correspondence.status', $v))
            ->when($f['document_type_id'] ?? null, fn ($q, $v) => $q->where('correspondence.document_type_id', (int) $v))
            ->when($f['agency_id'] ?? null, fn ($q, $v) => $q->where('correspondence.agency_id', (int) $v))
            ->when($f['year'] ?? null, fn ($q, $v) => $q->whereYear('correspondence.date_received', (int) $v))
            ->when($f['overdue'] ?? null, fn ($q) => $q->whereNotNull('correspondence.date_due')
                ->whereDate('correspondence.date_due', '<', now()->toDateString())
                ->whereNotIn('correspondence.status', Correspondence::TERMINAL))
            ->when(trim((string) ($f['q'] ?? '')) !== '', fn ($q) => $this->search($q, $f['q']));

        $col = self::SORT[$f['sort'] ?? ''] ?? null;
        $col
            ? $list->orderBy($col, ($f['dir'] ?? '') === 'asc' ? 'asc' : 'desc')->orderByDesc('correspondence.id')
            : $list->orderByDesc('correspondence.date_received')->orderByDesc('correspondence.id');

        $documents = $list->paginate(20)->withQueryString()->through(fn (Correspondence $c) => [
            'id' => $c->id,
            'control_no' => $c->control_no,
            'document_type_name' => $c->document_type_name,
            'direction' => $c->direction,
            'date_received' => $c->date_received?->toDateString(),
            'subject' => $c->subject,
            'party' => $c->direction === 'incoming' ? $c->sender : $c->recipient,
            'agency_name' => $c->agency_name,
            'date_due' => $c->date_due?->toDateString(),
            'status' => $c->status,
            'overdue' => $c->isOverdue(),
        ]);

        // Counters answer for the same scope as the list under them.
        $c = (clone $base)->toBase()->selectRaw(
            "COUNT(*) total,
             COALESCE(SUM(status NOT IN ('completed','closed')), 0) open_cnt,
             COALESCE(SUM(date_due IS NOT NULL AND date_due < CURDATE() AND status NOT IN ('completed','closed')), 0) overdue_cnt,
             COALESCE(SUM(status IN ('completed','closed')), 0) completed_cnt"
        )->first();

        return Inertia::render('Correspondence/Index', [
            'documents' => $documents,
            'filters' => array_merge(['q' => '', 'direction' => '', 'document_type_id' => '', 'status' => '', 'agency_id' => '', 'overdue' => '', 'sort' => '', 'dir' => ''], $f, ['office' => (string) ($office ?? '')]),
            'counters' => ['total' => (int) $c->total, 'open' => (int) $c->open_cnt, 'overdue' => (int) $c->overdue_cnt, 'completed' => (int) $c->completed_cnt],
            'offices' => CorrespondenceScope::selectableOffices($user),
            'noOffice' => CorrespondenceScope::officeIds($user) === [],
            'canFile' => CorrespondenceScope::officeForNewDocument($user) !== null,
            'options' => $this->options(),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->requireOffice($request);

        return Inertia::render('Correspondence/Form', ['mode' => 'create', 'item' => null, 'options' => $this->options()]);
    }

    public function store(CorrespondenceRequest $request)
    {
        $officeId = $this->requireOffice($request);
        $data = $request->document();

        $doc = DB::transaction(function () use ($data, $officeId, $request) {
            $doc = new Correspondence($data);
            $doc->field_office_id = $officeId;
            $doc->created_by = $request->user()->id;
            $doc->control_no = ControlNumber::next(
                ControlNumber::officePrefix($officeId),
                $data['document_type_id'] ?? null,
                \Illuminate\Support\Carbon::parse($data['date_received'])
            );
            $doc->save();
            Audit::log('INSERT', 'correspondence', 'correspondence', $doc->id, null, $data + ['field_office_id' => $officeId]);
            $this->attach($doc, $request);

            return $doc;
        });

        return ($request->boolean('save_add') ? to_route('correspondence.create') : to_route('correspondence.show', $doc))
            ->with('success', 'Document recorded successfully.');
    }

    public function show(Request $request, int $correspondence): Response
    {
        $doc = Correspondence::query()->withNames()->findOrFail($correspondence);
        Audit::crossOfficeView('correspondence', 'correspondence', $doc->id, $doc->field_office_id);

        return Inertia::render('Correspondence/Show', [
            'item' => $this->detail($doc),
            'attachments' => $doc->attachments()->leftJoin('user as u', 'u.id', '=', 'correspondence_attachment.uploaded_by')
                ->get(['correspondence_attachment.*', 'u.full_name as uploaded_by_name'])->map(fn ($a) => [
                    'id' => $a->id, 'original_name' => $a->original_name, 'mime_type' => $a->mime_type,
                    'file_size' => $a->file_size, 'uploaded_at' => substr((string) $a->uploaded_at, 0, 16),
                    'uploaded_by_name' => $a->uploaded_by_name,
                ]),
            'statuses' => Correspondence::STATUSES,
            'officeName' => DB::table('field_office')->where('id', $doc->field_office_id)->value('name'),
        ]);
    }

    public function edit(int $correspondence): Response
    {
        $doc = Correspondence::query()->withNames()->findOrFail($correspondence);

        return Inertia::render('Correspondence/Form', ['mode' => 'edit', 'item' => $this->detail($doc), 'options' => $this->options()]);
    }

    public function update(CorrespondenceRequest $request, int $correspondence)
    {
        $doc = Correspondence::findOrFail($correspondence);
        $data = $request->document();
        $old = collect($data)->map(fn ($v, $k) => $doc->getRawOriginal($k))->all();

        DB::transaction(function () use ($doc, $data, $old, $request) {
            $doc->update($data);
            Audit::log('UPDATE', 'correspondence', 'correspondence', $doc->id, $old, $data);
            $this->attach($doc, $request);
        });

        return to_route('correspondence.show', $doc)->with('success', 'Document updated successfully.');
    }

    /** Only status, action officer, due and released dates and remarks change here. */
    public function updateStatus(Request $request, int $correspondence)
    {
        $doc = Correspondence::findOrFail($correspondence);
        $patch = $request->validate([
            'status' => ['required', Rule::in(array_keys(Correspondence::STATUSES))],
            'action_officer' => ['nullable', 'string', 'max:120'],
            'date_due' => ['nullable', 'date'],
            'date_released' => ['nullable', 'date'],
            'remarks' => ['nullable', 'string'],
        ]);
        $old = $doc->only(['status', 'action_officer']);
        $doc->update($patch);
        Audit::log('STATUS_CHANGE', 'correspondence', 'correspondence', $doc->id, $old, ['status' => $patch['status'], 'action_officer' => $patch['action_officer'] ?? null]);

        return to_route('correspondence.show', $doc)->with('success', 'Status updated successfully.');
    }

    public function destroy(int $correspondence)
    {
        $doc = Correspondence::findOrFail($correspondence);
        $old = $doc->getAttributes();
        $doc->delete();
        Audit::log('DELETE', 'correspondence', 'correspondence', $doc->id, $old, null);

        return to_route('correspondence.index')->with('success', 'Correspondence deleted.');
    }

    /** Read-only preview of the next control number; never advances the sequence. */
    public function nextNumber(Request $request): JsonResponse
    {
        $office = CorrespondenceScope::officeForNewDocument($request->user());
        if ($office === null) {
            return response()->json(['ok' => false]);
        }
        $typeId = (int) $request->query('document_type_id') ?: null;

        return response()->json(['ok' => true, 'preview' => ControlNumber::preview(ControlNumber::officePrefix($office), $typeId)]);
    }

    // -----------------------------------------------------------------

    /** FULLTEXT for tokens of 3+ characters (uses ftx_corr); otherwise an indexed prefix match. */
    private function search($q, string $term)
    {
        $prefix = mb_strtolower(preg_replace('/\s+/', ' ', trim($term)));
        $terms = [];
        foreach (preg_split('/\s+/', trim(preg_replace('/[+\-><\(\)~*"@]+/', ' ', $prefix))) as $tok) {
            if ($tok !== '' && mb_strlen($tok) >= 3) {
                $terms[] = '+'.$tok.'*';
            }
        }

        return $terms
            ? $q->whereRaw('MATCH(correspondence.control_no, correspondence.subject, correspondence.sender, correspondence.recipient, correspondence.particulars) AGAINST (? IN BOOLEAN MODE)', [implode(' ', $terms)])
            : $q->where(fn ($w) => $w->where('correspondence.control_no', 'like', "$prefix%")->orWhere('correspondence.subject', 'like', "$prefix%"));
    }

    /** A document is filed under its recorder's office; an account with none cannot record one. */
    private function requireOffice(Request $request): int
    {
        $office = CorrespondenceScope::officeForNewDocument($request->user());
        abort_if($office === null, 403, 'No field office is set on your account, so a document cannot be recorded. Ask an administrator to set your field office under Administration → Users.');

        return $office;
    }

    private function attach(Correspondence $doc, Request $request): void
    {
        foreach ($request->file('attachment', []) as $file) {
            $mime = $file->getMimeType();
            $stored = bin2hex(random_bytes(16)).'.'.['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'][$mime];
            $file->storeAs('', $stored, 'correspondence');
            CorrespondenceAttachment::insert([
                'correspondence_id' => $doc->id,
                'original_name' => basename($file->getClientOriginalName()),
                'stored_name' => $stored,
                'mime_type' => $mime,
                'file_size' => $file->getSize(),
                'uploaded_by' => $request->user()->id,
            ]);
        }
    }

    private function detail(Correspondence $c): array
    {
        return $c->only([
            'id', 'control_no', 'direction', 'document_type_id', 'time_received', 'received_by', 'sender',
            'sender_mobile', 'sender_email', 'recipient', 'subject', 'particulars', 'agency_id', 'action_officer',
            'status', 'remarks', 'document_type_name', 'agency_name', 'created_by_name',
        ]) + [
            'date_received' => $c->date_received?->toDateString(),
            'date_due' => $c->date_due?->toDateString(),
            'date_released' => $c->date_released?->toDateString(),
            'created_at' => $c->created_at?->toDateString(),
            'time_received' => $c->time_received ? substr($c->time_received, 0, 5) : null,
            'overdue' => $c->isOverdue(),
        ];
    }

    private function options(): array
    {
        return [
            'agencies' => Lookups::options('agency'),
            'documentTypes' => Lookups::options('document_type', 'name', 'sort'),
            'statuses' => collect(Correspondence::STATUSES)->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values(),
            'officers' => Lookups::officerGroups(),
        ];
    }
}
