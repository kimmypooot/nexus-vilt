<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CorrespondenceAttachment extends Model
{
    protected $table = 'correspondence_attachment';

    public $timestamps = false;

    protected $guarded = [];

    /** Soft delete by hand: the file stays on disk for recovery. */
    public function remove(): void
    {
        $this->forceFill(['deleted_at' => now()])->save();
    }
}
