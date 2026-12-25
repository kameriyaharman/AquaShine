<?php

namespace App\Models;

use App\Support\BranchContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToBranch
{
    protected static function bootBelongsToBranch(): void
    {
        static::addGlobalScope('branch', function (Builder $q) {
            if ($id = BranchContext::id()) {
                $q->where($q->getModel()->getTable().'.branch_id', $id);
            }
        });
        static::creating(function ($m) {
            $m->branch_id ??= BranchContext::branch()->id;
        });
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
