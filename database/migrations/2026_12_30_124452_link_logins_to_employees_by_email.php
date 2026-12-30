<?php

use App\Services\PositionAccessService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Link existing logins to the employee with the same email address; links made by hand are kept. */
    public function up(): void
    {
        $linked = DB::table('employers')->whereNotNull('user_id')->pluck('user_id')->all();
        $logins = DB::table('users')->whereNotIn('id', $linked)->orderBy('id')->get(['id', 'email'])
            ->keyBy(fn (object $user): string => strtolower(trim($user->email)));

        if ($logins->isEmpty()) {
            return;
        }

        $added = 0;

        foreach (DB::table('employers')->whereNull('user_id')->whereNotNull('email')->orderBy('id')->get(['id', 'email']) as $employee) {
            if ($login = $logins->pull(strtolower(trim($employee->email)))) {
                DB::table('employers')->where('id', $employee->id)->update(['user_id' => $login->id]);
                $added++;
            }
        }

        if ($added > 0) {
            app(PositionAccessService::class)->syncAll();
        }
    }

    /** Which links were made by hand is not recorded, so none are removed. */
    public function down(): void {}
};
