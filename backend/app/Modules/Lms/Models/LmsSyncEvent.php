<?php

namespace App\Modules\Lms\Models;

use App\Modules\Core\Support\HasUuid;
use Illuminate\Database\Eloquent\Model;

class LmsSyncEvent extends Model
{
    use HasUuid;

    protected $fillable = ['type', 'summary', 'payload', 'status', 'attempts', 'next_attempt_at', 'last_error', 'result', 'succeeded_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'result' => 'array', 'next_attempt_at' => 'datetime', 'succeeded_at' => 'datetime'];
    }
}
