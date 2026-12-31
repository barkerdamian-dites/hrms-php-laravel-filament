<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hiring_workflows', function (Blueprint $table) {
            // What a shortlisted applicant reads above the documents they must upload.
            $table->text('document_instructions')->nullable();
        });

        DB::table('hiring_workflows')->update([
            'document_instructions' => "Please upload each document listed here. Clear scans or photos are fine.\n\nIf you are still waiting for one, send what you have now and come back later with the rest. You cannot be accepted until we have all of them.",
        ]);

        // Workflows still on the original list get the fuller one. Lists that were changed by hand are kept.
        DB::table('hiring_workflows')->get(['id', 'required_documents'])
            ->filter(fn (object $workflow): bool => json_decode($workflow->required_documents ?? '[]', true) === ['Police certificate of character'])
            ->each(fn (object $workflow) => DB::table('hiring_workflows')->where('id', $workflow->id)->update([
                'required_documents' => json_encode(['Passport', 'Birth certificate', 'Police certificate of character']),
            ]));
    }

    public function down(): void
    {
        Schema::table('hiring_workflows', fn (Blueprint $table) => $table->dropColumn('document_instructions'));
    }
};
