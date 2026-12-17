<?php

namespace App\Http\Controllers;

use App\Models\Correspondence;
use App\Models\CorrespondenceAttachment;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CorrespondenceAttachmentController extends Controller
{
    /** The document comes first, under the office scope: an id from another office is a 404. */
    private function find(int $correspondence, int $attachment): array
    {
        $doc = Correspondence::findOrFail($correspondence);
        $file = CorrespondenceAttachment::whereNull('deleted_at')
            ->where('correspondence_id', $doc->id)->findOrFail($attachment);

        return [$doc, $file];
    }

    /** Files live outside the webroot and are streamed only after the permission and scope checks. */
    public function show(Request $request, int $correspondence, int $attachment)
    {
        [$doc, $file] = $this->find($correspondence, $attachment);
        Audit::crossOfficeView('correspondence', 'correspondence_attachment', $file->id, $doc->field_office_id);

        $disk = Storage::disk('correspondence');
        abort_unless($disk->exists($file->stored_name), 404);

        $inline = ! $request->boolean('download')
            && in_array($file->mime_type, ['application/pdf', 'image/jpeg', 'image/png'], true);

        return response()->file($disk->path($file->stored_name), [
            'Content-Type' => $file->mime_type,
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.rawurlencode($file->original_name).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(int $correspondence, int $attachment)
    {
        [$doc, $file] = $this->find($correspondence, $attachment);
        $file->remove();
        Audit::log('DELETE', 'correspondence', 'correspondence_attachment', $file->id, ['original_name' => $file->original_name], null);

        return to_route('correspondence.show', $doc)->with('success', 'Attachment removed.');
    }
}
