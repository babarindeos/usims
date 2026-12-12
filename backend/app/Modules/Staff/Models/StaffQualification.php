<?php

namespace App\Modules\Staff\Models;

use App\Modules\Audit\Models\Auditable;
use Illuminate\Database\Eloquent\Model;

class StaffQualification extends Model
{
    use Auditable;

    public const KINDS = ['qualification', 'certification', 'membership', 'publication'];

    protected $fillable = ['staff_id', 'kind', 'title', 'institution', 'field', 'year'];
}
