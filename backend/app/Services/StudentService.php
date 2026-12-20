<?php

namespace App\Services;

use App\Enums\ConsentStatus;
use App\Models\Student;
use App\Models\StudentConsent;
use App\Models\SuppressionEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentService
{
    public function __construct(private readonly ActivityLogService $activityLog) {}

    public function create(array $data, ?User $actor = null): Student
    {
        $normalized = PhoneNormalizer::normalizeAndValidate($data['mobile_number'] ?? null);
        if (! $normalized) {
            throw ValidationException::withMessages([
                'mobile_number' => ['Please enter a valid Bangladeshi mobile number (e.g., 01712345678 or +8801712345678).'],
            ]);
        }

        if (Student::query()->where('mobile_number', $normalized)->exists()) {
            throw ValidationException::withMessages([
                'mobile_number' => ["A student with mobile number {$normalized} already exists."],
            ]);
        }

        $altNormalized = null;
        if (! empty($data['alt_mobile_number'])) {
            $altNormalized = PhoneNormalizer::normalizeAndValidate($data['alt_mobile_number']);
            if (! $altNormalized) {
                throw ValidationException::withMessages([
                    'alt_mobile_number' => ['Alternative mobile number must be a valid Bangladeshi mobile number.'],
                ]);
            }
        }

        return DB::transaction(function () use ($data, $normalized, $altNormalized, $actor) {
            $consentStatus = ConsentStatus::tryFrom($data['consent_status'] ?? '') ?? ConsentStatus::UNKNOWN;
            $consentedAt = $consentStatus === ConsentStatus::VERIFIED
                ? ($data['consented_at'] ?? now())
                : null;

            $student = Student::create([
                'full_name' => trim($data['full_name']),
                'mobile_number' => $normalized,
                'alt_mobile_number' => $altNormalized,
                'email' => ! empty($data['email']) ? strtolower(trim($data['email'])) : null,
                'university' => $data['university'] ?? null,
                'department' => $data['department'] ?? null,
                'batch' => $data['batch'] ?? null,
                'student_code' => $data['student_code'] ?? null,
                'interested_course' => $data['interested_course'] ?? null,
                'district' => $data['district'] ?? null,
                'lead_source' => $data['lead_source'] ?? 'Manual Entry',
                'consent_status' => $consentStatus,
                'consent_source' => $data['consent_source'] ?? ($consentStatus === ConsentStatus::VERIFIED ? 'Manual Admin Verification' : null),
                'consented_at' => $consentedAt,
                'tags' => $data['tags'] ?? [],
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor?->id,
            ]);

            StudentConsent::create([
                'student_id' => $student->id,
                'status' => $consentStatus,
                'source' => $student->consent_source ?? 'Initial Creation',
                'notes' => $data['consent_notes'] ?? 'Initial student consent status recorded.',
                'recorded_by' => $actor?->id,
                'recorded_at' => $consentedAt ?? now(),
            ]);

            if (! empty($data['group_ids']) && is_array($data['group_ids'])) {
                $pivotData = [];
                foreach ($data['group_ids'] as $groupId) {
                    $pivotData[$groupId] = ['added_by' => $actor?->id];
                }
                $student->groups()->sync($pivotData);
            }

            $this->activityLog->log('student.created', "Created student {$student->full_name} ({$student->mobile_number}).", $actor, $student);

            return $student->load(['groups', 'suppression']);
        });
    }

    public function update(Student $student, array $data, ?User $actor = null): Student
    {
        if (array_key_exists('mobile_number', $data)) {
            $normalized = PhoneNormalizer::normalizeAndValidate($data['mobile_number']);
            if (! $normalized) {
                throw ValidationException::withMessages([
                    'mobile_number' => ['Please enter a valid Bangladeshi mobile number.'],
                ]);
            }

            $duplicate = Student::query()
                ->where('mobile_number', $normalized)
                ->where('id', '!=', $student->id)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'mobile_number' => ["Another student already uses {$normalized}. Use merge instead of duplicating."],
                ]);
            }

            $data['mobile_number'] = $normalized;
        }

        if (array_key_exists('alt_mobile_number', $data) && $data['alt_mobile_number']) {
            $altNormalized = PhoneNormalizer::normalizeAndValidate($data['alt_mobile_number']);
            if (! $altNormalized) {
                throw ValidationException::withMessages([
                    'alt_mobile_number' => ['Alternative mobile number must be a valid Bangladeshi mobile number.'],
                ]);
            }
            $data['alt_mobile_number'] = $altNormalized;
        }

        return DB::transaction(function () use ($student, $data, $actor) {
            $oldConsent = $student->consent_status;
            $newConsent = isset($data['consent_status'])
                ? (ConsentStatus::tryFrom($data['consent_status']) ?? $oldConsent)
                : $oldConsent;

            $updatable = collect($data)->only([
                'full_name', 'mobile_number', 'alt_mobile_number', 'email',
                'university', 'department', 'batch', 'student_code',
                'interested_course', 'district', 'lead_source', 'tags', 'notes',
            ])->toArray();

            if ($newConsent !== $oldConsent) {
                $updatable['consent_status'] = $newConsent;
                $updatable['consent_source'] = $data['consent_source'] ?? $student->consent_source ?? 'Admin Update';
                if ($newConsent === ConsentStatus::VERIFIED) {
                    $updatable['consented_at'] = $data['consented_at'] ?? now();
                }
            }

            $student->update($updatable);

            if ($newConsent !== $oldConsent) {
                StudentConsent::create([
                    'student_id' => $student->id,
                    'status' => $newConsent,
                    'source' => $data['consent_source'] ?? 'Admin Profile Update',
                    'notes' => $data['consent_notes'] ?? "Changed from {$oldConsent->value} to {$newConsent->value}",
                    'recorded_by' => $actor?->id,
                    'recorded_at' => now(),
                ]);
            }

            if (array_key_exists('group_ids', $data) && is_array($data['group_ids'])) {
                $pivotData = [];
                foreach ($data['group_ids'] as $groupId) {
                    $pivotData[$groupId] = ['added_by' => $actor?->id];
                }
                $student->groups()->sync($pivotData);
            }

            $this->activityLog->log('student.updated', "Updated student {$student->full_name}.", $actor, $student);

            return $student->fresh(['groups', 'consents', 'suppression']);
        });
    }

    /**
     * Safely merge a source student record into a primary student record after user review.
     * Preserves consent history (never downgrades revoked consent!) and merges groups & notes.
     */
    public function merge(Student $primary, Student $secondary, ?User $actor = null): Student
    {
        if ($primary->id === $secondary->id) {
            throw ValidationException::withMessages(['secondary_id' => ['Cannot merge a student with themselves.']]);
        }

        return DB::transaction(function () use ($primary, $secondary, $actor) {
            $fillFields = [
                'alt_mobile_number', 'email', 'university', 'department',
                'batch', 'student_code', 'interested_course', 'district', 'lead_source',
            ];

            $updates = [];
            foreach ($fillFields as $field) {
                if (empty($primary->{$field}) && ! empty($secondary->{$field})) {
                    $updates[$field] = $secondary->{$field};
                }
            }

            // Preserve revoked consent if either record was explicitly revoked
            if ($secondary->consent_status === ConsentStatus::REVOKED && $primary->consent_status !== ConsentStatus::REVOKED) {
                $updates['consent_status'] = ConsentStatus::REVOKED;
                StudentConsent::create([
                    'student_id' => $primary->id,
                    'status' => ConsentStatus::REVOKED,
                    'source' => 'Merged Contact Revocation Preserved',
                    'notes' => "Preserved revocation from merged student #{$secondary->id}",
                    'recorded_by' => $actor?->id,
                    'recorded_at' => now(),
                ]);
            }

            $mergedTags = array_values(array_unique(array_merge($primary->tags ?? [], $secondary->tags ?? [])));
            $updates['tags'] = $mergedTags;

            if (! empty($secondary->notes)) {
                $updates['notes'] = trim(($primary->notes ? $primary->notes."\n\n" : '')."[Merged #{$secondary->id}]: ".$secondary->notes);
            }

            $primary->update($updates);

            // Merge groups
            $secondaryGroupIds = $secondary->groups()->pluck('student_groups.id')->all();
            if ($secondaryGroupIds !== []) {
                $primary->groups()->syncWithoutDetaching($secondaryGroupIds);
            }

            // Re-point consent history & follow-up notes
            $secondary->consents()->update(['student_id' => $primary->id]);
            $secondary->followUpNotes()->update(['student_id' => $primary->id]);

            // Archive merged duplicate
            $secondary->update(['archived_at' => now()]);

            $this->activityLog->log(
                'student.merged',
                "Merged student #{$secondary->id} into #{$primary->id} ({$primary->full_name}).",
                $actor,
                $primary,
                ['merged_student_id' => $secondary->id]
            );

            return $primary->fresh(['groups', 'consents', 'suppression']);
        });
    }

    public function addToSuppression(string $phone, string $reason, string $source = 'manual', ?User $actor = null): SuppressionEntry
    {
        $normalized = PhoneNormalizer::normalizeAndValidate($phone);
        if (! $normalized) {
            throw ValidationException::withMessages(['phone_number' => ['Invalid Bangladeshi mobile number.']]);
        }

        $student = Student::query()->where('mobile_number', $normalized)->first();

        $entry = SuppressionEntry::updateOrCreate(
            ['phone_number' => $normalized],
            [
                'student_id' => $student?->id,
                'reason' => $reason,
                'source' => $source,
                'scope' => 'global',
                'added_by' => $actor?->id,
                'suppressed_at' => now(),
            ]
        );

        if ($student && $student->consent_status !== ConsentStatus::REVOKED) {
            $student->update(['consent_status' => ConsentStatus::REVOKED]);
            StudentConsent::create([
                'student_id' => $student->id,
                'status' => ConsentStatus::REVOKED,
                'source' => "Suppression ({$source})",
                'notes' => $reason,
                'recorded_by' => $actor?->id,
                'recorded_at' => now(),
            ]);
        }

        $this->activityLog->log('suppression.added', "Added {$normalized} to global suppression list.", $actor, $entry, ['reason' => $reason]);

        return $entry;
    }
}
