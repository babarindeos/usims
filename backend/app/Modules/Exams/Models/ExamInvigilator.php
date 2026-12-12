<?php

namespace App\Modules\Exams\Models;

use App\Modules\Staff\Models\Staff;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamInvigilator extends Model
{
    protected $fillable = ['exam_paper_id', 'staff_id', 'role'];

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function paper(): BelongsTo
    {
        return $this->belongsTo(ExamPaper::class, 'exam_paper_id');
    }
}
