{{-- The application's place in its workflow, or why it has not started. --}}
@if ($applicant->approvals->isNotEmpty())
    @include('filament.applicants.workflow', ['stages' => app(\App\Services\HiringWorkflowService::class)->progress($applicant), 'outcome' => $applicant->status])
@elseif (! $applicant->status->isFinal())
    <p class="text-sm text-gray-600 dark:text-gray-300">
        @if ($applicant->jobPosition?->hiringWorkflow())
            This application came in before the workflow was set up. Use <strong>Start workflow</strong> to send it to the first stage.
        @else
            No hiring workflow is set up for this opening. Add one under Recruitment → Hiring Workflows, then start it here.
        @endif
    </p>
@else
    <p class="text-sm text-gray-600 dark:text-gray-300">This application was decided without a workflow.</p>
@endif
@if ($applicant->rejection_reason)
    <p class="mt-3 text-sm text-danger-700 dark:text-danger-400"><strong>Reason for rejection:</strong> {{ $applicant->rejection_reason }}</p>
@endif
@if ($applicant->canSupplyDetails())
    <p class="mt-3 text-sm text-gray-600 dark:text-gray-300">
        @if ($outstanding = $applicant->outstandingDetails())
            <strong>Shortlisted.</strong> Still needed before acceptance: {{ implode(', ', $outstanding) }}.
        @else
            <strong>Shortlisted.</strong> Personal details and all required documents are in.
        @endif
    </p>
@endif
