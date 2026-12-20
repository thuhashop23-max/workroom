import React, { useEffect, useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import {
  ArrowLeft, ArrowRight, CheckCircle2, PhoneCall, Rocket, AlertTriangle, Users, Sparkles
} from 'lucide-react';
import api, { extractErrorMessage } from '../services/api';
import { useAuth } from '../contexts/AuthContext';
import { useToast } from '../contexts/ToastContext';
import { CAMPAIGN_TYPES, TEMPLATE_VARIABLES, formatCurrency } from '../utilities/formatters';
import { Button, Card, ConfirmDialog, Input, PageHeader, Select, StatusBadge, Textarea } from '../components/ui/Primitives';

const STEPS = [
  '1. Campaign Details',
  '2. Select Audience',
  '3. Voice Configuration',
  '4. Call Settings',
  '5. Preview & Test Call',
  '6. Review & Launch',
];

export default function CreateCampaignPage() {
  const { epbxMode } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const preselectedGroupId = searchParams.get('group_id');

  const [step, setStep] = useState(1);
  const [saving, setSaving] = useState(false);
  const [launching, setLaunching] = useState(false);
  const [draftCampaign, setDraftCampaign] = useState(null);
  const [launchModalOpen, setLaunchModalOpen] = useState(false);

  const [form, setForm] = useState({
    name: '',
    type: 'course_promotion',
    description: '',
    calling_mode: 'ivr',
    language: 'bn',
    voice_template_id: '',
    voice_script:
      'আসসালামু আলাইকুম {{student_name}}। আমি {{organization_name}} থেকে একটি স্বয়ংক্রিয় কল করছি। আমাদের আসন্ন {{course_name}} কোর্স সম্পর্কে বিস্তারিত জানতে আগ্রহী হলে ১ চাপুন। আগ্রহী না হলে ২ চাপুন। ধন্যবাদ।',
    confirm_message: 'ধন্যবাদ। আপনার আগ্রহ আমরা গ্রহণ করেছি। আমাদের প্রতিনিধি পরবর্তীতে আপনার সঙ্গে যোগাযোগ করবেন।',
    cancel_message: 'ধন্যবাদ। এই অফারের জন্য আপনাকে আর যোগাযোগ করা হবে না।',
    custom_audio_url: '',
    key_1_label: 'Confirm Interest',
    key_2_label: 'Not Interested / Cancel',
    play_count: 1,
    ivr_timeout: 10,
    audience_mode: preselectedGroupId ? 'groups' : 'all_eligible',
    group_ids: preselectedGroupId ? [Number(preselectedGroupId)] : [],
    student_ids: [],
    exclude_student_ids: [],
    course_name: '',
    event_date: '',
    launch_timing: 'now',
    scheduled_at: '',
    calling_window_start: '09:00',
    calling_window_end: '21:00',
    calls_per_minute: 10,
    concurrent_call_limit: 1,
    max_recipients: '',
    retry_enabled: false,
    max_attempts: 2,
    retry_delay_minutes: 30,
    retry_outcomes: ['NO_ANSWER', 'BUSY'],
    budget_limit: '',
  });

  const [estimate, setEstimate] = useState(null);
  const [resolvedPreview, setResolvedPreview] = useState('');
  const [testPhone, setTestPhone] = useState('');
  const [confirmTestCall, setConfirmTestCall] = useState(false);
  const [testResult, setTestResult] = useState(null);
  const [testingCall, setTestingCall] = useState(false);

  const { data: groups } = useQuery({
    queryKey: ['groups'],
    queryFn: async () => (await api.get('/groups')).data.data,
  });

  const { data: templates } = useQuery({
    queryKey: ['voice-templates'],
    queryFn: async () => (await api.get('/voice-templates')).data.data,
  });

  const { data: students } = useQuery({
    queryKey: ['students-wizard'],
    queryFn: async () => (await api.get('/students', { params: { per_page: 50 } })).data.data,
  });

  const buildAudienceConfig = () => ({
    mode: form.audience_mode,
    group_ids: form.group_ids,
    student_ids: form.student_ids,
    exclude_student_ids: form.exclude_student_ids,
  });

  useEffect(() => {
    const fetchEstimate = async () => {
      try {
        const { data } = await api.post('/campaigns/estimate-audience', {
          audience_config: buildAudienceConfig(),
          max_recipients: form.max_recipients ? Number(form.max_recipients) : undefined,
        });
        setEstimate(data.data);
      } catch {
        // ignore transient errors
      }
    };
    fetchEstimate();
  }, [form.audience_mode, form.group_ids, form.student_ids, form.exclude_student_ids, form.max_recipients]);

  const applyTemplate = (tplId) => {
    const tpl = (templates || []).find((t) => String(t.id) === String(tplId));
    if (!tpl) return;
    setForm((f) => ({
      ...f,
      voice_template_id: tpl.id,
      language: tpl.language,
      voice_script: tpl.script_body,
      confirm_message: tpl.confirm_message || '',
      cancel_message: tpl.cancel_message || '',
      custom_audio_url: tpl.custom_audio_url || '',
    }));
  };

  const loadScriptPreview = async () => {
    try {
      const sampleId = estimate?.sample_students?.[0]?.id;
      const { data } = await api.post('/voice-templates/preview', {
        script_body: form.voice_script,
        confirm_message: form.confirm_message,
        cancel_message: form.cancel_message,
        student_id: sampleId,
        context: {
          campaign_name: form.name || 'Campaign',
          course_name: form.course_name,
          event_date: form.event_date,
        },
      });
      setResolvedPreview(data.data.resolved_script || '');
    } catch (err) {
      toast.error(extractErrorMessage(err));
    }
  };

  const ensureDraftSaved = async () => {
    setSaving(true);
    try {
      const payload = {
        name: form.name,
        type: form.type,
        description: form.description || null,
        calling_mode: form.calling_mode,
        language: form.language,
        voice_template_id: form.voice_template_id ? Number(form.voice_template_id) : null,
        voice_script: form.voice_script,
        confirm_message: form.calling_mode === 'ivr' ? form.confirm_message : null,
        cancel_message: form.calling_mode === 'ivr' ? form.cancel_message : null,
        custom_audio_url: form.custom_audio_url || null,
        key_1_label: form.key_1_label,
        key_2_label: form.key_2_label,
        play_count: Number(form.play_count),
        ivr_timeout: Number(form.ivr_timeout),
        audience_config: buildAudienceConfig(),
        script_context: {
          course_name: form.course_name,
          event_date: form.event_date,
        },
        scheduled_at: form.launch_timing === 'schedule' && form.scheduled_at ? form.scheduled_at : null,
        calling_window_start: form.calling_window_start,
        calling_window_end: form.calling_window_end,
        retry_enabled: form.retry_enabled,
        max_attempts: form.retry_enabled ? Number(form.max_attempts) : 1,
        retry_delay_minutes: Number(form.retry_delay_minutes),
        retry_outcomes: form.retry_outcomes,
        calls_per_minute: Number(form.calls_per_minute),
        concurrent_call_limit: Number(form.concurrent_call_limit),
        max_recipients: form.max_recipients ? Number(form.max_recipients) : null,
        budget_limit: form.budget_limit ? Number(form.budget_limit) : null,
      };

      const res = draftCampaign
        ? await api.put(`/campaigns/${draftCampaign.id}`, payload)
        : await api.post('/campaigns', payload);

      setDraftCampaign(res.data.data);
      return res.data.data;
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to save campaign draft.'));
      return null;
    } finally {
      setSaving(false);
    }
  };

  const handleStepNext = async () => {
    if (step === 1 && !form.name.trim()) {
      toast.error('Please enter a campaign name.');
      return;
    }
    if (step === 3 && !form.voice_script.trim()) {
      toast.error('Voice script is required.');
      return;
    }
    if (step === 4) {
      const saved = await ensureDraftSaved();
      if (!saved) return;
      await loadScriptPreview();
    }
    setStep((s) => Math.min(6, s + 1));
  };

  const handleTestCall = async () => {
    if (!confirmTestCall) {
      toast.error('Check the explicit test-call authorization box first.');
      return;
    }
    const saved = draftCampaign || (await ensureDraftSaved());
    if (!saved) return;
    setTestingCall(true);
    try {
      const { data } = await api.post(`/campaigns/${saved.id}/test-call`, {
        phone_number: testPhone,
        confirm_test_call: true,
      });
      setTestResult(data.data);
      toast.success('Authorized test call submitted.');
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Test call failed.'));
    } finally {
      setTestingCall(false);
    }
  };

  const handleConfirmedLaunch = async () => {
    const saved = draftCampaign || (await ensureDraftSaved());
    if (!saved) return;
    setLaunching(true);
    try {
      await api.post(`/campaigns/${saved.id}/launch`, {
        confirm_launch: true,
        scheduled_at: form.launch_timing === 'schedule' && form.scheduled_at ? form.scheduled_at : null,
      });
      toast.success(form.launch_timing === 'schedule' ? 'Campaign scheduled!' : 'Campaign launched! Calls queued.');
      setLaunchModalOpen(false);
      navigate(`/campaigns/${saved.id}`);
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Campaign launch failed.'));
      setLaunchModalOpen(false);
    } finally {
      setLaunching(false);
    }
  };

  return (
    <div className="space-y-6">
      <PageHeader
        title="Create Voice Campaign"
        subtitle={`Multi-step campaign wizard • Active execution mode: ${epbxMode.toUpperCase()}`}
        actions={
          <Button variant="secondary" size="sm" onClick={() => navigate('/campaigns')}>
            <ArrowLeft className="w-4 h-4" /> Back to Campaigns
          </Button>
        }
      />

      {/* Stepper */}
      <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-2">
        {STEPS.map((label, idx) => {
          const s = idx + 1;
          return (
            <button
              key={label}
              type="button"
              onClick={() => s < step && setStep(s)}
              className={`px-3 py-2.5 rounded-xl text-xs font-semibold text-left border transition-colors ${
                step === s
                  ? 'bg-[#6366F1] text-white border-[#6366F1]'
                  : step > s
                  ? 'bg-green-50 text-[#16A34A] border-green-200 dark:bg-green-950/40 dark:border-green-900'
                  : 'bg-white dark:bg-slate-900 text-[#64748B] border-[#E2E8F0] dark:border-slate-800'
              }`}
            >
              {label}
            </button>
          );
        })}
      </div>

      {/* STEP 1: Campaign Details */}
      {step === 1 && (
        <Card className="p-6 space-y-4">
          <h2 className="text-base font-semibold">Step 1: Campaign Details</h2>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <Input
              label="Campaign Name *"
              required
              placeholder="e.g., Spring 2026 DSA Bootcamp Promotion"
              value={form.name}
              onChange={(e) => setForm({ ...form, name: e.target.value })}
            />
            <Select
              label="Campaign Type *"
              value={form.type}
              onChange={(e) => setForm({ ...form, type: e.target.value })}
            >
              {CAMPAIGN_TYPES.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
            </Select>
          </div>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <Input
              label="Fallback Course Name (if student's own course is empty)"
              placeholder="Leave blank to use each student's own course"
              value={form.course_name}
              onChange={(e) => setForm({ ...form, course_name: e.target.value })}
            />
            <Input
              label="Event / Webinar Date (for {{event_date}})"
              placeholder="e.g., 25 March 2026, 8:00 PM"
              value={form.event_date}
              onChange={(e) => setForm({ ...form, event_date: e.target.value })}
            />
          </div>
          <Textarea
            label="Internal Campaign Description"
            rows={3}
            placeholder="Objective, target cohort, and notes for team members..."
            value={form.description}
            onChange={(e) => setForm({ ...form, description: e.target.value })}
          />
        </Card>
      )}

      {/* STEP 2: Select Audience */}
      {step === 2 && (
        <Card className="p-6 space-y-5">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h2 className="text-base font-semibold">Step 2: Select Audience</h2>
              <p className="text-xs text-[#64748B]">Suppressed and non-consented contacts are excluded automatically. Duplicates are deduplicated by normalized phone.</p>
            </div>
            {estimate && (
              <div className="flex items-center gap-3 text-xs">
                <span className="px-3 py-1.5 rounded-xl bg-green-50 dark:bg-green-950/40 text-[#16A34A] font-semibold">
                  <Users className="w-3.5 h-3.5 inline mr-1" />
                  {estimate.eligible_count} Eligible
                </span>
                <span className="px-3 py-1.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 text-[#D97706] font-semibold">
                  {estimate.excluded_count} Excluded
                </span>
              </div>
            )}
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
            {[
              { id: 'all_eligible', title: 'All Eligible Students', desc: 'Every active student with verified consent' },
              { id: 'groups', title: 'Specific Student Groups', desc: 'Combine one or more groups (auto-deduplicated)' },
              { id: 'individual', title: 'Individual Students', desc: 'Hand-pick specific students' },
            ].map((opt) => (
              <button
                key={opt.id}
                type="button"
                onClick={() => setForm({ ...form, audience_mode: opt.id })}
                className={`p-4 rounded-xl border text-left transition-all ${
                  form.audience_mode === opt.id
                    ? 'border-[#6366F1] bg-indigo-50/70 dark:bg-indigo-950/40'
                    : 'border-[#E2E8F0] dark:border-slate-800 hover:border-indigo-300'
                }`}
              >
                <p className="text-sm font-semibold">{opt.title}</p>
                <p className="text-xs text-[#64748B] mt-0.5">{opt.desc}</p>
              </button>
            ))}
          </div>

          {form.audience_mode === 'groups' && (
            <div className="space-y-2">
              <p className="text-xs font-semibold uppercase tracking-wide text-[#64748B]">Choose Groups</p>
              <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                {(groups || []).map((g) => {
                  const checked = form.group_ids.includes(g.id);
                  return (
                    <label key={g.id} className="flex items-center justify-between p-3 rounded-xl border border-[#E2E8F0] dark:border-slate-800 cursor-pointer text-xs">
                      <span className="flex items-center gap-2 font-medium">
                        <input
                          type="checkbox"
                          checked={checked}
                          onChange={() =>
                            setForm((f) => ({
                              ...f,
                              group_ids: checked ? f.group_ids.filter((id) => id !== g.id) : [...f.group_ids, g.id],
                            }))
                          }
                        />
                        {g.name}
                      </span>
                      <span className="text-[#16A34A] font-semibold">{g.eligible_members_count} eligible</span>
                    </label>
                  );
                })}
              </div>
            </div>
          )}

          {form.audience_mode === 'individual' && (
            <div className="max-h-64 overflow-y-auto divide-y divide-[#E2E8F0] dark:divide-slate-800 border border-[#E2E8F0] dark:border-slate-800 rounded-xl">
              {(students || []).map((s) => {
                const checked = form.student_ids.includes(s.id);
                return (
                  <label key={s.id} className="flex items-center justify-between px-4 py-2.5 text-xs cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800">
                    <span className="flex items-center gap-2.5">
                      <input
                        type="checkbox"
                        checked={checked}
                        onChange={() =>
                          setForm((f) => ({
                            ...f,
                            student_ids: checked ? f.student_ids.filter((id) => id !== s.id) : [...f.student_ids, s.id],
                          }))
                        }
                      />
                      <span className="font-medium">{s.full_name}</span>
                      <span className="font-mono text-[#64748B]">{s.mobile_number}</span>
                    </span>
                    <StatusBadge value={s.is_marketing_eligible ? 'eligible' : s.consent_status} />
                  </label>
                );
              })}
            </div>
          )}
        </Card>
      )}

      {/* STEP 3: Voice Configuration */}
      {step === 3 && (
        <Card className="p-6 space-y-4">
          <h2 className="text-base font-semibold">Step 3: Voice Script & IVR Configuration</h2>
          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            <Select label="Language" value={form.language} onChange={(e) => setForm({ ...form, language: e.target.value })}>
              <option value="bn">Bangla (বাংলা)</option>
              <option value="en">English</option>
            </Select>
            <Select label="Calling Mode" value={form.calling_mode} onChange={(e) => setForm({ ...form, calling_mode: e.target.value })}>
              <option value="ivr">Interactive IVR (Press 1 / Press 2)</option>
              <option value="broadcast">One-Way Voice Announcement</option>
            </Select>
            <Select label="Load Saved Voice Template" value={form.voice_template_id} onChange={(e) => applyTemplate(e.target.value)}>
              <option value="">Custom Script</option>
              {(templates || []).map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
            </Select>
          </div>

          <div className="flex flex-wrap gap-1.5">
            {TEMPLATE_VARIABLES.map((v) => (
              <button
                key={v}
                type="button"
                onClick={() => setForm((f) => ({ ...f, voice_script: `${f.voice_script} {{${v}}}` }))}
                className="px-2 py-1 rounded-lg text-[11px] font-mono bg-indigo-50 dark:bg-indigo-950/50 text-[#6366F1]"
              >
                {`{{${v}}}`}
              </button>
            ))}
          </div>

          <Textarea
            label={`Voice Script (${form.voice_script.length} chars) *`}
            rows={4}
            className={form.language === 'bn' ? 'font-bengali' : ''}
            value={form.voice_script}
            onChange={(e) => setForm({ ...form, voice_script: e.target.value })}
          />

          {form.calling_mode === 'ivr' && (
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <Textarea
                label="Key 1 Confirmation Message (confirm_text)"
                rows={2}
                className={form.language === 'bn' ? 'font-bengali' : ''}
                value={form.confirm_message}
                onChange={(e) => setForm({ ...form, confirm_message: e.target.value })}
              />
              <Textarea
                label="Key 2 Cancellation Message (cancel_text)"
                rows={2}
                className={form.language === 'bn' ? 'font-bengali' : ''}
                value={form.cancel_message}
                onChange={(e) => setForm({ ...form, cancel_message: e.target.value })}
              />
              <Input
                label="Prompt Repetitions (play_count)"
                type="number"
                min={1}
                max={3}
                value={form.play_count}
                onChange={(e) => setForm({ ...form, play_count: e.target.value })}
              />
              <Input
                label="IVR Keypad Timeout (seconds)"
                type="number"
                min={3}
                max={30}
                value={form.ivr_timeout}
                onChange={(e) => setForm({ ...form, ivr_timeout: e.target.value })}
              />
            </div>
          )}

          <Input
            label="Optional HTTPS Audio URL (.mp3 or .wav)"
            placeholder="https://cdn.novonex.tech/audio/campaign.mp3"
            value={form.custom_audio_url}
            onChange={(e) => setForm({ ...form, custom_audio_url: e.target.value })}
          />
        </Card>
      )}

      {/* STEP 4: Call Settings */}
      {step === 4 && (
        <Card className="p-6 space-y-5">
          <h2 className="text-base font-semibold">Step 4: Schedule, Throttling, Retries & Safety Cap</h2>
          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            <Select label="Launch Timing" value={form.launch_timing} onChange={(e) => setForm({ ...form, launch_timing: e.target.value })}>
              <option value="now">Start Immediately Upon Approval</option>
              <option value="schedule">Schedule for Later</option>
            </Select>
            {form.launch_timing === 'schedule' && (
              <Input
                label="Scheduled Start (Asia/Dhaka)"
                type="datetime-local"
                value={form.scheduled_at}
                onChange={(e) => setForm({ ...form, scheduled_at: e.target.value })}
              />
            )}
            <Input
              label="Calling Window Start"
              type="time"
              value={form.calling_window_start}
              onChange={(e) => setForm({ ...form, calling_window_start: e.target.value })}
            />
            <Input
              label="Calling Window End"
              type="time"
              value={form.calling_window_end}
              onChange={(e) => setForm({ ...form, calling_window_end: e.target.value })}
            />
            <Input
              label="Calls Per Minute (max 120)"
              type="number"
              min={1}
              max={120}
              value={form.calls_per_minute}
              onChange={(e) => setForm({ ...form, calls_per_minute: e.target.value })}
            />
            <Input
              label="Concurrent Calls Limit"
              type="number"
              min={1}
              max={50}
              value={form.concurrent_call_limit}
              onChange={(e) => setForm({ ...form, concurrent_call_limit: e.target.value })}
            />
            <Input
              label="Optional Spending Safety Limit (BDT)"
              type="number"
              min={0}
              step="0.01"
              placeholder="Leave empty for none"
              value={form.budget_limit}
              onChange={(e) => setForm({ ...form, budget_limit: e.target.value })}
            />
          </div>

          <div className="p-4 rounded-xl border border-[#E2E8F0] dark:border-slate-800 space-y-3">
            <label className="flex items-center gap-2 text-xs font-semibold cursor-pointer">
              <input
                type="checkbox"
                checked={form.retry_enabled}
                onChange={(e) => setForm({ ...form, retry_enabled: e.target.checked })}
              />
              Enable Controlled Automatic Retries (Disabled by default; never retries Press 1, Press 2, or suppressed contacts)
            </label>
            {form.retry_enabled && (
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2">
                <Input
                  label="Max Total Attempts"
                  type="number"
                  min={2}
                  max={5}
                  value={form.max_attempts}
                  onChange={(e) => setForm({ ...form, max_attempts: e.target.value })}
                />
                <Input
                  label="Retry Delay (minutes)"
                  type="number"
                  min={5}
                  value={form.retry_delay_minutes}
                  onChange={(e) => setForm({ ...form, retry_delay_minutes: e.target.value })}
                />
              </div>
            )}
          </div>
        </Card>
      )}

      {/* STEP 5: Preview & Authorized Test Call */}
      {step === 5 && (
        <Card className="p-6 space-y-5">
          <h2 className="text-base font-semibold">Step 5: Script Preview & Authorized Test Call</h2>
          <div className="p-4 rounded-xl bg-slate-50 dark:bg-slate-800/60 space-y-2">
            <div className="flex items-center justify-between">
              <span className="text-xs font-semibold text-[#64748B] flex items-center gap-1.5">
                <Sparkles className="w-3.5 h-3.5 text-[#6366F1]" /> Resolved Script (Sample Student)
              </span>
              <span className="text-xs text-[#64748B]">{resolvedPreview.length} chars</span>
            </div>
            <p className={`text-sm leading-relaxed ${form.language === 'bn' ? 'font-bengali' : ''}`}>
              {resolvedPreview || form.voice_script}
            </p>
          </div>

          <div className="p-5 rounded-xl border border-[#E2E8F0] dark:border-slate-800 space-y-4">
            <h3 className="text-sm font-semibold">Send Explicitly Authorized Test Call ({epbxMode.toUpperCase()})</h3>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 items-end">
              <Input
                label="Authorized Test Mobile Number"
                placeholder="01712345678"
                value={testPhone}
                onChange={(e) => setTestPhone(e.target.value)}
              />
              <Button loading={testingCall} disabled={!testPhone || !confirmTestCall} onClick={handleTestCall}>
                <PhoneCall className="w-4 h-4" /> Send Test Call
              </Button>
            </div>
            <label className="flex items-start gap-2 text-xs text-[#64748B] cursor-pointer">
              <input
                type="checkbox"
                checked={confirmTestCall}
                onChange={(e) => setConfirmTestCall(e.target.checked)}
                className="mt-0.5"
              />
              <span>I confirm this phone number belongs to an authorized tester and approve placing a single {epbxMode} test call.</span>
            </label>

            {testResult && (
              <div className="p-3 rounded-xl bg-green-50 dark:bg-green-950/40 border border-green-200 dark:border-green-900 text-xs">
                <p className="font-semibold text-[#16A34A]">
                  Test call submitted ({testResult.mode.toUpperCase()}) • Provider Call ID: <code>{testResult.provider_call_id || 'pending'}</code>
                </p>
              </div>
            )}
          </div>
        </Card>
      )}

      {/* STEP 6: Review & Explicit Launch */}
      {step === 6 && (
        <Card className="p-6 space-y-5">
          <h2 className="text-base font-semibold">Step 6: Review Summary & Launch Confirmation</h2>
          <div className="grid grid-cols-2 md:grid-cols-4 gap-3">
            <div className="p-4 rounded-xl bg-green-50 dark:bg-green-950/40 text-center">
              <p className="text-[11px] uppercase text-[#64748B] font-semibold">Eligible Recipients</p>
              <p className="text-2xl font-bold text-[#16A34A] mt-1">{estimate?.eligible_count ?? 0}</p>
            </div>
            <div className="p-4 rounded-xl bg-amber-50 dark:bg-amber-950/40 text-center">
              <p className="text-[11px] uppercase text-[#64748B] font-semibold">Excluded</p>
              <p className="text-2xl font-bold text-[#D97706] mt-1">{estimate?.excluded_count ?? 0}</p>
            </div>
            <div className="p-4 rounded-xl bg-indigo-50 dark:bg-indigo-950/40 text-center">
              <p className="text-[11px] uppercase text-[#64748B] font-semibold">Estimated Cost</p>
              <p className="text-lg font-bold text-[#6366F1] mt-1">
                {estimate?.rate_configured ? formatCurrency(estimate.estimated_cost) : 'Rate not set'}
              </p>
            </div>
            <div className="p-4 rounded-xl bg-slate-100 dark:bg-slate-800 text-center">
              <p className="text-[11px] uppercase text-[#64748B] font-semibold">Execution Mode</p>
              <p className="text-lg font-bold mt-1 uppercase">{epbxMode}</p>
            </div>
          </div>

          <dl className="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs border-t border-[#E2E8F0] dark:border-slate-800 pt-4">
            <div><dt className="text-[#64748B]">Campaign Name</dt><dd className="font-semibold">{form.name}</dd></div>
            <div><dt className="text-[#64748B]">Calling Mode</dt><dd className="font-semibold uppercase">{form.calling_mode}</dd></div>
            <div><dt className="text-[#64748B]">Calling Window</dt><dd className="font-semibold">{form.calling_window_start} – {form.calling_window_end} (Asia/Dhaka)</dd></div>
            <div><dt className="text-[#64748B]">Retry Behavior</dt><dd className="font-semibold">{form.retry_enabled ? `Up to ${form.max_attempts} attempts (${form.retry_delay_minutes}m delay)` : 'Disabled (1 attempt max)'}</dd></div>
          </dl>

          <div className="flex items-start gap-2.5 p-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-900 text-xs text-amber-800 dark:text-amber-300">
            <AlertTriangle className="w-4 h-4 shrink-0 mt-0.5" />
            <span>
              No calls have been initiated yet. Launching snapshots the eligible audience now and enqueues outbound calls in <strong>{epbxMode.toUpperCase()}</strong> mode.
            </span>
          </div>

          <div className="flex flex-wrap justify-end gap-2">
            <Button variant="secondary" onClick={() => navigate(`/campaigns/${draftCampaign?.id || ''}`)}>
              Keep as Draft
            </Button>
            <Button variant="success" onClick={() => setLaunchModalOpen(true)}>
              <Rocket className="w-4 h-4" /> {form.launch_timing === 'schedule' ? 'Confirm & Schedule Campaign' : 'Confirm & Launch Campaign'}
            </Button>
          </div>
        </Card>
      )}

      {/* Footer Navigation */}
      <div className="flex justify-between">
        <Button variant="secondary" disabled={step === 1} onClick={() => setStep((s) => Math.max(1, s - 1))}>
          <ArrowLeft className="w-4 h-4" /> Previous
        </Button>
        {step < 6 && (
          <Button loading={saving} onClick={handleStepNext}>
            {step === 4 ? 'Save Draft & Continue' : 'Next Step'} <ArrowRight className="w-4 h-4" />
          </Button>
        )}
      </div>

      <ConfirmDialog
        open={launchModalOpen}
        onClose={() => setLaunchModalOpen(false)}
        onConfirm={handleConfirmedLaunch}
        loading={launching}
        variant="success"
        title="Final Launch Confirmation"
        message={`Launch "${form.name}" in ${epbxMode.toUpperCase()} mode for ${estimate?.eligible_count ?? 0} eligible student(s)? This snapshots the audience and begins background queue dispatch.`}
        confirmText={form.launch_timing === 'schedule' ? 'Schedule Now' : 'Launch Campaign'}
      />
    </div>
  );
}
