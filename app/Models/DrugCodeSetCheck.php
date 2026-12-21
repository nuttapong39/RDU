<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A drug the checker warned about that a pharmacist chose to keep as it is (docs/plans/pharmacist-review-tools.md). */
class DrugCodeSetCheck extends Model
{
    protected $fillable = ['set_key', 'code', 'user_id'];
}
