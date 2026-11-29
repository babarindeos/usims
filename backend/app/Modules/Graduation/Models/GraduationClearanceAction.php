<?php

namespace App\Modules\Graduation\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GraduationClearanceAction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['graduation_clearance_id', 'from_status', 'to_status', 'remarks', 'user_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
