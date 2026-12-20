<?php

namespace Tests\Feature;

use App\Enums\ConsentStatus;
use App\Models\Student;
use App\Models\User;
use App\Services\PhoneNormalizer;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class StudentAndImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('email', 'admin@novonex.local')->firstOrFail();
    }

    public function test_bangladeshi_phone_normalization_and_validation(): void
    {
        $this->assertSame('01712345678', PhoneNormalizer::normalizeAndValidate('+8801712345678'));
        $this->assertSame('01712345678', PhoneNormalizer::normalizeAndValidate('8801712345678'));
        $this->assertSame('01712345678', PhoneNormalizer::normalizeAndValidate('01712-345678'));
        $this->assertSame('01712345678', PhoneNormalizer::normalizeAndValidate('০১৭১২৩৪৫৬৭৮'));
        $this->assertNull(PhoneNormalizer::normalizeAndValidate('01212345678')); // invalid prefix 012
        $this->assertNull(PhoneNormalizer::normalizeAndValidate('12345'));
        $this->assertSame("'=cmd|'/C calc'!A0", PhoneNormalizer::sanitizeSpreadsheetCell("=cmd|'/C calc'!A0"));
    }

    public function test_student_creation_duplicate_detection_and_suppression(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        // Create with +880 format -> stored normalized
        $create = $this->postJson('/api/students', [
            'full_name' => 'Rahim Uddin',
            'mobile_number' => '+8801712345678',
            'university' => 'UIU',
            'department' => 'CSE',
            'consent_status' => 'verified',
            'consent_source' => 'Web Form',
        ])->assertCreated();

        $studentId = $create->json('data.id');
        $this->assertSame('01712345678', $create->json('data.mobile_number'));
        $this->assertTrue($create->json('data.is_marketing_eligible'));

        // Duplicate detection with 880 format
        $this->postJson('/api/students', [
            'full_name' => 'Rahim Duplicate',
            'mobile_number' => '8801712345678',
        ])->assertStatus(422)->assertJsonValidationErrors('mobile_number');

        // Suppressing student makes them ineligible and revokes consent
        $this->postJson('/api/suppression', [
            'phone_number' => '01712345678',
            'reason' => 'Student opted out permanently',
        ])->assertCreated();

        $student = Student::query()->findOrFail($studentId);
        $this->assertFalse($student->isMarketingEligible());
        $this->assertSame(ConsentStatus::REVOKED, $student->consent_status);
    }

    public function test_csv_import_validates_duplicates_and_marks_missing_consent_ineligible(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        Student::create([
            'full_name' => 'Existing Student',
            'mobile_number' => '01799999999',
            'consent_status' => ConsentStatus::REVOKED,
        ]);

        $csv = implode("\n", [
            'full_name,mobile_number,university,consent_status',
            'Verified One,+8801711111111,UIU,verified',
            'No Consent Two,8801822222222,DIU,',
            'Duplicate In File,01711111111,UIU,verified',
            'Invalid Number,01200000000,NSU,verified',
            'Existing Contact,01799999999,BRACU,verified',
        ]);

        $file = UploadedFile::fake()->createWithContent('students.csv', $csv);

        $preview = $this->postJson('/api/imports/students/preview', [
            'file' => $file,
        ])->assertCreated();

        $batchId = $preview->json('data.batch.id');
        $this->assertSame(5, $preview->json('data.summary.total_rows'));
        $this->assertSame(1, $preview->json('data.summary.invalid_rows'));
        $this->assertSame(1, $preview->json('data.summary.duplicate_rows'));
        $this->assertSame(1, $preview->json('data.summary.existing_contacts'));
        $this->assertSame(1, $preview->json('data.summary.missing_consent_rows'));

        // Confirm import (QUEUE_CONNECTION=sync runs ProcessStudentImportJob immediately)
        $this->postJson('/api/imports/students/confirm', [
            'import_batch_id' => $batchId,
            'duplicate_strategy' => 'skip',
            'mark_consent_verified' => false,
        ])->assertOk();

        $status = $this->getJson("/api/imports/{$batchId}")->assertOk();
        $this->assertSame('completed', $status->json('data.status'));
        $this->assertSame(2, $status->json('data.imported_count'));

        // Verify missing consent student is PENDING (ineligible!)
        $noConsent = Student::query()->where('mobile_number', '01822222222')->firstOrFail();
        $this->assertSame(ConsentStatus::PENDING, $noConsent->consent_status);
        $this->assertFalse($noConsent->isMarketingEligible());

        // Existing student consent must NOT have been overwritten
        $existing = Student::query()->where('mobile_number', '01799999999')->firstOrFail();
        $this->assertSame(ConsentStatus::REVOKED, $existing->consent_status);

        // Error report CSV must be downloadable
        $this->get("/api/imports/{$batchId}/errors")->assertOk();
    }

    public function test_student_group_management(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        $s1 = Student::create(['full_name' => 'A', 'mobile_number' => '01755555551', 'consent_status' => ConsentStatus::VERIFIED]);
        $s2 = Student::create(['full_name' => 'B', 'mobile_number' => '01755555552', 'consent_status' => ConsentStatus::VERIFIED]);

        $groupRes = $this->postJson('/api/groups', [
            'name' => 'UIU CSE Students',
            'student_ids' => [$s1->id],
        ])->assertCreated();

        $groupId = $groupRes->json('data.id');

        $this->postJson("/api/groups/{$groupId}/members", [
            'student_ids' => [$s2->id],
        ])->assertOk()->assertJsonPath('data.members_count', 2);

        $this->deleteJson("/api/groups/{$groupId}/members/{$s1->id}")->assertOk();

        $this->getJson("/api/groups/{$groupId}")
            ->assertOk()
            ->assertJsonPath('data.group.members_count', 1);
    }
}
