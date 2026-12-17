<?php

namespace Tests\Feature;

use App\Models\Correspondence;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Runs against the real FO Nexus schema (fo_nexus_vilt); DatabaseTransactions rolls every test back.
 * Ports tests/unit/correspondence_scope_test.php plus the controller's validation and numbering rules.
 */
class CorrespondenceTest extends TestCase
{
    use DatabaseTransactions;

    private int $officeA;
    private int $officeB;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->officeA, $this->officeB] = DB::table('field_office')->orderBy('id')->limit(2)->pluck('id')->all();
    }

    private function user(?int $office, array $perms = ['view', 'add', 'edit', 'delete']): User
    {
        $id = DB::table('user')->insertGetId([
            'username' => 'u'.uniqid(), 'password_hash' => bcrypt('x'), 'full_name' => 'Test User',
            'field_office_id' => $office, 'must_change_password' => 0,
        ]);
        $codes = array_map(fn ($p) => str_contains($p, '.') ? $p : "correspondence.$p", $perms);
        foreach (DB::table('permission')->whereIn('code', $codes)->pluck('id') as $pid) {
            DB::table('user_permission')->insert(['user_id' => $id, 'permission_id' => $pid]);
        }

        return User::find($id);
    }

    private function doc(int $office, array $over = []): int
    {
        return DB::table('correspondence')->insertGetId($over + [
            'control_no' => 'T-'.uniqid(), 'field_office_id' => $office, 'direction' => 'incoming',
            'date_received' => '2026-07-01', 'subject' => 'Subject', 'sender' => 'Someone', 'status' => 'open',
        ]);
    }

    private function valid(array $over = []): array
    {
        return $over + ['direction' => 'incoming', 'subject' => 'A letter', 'date_received' => '2026-07-15', 'sender' => 'Juan'];
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/correspondence')->assertRedirect('/login');
    }

    public function test_permission_is_required(): void
    {
        $u = $this->user($this->officeA, ['add']);
        $this->actingAs($u)->get('/correspondence')->assertForbidden();
    }

    public function test_user_sees_only_their_own_offices_documents(): void
    {
        $mine = $this->doc($this->officeA, ['subject' => 'Mine']);
        $theirs = $this->doc($this->officeB, ['subject' => 'Theirs']);
        $u = $this->user($this->officeA);

        $this->actingAs($u)->get('/correspondence')->assertInertia(fn ($p) => $p
            ->component('Correspondence/Index')
            ->where('documents.total', 1)
            ->where('documents.data.0.id', $mine));

        // By URL, another office's document is indistinguishable from one that does not exist.
        $this->actingAs($u)->get("/correspondence/$theirs")->assertNotFound();
        $this->actingAs($u)->get("/correspondence/$theirs/edit")->assertNotFound();
        $this->actingAs($u)->delete("/correspondence/$theirs")->assertNotFound();
        $this->actingAs($u)->post("/correspondence/$theirs/status", ['status' => 'closed'])->assertNotFound();
        $this->assertNull(DB::table('correspondence')->where('id', $theirs)->value('deleted_at'));
    }

    public function test_counters_do_not_disclose_other_offices(): void
    {
        DB::table('correspondence')->whereNotNull('id')->update(['deleted_at' => now()]);
        $this->doc($this->officeA);
        $this->doc($this->officeB);
        $this->doc($this->officeB);

        $this->actingAs($this->user($this->officeA))->get('/correspondence')
            ->assertInertia(fn ($p) => $p->where('counters.total', 1));
    }

    public function test_all_offices_holder_sees_every_office_and_the_cross_office_view_is_audited(): void
    {
        $theirs = $this->doc($this->officeB);
        $u = $this->user($this->officeA, ['view', 'correspondence.all_offices']);

        $this->actingAs($u)->get("/correspondence/$theirs")->assertOk();
        $this->assertDatabaseHas('audit_log', ['action' => 'CROSS_OFFICE_VIEW', 'record_id' => (string) $theirs, 'user_id' => $u->id]);
    }

    public function test_a_restricted_user_cannot_pick_another_office_in_the_filter(): void
    {
        $this->doc($this->officeB, ['subject' => 'Theirs']);
        $this->actingAs($this->user($this->officeA))->get('/correspondence?office='.$this->officeB)
            ->assertInertia(fn ($p) => $p->where('filters.office', ''));
    }

    public function test_account_without_an_office_sees_nothing_and_cannot_record(): void
    {
        $this->doc($this->officeA);
        $u = $this->user(null);

        $this->actingAs($u)->get('/correspondence')->assertInertia(fn ($p) => $p->where('noOffice', true)->where('documents.total', 0));
        $this->actingAs($u)->get('/correspondence/create')->assertForbidden();
        $this->actingAs($u)->post('/correspondence', $this->valid())->assertForbidden();
    }

    public function test_store_files_under_the_authors_office_and_issues_a_control_number(): void
    {
        $u = $this->user($this->officeA);
        $type = DB::table('document_type')->where('code', 'LOR')->value('id') ?? DB::table('document_type')->value('id');
        $code = DB::table('document_type')->where('id', $type)->value('code');
        $prefix = DB::table('field_office')->where('id', $this->officeA)->value('code');

        $this->actingAs($u)->post('/correspondence', $this->valid(['document_type_id' => $type, 'field_office_id' => $this->officeB]))->assertRedirect();

        $row = DB::table('correspondence')->orderByDesc('id')->first();
        $this->assertSame($this->officeA, (int) $row->field_office_id, 'a posted office must be ignored');
        $this->assertSame($u->id, (int) $row->created_by);
        $this->assertMatchesRegularExpression('/^'.preg_quote(strtoupper($prefix).'-'.$code, '/').'-2026-07\d{3}$/', $row->control_no);
        $this->assertDatabaseHas('audit_log', ['action' => 'INSERT', 'record_id' => (string) $row->id]);
    }

    public function test_control_numbers_count_up_per_office_type_and_month_and_preview_does_not_burn_one(): void
    {
        $u = $this->user($this->officeA);
        $type = DB::table('document_type')->value('id');
        $a = $this->actingAs($u);

        $a->post('/correspondence', $this->valid(['document_type_id' => $type]));
        $a->post('/correspondence', $this->valid(['document_type_id' => $type]));
        $nos = DB::table('correspondence')->orderByDesc('id')->limit(2)->pluck('control_no')->reverse()->values();
        $this->assertSame(substr($nos[0], 0, -3), substr($nos[1], 0, -3));
        $this->assertSame((int) substr($nos[0], -3) + 1, (int) substr($nos[1], -3));

        $p1 = $a->getJson('/correspondence/next-number?document_type_id='.$type)->json('preview');
        $p2 = $a->getJson('/correspondence/next-number?document_type_id='.$type)->json('preview');
        $this->assertSame($p1, $p2);
    }

    public function test_validation_rules(): void
    {
        $a = $this->actingAs($this->user($this->officeA));

        $a->post('/correspondence', ['direction' => 'incoming'])->assertSessionHasErrors(['subject', 'date_received', 'sender']);
        $a->post('/correspondence', $this->valid(['direction' => 'outgoing', 'sender' => null]))->assertSessionHasErrors(['recipient']);
        $a->post('/correspondence', $this->valid(['sender_email' => 'nope']))->assertSessionHasErrors(['sender_email']);
        $a->post('/correspondence', $this->valid(['sender_mobile' => '12345']))->assertSessionHasErrors(['sender_mobile']);
        $a->post('/correspondence', $this->valid(['received_by' => 'Nobody At All']))->assertSessionHasErrors(['received_by']);
        $a->post('/correspondence', $this->valid(['sender_mobile' => '0917 123 4567', 'sender_email' => 'a@b.ph']))->assertSessionHasNoErrors();
        $a->post('/correspondence', $this->valid(['sender_mobile' => '+639171234567']))->assertSessionHasNoErrors();
    }

    public function test_a_retired_officer_already_on_the_document_is_kept(): void
    {
        $id = $this->doc($this->officeA, ['received_by' => 'Retired Person']);
        $this->actingAs($this->user($this->officeA))
            ->put("/correspondence/$id", $this->valid(['received_by' => 'Retired Person']))
            ->assertSessionHasNoErrors();
    }

    public function test_update_keeps_the_office_and_the_control_number(): void
    {
        $id = $this->doc($this->officeA, ['control_no' => 'KEEP-ME']);
        $this->actingAs($this->user($this->officeA))->put("/correspondence/$id", $this->valid(['subject' => 'Changed', 'control_no' => 'X', 'field_office_id' => $this->officeB]))->assertRedirect();

        $row = DB::table('correspondence')->find($id);
        $this->assertSame('Changed', $row->subject);
        $this->assertSame('KEEP-ME', $row->control_no);
        $this->assertSame($this->officeA, (int) $row->field_office_id);
    }

    public function test_status_update_and_soft_delete(): void
    {
        $id = $this->doc($this->officeA);
        $a = $this->actingAs($this->user($this->officeA));

        $a->post("/correspondence/$id/status", ['status' => 'bogus'])->assertSessionHasErrors('status');
        $a->post("/correspondence/$id/status", ['status' => 'completed', 'date_released' => '2026-07-20'])->assertRedirect();
        $this->assertSame('completed', DB::table('correspondence')->find($id)->status);
        $this->assertDatabaseHas('audit_log', ['action' => 'STATUS_CHANGE', 'record_id' => (string) $id]);

        $a->delete("/correspondence/$id")->assertRedirect('/correspondence');
        $this->assertNotNull(DB::table('correspondence')->find($id)->deleted_at);
        $a->get("/correspondence/$id")->assertNotFound();
    }

    public function test_overdue_is_derived_from_due_date_and_status(): void
    {
        $this->assertTrue((new Correspondence(['status' => 'open', 'date_due' => '2000-01-01']))->isOverdue());
        $this->assertFalse((new Correspondence(['status' => 'completed', 'date_due' => '2000-01-01']))->isOverdue());
        $this->assertFalse((new Correspondence(['status' => 'open', 'date_due' => '2999-01-01']))->isOverdue());
        $this->assertFalse((new Correspondence(['status' => 'open']))->isOverdue());
    }

    public function test_attachments_validate_store_stream_and_respect_office_scope(): void
    {
        $u = $this->user($this->officeA);
        $a = $this->actingAs($u);

        $a->post('/correspondence', $this->valid(['attachment' => [UploadedFile::fake()->create('bad.exe', 5, 'application/x-msdownload')]]))
            ->assertSessionHasErrors('attachment.0');
        $this->assertSame(0, DB::table('correspondence_attachment')->where('uploaded_by', $u->id)->count());

        $a->post('/correspondence', $this->valid(['attachment' => [UploadedFile::fake()->create('letter.pdf', 20, 'application/pdf')]]))->assertRedirect();
        $att = DB::table('correspondence_attachment')->where('uploaded_by', $u->id)->first();
        $this->assertNotNull($att);
        $this->assertSame('letter.pdf', $att->original_name);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}\.pdf$/', $att->stored_name);

        $url = "/correspondence/{$att->correspondence_id}/attachment/{$att->id}";
        $a->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        // Another office's user: the document is not theirs, so neither is its file.
        $this->actingAs($this->user($this->officeB))->get($url)->assertNotFound();
        $this->actingAs($this->user($this->officeB))->delete($url)->assertNotFound();

        // (actingAs mutates the test case, so sign the owner back in.)
        $this->actingAs($u)->delete($url)->assertRedirect();
        $this->actingAs($u)->get($url)->assertNotFound();

        @unlink(storage_path('correspondence/'.$att->stored_name));
    }

    public function test_search_finds_by_subject_and_by_short_prefix(): void
    {
        $this->doc($this->officeA, ['subject' => 'Zanzibar clearance', 'control_no' => 'ZZ-1']);
        $a = $this->actingAs($this->user($this->officeA));
        // InnoDB FULLTEXT only sees committed rows, so inside a rolled-back test the MATCH path can only be checked for running.
        $a->get('/correspondence?q=zanzibar')->assertOk();
        $a->get('/correspondence?q=zz')->assertInertia(fn ($p) => $p->where('documents.total', 1));
        $a->get('/correspondence?q=%2B%22%28%29')->assertOk();   // operators are stripped, not passed to MATCH
    }

    public function test_dashboard_figures_are_per_month_and_office_scoped(): void
    {
        DB::table('correspondence')->update(['deleted_at' => now()]);
        $this->doc($this->officeA, ['date_received' => '2026-03-05', 'status' => 'open', 'date_due' => '2000-01-01']);
        $this->doc($this->officeA, ['date_received' => '2026-03-09', 'status' => 'closed']);
        $this->doc($this->officeA, ['date_received' => '2026-04-01']);   // another month
        $this->doc($this->officeB, ['date_received' => '2026-03-05']);   // another office

        $this->actingAs($this->user($this->officeA));
        $this->assertSame(['received' => 2, 'open' => 1, 'overdue' => 1, 'completed' => 1], Correspondence::statsForPeriod(2026, 3));
        $dist = collect(Correspondence::statusDistribution(2026, 3))->pluck('n', 'status')->all();
        $this->assertEqualsCanonicalizing(['open' => 1, 'closed' => 1], $dist);
    }
}
