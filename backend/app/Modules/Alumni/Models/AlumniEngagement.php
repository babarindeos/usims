<?php

namespace App\Modules\Alumni\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlumniEngagement extends Model
{
    use Auditable;

    public const KINDS = ['event', 'mentoring', 'donation_pledge', 'survey', 'career_update', 'other'];

    protected $fillable = ['alumnus_id', 'kind', 'title', 'occurred_on', 'notes', 'recorded_by'];

    protected function casts(): array
    {
        return ['occurred_on' => 'date'];
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
