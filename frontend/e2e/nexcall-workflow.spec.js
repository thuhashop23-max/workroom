import { test, expect } from '@playwright/test';
import path from 'path';
import fs from 'fs';

/**
 * 14-Step End-to-End Mock Mode Workflow (Section 30)
 * Completely network-isolated from real ePBX calling.
 */
test('complete 14-step NexCall AI mock campaign workflow', async ({ page }) => {
  // 1. Log in as development administrator
  await page.goto('/login');
  await page.getByPlaceholder('admin@novonex.tech').fill('admin@novonex.local');
  await page.getByPlaceholder('••••••••••••').fill('NexCall@Dev2026!');
  await page.getByRole('button', { name: /Sign In/i }).click();
  await expect(page.getByText(/Executive Dashboard/i)).toBeVisible();
  await expect(page.getByText(/MOCK MODE/i).first()).toBeVisible();

  // 2 & 3. Import synthetic student list & confirm eligibility for mock testing
  await page.goto('/import-students');
  const tmpCsv = path.join(process.cwd(), 'e2e-sample-students.csv');
  fs.writeFileSync(
    tmpCsv,
    [
      'full_name,mobile_number,university,department,interested_course,consent_status',
      'E2E Student One,+8801788000101,UIU,CSE,DSA Bootcamp,verified',
      'E2E Student Two,8801888000102,DIU,CSE,DSA Bootcamp,verified',
      'E2E Student Three,01988000103,NSU,ECE,DSA Bootcamp,pending',
    ].join('\n')
  );

  await page.locator('input[type="file"]').setInputFiles(tmpCsv);
  await expect(page.getByText(/Step 2: Preview Imported Rows/i)).toBeVisible();
  await page.getByRole('button', { name: /Next: Map Columns/i }).click();
  await page.getByRole('button', { name: /Validate Mapped Columns/i }).click();
  await expect(page.getByText(/Validation & Import Summary/i)).toBeVisible();
  await page.getByRole('button', { name: /Next: Duplicate & Consent Rules/i }).click();
  await page.getByRole('button', { name: /Confirm & Run Import/i }).click();
  await expect(page.getByText(/Step 8: Import Results/i)).toBeVisible();
  fs.unlinkSync(tmpCsv);

  // 4. Create a student group
  await page.goto('/groups');
  await page.getByRole('button', { name: /Create Group/i }).click();
  await page.getByPlaceholder('e.g., UIU CSE Students').fill('E2E Mock Cohort');
  await page.getByRole('button', { name: /Save Group/i }).click();
  await expect(page.getByText('E2E Mock Cohort').first()).toBeVisible();

  // 5. Create a voice template
  await page.goto('/voice-templates');
  await page.getByRole('button', { name: /New Voice Template/i }).click();
  await page.locator('form input').first().fill('E2E Bangla IVR Template');
  await page.getByRole('button', { name: /Save Template/i }).click();
  await expect(page.getByText('E2E Bangla IVR Template')).toBeVisible();

  // 6 & 7. Create a campaign & launch in mock mode
  await page.goto('/campaigns/create');
  await page.getByPlaceholder('e.g., Spring 2026 DSA Bootcamp Promotion').fill('E2E Mock Voice Campaign');
  await page.getByRole('button', { name: /Next Step/i }).click(); // Step 2 Audience (all_eligible default)
  await page.getByRole('button', { name: /Next Step/i }).click(); // Step 3 Voice
  await page.getByRole('button', { name: /Next Step/i }).click(); // Step 4 Call Settings
  await page.getByRole('button', { name: /Save Draft & Continue/i }).click(); // Step 5 Preview
  await expect(page.getByText(/Step 5: Script Preview/i)).toBeVisible();
  await page.getByRole('button', { name: /Next Step/i }).click(); // Step 6 Review
  await page.getByRole('button', { name: /Confirm & Launch Campaign/i }).click();
  await page.getByRole('button', { name: /Launch Campaign/i }).click();

  // 8–11. Verify campaign detail, processed recipients & analytics
  await expect(page.getByText(/Audience Snapshot Recipients/i)).toBeVisible();
  await expect(page.getByText(/Confirmation Rate/i)).toBeVisible();

  // 12 & 13. Navigate to Interested Students Follow-up CRM
  await page.goto('/interested-students');
  await expect(page.getByText(/Interested Students CRM/i)).toBeVisible();

  // 14. Verify complete call history
  await page.goto('/calls');
  await expect(page.getByText(/Call History & CDR Reconciliation/i)).toBeVisible();
});
