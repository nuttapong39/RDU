<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A person an admin allowed to record case reviews and improvement plans. Admins are not included automatically. */
class CaseReviewer extends Model
{
    protected $fillable = ['user_id', 'granted_by'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function allows(?User $user): bool
    {
        return $user !== null && static::where('user_id', $user->id)->exists();
    }
}
