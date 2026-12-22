<?php

namespace App\Http\Controllers;

use App\Models\Applicant;
use App\Models\ApplicantDocument;
use App\Services\HiringWorkflowService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** An applicant's uploaded files, for admins who may see that applicant and the approver of its current stage. */
class ApplicantDocumentController extends Controller
{
    public function show(Applicant $applicant, string $document): StreamedResponse
    {
        $this->ensureViewable($applicant, $document);

        $path = $applicant->documentPath($document);

        // The type comes from what we accept, never from the file, so an upload can't be served as a web page.
        return Storage::disk(Applicant::RESUME_DISK)->response($path, $applicant->documentDownloadName($document), [
            'Content-Type' => match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
                'pdf' => 'application/pdf',
                'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                default => 'application/octet-stream',
            },
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** What a shortlisted applicant handed in is personal, so only admins who manage applicants see it, not every approver. */
    public function supporting(Applicant $applicant, ApplicantDocument $document): StreamedResponse
    {
        abort_unless(Auth::guard('web')->user()?->can('update', $applicant) && Storage::disk(Applicant::RESUME_DISK)->exists($document->path), 404);

        return Storage::disk(Applicant::RESUME_DISK)->response($document->path, $document->downloadName(), [
            'Content-Type' => match (strtolower(pathinfo($document->path, PATHINFO_EXTENSION))) {
                'pdf' => 'application/pdf',
                'jpg', 'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                default => 'application/octet-stream',
            },
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function word(Applicant $applicant, string $document): View
    {
        $this->ensureViewable($applicant, $document);

        abort_unless(str_ends_with(strtolower($applicant->documentPath($document)), '.docx'), 404);

        return view('careers.word-document', [
            'name' => $applicant->documentDownloadName($document),
            'url' => route('applicants.document', [$applicant, $document]),
        ]);
    }

    private function ensureViewable(Applicant $applicant, string $document): void
    {
        $employee = Auth::guard('employer')->user();
        $allowed = Auth::guard('web')->user()?->can('view', $applicant)
            || ($employee && app(HiringWorkflowService::class)->canDecide($applicant, $employee));

        abort_unless(
            $allowed && $applicant->hasDocument($document),
            404,
        );
    }
}
