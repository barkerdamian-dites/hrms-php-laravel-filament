<?php

namespace App\Models;

use App\Enums\ApproverType;
use App\Enums\RoleScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role;

class ApprovalWorkflowStep extends Model
{
    protected $fillable = [
        'approval_workflow_id',
        'step',
        'name',
        'approver_type',
        'role_id',
        'role_scope',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'approver_type' => ApproverType::class,
            'role_scope' => RoleScope::class,
            'step' => 'integer',
        ];
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(ApprovalWorkflow::class, 'approval_workflow_id');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
