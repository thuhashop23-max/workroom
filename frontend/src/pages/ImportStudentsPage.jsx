import React, { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Upload, FileSpreadsheet, Download, CheckCircle2, AlertTriangle, ArrowRight } from 'lucide-react';
import api, { downloadApiFile, extractErrorMessage } from '../services/api';
import { useToast } from '../contexts/ToastContext';
import { Button, Card, Input, PageHeader, Select, StatusBadge } from '../components/ui/Primitives';

const DB_FIELD_OPTIONS = [
  { value: '', label: '— Ignore Column —' },
  { value: 'full_name', label: 'Full Name' },
  { value: 'mobile_number', label: 'Mobile Number (Required)' },
  { value: 'alt_mobile_number', label: 'Alternative Mobile' },
  { value: 'email', label: 'Email' },
  { value: 'university', label: 'University / Institution' },
  { value: 'department', label: 'Department' },
  { value: 'batch', label: 'Batch' },
  { value: 'student_code', label: 'Student ID' },
  { value: 'interested_course', label: 'Interested Course' },
  { value: 'district', label: 'District' },
  { value: 'lead_source', label: 'Lead Source' },
  { value: 'consent_status', label: 'Marketing Consent Status' },
  { value: 'consent_source', label: 'Consent Source' },
  { value: 'notes', label: 'Notes' },
];

export default function ImportStudentsPage() {
  const toast = useToast();
  const queryClient = useQueryClient();

  const [step, setStep] = useState(1);
  const [uploading, setUploading] = useState(false);
  const [confirming, setConfirming] = useState(false);
  const [previewData, setPreviewData] = useState(null);
  const [mapping, setMapping] = useState({});
  const [duplicateStrategy, setDuplicateStrategy] = useState('skip');
  const [markConsentVerified, setMarkConsentVerified] = useState(false);
  const [consentSource, setConsentSource] = useState('');
  const [targetGroupId, setTargetGroupId] = useState('');
  const [finalBatch, setFinalBatch] = useState(null);

  const { data: groups } = useQuery({
    queryKey: ['groups'],
    queryFn: async () => (await api.get('/groups')).data.data,
  });

  const { data: recentBatches } = useQuery({
    queryKey: ['import-batches'],
    queryFn: async () => (await api.get('/imports')).data.data,
  });

  const handleFileUpload = async (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    setUploading(true);
    try {
      const fd = new FormData();
      fd.append('file', file);
      const { data } = await api.post('/imports/students/preview', fd, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
      setPreviewData(data.data);
      setMapping(data.data.suggested_mapping || {});
      setStep(2);
      toast.success('File analyzed! Review preview and column mapping.');
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to parse spreadsheet.'));
    } finally {
      setUploading(false);
    }
  };

  const handleRevalidate = async () => {
    if (!previewData?.batch?.id) return;
    setUploading(true);
    try {
      const { data } = await api.post(`/imports/${previewData.batch.id}/revalidate`, {
        column_mapping: mapping,
      });
      setPreviewData((prev) => ({ ...prev, ...data.data }));
      setStep(4);
    } catch (err) {
      toast.error(extractErrorMessage(err));
    } finally {
      setUploading(false);
    }
  };

  const handleConfirm = async () => {
    if (!previewData?.batch?.id) return;
    setConfirming(true);
    try {
      await api.post('/imports/students/confirm', {
        import_batch_id: previewData.batch.id,
        duplicate_strategy: duplicateStrategy,
        column_mapping: mapping,
        mark_consent_verified: markConsentVerified,
        consent_source: consentSource || undefined,
        target_group_id: targetGroupId ? Number(targetGroupId) : undefined,
      });

      const { data } = await api.get(`/imports/${previewData.batch.id}`);
      setFinalBatch(data.data);
      setStep(8);
      queryClient.invalidateQueries({ queryKey: ['students'] });
      queryClient.invalidateQueries({ queryKey: ['import-batches'] });
      toast.success('Student import submitted!');
    } catch (err) {
      toast.error(extractErrorMessage(err));
    } finally {
      setConfirming(false);
    }
  };

  const summary = previewData?.summary;

  return (
    <div className="space-y-6">
      <PageHeader
        title="Import Students (CSV / XLSX)"
        subtitle="Upload full student spreadsheets or phone-number-only lists with strict Bangladeshi number validation and consent safeguards."
        actions={
          <Button
            variant="secondary"
            size="sm"
            onClick={() => downloadApiFile('/imports/sample-template', 'nexcall-student-import-template.csv')}
          >
            <Download className="w-4 h-4" /> Sample Template (CSV)
          </Button>
        }
      />

      {/* Stepper Bar */}
      <div className="grid grid-cols-4 lg:grid-cols-8 gap-2">
        {[
          '1. Upload', '2. Preview', '3. Map Fields', '4. Validate',
          '5. Summary', '6. Duplicates', '7. Confirm', '8. Results'
        ].map((label, idx) => {
          const sNum = idx + 1;
          const active = step === sNum;
          const done = step > sNum;
          return (
            <div
              key={label}
              className={`px-2.5 py-2 rounded-xl text-[11px] font-semibold text-center border ${
                active
                  ? 'bg-[#6366F1] text-white border-[#6366F1]'
                  : done
                  ? 'bg-green-50 text-[#16A34A] border-green-200 dark:bg-green-950/40 dark:border-green-900'
                  : 'bg-white dark:bg-slate-900 text-[#64748B] border-[#E2E8F0] dark:border-slate-800'
              }`}
            >
              {label}
            </div>
          );
        })}
      </div>

      {/* Step 1: Upload */}
      {step === 1 && (
        <Card className="p-10 text-center border-dashed border-2">
          <div className="w-14 h-14 mx-auto rounded-2xl bg-indigo-50 dark:bg-indigo-950/50 text-[#6366F1] flex items-center justify-center mb-4">
            <FileSpreadsheet className="w-7 h-7" />
          </div>
          <h2 className="text-base font-semibold">Upload CSV or XLSX Spreadsheet</h2>
          <p className="text-xs text-[#64748B] max-w-md mx-auto mt-1 mb-5">
            Supports phone-number-only files or full student rosters. Large files are processed in memory-safe background chunks. Contacts without verified consent are automatically marked ineligible until verified.
          </p>
          <label className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-[#6366F1] hover:bg-[#4338CA] text-white text-sm font-medium cursor-pointer transition-colors">
            <Upload className="w-4 h-4" />
            {uploading ? 'Analyzing Spreadsheet...' : 'Choose CSV / XLSX File'}
            <input type="file" accept=".csv,.xlsx,.xls" className="hidden" onChange={handleFileUpload} disabled={uploading} />
          </label>
        </Card>
      )}

      {/* Step 2: Preview Rows */}
      {step === 2 && previewData && (
        <Card className="p-6 space-y-4">
          <div className="flex items-center justify-between">
            <div>
              <h2 className="text-base font-semibold">Step 2: Preview Imported Rows</h2>
              <p className="text-xs text-[#64748B]">Showing first {previewData.preview_rows.length} rows of {previewData.batch.original_filename}</p>
            </div>
            <Button size="sm" onClick={() => setStep(3)}>
              Next: Map Columns <ArrowRight className="w-4 h-4" />
            </Button>
          </div>
          <div className="overflow-x-auto border border-[#E2E8F0] dark:border-slate-800 rounded-xl">
            <table className="w-full text-xs text-left">
              <thead className="bg-slate-50 dark:bg-slate-800">
                <tr>
                  {previewData.headers.map((h) => (
                    <th key={h} className="px-3 py-2 font-semibold">{h}</th>
                  ))}
                </tr>
              </thead>
              <tbody className="divide-y divide-[#E2E8F0] dark:divide-slate-800">
                {previewData.preview_rows.slice(0, 10).map((row, idx) => (
                  <tr key={idx}>
                    {previewData.headers.map((h) => (
                      <td key={h} className="px-3 py-2 truncate max-w-[180px]">{row[h] || '—'}</td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Card>
      )}

      {/* Step 3: Column Mapping */}
      {step === 3 && previewData && (
        <Card className="p-6 space-y-4">
          <h2 className="text-base font-semibold">Step 3: Map Spreadsheet Headers to Database Fields</h2>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            {previewData.headers.map((header) => (
              <div key={header} className="flex items-center gap-3 p-3 rounded-xl border border-[#E2E8F0] dark:border-slate-800">
                <span className="text-xs font-mono font-semibold flex-1 truncate">{header}</span>
                <div className="w-56">
                  <Select
                    value={mapping[header] || ''}
                    onChange={(e) => setMapping((m) => ({ ...m, [header]: e.target.value }))}
                  >
                    {DB_FIELD_OPTIONS.map((opt) => (
                      <option key={opt.value} value={opt.value}>{opt.label}</option>
                    ))}
                  </Select>
                </div>
              </div>
            ))}
          </div>
          <div className="flex justify-between pt-3">
            <Button variant="secondary" onClick={() => setStep(2)}>Back</Button>
            <Button loading={uploading} onClick={handleRevalidate}>
              Validate Mapped Columns <ArrowRight className="w-4 h-4" />
            </Button>
          </div>
        </Card>
      )}

      {/* Step 4 & 5: Validation & Summary */}
      {(step === 4 || step === 5) && summary && (
        <Card className="p-6 space-y-5">
          <h2 className="text-base font-semibold">Step {step}: Validation & Import Summary</h2>
          <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3">
            {[
              ['Total Rows', summary.total_rows, 'text-[#0F172A] dark:text-white'],
              ['Valid Rows', summary.valid_rows, 'text-[#16A34A]'],
              ['Invalid Rows', summary.invalid_rows, 'text-[#DC2626]'],
              ['Duplicates in File', summary.duplicate_rows, 'text-[#D97706]'],
              ['Existing Contacts', summary.existing_contacts, 'text-[#6366F1]'],
              ['Missing Consent', summary.missing_consent_rows, 'text-[#D97706]'],
            ].map(([label, val, cls]) => (
              <div key={label} className="p-4 rounded-xl border border-[#E2E8F0] dark:border-slate-800 text-center">
                <p className="text-[11px] uppercase font-semibold text-[#64748B]">{label}</p>
                <p className={`text-2xl font-bold mt-1 ${cls}`}>{val}</p>
              </div>
            ))}
          </div>

          {summary.missing_consent_rows > 0 && (
            <div className="flex items-start gap-2.5 p-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-900 text-xs text-amber-800 dark:text-amber-300">
              <AlertTriangle className="w-4 h-4 shrink-0 mt-0.5" />
              <span>
                <strong>Marketing Consent Safeguard:</strong> {summary.missing_consent_rows} row(s) have no verified consent column. By default they will be imported as <code>pending</code> (ineligible for promotional calls until verified).
              </span>
            </div>
          )}

          {(summary.sample_errors || []).length > 0 && (
            <div className="border border-red-200 dark:border-red-900 rounded-xl p-4">
              <p className="text-xs font-semibold text-[#DC2626] mb-2">Sample Validation Errors</p>
              <ul className="space-y-1 text-xs text-[#64748B]">
                {summary.sample_errors.slice(0, 8).map((e, i) => (
                  <li key={i}>Row {e.row}: <code>{e.value || '(empty)'}</code> — {e.reason}</li>
                ))}
              </ul>
            </div>
          )}

          <div className="flex justify-between pt-2">
            <Button variant="secondary" onClick={() => setStep(3)}>Back to Mapping</Button>
            <Button onClick={() => setStep(6)}>Next: Duplicate & Consent Rules <ArrowRight className="w-4 h-4" /></Button>
          </div>
        </Card>
      )}

      {/* Step 6 & 7: Strategy & Confirmation */}
      {(step === 6 || step === 7) && (
        <Card className="p-6 space-y-5">
          <h2 className="text-base font-semibold">Step 6 & 7: Duplicate Strategy & Import Confirmation</h2>

          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <Select
              label="Duplicate Contact Strategy (Existing Phone in CRM)"
              value={duplicateStrategy}
              onChange={(e) => setDuplicateStrategy(e.target.value)}
            >
              <option value="skip">Skip existing contacts (Recommended — safest)</option>
              <option value="update_empty">Fill only empty profile fields (never overwrites consent)</option>
              <option value="update_non_consent">Update non-consent fields (preserves existing consent)</option>
            </Select>

            <Select
              label="Optional: Add Imported Students to Group"
              value={targetGroupId}
              onChange={(e) => setTargetGroupId(e.target.value)}
            >
              <option value="">Do not assign to a group</option>
              {(groups || []).map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
            </Select>
          </div>

          <div className="p-4 rounded-xl border border-[#E2E8F0] dark:border-slate-800 space-y-3">
            <label className="flex items-start gap-2.5 text-xs cursor-pointer">
              <input
                type="checkbox"
                checked={markConsentVerified}
                onChange={(e) => setMarkConsentVerified(e.target.checked)}
                className="mt-0.5"
              />
              <span>
                <strong>I confirm NovoNex holds documented marketing permission for rows in this spreadsheet</strong> (only check if you have verifiable consent records; otherwise leave unchecked to mark rows ineligible until verified).
              </span>
            </label>
            {markConsentVerified && (
              <Input
                label="Verified Consent Source *"
                required
                placeholder="e.g., Spring 2026 Webinar Opt-in Sheet"
                value={consentSource}
                onChange={(e) => setConsentSource(e.target.value)}
              />
            )}
          </div>

          <div className="flex justify-between pt-2">
            <Button variant="secondary" onClick={() => setStep(4)}>Back</Button>
            <Button
              loading={confirming}
              disabled={markConsentVerified && !consentSource.trim()}
              onClick={handleConfirm}
            >
              Confirm & Run Import
            </Button>
          </div>
        </Card>
      )}

      {/* Step 8: Final Results */}
      {step === 8 && finalBatch && (
        <Card className="p-6 space-y-4">
          <div className="flex items-center gap-3">
            <CheckCircle2 className="w-7 h-7 text-[#16A34A]" />
            <div>
              <h2 className="text-base font-semibold">Step 8: Import Results ({finalBatch.original_filename})</h2>
              <p className="text-xs text-[#64748B]">Status: <StatusBadge value={finalBatch.status} /></p>
            </div>
          </div>

          <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div className="p-3 rounded-xl bg-green-50 dark:bg-green-950/40 text-center">
              <p className="text-[11px] text-[#64748B]">Imported</p>
              <p className="text-xl font-bold text-[#16A34A]">{finalBatch.imported_count}</p>
            </div>
            <div className="p-3 rounded-xl bg-indigo-50 dark:bg-indigo-950/40 text-center">
              <p className="text-[11px] text-[#64748B]">Updated</p>
              <p className="text-xl font-bold text-[#6366F1]">{finalBatch.updated_count}</p>
            </div>
            <div className="p-3 rounded-xl bg-slate-100 dark:bg-slate-800 text-center">
              <p className="text-[11px] text-[#64748B]">Skipped</p>
              <p className="text-xl font-bold">{finalBatch.skipped_count}</p>
            </div>
            <div className="p-3 rounded-xl bg-red-50 dark:bg-red-950/40 text-center">
              <p className="text-[11px] text-[#64748B]">Invalid</p>
              <p className="text-xl font-bold text-[#DC2626]">{finalBatch.invalid_rows}</p>
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-3 pt-2">
            {finalBatch.error_report_path && (
              <Button
                variant="secondary"
                size="sm"
                onClick={() => downloadApiFile(`/imports/${finalBatch.id}/errors`, `import-errors-${finalBatch.id}.csv`)}
              >
                <Download className="w-4 h-4" /> Download Error Report (CSV)
              </Button>
            )}
            <Button size="sm" onClick={() => { setStep(1); setPreviewData(null); setFinalBatch(null); }}>
              Import Another File
            </Button>
          </div>
        </Card>
      )}

      {/* Recent Import History */}
      {(recentBatches || []).length > 0 && (
        <Card className="overflow-hidden">
          <div className="px-5 py-3.5 border-b border-[#E2E8F0] dark:border-slate-800">
            <h3 className="text-sm font-semibold">Recent Import Batches</h3>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full text-xs text-left">
              <thead className="bg-slate-50 dark:bg-slate-800/50 text-[#64748B]">
                <tr>
                  <th className="px-5 py-2.5">File</th>
                  <th className="px-4 py-2.5">Status</th>
                  <th className="px-4 py-2.5">Total</th>
                  <th className="px-4 py-2.5">Imported</th>
                  <th className="px-4 py-2.5">Invalid</th>
                  <th className="px-4 py-2.5 text-right">Errors</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#E2E8F0] dark:divide-slate-800">
                {recentBatches.map((b) => (
                  <tr key={b.id}>
                    <td className="px-5 py-2.5 font-medium">{b.original_filename}</td>
                    <td className="px-4 py-2.5"><StatusBadge value={b.status} /></td>
                    <td className="px-4 py-2.5">{b.total_rows}</td>
                    <td className="px-4 py-2.5 text-[#16A34A] font-semibold">{b.imported_count}</td>
                    <td className="px-4 py-2.5 text-[#DC2626]">{b.invalid_rows}</td>
                    <td className="px-4 py-2.5 text-right">
                      {b.error_report_path ? (
                        <Button
                          size="xs"
                          variant="ghost"
                          onClick={() => downloadApiFile(`/imports/${b.id}/errors`, `import-errors-${b.id}.csv`)}
                        >
                          <Download className="w-3.5 h-3.5" /> CSV
                        </Button>
                      ) : '—'}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Card>
      )}
    </div>
  );
}
