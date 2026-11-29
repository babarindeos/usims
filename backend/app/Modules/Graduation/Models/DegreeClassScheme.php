<?php

namespace App\Modules\Graduation\Models;

use App\Modules\Audit\Models\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DegreeClassScheme extends Model
{
    use Auditable;

    protected $fillable = ['code', 'name', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function classes(): HasMany
    {
        return $this->hasMany(DegreeClass::class)->orderByDesc('min_cgpa');
    }

    /** The highest class whose minimum the CGPA reaches, or null when it reaches none. */
    public function classFor(?float $cgpa): ?string
    {
        if ($cgpa === null) {
            return null;
        }

        return $this->classes->first(fn (DegreeClass $c) => round($cgpa, 2) >= (float) $c->min_cgpa)?->name;
    }
}
