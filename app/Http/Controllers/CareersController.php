<?php

namespace App\Http\Controllers;

use App\Enums\ApplicantStatus;
use App\Enums\EmploymentType;
use App\Http\Requests\StoreApplicantDetailsRequest;
use App\Http\Requests\StoreJobApplicationRequest;
use App\Models\Applicant;
use App\Models\JobPosition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CareersController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $employmentType = EmploymentType::tryFrom((string) $request->query('type', ''));

        $jobPositions = JobPosition::query()
            ->openForApplications()
            ->with(['ministry', 'department', 'unit'])
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('title', 'like', "%{$search}%")
                ->orWhere('location', 'like', "%{$search}%")))
            ->when($employmentType, fn ($query) => $query->where('employment_type', $employmentType))
            ->latest('published_at')
            ->paginate(12)
            ->withQueryString();

        return view('careers.index', [
            'jobPositions' => $jobPositions,
            'search' => $search,
            'employmentType' => $employmentType,
        ]);
    }

    public function show(JobPosition $jobPosition): View
    {
        $this->ensureVisible($jobPosition);

        $jobPosition->load(['ministry', 'department', 'unit']);

        return view('careers.show', [
            'jobPosition' => $jobPosition,
            'documents' => $jobPosition->advertDocuments(),
            'questions' => $jobPosition->formQuestions(),
            'isPreview' => ! $jobPosition->isOpenForApplications(),
        ]);
    }

    /** The uploaded advert itself, shown in the browser or downloaded. */
    public function document(Request $request, JobPosition $jobPosition, string $file): StreamedResponse
    {
        $document = $this->findDocument($jobPosition, $file);

        // The type comes from what we accept, never from the file, so an upload can't be served as a web page.
        return Storage::disk(JobPosition::ADVERT_DISK)->response($document['path'], $document['name'], [
            'Content-Type' => $document['is_pdf']
                ? 'application/pdf'
                : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'X-Content-Type-Options' => 'nosniff',
        ], $request->boolean('download') ? 'attachment' : 'inline');
    }

    public function wordDocument(JobPosition $jobPosition, string $file): View
    {
        $document = $this->findDocument($jobPosition, $file);

        abort_if($document['is_pdf'], 404);

        return view('careers.word-document', [
            'name' => $document['name'],
            'url' => route('careers.document', [$jobPosition, $document['file']]),
        ]);
    }

    public function status(): View
    {
        return view('careers.status', ['applicant' => null]);
    }

    public function checkStatus(Request $request): View|RedirectResponse
    {
        $validated = $request->validate([
            'last_name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:30'],
        ], ['code.required' => 'Please enter your application code.']);

        $applicant = Applicant::findForApplicant($validated['last_name'], $validated['code']);

        // One message for both cases, so a guessed code never reveals that it exists.
        if (! $applicant) {
            return redirect()->route('careers.status')->withInput()
                ->withErrors(['lookup' => 'We could not find an application with that last name and code. Please check both and try again.']);
        }

        $request->session()->regenerate();
        $applicant->rememberInStatusSession();

        return view('careers.status', ['applicant' => $applicant]);
    }

    /** The form a shortlisted applicant fills in, reached from their application status. */
    public function details(): View|RedirectResponse
    {
        $applicant = Applicant::inStatusSession();

        return $applicant?->canSupplyDetails()
            ? view('careers.details', ['applicant' => $applicant])
            : redirect()->route('careers.status');
    }

    public function storeDetails(StoreApplicantDetailsRequest $request): RedirectResponse
    {
        $applicant = Applicant::inStatusSession();

        if (! $applicant?->canSupplyDetails()) {
            return redirect()->route('careers.status')->withErrors(['lookup' => 'Please enter your name and code again, then send your details.']);
        }

        $names = $applicant->outstandingDocuments();

        DB::transaction(function () use ($request, $applicant, $names): void {
            if (! $applicant->details_submitted_at) {
                $applicant->saveDetails($request->details());
            }

            foreach ($request->validated('documents') ?? [] as $index => $file) {
                $applicant->addDocument($names[$index], $file->store('applicant-documents', Applicant::RESUME_DISK));
            }
        });

        return redirect()->route('careers.details')->with('details_saved', true);
    }

    /** Unpublished and closed openings are only visible to the admins who can edit them. */
    private function ensureVisible(JobPosition $jobPosition): void
    {
        abort_unless(
            $jobPosition->isOpenForApplications() || Auth::guard('web')->user()?->can('update', $jobPosition),
            404,
        );
    }

    /**
     * @return array{file: string, path: string, name: string, is_pdf: bool}
     */
    private function findDocument(JobPosition $jobPosition, string $file): array
    {
        $this->ensureVisible($jobPosition);

        return collect($jobPosition->advertDocuments())->firstWhere('file', $file) ?? abort(404);
    }

    public function apply(StoreJobApplicationRequest $request, JobPosition $jobPosition): RedirectResponse
    {
        $validated = $request->validated();

        $applicant = Applicant::create([
            'job_position_id' => $jobPosition->id,
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'cover_letter' => $validated['cover_letter'] ?? null,
            'cover_letter_path' => $request->file('cover_letter_file')?->store('cover-letters', Applicant::RESUME_DISK),
            'form_answers' => $request->formAnswers(),
            'resume_path' => $request->file('resume')->store('resumes', Applicant::RESUME_DISK),
            'status' => ApplicantStatus::New,
        ]);

        return redirect()
            ->route('careers.show', $jobPosition)
            ->with('application_submitted', $applicant->reference);
    }
}
