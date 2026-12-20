<?php

namespace App\Http\Controllers\Api;

use App\Enums\CampaignType;
use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\VoiceTemplate;
use App\Services\ActivityLogService;
use App\Services\ScriptTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class VoiceTemplateController extends Controller
{
    public function __construct(
        private readonly ScriptTemplateService $scriptService,
        private readonly ActivityLogService $activityLog,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $templates = VoiceTemplate::query()
            ->when($request->query('language'), fn ($q, $l) => $q->where('language', $l))
            ->when($request->query('campaign_type'), fn ($q, $t) => $q->where('campaign_type', $t))
            ->when($request->query('search'), fn ($q, $s) => $q->where('name', 'like', "%{$s}%")->orWhere('script_body', 'like', "%{$s}%"))
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'data' => $templates,
            'meta' => [
                'supported_variables' => $this->scriptService->supportedVariables(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'language' => ['required', 'in:bn,en'],
            'campaign_type' => ['required', 'in:'.implode(',', CampaignType::values())],
            'script_body' => ['required', 'string', 'max:2000'],
            'confirm_message' => ['nullable', 'string', 'max:1000'],
            'cancel_message' => ['nullable', 'string', 'max:1000'],
            'custom_audio_url' => ['nullable', 'url', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $check = $this->scriptService->validateScript(
            $validated['script_body'],
            $validated['confirm_message'] ?? null,
            $validated['cancel_message'] ?? null
        );
        if (! $check['valid']) {
            throw ValidationException::withMessages(['script_body' => $check['errors']]);
        }

        $this->scriptService->validateAudioUrl($validated['custom_audio_url'] ?? null);

        $template = VoiceTemplate::create([
            ...$validated,
            'detected_variables' => $check['variables'],
            'created_by' => $request->user()?->id,
        ]);

        $this->activityLog->log('template.created', "Created voice template '{$template->name}'.", $request->user(), $template);

        return response()->json([
            'success' => true,
            'message' => 'Voice template created.',
            'data' => $template,
        ], 201);
    }

    public function update(Request $request, VoiceTemplate $voiceTemplate): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'language' => ['sometimes', 'required', 'in:bn,en'],
            'campaign_type' => ['sometimes', 'required', 'in:'.implode(',', CampaignType::values())],
            'script_body' => ['sometimes', 'required', 'string', 'max:2000'],
            'confirm_message' => ['nullable', 'string', 'max:1000'],
            'cancel_message' => ['nullable', 'string', 'max:1000'],
            'custom_audio_url' => ['nullable', 'url', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $scriptBody = $validated['script_body'] ?? $voiceTemplate->script_body;
        $confirmMsg = array_key_exists('confirm_message', $validated) ? $validated['confirm_message'] : $voiceTemplate->confirm_message;
        $cancelMsg = array_key_exists('cancel_message', $validated) ? $validated['cancel_message'] : $voiceTemplate->cancel_message;

        $check = $this->scriptService->validateScript($scriptBody, $confirmMsg, $cancelMsg);
        if (! $check['valid']) {
            throw ValidationException::withMessages(['script_body' => $check['errors']]);
        }

        if (array_key_exists('custom_audio_url', $validated)) {
            $this->scriptService->validateAudioUrl($validated['custom_audio_url']);
        }

        $voiceTemplate->update([
            ...$validated,
            'detected_variables' => $check['variables'],
        ]);

        $this->activityLog->log('template.updated', "Updated voice template '{$voiceTemplate->name}'.", $request->user(), $voiceTemplate);

        return response()->json([
            'success' => true,
            'message' => 'Voice template updated.',
            'data' => $voiceTemplate->fresh(),
        ]);
    }

    public function destroy(Request $request, VoiceTemplate $voiceTemplate): JsonResponse
    {
        $name = $voiceTemplate->name;
        $voiceTemplate->delete();
        $this->activityLog->log('template.deleted', "Deleted voice template '{$name}'.", $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Voice template deleted.',
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'script_body' => ['required', 'string', 'max:2000'],
            'confirm_message' => ['nullable', 'string', 'max:1000'],
            'cancel_message' => ['nullable', 'string', 'max:1000'],
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
            'context' => ['nullable', 'array'],
        ]);

        $check = $this->scriptService->validateScript(
            $validated['script_body'],
            $validated['confirm_message'] ?? null,
            $validated['cancel_message'] ?? null
        );

        $student = ! empty($validated['student_id']) ? Student::query()->find($validated['student_id']) : null;
        $resolved = $check['valid']
            ? $this->scriptService->resolve($validated['script_body'], $student, $validated['context'] ?? [], false)
            : null;

        return response()->json([
            'success' => true,
            'data' => [
                'valid' => $check['valid'],
                'errors' => $check['errors'],
                'variables' => $check['variables'],
                'resolved_script' => $resolved,
                'character_count' => $resolved !== null ? mb_strlen($resolved) : mb_strlen($validated['script_body']),
                'tts_preview_notice' => 'ePBX synthesizes AI TTS during outbound call playback. Use an explicitly authorized Test Call to hear the exact live voice output.',
            ],
        ]);
    }
}
