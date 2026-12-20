<?php

namespace App\Services;

use App\Models\Student;
use Illuminate\Validation\ValidationException;

class ScriptTemplateService
{
    public function supportedVariables(): array
    {
        return config('nexcall.supported_template_variables', [
            'student_name',
            'course_name',
            'university',
            'batch',
            'campaign_name',
            'organization_name',
            'event_date',
            'support_number',
        ]);
    }

    /**
     * Extract unique {{variable}} placeholders from one or more script strings.
     */
    public function extractVariables(string ...$texts): array
    {
        $found = [];
        foreach ($texts as $text) {
            if (preg_match_all('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/u', $text, $matches)) {
                foreach ($matches[1] as $var) {
                    $found[] = $var;
                }
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * Validate that every {{variable}} in the script is in the supported list
     * and check for malformed braces.
     *
     * @return array{valid: bool, variables: array<int, string>, unsupported: array<int, string>, errors: array<int, string>}
     */
    public function validateScript(string $script, ?string $confirmText = null, ?string $cancelText = null): array
    {
        $allTexts = array_filter([$script, $confirmText, $cancelText], fn ($t) => $t !== null && $t !== '');
        $variables = $this->extractVariables(...$allTexts);
        $supported = $this->supportedVariables();
        $unsupported = array_values(array_diff($variables, $supported));

        $errors = [];
        if ($unsupported !== []) {
            $errors[] = 'Unsupported template variables: '.implode(', ', array_map(fn ($v) => '{{'.$v.'}}', $unsupported));
        }

        foreach ($allTexts as $text) {
            $stripped = preg_replace('/\{\{\s*[a-zA-Z0-9_]+\s*\}\}/u', '', $text);
            if (str_contains((string) $stripped, '{{') || str_contains((string) $stripped, '}}')) {
                $errors[] = 'Malformed template braces detected. Use {{variable_name}} format.';
                break;
            }
        }

        return [
            'valid' => $errors === [],
            'variables' => $variables,
            'unsupported' => $unsupported,
            'errors' => $errors,
        ];
    }

    /**
     * Resolve template variables for a specific student and campaign context.
     *
     * @throws ValidationException
     */
    public function resolve(string $script, ?Student $student = null, array $context = [], bool $strict = false): string
    {
        $validation = $this->validateScript($script);
        if (! $validation['valid']) {
            throw ValidationException::withMessages(['voice_script' => $validation['errors']]);
        }

        $values = [
            'student_name' => ($student && trim((string) $student->full_name) !== '')
                ? $student->full_name
                : ($context['student_name'] ?? 'Student'),
            'course_name' => ($student && trim((string) $student->interested_course) !== '')
                ? $student->interested_course
                : ($context['course_name'] ?? ''),
            'university' => ($student && trim((string) $student->university) !== '')
                ? $student->university
                : ($context['university'] ?? ''),
            'batch' => ($student && trim((string) $student->batch) !== '')
                ? $student->batch
                : ($context['batch'] ?? ''),
            'campaign_name' => $context['campaign_name'] ?? '',
            'organization_name' => $context['organization_name'] ?? config('nexcall.organization_name', 'NovoNex'),
            'event_date' => $context['event_date'] ?? '',
            'support_number' => $context['support_number'] ?? config('nexcall.support_number', '01700000000'),
        ];

        $missing = [];
        $resolved = preg_replace_callback('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/u', function (array $m) use ($values, &$missing) {
            $key = $m[1];
            $val = trim((string) ($values[$key] ?? ''));
            if ($val === '') {
                $missing[] = $key;
            }

            return $val;
        }, $script);

        if ($strict && $missing !== []) {
            $missingUnique = array_unique($missing);
            throw ValidationException::withMessages([
                'voice_script' => ['Missing values for template variables: '.implode(', ', $missingUnique)],
            ]);
        }

        return trim(preg_replace('/\s{2,}/u', ' ', (string) $resolved) ?? '');
    }

    /**
     * Validate an optional custom_audio_url for provider-accessible HTTPS MP3/WAV playback.
     */
    public function validateAudioUrl(?string $url): void
    {
        if ($url === null || trim($url) === '') {
            return;
        }

        $parsed = parse_url(trim($url));
        if (! $parsed || ($parsed['scheme'] ?? '') !== 'https') {
            throw ValidationException::withMessages([
                'custom_audio_url' => ['Audio URL must use HTTPS so ePBX can securely fetch the audio file.'],
            ]);
        }

        $host = strtolower((string) ($parsed['host'] ?? ''));
        if ($host === '' || in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)) {
            throw ValidationException::withMessages([
                'custom_audio_url' => ['Audio URL must be publicly reachable over HTTPS, not localhost.'],
            ]);
        }

        $path = strtolower((string) ($parsed['path'] ?? ''));
        $ext = pathinfo($path, PATHINFO_EXTENSION);
        $allowed = config('nexcall.allowed_audio_extensions', ['mp3', 'wav']);
        if (! in_array($ext, $allowed, true)) {
            throw ValidationException::withMessages([
                'custom_audio_url' => ['Audio URL must point to an .mp3 or .wav file.'],
            ]);
        }
    }
}
