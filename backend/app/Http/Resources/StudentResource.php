<?php

namespace App\Http\Resources;

use App\Services\PhoneNormalizer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $mask = (bool) $request->user()?->shouldMaskPhoneNumbers();
        $tz = config('nexcall.timezone', 'Asia/Dhaka');

        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'mobile_number' => $mask ? PhoneNormalizer::mask($this->mobile_number) : $this->mobile_number,
            'alt_mobile_number' => $mask ? PhoneNormalizer::mask($this->alt_mobile_number) : $this->alt_mobile_number,
            'email' => $this->email,
            'university' => $this->university,
            'department' => $this->department,
            'batch' => $this->batch,
            'student_code' => $this->student_code,
            'interested_course' => $this->interested_course,
            'district' => $this->district,
            'lead_source' => $this->lead_source,
            'consent_status' => $this->consent_status?->value ?? $this->consent_status,
            'consent_source' => $this->consent_source,
            'consented_at' => $this->consented_at?->timezone($tz)?->toIso8601String(),
            'is_suppressed' => $this->isSuppressed(),
            'is_marketing_eligible' => $this->isMarketingEligible(),
            'tags' => $this->tags ?? [],
            'notes' => $this->notes,
            'archived_at' => $this->archived_at?->timezone($tz)?->toIso8601String(),
            'created_at' => $this->created_at?->timezone($tz)?->toIso8601String(),
            'updated_at' => $this->updated_at?->timezone($tz)?->toIso8601String(),
            'groups' => $this->whenLoaded('groups', fn () => $this->groups->map(fn ($g) => [
                'id' => $g->id,
                'name' => $g->name,
                'color' => $g->color,
            ])->values()),
            'consents' => $this->whenLoaded('consents', fn () => $this->consents->map(fn ($c) => [
                'id' => $c->id,
                'status' => $c->status?->value ?? $c->status,
                'source' => $c->source,
                'notes' => $c->notes,
                'recorded_at' => $c->recorded_at?->timezone($tz)?->toIso8601String(),
            ])->values()),
        ];
    }
}
