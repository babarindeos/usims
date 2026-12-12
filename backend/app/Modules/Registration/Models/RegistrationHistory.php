<?php

namespace App\Modules\Registration\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistrationHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'course_registration_history';

    protected $fillable = ['course_registration_id', 'action', 'detail', 'user_id'];

    protected function casts(): array
    {
        return ['detail' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
