<?php

namespace App\Http\Controllers;

use App\Enums\ApplicantStatus;
use App\Enums\EmploymentType;
use App\Http\Requests\StoreJobApplicationRequest;
use App\Models\Applicant;
use App\Models\JobPosition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CareersController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $employmentType = EmploymentType::tryFrom((string) $request->query('type', ''));

        $jobPositions = JobPosition::query()
            ->openForApplications()
            ->with(['ministry', 'department'])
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
        abort_unless($jobPosition->isOpenForApplications(), 404);

        $jobPosition->load(['ministry', 'department']);

        return view('careers.show', ['jobPosition' => $jobPosition]);
    }

    public function apply(StoreJobApplicationRequest $request, JobPosition $jobPosition): RedirectResponse
    {
        $validated = $request->validated();

        Applicant::create([
            'job_position_id' => $jobPosition->id,
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'cover_letter' => $validated['cover_letter'] ?? null,
            'resume_path' => $request->file('resume')->store('resumes', Applicant::RESUME_DISK),
            'status' => ApplicantStatus::New,
        ]);

        return redirect()
            ->route('careers.show', $jobPosition)
            ->with('application_submitted', true);
    }
}
