<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A day on which a login used the ERP. Staying signed in on the phone does not hide the days after the first. */
class UserActiveDay extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'date', 'first_used_at', 'last_used_at'];

    protected $casts = ['date' => 'date', 'first_used_at' => 'datetime', 'last_used_at' => 'datetime'];

    public static function keep(int $userId): void
    {
        $now = now();
        self::query()->upsert([['user_id' => $userId, 'date' => $now->toDateString(), 'first_used_at' => $now, 'last_used_at' => $now]], ['user_id', 'date'], ['last_used_at']);
    }
}
