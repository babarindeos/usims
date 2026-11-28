<?php

namespace App\Modules\Results\Models;

use App\Modules\Audit\Models\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GradingScale extends Model
{
    use Auditable;

    protected $fillable = ['code', 'name', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function bands(): HasMany
    {
        return $this->hasMany(GradeBand::class)->orderByDesc('min_score');
    }

    /** The band a total falls in; totals are rounded to whole marks first, as on a printed sheet. */
    public function bandFor(float $total): ?GradeBand
    {
        $mark = round($total);

        return $this->bands->first(fn (GradeBand $b) => $mark >= (float) $b->min_score && $mark <= (float) $b->max_score);
    }
}
