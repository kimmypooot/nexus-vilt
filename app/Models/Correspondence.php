<?php

namespace App\Models;

use App\Models\Scopes\OfficeScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A document in Documents Tracking. field_office_id is set by the server, never by the form. */
#[ScopedBy(OfficeScope::class)]
class Correspondence extends Model
{
    use SoftDeletes;

    protected $table = 'correspondence';

    public const STATUSES = [
        'open' => 'Open',
        'in_progress' => 'In progress',
        'completed' => 'Completed',
        'closed' => 'Closed',
    ];

    public const TERMINAL = ['completed', 'closed'];

    protected $fillable = [
        'direction', 'document_type_id', 'date_received', 'time_received', 'received_by',
        'sender', 'sender_mobile', 'sender_email', 'recipient', 'subject', 'particulars',
        'agency_id', 'action_officer', 'date_due', 'status', 'date_released', 'remarks',
    ];

    protected function casts(): array
    {
        return [
            'date_received' => 'date:Y-m-d',
            'date_due' => 'date:Y-m-d',
            'date_released' => 'date:Y-m-d',
        ];
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(CorrespondenceAttachment::class, 'correspondence_id')
            ->whereNull('correspondence_attachment.deleted_at')->oldest('uploaded_at');
    }

    /** The register's SELECT: agency, document type and author names alongside the row. */
    public function scopeWithNames(Builder $q): void
    {
        $q->select('correspondence.*', 'ag.name as agency_name', 'dt.name as document_type_name', 'u.full_name as created_by_name')
            ->leftJoin('agency as ag', 'ag.id', '=', 'correspondence.agency_id')
            ->leftJoin('document_type as dt', 'dt.id', '=', 'correspondence.document_type_id')
            ->leftJoin('user as u', 'u.id', '=', 'correspondence.created_by');
    }

    /** Past its due date and not yet completed or closed. */
    public function isOverdue(): bool
    {
        return $this->date_due !== null
            && $this->date_due->toDateString() < now()->toDateString()
            && ! in_array($this->status, self::TERMINAL, true);
    }
}
