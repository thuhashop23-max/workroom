import React, { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Plus, FileAudio, Edit2, Trash2, Sparkles, Info } from 'lucide-react';
import api, { extractErrorMessage } from '../services/api';
import { useAuth } from '../contexts/AuthContext';
import { useToast } from '../contexts/ToastContext';
import { CAMPAIGN_TYPES, TEMPLATE_VARIABLES } from '../utilities/formatters';
import { Button, Card, EmptyState, Input, Modal, PageHeader, Select, Skeleton, StatusBadge, Textarea } from '../components/ui/Primitives';

const EMPTY_TEMPLATE = {
  name: '',
  language: 'bn',
  campaign_type: 'course_promotion',
  script_body:
    'আসসালামু আলাইকুম {{student_name}}। আমি {{organization_name}} থেকে একটি স্বয়ংক্রিয় কল করছি। আমাদের আসন্ন {{course_name}} কোর্স সম্পর্কে বিস্তারিত জানতে আগ্রহী হলে ১ চাপুন। আগ্রহী না হলে ২ চাপুন। ধন্যবাদ।',
  confirm_message: 'ধন্যবাদ। আপনার আগ্রহ আমরা গ্রহণ করেছি। আমাদের প্রতিনিধি পরবর্তীতে আপনার সঙ্গে যোগাযোগ করবেন।',
  cancel_message: 'ধন্যবাদ। এই অফারের জন্য আপনাকে আর যোগাযোগ করা হবে না।',
  custom_audio_url: '',
};

export default function VoiceTemplatesPage() {
  const { hasPermission } = useAuth();
  const toast = useToast();
  const queryClient = useQueryClient();

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState(null);
  const [form, setForm] = useState(EMPTY_TEMPLATE);
  const [previewResult, setPreviewResult] = useState(null);

  const { data: templates, isLoading } = useQuery({
    queryKey: ['voice-templates'],
    queryFn: async () => (await api.get('/voice-templates')).data.data,
  });

  const saveMutation = useMutation({
    mutationFn: async () => {
      const payload = { ...form, custom_audio_url: form.custom_audio_url || null };
      if (editing) return (await api.put(`/voice-templates/${editing.id}`, payload)).data;
      return (await api.post('/voice-templates', payload)).data;
    },
    onSuccess: () => {
      toast.success(editing ? 'Voice template updated.' : 'Voice template saved.');
      queryClient.invalidateQueries({ queryKey: ['voice-templates'] });
      setModalOpen(false);
      setEditing(null);
      setPreviewResult(null);
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  const deleteMutation = useMutation({
    mutationFn: async (id) => api.delete(`/voice-templates/${id}`),
    onSuccess: () => {
      toast.success('Template deleted.');
      queryClient.invalidateQueries({ queryKey: ['voice-templates'] });
    },
  });

  const runPreview = async () => {
    try {
      const { data } = await api.post('/voice-templates/preview', {
        script_body: form.script_body,
        confirm_message: form.confirm_message,
        cancel_message: form.cancel_message,
        context: {
          student_name: 'Arif Rahman',
          course_name: 'DSA & Competitive Programming',
          university: 'UIU',
          batch: '231',
          campaign_name: 'Spring 2026 Promo',
          event_date: '25 March 2026',
        },
      });
      setPreviewResult(data.data);
    } catch (err) {
      toast.error(extractErrorMessage(err));
    }
  };

  const insertVar = (varName) => {
    setForm((prev) => ({ ...prev, script_body: `${prev.script_body} {{${varName}}}` }));
  };

  return (
    <div className="space-y-6">
      <PageHeader
        title="Voice Templates (ePBX AI TTS)"
        subtitle="Author reusable Bangla and English scripts with validated template variables or HTTPS prerecorded audio."
        actions={
          hasPermission('templates.manage') && (
            <Button
              size="sm"
              onClick={() => {
                setEditing(null);
                setForm(EMPTY_TEMPLATE);
                setPreviewResult(null);
                setModalOpen(true);
              }}
            >
              <Plus className="w-4 h-4" /> New Voice Template
            </Button>
          )
        }
      />

      <div className="flex items-start gap-2.5 p-3.5 rounded-2xl bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-900 text-xs text-indigo-900 dark:text-indigo-200">
        <Info className="w-4 h-4 shrink-0 mt-0.5" />
        <span>
          <strong>ePBX AI Text-to-Speech Notice:</strong> ePBX synthesizes Bangla and English speech directly during call placement and does not expose a standalone browser TTS preview API. Test exact voice pronunciation using an explicitly authorized Test Call inside the Campaign Wizard or Integration Console.
        </span>
      </div>

      {isLoading ? (
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          {Array.from({ length: 4 }).map((_, i) => <Skeleton key={i} className="h-48" />)}
        </div>
      ) : (templates || []).length === 0 ? (
        <Card className="p-8">
          <EmptyState title="No voice templates yet" description="Create Bangla or English IVR templates." icon={FileAudio} />
        </Card>
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          {templates.map((tpl) => (
            <Card key={tpl.id} className="p-5 flex flex-col justify-between gap-4">
              <div className="space-y-2.5">
                <div className="flex items-start justify-between gap-2">
                  <div>
                    <h3 className="font-semibold text-sm">{tpl.name}</h3>
                    <div className="flex items-center gap-1.5 mt-1">
                      <StatusBadge value={tpl.language === 'bn' ? 'Bangla' : 'English'} />
                      <StatusBadge value={tpl.campaign_type} />
                    </div>
                  </div>
                  {hasPermission('templates.manage') && (
                    <div className="flex items-center gap-1">
                      <Button
                        size="xs"
                        variant="ghost"
                        onClick={() => {
                          setEditing(tpl);
                          setForm({
                            name: tpl.name,
                            language: tpl.language,
                            campaign_type: tpl.campaign_type,
                            script_body: tpl.script_body,
                            confirm_message: tpl.confirm_message || '',
                            cancel_message: tpl.cancel_message || '',
                            custom_audio_url: tpl.custom_audio_url || '',
                          });
                          setPreviewResult(null);
                          setModalOpen(true);
                        }}
                      >
                        <Edit2 className="w-3.5 h-3.5" />
                      </Button>
                      <Button size="xs" variant="ghost" onClick={() => deleteMutation.mutate(tpl.id)}>
                        <Trash2 className="w-3.5 h-3.5 text-[#DC2626]" />
                      </Button>
                    </div>
                  )}
                </div>

                <p className={`text-xs p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 leading-relaxed ${tpl.language === 'bn' ? 'font-bengali' : ''}`}>
                  {tpl.script_body}
                </p>

                {tpl.confirm_message && (
                  <p className={`text-[11px] text-[#16A34A] ${tpl.language === 'bn' ? 'font-bengali' : ''}`}>
                    <strong>Press 1:</strong> {tpl.confirm_message}
                  </p>
                )}
                {tpl.cancel_message && (
                  <p className={`text-[11px] text-[#64748B] ${tpl.language === 'bn' ? 'font-bengali' : ''}`}>
                    <strong>Press 2:</strong> {tpl.cancel_message}
                  </p>
                )}
              </div>

              <div className="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-[#E2E8F0] dark:border-slate-800 text-[11px] text-[#64748B]">
                <div className="flex flex-wrap gap-1">
                  {(tpl.detected_variables || []).map((v) => (
                    <code key={v} className="px-1.5 py-0.5 rounded bg-indigo-50 dark:bg-indigo-950/50 text-[#E81140]">
                      {`{{${v}}}`}
                    </code>
                  ))}
                </div>
                <span>{tpl.script_body.length} chars</span>
              </div>
            </Card>
          ))}
        </div>
      )}

      <Modal open={modalOpen} onClose={() => setModalOpen(false)} title={editing ? 'Edit Voice Template' : 'New Voice Template'} size="lg">
        <form
          onSubmit={(e) => {
            e.preventDefault();
            saveMutation.mutate();
          }}
          className="space-y-4"
        >
          <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div className="sm:col-span-2">
              <Input label="Template Name *" required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
            </div>
            <Select label="Language *" value={form.language} onChange={(e) => setForm({ ...form, language: e.target.value })}>
              <option value="bn">Bangla (বাংলা)</option>
              <option value="en">English</option>
            </Select>
          </div>

          <Select label="Campaign Type" value={form.campaign_type} onChange={(e) => setForm({ ...form, campaign_type: e.target.value })}>
            {CAMPAIGN_TYPES.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
          </Select>

          <div>
            <div className="flex flex-wrap items-center justify-between gap-2 mb-1.5">
              <span className="text-xs font-semibold uppercase tracking-wide text-[#64748B]">Insert Template Variable</span>
              <span className="text-xs text-[#64748B]">{form.script_body.length} characters</span>
            </div>
            <div className="flex flex-wrap gap-1.5 mb-2">
              {TEMPLATE_VARIABLES.map((v) => (
                <button
                  key={v}
                  type="button"
                  onClick={() => insertVar(v)}
                  className="px-2 py-1 rounded-lg text-[11px] font-mono bg-indigo-50 dark:bg-indigo-950/50 text-[#E81140] hover:bg-indigo-100"
                >
                  {`{{${v}}}`}
                </button>
              ))}
            </div>
            <Textarea
              label="Voice Script Body *"
              required
              rows={4}
              className={form.language === 'bn' ? 'font-bengali' : ''}
              value={form.script_body}
              onChange={(e) => setForm({ ...form, script_body: e.target.value })}
            />
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <Textarea
              label="Press 1 Confirmation Message"
              rows={2}
              className={form.language === 'bn' ? 'font-bengali' : ''}
              value={form.confirm_message}
              onChange={(e) => setForm({ ...form, confirm_message: e.target.value })}
            />
            <Textarea
              label="Press 2 Cancellation Message"
              rows={2}
              className={form.language === 'bn' ? 'font-bengali' : ''}
              value={form.cancel_message}
              onChange={(e) => setForm({ ...form, cancel_message: e.target.value })}
            />
          </div>

          <Input
            label="Optional Prerecorded HTTPS Audio URL (.mp3 or .wav)"
            placeholder="https://cdn.novonex.tech/audio/promo.mp3"
            value={form.custom_audio_url}
            onChange={(e) => setForm({ ...form, custom_audio_url: e.target.value })}
          />

          <div className="flex items-center gap-2">
            <Button type="button" variant="secondary" size="sm" onClick={runPreview}>
              <Sparkles className="w-4 h-4" /> Validate & Preview Resolved Script
            </Button>
          </div>

          {previewResult && (
            <div className={`p-4 rounded-xl border text-xs space-y-2 ${previewResult.valid ? 'bg-green-50/70 dark:bg-green-950/30 border-green-200 dark:border-green-900' : 'bg-red-50 border-red-200'}`}>
              {previewResult.valid ? (
                <>
                  <p className="font-semibold text-[#16A34A]">Valid Script ({previewResult.character_count} chars resolved):</p>
                  <p className={form.language === 'bn' ? 'font-bengali text-sm' : 'text-sm'}>{previewResult.resolved_script}</p>
                  <p className="text-[11px] text-[#64748B]">{previewResult.tts_preview_notice}</p>
                </>
              ) : (
                <ul className="text-[#DC2626] list-disc pl-4">
                  {previewResult.errors.map((e, idx) => <li key={idx}>{e}</li>)}
                </ul>
              )}
            </div>
          )}

          <div className="flex justify-end gap-2 pt-3 border-t border-[#E2E8F0] dark:border-slate-800">
            <Button variant="secondary" onClick={() => setModalOpen(false)}>Cancel</Button>
            <Button type="submit" loading={saveMutation.isPending}>Save Template</Button>
          </div>
        </form>
      </Modal>
    </div>
  );
}
