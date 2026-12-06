<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One row per visit through an affiliate link. Never edited. */
class AffiliateClick extends Model
{
    const UPDATED_AT = null;

    protected $table = 'affiliate_clicks';
    protected $guarded = ['id'];

    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(Affiliate::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_list_id');
    }

    /** The sign-up this click led to, if any (the visitor's latest click when they registered). */
    public function attribution(): HasOne
    {
        return $this->hasOne(AffiliateAttribution::class, 'affiliate_click_id');
    }
}
