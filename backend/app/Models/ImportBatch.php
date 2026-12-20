<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportBatch extends Model
{
    protected $fillable = [
        'batch_uuid',
        'original_filename',
        'stored_path',
        'status',
        'duplicate_strategy',
        'mark_consent_verified',
        'consent_source',
        'target_group_id',
        'column_mapping',
        'total_rows',
        'valid_rows',
        'invalid_rows',
        'duplicate_rows',
        'existing_contacts',
        'missing_consent_rows',
        'imported_count',
        'updated_count',
        'skipped_count',
        'error_report_path',
        'failure_reason',
        'created_by',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'mark_consent_verified' => 'boolean',
            'column_mapping' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function targetGroup(): BelongsTo
    {
        return $this->belongsTo(StudentGroup::class, 'target_group_id');
    }
}
