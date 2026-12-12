<?php

namespace App\Modules\Lms\Models;

use Illuminate\Database\Eloquent\Model;

class LmsUserMap extends Model
{
    protected $fillable = ['person_id', 'kind', 'external_id', 'username', 'moodle_user_id', 'suspended', 'last_synced_at'];

    protected function casts(): array
    {
        return ['suspended' => 'boolean', 'last_synced_at' => 'datetime'];
    }
}
