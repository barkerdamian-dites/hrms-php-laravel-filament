<?php

namespace App\Http\Requests;

use App\Models\JobPosition;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class StoreJobApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var JobPosition $jobPosition */
        $jobPosition = $this->route('jobPosition');

        return $jobPosition->isOpenForApplications();
    }

    /** Closed or unpublished openings are hidden from the public, so answer as if they do not exist. */
    protected function failedAuthorization(): void
    {
        throw new NotFoundHttpException;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var JobPosition $jobPosition */
        $jobPosition = $this->route('jobPosition');

        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('applicants', 'email')->where('job_position_id', $jobPosition->id),
            ],
            'phone' => ['required', 'string', 'max:30'],
            'resume' => ['required', 'file', 'mimes:pdf,doc,docx', 'max:5120'],
            'cover_letter' => ['nullable', 'string', 'max:5000'],
            'website' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'You have already applied for this position with this email address.',
            'resume.mimes' => 'Please upload your resume as a PDF or Word document.',
            'resume.max' => 'Your resume must be smaller than 5 MB.',
        ];
    }
}
