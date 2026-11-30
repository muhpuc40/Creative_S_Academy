<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One browser where a student turned on notifications - see the push_subscriptions migration. */
class PushSubscription extends Model
{
    protected $fillable = ['user_type', 'user_id', 'token_id', 'endpoint', 'public_key', 'auth_token'];

    protected $hidden = ['public_key', 'auth_token'];

    public function user(): MorphTo
    {
        return $this->morphTo('user', 'user_type', 'user_id');
    }
}
