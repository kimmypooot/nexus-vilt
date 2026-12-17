<?php

namespace App\Http\Requests;

use App\Models\Correspondence;
use App\Support\Lookups;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create and edit share the rules; permission is checked on the route. */
class CorrespondenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $stored = Correspondence::find($this->route('correspondence'))?->received_by;

        return [
            'direction' => ['required', Rule::in(['incoming', 'outgoing'])],
            'document_type_id' => ['nullable', 'integer', Rule::exists('document_type', 'id')],
            'agency_id' => ['nullable', 'integer', Rule::exists('agency', 'id')],
            'date_received' => ['required', 'date'],
            'time_received' => ['nullable', 'date_format:H:i,H:i:s'],
            'received_by' => ['nullable', 'string', 'max:120', function ($attr, $value, $fail) use ($stored) {
                if (! Lookups::officerAccepted($value, $stored)) {
                    $fail('Received by must be an active action officer.');
                }
            }],
            'subject' => ['required', 'string', 'max:255'],
            'particulars' => ['nullable', 'string'],
            'sender' => ['nullable', 'required_if:direction,incoming', 'string', 'max:200'],
            'recipient' => ['nullable', 'required_if:direction,outgoing', 'string', 'max:200'],
            'sender_email' => ['nullable', 'email', 'max:150'],
            // 09XXXXXXXXX, +639XXXXXXXXX or 639XXXXXXXXX; spaces, dashes and brackets are ignored.
            'sender_mobile' => ['nullable', 'string', 'max:20', function ($attr, $value, $fail) {
                if (! preg_match('/^(09\d{9}|\+639\d{9}|639\d{9})$/', preg_replace('/[\s\-()]/', '', (string) $value))) {
                    $fail('Sender mobile number must be a valid Philippine format (e.g. 0917 123 4567).');
                }
            }],
            'action_officer' => ['nullable', 'string', 'max:120'],
            'date_due' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in(array_keys(Correspondence::STATUSES))],
            'date_released' => ['nullable', 'date'],
            'remarks' => ['nullable', 'string'],
            'attachment' => ['nullable', 'array', 'max:3'],
            'attachment.*' => ['file', 'max:10240', 'mimetypes:application/pdf,image/jpeg,image/png'],
        ];
    }

    public function messages(): array
    {
        return [
            'subject.required' => 'Subject is required.',
            'date_received.required' => 'Date received is required.',
            'sender.required_if' => 'Sender name is required for incoming correspondence.',
            'recipient.required_if' => 'Recipient is required for outgoing correspondence.',
            'sender_email.email' => 'Sender email address is not a valid email format.',
            'attachment.max' => 'Attach at most 3 files per save.',
            'attachment.*.max' => 'Each file must be 10 MB or smaller.',
            'attachment.*.mimetypes' => 'Only PDF, JPG, and PNG files are accepted.',
        ];
    }

    /** The document fields only: office, author and number are the server's to set. */
    public function document(): array
    {
        $data = $this->safe()->except('attachment');
        $data['status'] ??= 'open';

        return $data;
    }
}
