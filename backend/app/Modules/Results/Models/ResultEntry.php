<?php

namespace App\Modules\Results\Models;

use App\Modules\Registry\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResultEntry extends Model
{
    protected $fillable = ['result_sheet_id', 'student_id', 'course_registration_item_id', 'scores', 'remark', 'total', 'grade', 'point', 'passed', 'entered_by'];

    protected function casts(): array
    {
        return ['scores' => 'array', 'passed' => 'boolean', 'total' => 'float', 'point' => 'float'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function sheet(): BelongsTo
    {
        return $this->belongsTo(ResultSheet::class, 'result_sheet_id');
    }
}
