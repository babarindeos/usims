<?php

namespace App\Modules\Finance\Models;

use App\Modules\Core\Support\HasUuid;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReconciliationRun extends Model
{
    use HasUuid;

    public const UPDATED_AT = null;

    protected $fillable = ['gateway', 'file_name', 'uploaded_by', 'rows_total', 'matched', 'discrepancies'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ReconciliationLine::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
