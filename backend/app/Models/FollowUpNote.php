<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FollowUpNote extends Model
{
    protected $fillable = [
        'follow_up_task_id',
        'student_id',
        'user_id',
        'note',
        'outcome_tag',
    ];

    public function task(): BelongsTo
    {
        return $this->belongsTo(FollowUpTask::class, 'follow_up_task_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
