<?php

namespace App\Http\Requests;

use App\Enums\EmergencyContactRelation;
use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Models\Applicant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The personal details and documents a shortlisted applicant hands in. Documents can follow later. */
class StoreApplicantDetailsRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $applicant = Applicant::inStatusSession();

        if (! $applicant?->canSupplyDetails()) {
            return [];
        }

        $documents = array_keys($applicant->outstandingDocuments());
        $file = ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'];

        // Once the details are in, sending the form with no document at all would do nothing.
        if ($applicant->details_submitted_at) {
            return [
                'documents' => ['required', 'array:'.implode(',', $documents)],
                'documents.*' => $file,
            ];
        }

        return [
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'after:1900-01-01', 'before_or_equal:'.now()->subYears(16)->toDateString()],
            'genre' => ['required', Rule::enum(Gender::class)],
            'marital_status' => ['required', Rule::enum(MaritalStatus::class)],
            'phone_number_2' => ['nullable', 'string', 'max:20'],
            'emergency_contact' => ['required', 'array:0,1'],
            'emergency_contact.0.name' => ['required', 'string', 'max:255'],
            'emergency_contact.0.phone' => ['required', 'string', 'max:20'],
            'emergency_contact.0.relation' => ['required', Rule::enum(EmergencyContactRelation::class)],
            'emergency_contact.1.name' => ['nullable', 'required_with:emergency_contact.1.phone,emergency_contact.1.relation', 'string', 'max:255'],
            'emergency_contact.1.phone' => ['nullable', 'required_with:emergency_contact.1.name,emergency_contact.1.relation', 'string', 'max:20'],
            'emergency_contact.1.relation' => ['nullable', 'required_with:emergency_contact.1.name,emergency_contact.1.phone', Rule::enum(EmergencyContactRelation::class)],
            'documents' => ['nullable', 'array:'.implode(',', $documents)],
            'documents.*' => $file,
        ];
    }

    /**
     * @return array{date_of_birth: string, genre: string, marital_status: string, phone_number_2: string|null, emergency_contact: array<int, array{name: string, phone: string, relation: string}>}
     */
    public function details(): array
    {
        return [
            ...$this->safe()->only(['date_of_birth', 'genre', 'marital_status']),
            'phone_number_2' => $this->validated('phone_number_2'),
            'emergency_contact' => collect($this->validated('emergency_contact'))
                ->filter(fn (array $contact): bool => filled($contact['name'] ?? null))
                ->map(fn (array $contact): array => ['name' => $contact['name'], 'phone' => $contact['phone'], 'relation' => $contact['relation']])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'genre' => 'sex',
            'phone_number_2' => 'second phone',
            'emergency_contact.*.name' => 'name',
            'emergency_contact.*.phone' => 'phone',
            'emergency_contact.*.relation' => 'relationship',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date_of_birth.before_or_equal' => 'You must be at least 16 years old.',
            'emergency_contact.1.*.required_with' => 'Please complete the second contact, or leave all of it empty.',
            'documents.required' => 'Please choose at least one document.',
            'documents.*.mimes' => 'Please upload a PDF, JPG or PNG file.',
            'documents.*.max' => 'The file must be smaller than 5 MB.',
        ];
    }
}
