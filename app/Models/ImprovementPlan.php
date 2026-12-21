<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImprovementPlan extends Model
{
    /** status => Thai label */
    public const STATUSES = ['doing' => 'กำลังทำ', 'done' => 'เสร็จแล้ว', 'cancelled' => 'ยกเลิก'];

    protected $fillable = ['kpi_code', 'problem', 'action', 'owner', 'due_date', 'status', 'user_id'];

    protected $casts = ['due_date' => 'date'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Still open and past its due date. */
    public function isOverdue(): bool
    {
        return $this->status === 'doing' && $this->due_date !== null && $this->due_date->isBefore(today());
    }
}
