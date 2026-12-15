<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A HOSxP user allowed to manage the system (CONTEXT.md "ผู้ดูแลระบบ"). */
class SystemAdmin extends Model
{
    protected $fillable = ['username', 'name'];

    public static function normalize(string $username): string
    {
        return strtolower(trim($username));
    }

    public static function isAdmin(?string $username): bool
    {
        return $username !== null && $username !== '' && static::where('username', static::normalize($username))->exists();
    }
}
