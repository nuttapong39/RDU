<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CaseReview extends Model
{
    /** result => Thai label */
    public const RESULTS = [
        'reasonable'   => 'สมเหตุผล',
        'unreasonable' => 'ไม่สมเหตุผล',
        'miscoded'     => 'ลงรหัสผิด',
    ];

    protected $fillable = ['kpi_code', 'case_key', 'result', 'note', 'user_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
