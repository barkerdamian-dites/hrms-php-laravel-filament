<?php

namespace App\Http\Requests;

use App\Enums\ApplicationQuestionType;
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
            'cover_letter_file' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:5120'],
            'website' => ['prohibited'],
            ...$this->answerRules($jobPosition),
        ];
    }

    /**
     * Rules for the opening's application form, if it has one.
     *
     * @return array<string, array<mixed>>
     */
    private function answerRules(JobPosition $jobPosition): array
    {
        $rules = [];

        foreach ($jobPosition->formQuestions() as $question) {
            $field = "answers.{$question['id']}";
            $presence = $question['required'] ? 'required' : 'nullable';

            $rules[$field] = [$presence, ...match ($question['type']) {
                ApplicationQuestionType::ShortText => ['string', 'max:255'],
                ApplicationQuestionType::LongText => ['string', 'max:5000'],
                ApplicationQuestionType::Number => ['numeric'],
                ApplicationQuestionType::Date => ['date_format:Y-m-d'],
                ApplicationQuestionType::YesNo => [Rule::in(['Yes', 'No'])],
                ApplicationQuestionType::SingleChoice => [Rule::in($question['choices'])],
                ApplicationQuestionType::MultipleChoice => ['array'],
            }];

            if ($question['type'] === ApplicationQuestionType::MultipleChoice) {
                $rules["{$field}.*"] = ['string', 'distinct', Rule::in($question['choices'])];
            }
        }

        return $rules;
    }

    /**
     * The answers as they are kept with the application. The question is stored alongside its answer,
     * so the application still reads correctly if the form is edited later.
     *
     * @return array<int, array{question: string, type: string, answer: string|array<int, string>|null}>|null
     */
    public function formAnswers(): ?array
    {
        /** @var JobPosition $jobPosition */
        $jobPosition = $this->route('jobPosition');
        $answers = $this->validated('answers', []);

        return array_map(fn (array $question): array => [
            'question' => $question['label'],
            'type' => $question['type']->value,
            'answer' => $answers[$question['id']] ?? null,
        ], $jobPosition->formQuestions()) ?: null;
    }

    /** Return to the form, not the top of the advert, so the highlighted fields are in view. */
    protected function getRedirectUrl(): string
    {
        return route('careers.show', $this->route('jobPosition')).'#apply';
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
            'cover_letter_file.mimes' => 'Please upload your cover letter as a PDF or Word document.',
            'cover_letter_file.max' => 'Your cover letter must be smaller than 5 MB.',
            'answers.*.required' => 'Please answer this question.',
            'answers.*.in' => 'Please choose one of the listed answers.',
            'answers.*.*.in' => 'Please choose from the listed answers.',
            'answers.*.numeric' => 'Please enter a number.',
            'answers.*.date_format' => 'Please enter a valid date.',
            'answers.*.max' => 'This answer is too long.',
        ];
    }
}
