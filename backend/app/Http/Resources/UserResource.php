<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $primaryRole = $this->roles->first();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'is_active' => (bool) $this->is_active,
            'timezone' => $this->timezone ?? config('app.timezone'),
            'last_login_at' => $this->last_login_at?->timezone(config('nexcall.timezone', 'Asia/Dhaka'))?->toIso8601String(),
            'created_at' => $this->created_at?->timezone(config('nexcall.timezone', 'Asia/Dhaka'))?->toIso8601String(),
            'primary_role' => $primaryRole ? [
                'name' => $primaryRole->name,
                'display_name' => $primaryRole->display_name,
            ] : null,
            'roles' => $this->roles->map(fn ($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'display_name' => $r->display_name,
            ])->values(),
            'permissions' => $this->permissionNames(),
            'masks_phone_numbers' => $this->shouldMaskPhoneNumbers(),
        ];
    }
}
