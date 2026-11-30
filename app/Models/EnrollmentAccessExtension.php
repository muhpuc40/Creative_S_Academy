<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An admin extending a student's access period by hand (see the migration's comment). */
class EnrollmentAccessExtension extends Model
{
    protected $table = 'enrolled_user_access_extensions';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'previous_expires_at' => 'datetime',
            'new_expires_at' => 'datetime',
            'days_added' => 'integer',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function extendedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'extended_by');
    }
}
