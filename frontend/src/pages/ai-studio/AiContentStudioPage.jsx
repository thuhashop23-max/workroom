import React, { useEffect, useState } from 'react';
import {
  Sparkles,
  Wand2,
  Copy,
  Check,
  Upload,
  Send,
  Trash2,
  Plus,
  RefreshCw,
  KeyRound,
  Settings2,
  CheckCircle2,
  ExternalLink,
  Image as ImageIcon,
  Globe,
  Loader2,
  Edit3,
  BookOpen,
  XCircle,
} from 'lucide-react';
import api, { extractErrorMessage } from '../../services/api';
import { useToast } from '../../contexts/ToastContext';
import { Button, Card, Input, Modal, PageHeader } from '../../components/ui/Primitives';
import { Facebook, Instagram, YouTube } from '../../components/common/SocialIcons';

function TelegramSvg({ className = 'w-3.5 h-3.5' }) {
  return (
    <svg viewBox="0 0 24 24" fill="currentColor" className={className} aria-hidden="true">
      <path d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z" />
    </svg>
  );
}

function DestIcon({ platform, className = 'w-3.5 h-3.5' }) {
  if (platform === 'facebook_page') return <Facebook className={`${className} text-blue-600`} />;
  if (platform === 'instagram_business') return <Instagram className={`${className} text-pink-600`} />;
  if (platform === 'telegram') return <TelegramSvg className={`${className} text-sky-500`} />;
  return null;
}

const DEFAULT_PROFILE_FORM = {
  name: '',
  niche: '',
  target_audience: '',
  language: 'bangla',
  tone: 'friendly, educational, engaging',
  post_types_text: 'Study Tips, MCQ Quiz, Motivation, Infographic, Course Update',
  custom_instructions: '',
  default_hashtags: '',
  image_style_guide: 'Clean modern educational social graphic, high contrast, readable typography, minimal clutter, 4:5 portrait ratio',
  default_targets: [],
  daily_post_count: 2,
  schedule_time: '09:00',
  auto_generate_enabled: true,
};

export function AiContentStudioPage() {
  const toast = useToast();
  const [activeTab, setActiveTab] = useState('suggestions'); // 'suggestions' | 'profiles' | 'settings'
  const [loading, setLoading] = useState(true);

  // Data
  const [config, setConfig] = useState({
    configured: false,
    masked_key: '',
    text_model: 'gpt-4o-mini',
    image_model: 'gpt-image-1',
    available_text_models: ['gpt-4o-mini', 'gpt-4o', 'gpt-4.1-mini', 'gpt-4.1'],
    available_image_models: ['gpt-image-1', 'dall-e-3'],
  });
  const [accounts, setAccounts] = useState({ facebook: [], instagram: [], telegram: [] });
  const [profiles, setProfiles] = useState([]);
  const [references, setReferences] = useState([]);
  const [suggestions, setSuggestions] = useState([]);

  // OpenAI settings form
  const [apiKeyInput, setApiKeyInput] = useState('');
  const [textModel, setTextModel] = useState('gpt-4o-mini');
  const [imageModel, setImageModel] = useState('gpt-image-1');
  const [savingConfig, setSavingConfig] = useState(false);
  const [testingConfig, setTestingConfig] = useState(false);

  // Generate bar
  const [selectedProfileId, setSelectedProfileId] = useState('');
  const [statusFilter, setStatusFilter] = useState('active'); // 'active' | 'published' | 'all'
  const [focusTopic, setFocusTopic] = useState('');
  const [generateCount, setGenerateCount] = useState(2);
  const [generating, setGenerating] = useState(false);

  // Per-suggestion local edits & states
  const [drafts, setDrafts] = useState({});
  const [copiedId, setCopiedId] = useState(null);
  const [uploadingId, setUploadingId] = useState(null);
  const [genImageId, setGenImageId] = useState(null);
  const [publishingId, setPublishingId] = useState(null);

  // Profile modal
  const [profileModalOpen, setProfileModalOpen] = useState(false);
  const [editingProfile, setEditingProfile] = useState(null);
  const [profileForm, setProfileForm] = useState(DEFAULT_PROFILE_FORM);
  const [savingProfile, setSavingProfile] = useState(false);

  // Reference modal
  const [refModalOpen, setRefModalOpen] = useState(false);
  const [refForm, setRefForm] = useState({
    content_profile_id: '',
    type: 'youtube_channel',
    title: '',
    url_or_handle: '',
    sample_notes: '',
  });
  const [savingRef, setSavingRef] = useState(false);
  const [refreshingRefId, setRefreshingRefId] = useState(null);

  const staticDestinations = [
    ...(accounts.facebook || []).map((a) => ({ platform: 'facebook_page', id: a.id, name: a.name })),
    ...(accounts.instagram || []).map((a) => ({ platform: 'instagram_business', id: a.id, name: a.name })),
    ...(accounts.telegram || []).map((a) => ({ platform: 'telegram', id: a.id, name: a.title })),
  ];

  const loadAll = async (statusArg = statusFilter) => {
    setLoading(true);
    try {
      const [cfgRes, accRes, profRes, refRes, sugRes] = await Promise.all([
        api.get('/ai-studio/config'),
        api.get('/publisher/accounts'),
        api.get('/ai-studio/profiles'),
        api.get('/ai-studio/references'),
        api.get(`/ai-studio/suggestions?status=${statusArg}`),
      ]);

      const cfgData = cfgRes.data?.data || {};
      setConfig((prev) => ({ ...prev, ...cfgData }));
      setTextModel(cfgData.text_model || 'gpt-4o-mini');
      setImageModel(cfgData.image_model || 'gpt-image-1');

      setAccounts(accRes.data?.data || { facebook: [], instagram: [], telegram: [] });

      const profList = profRes.data?.data || [];
      setProfiles(profList);
      if (profList.length > 0 && !selectedProfileId) {
        setSelectedProfileId(String(profList[0].id));
      }

      setReferences(refRes.data?.data || []);

      const sugList = sugRes.data?.data || [];
      setSuggestions(sugList);
      const nextDrafts = {};
      sugList.forEach((s) => {
        nextDrafts[s.id] = {
          caption: s.caption || '',
          hashtags: s.hashtags || '',
          image_prompt: s.image_prompt || '',
          selected_targets: Array.isArray(s.selected_targets) ? s.selected_targets : [],
        };
      });
      setDrafts(nextDrafts);
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to load AI Content Studio.'));
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadAll(statusFilter);
  }, [statusFilter]);

  // === OpenAI Settings Handlers ===
  const handleSaveConfig = async (e) => {
    e.preventDefault();
    setSavingConfig(true);
    try {
      const res = await api.post('/ai-studio/config', {
        api_key: apiKeyInput.trim() || undefined,
        text_model: textModel,
        image_model: imageModel,
      });
      toast.success(res.data?.message || 'OpenAI settings saved!');
      setApiKeyInput('');
      await loadAll();
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to save OpenAI settings.'));
    } finally {
      setSavingConfig(false);
    }
  };

  const handleTestOpenAi = async () => {
    setTestingConfig(true);
    try {
      const res = await api.post('/ai-studio/test-connection');
      toast.success(res.data?.message || 'OpenAI API connected!');
    } catch (err) {
      toast.error(extractErrorMessage(err, 'OpenAI connection failed.'));
    } finally {
      setTestingConfig(false);
    }
  };

  // === Profile Handlers ===
  const openNewProfileModal = () => {
    setEditingProfile(null);
    setProfileForm({
      ...DEFAULT_PROFILE_FORM,
      default_targets: staticDestinations.slice(0, 3),
    });
    setProfileModalOpen(true);
  };

  const openEditProfileModal = (p) => {
    setEditingProfile(p);
    setProfileForm({
      name: p.name || '',
      niche: p.niche || '',
      target_audience: p.target_audience || '',
      language: p.language || 'bangla',
      tone: p.tone || 'friendly, helpful, engaging',
      post_types_text: Array.isArray(p.post_types) ? p.post_types.join(', ') : '',
      custom_instructions: p.custom_instructions || '',
      default_hashtags: p.default_hashtags || '',
      image_style_guide: p.image_style_guide || '',
      default_targets: Array.isArray(p.default_targets) ? p.default_targets : [],
      daily_post_count: p.daily_post_count || 2,
      schedule_time: p.schedule_time || '09:00',
      auto_generate_enabled: Boolean(p.auto_generate_enabled),
    });
    setProfileModalOpen(true);
  };

  const toggleProfileDefaultTarget = (dest) => {
    const key = `${dest.platform}:${dest.id}`;
    setProfileForm((prev) => {
      const exists = prev.default_targets.some((t) => `${t.platform}:${t.id}` === key);
      return {
        ...prev,
        default_targets: exists
          ? prev.default_targets.filter((t) => `${t.platform}:${t.id}` !== key)
          : [...prev.default_targets, dest],
      };
    });
  };

  const handleSaveProfile = async (e) => {
    e.preventDefault();
    setSavingProfile(true);
    try {
      const payload = {
        ...profileForm,
        post_types: profileForm.post_types_text
          .split(',')
          .map((s) => s.trim())
          .filter(Boolean),
      };
      delete payload.post_types_text;

      if (editingProfile) {
        const res = await api.put(`/ai-studio/profiles/${editingProfile.id}`, payload);
        toast.success(res.data?.message || 'Profile updated.');
      } else {
        const res = await api.post('/ai-studio/profiles', payload);
        toast.success(res.data?.message || 'Profile created!');
        if (res.data?.data?.id) {
          setSelectedProfileId(String(res.data.data.id));
        }
      }
      setProfileModalOpen(false);
      await loadAll();
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to save profile.'));
    } finally {
      setSavingProfile(false);
    }
  };

  const handleDeleteProfile = async (p) => {
    if (!window.confirm(`Delete content profile "${p.name}" and its suggestions?`)) return;
    try {
      await api.delete(`/ai-studio/profiles/${p.id}`);
      toast.success('Profile deleted.');
      await loadAll();
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to delete profile.'));
    }
  };

  // === Reference Handlers ===
  const handleSaveReference = async (e) => {
    e.preventDefault();
    setSavingRef(true);
    try {
      const payload = {
        ...refForm,
        content_profile_id: refForm.content_profile_id ? Number(refForm.content_profile_id) : null,
      };
      const res = await api.post('/ai-studio/references', payload);
      toast.success(res.data?.message || 'Reference added!');
      setRefModalOpen(false);
      setRefForm({ content_profile_id: '', type: 'youtube_channel', title: '', url_or_handle: '', sample_notes: '' });
      await loadAll();
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to add reference.'));
    } finally {
      setSavingRef(false);
    }
  };

  const handleRefreshRef = async (refId) => {
    setRefreshingRefId(refId);
    try {
      const res = await api.post(`/ai-studio/references/${refId}/refresh`);
      toast.success(res.data?.message || 'Reference refreshed!');
      await loadAll();
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to refresh reference.'));
    } finally {
      setRefreshingRefId(null);
    }
  };

  const handleDeleteRef = async (refId) => {
    try {
      await api.delete(`/ai-studio/references/${refId}`);
      toast.success('Reference removed.');
      setReferences((prev) => prev.filter((r) => r.id !== refId));
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to delete reference.'));
    }
  };

  // === Suggestion Handlers ===
  const handleGenerateSuggestions = async () => {
    if (!config.configured) {
      toast.error('Please add your OpenAI API key first.');
      setActiveTab('settings');
      return;
    }
    const targetProfileId = selectedProfileId || (profiles[0]?.id ? String(profiles[0].id) : '');
    if (!targetProfileId) {
      toast.error('Please create a Content Profile first.');
      setActiveTab('profiles');
      return;
    }

    setGenerating(true);
    try {
      const res = await api.post('/ai-studio/suggestions/generate', {
        content_profile_id: Number(targetProfileId),
        count: Number(generateCount) || 2,
        focus_topic: focusTopic.trim() || undefined,
      });
      toast.success(res.data?.message || 'Generated fresh post suggestions!');
      setFocusTopic('');
      await loadAll('active');
      setStatusFilter('active');
    } catch (err) {
      toast.error(extractErrorMessage(err, 'AI generation failed.'));
    } finally {
      setGenerating(false);
    }
  };

  const updateDraftField = (id, field, value) => {
    setDrafts((prev) => ({
      ...prev,
      [id]: { ...(prev[id] || {}), [field]: value },
    }));
  };

  const toggleSuggestionTarget = (suggestionId, dest) => {
    const key = `${dest.platform}:${dest.id}`;
    setDrafts((prev) => {
      const cur = prev[suggestionId]?.selected_targets || [];
      const exists = cur.some((t) => `${t.platform}:${t.id}` === key);
      return {
        ...prev,
        [suggestionId]: {
          ...(prev[suggestionId] || {}),
          selected_targets: exists ? cur.filter((t) => `${t.platform}:${t.id}` !== key) : [...cur, dest],
        },
      };
    });
  };

  const handleCopyPrompt = async (suggestionId, text) => {
    try {
      await navigator.clipboard.writeText(text);
      setCopiedId(suggestionId);
      toast.success('Image prompt copied!');
      setTimeout(() => setCopiedId(null), 2000);
    } catch {
      toast.error('Could not copy prompt.');
    }
  };

  const handleUploadImage = async (suggestionId, file) => {
    if (!file) return;
    setUploadingId(suggestionId);
    try {
      const fd = new FormData();
      fd.append('image', file);
      const res = await api.post(`/ai-studio/suggestions/${suggestionId}/upload-image`, fd);
      const updated = res.data?.data;
      setSuggestions((prev) => prev.map((s) => (s.id === suggestionId ? updated : s)));
      toast.success(res.data?.message || 'Image uploaded!');
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Image upload failed.'));
    } finally {
      setUploadingId(null);
    }
  };

  const handleGenerateImage = async (suggestionId) => {
    if (!config.configured) {
      toast.error('OpenAI API key required for AI image generation.');
      setActiveTab('settings');
      return;
    }
    setGenImageId(suggestionId);
    try {
      const prompt = drafts[suggestionId]?.image_prompt;
      const res = await api.post(`/ai-studio/suggestions/${suggestionId}/generate-image`, {
        image_prompt: prompt,
      });
      const updated = res.data?.data;
      setSuggestions((prev) => prev.map((s) => (s.id === suggestionId ? updated : s)));
      toast.success(res.data?.message || 'AI image generated!');
    } catch (err) {
      toast.error(extractErrorMessage(err, 'AI image generation failed.'));
    } finally {
      setGenImageId(null);
    }
  };

  const handlePublishSuggestion = async (suggestion) => {
    const d = drafts[suggestion.id] || {};
    const targets = d.selected_targets || [];
    if (targets.length === 0) {
      toast.error('Please select at least one Page or Channel to publish to.');
      return;
    }

    setPublishingId(suggestion.id);
    try {
      const res = await api.post(`/ai-studio/suggestions/${suggestion.id}/publish`, {
        caption: d.caption ?? suggestion.caption,
        hashtags: d.hashtags ?? suggestion.hashtags,
        targets,
      });
      const updated = res.data?.data;
      setSuggestions((prev) => prev.map((s) => (s.id === suggestion.id ? updated : s)));
      toast.success(res.data?.message || 'Published!');
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Publishing failed.'));
    } finally {
      setPublishingId(null);
    }
  };

  const handleDismissSuggestion = async (suggestionId) => {
    try {
      await api.delete(`/ai-studio/suggestions/${suggestionId}`);
      setSuggestions((prev) => prev.filter((s) => s.id !== suggestionId));
      toast.success('Suggestion removed.');
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to remove suggestion.'));
    }
  };

  return (
    <div className="space-y-6">
      <PageHeader
        title="AI Content Studio"
        subtitle="Daily ChatGPT/OpenAI static post suggestions inspired by your reference channels & pages — attach or generate the image and publish in 1 click."
        actions={
          <div className="inline-flex items-center p-1 rounded-xl bg-[#F4F5F7] dark:bg-[#11141D] border border-[#E7E9EF] dark:border-[#1E2330]">
            {[
              { id: 'suggestions', label: 'Daily Suggestions', icon: Sparkles },
              { id: 'profiles', label: 'Profiles & References', icon: BookOpen },
              { id: 'settings', label: config.configured ? 'OpenAI Ready' : 'Connect OpenAI', icon: KeyRound },
            ].map((t) => {
              const Icon = t.icon;
              return (
                <button
                  key={t.id}
                  type="button"
                  onClick={() => setActiveTab(t.id)}
                  className={`px-3 py-1.5 rounded-lg text-xs font-semibold transition-all flex items-center gap-1.5 cursor-pointer ${
                    activeTab === t.id
                      ? 'bg-[#E81140] text-white shadow-xs'
                      : 'text-[#4A5464] dark:text-[#98A1B5] hover:text-[#0C0E14] dark:hover:text-white'
                  }`}
                >
                  <Icon className="w-3.5 h-3.5" /> {t.label}
                </button>
              );
            })}
          </div>
        }
      />

      {/* Setup Warnings Banner */}
      {!loading && !config.configured && activeTab !== 'settings' && (
        <Card className="p-4 border-amber-300 dark:border-amber-500/40 bg-amber-50/70 dark:bg-amber-950/20 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <div className="flex items-center gap-2.5 text-xs text-amber-900 dark:text-amber-200">
            <KeyRound className="w-4 h-4 text-amber-600 shrink-0" />
            <span>
              <strong>OpenAI API Key not connected yet.</strong> Add your ChatGPT/OpenAI API key once to unlock daily static post &amp; image generation.
            </span>
          </div>
          <Button size="xs" onClick={() => setActiveTab('settings')}>
            Connect OpenAI Key
          </Button>
        </Card>
      )}

      {/* TAB 1: DAILY SUGGESTIONS */}
      {activeTab === 'suggestions' && (
        <div className="space-y-5">
          {/* Quick Generator Bar */}
          <Card className="p-5 space-y-4">
            <div className="flex flex-col lg:flex-row lg:items-end gap-3">
              <div className="flex-1 min-w-[200px]">
                <label className="block text-[11px] font-semibold uppercase tracking-wide text-[#647084] dark:text-[#8B93A9] mb-1">
                  Page / Channel Content Profile
                </label>
                {profiles.length === 0 ? (
                  <Button variant="secondary" size="sm" onClick={() => { setActiveTab('profiles'); openNewProfileModal(); }}>
                    <Plus className="w-4 h-4" /> Create First Content Profile
                  </Button>
                ) : (
                  <select
                    value={selectedProfileId}
                    onChange={(e) => setSelectedProfileId(e.target.value)}
                    className="w-full rounded-xl border border-[#D2D6E0] dark:border-[#262B3B] bg-white dark:bg-[#0B0D13] px-3 py-2 text-xs font-medium text-[#0C0E14] dark:text-white"
                  >
                    {profiles.map((p) => (
                      <option key={p.id} value={p.id}>
                        {p.name} ({p.language} • {p.daily_post_count}/day)
                      </option>
                    ))}
                  </select>
                )}
              </div>

              <div className="flex-[1.4] min-w-[220px]">
                <label className="block text-[11px] font-semibold uppercase tracking-wide text-[#647084] dark:text-[#8B93A9] mb-1">
                  Optional Topic Hint (leave blank to auto-pick from references)
                </label>
                <input
                  type="text"
                  value={focusTopic}
                  onChange={(e) => setFocusTopic(e.target.value)}
                  placeholder="e.g. Medical Biology shortcut or HSC exam tips..."
                  className="w-full rounded-xl border border-[#D2D6E0] dark:border-[#262B3B] bg-white dark:bg-[#0B0D13] px-3 py-2 text-xs text-[#0C0E14] dark:text-white placeholder-[#8B93A9]"
                />
              </div>

              <div className="w-24">
                <label className="block text-[11px] font-semibold uppercase tracking-wide text-[#647084] dark:text-[#8B93A9] mb-1">
                  Count
                </label>
                <select
                  value={generateCount}
                  onChange={(e) => setGenerateCount(Number(e.target.value))}
                  className="w-full rounded-xl border border-[#D2D6E0] dark:border-[#262B3B] bg-white dark:bg-[#0B0D13] px-3 py-2 text-xs font-medium text-[#0C0E14] dark:text-white"
                >
                  {[1, 2, 3, 4, 5].map((n) => (
                    <option key={n} value={n}>{n} post{n > 1 ? 's' : ''}</option>
                  ))}
                </select>
              </div>

              <Button
                loading={generating}
                disabled={generating || profiles.length === 0}
                onClick={handleGenerateSuggestions}
              >
                <Sparkles className="w-4 h-4" /> Generate Daily Ideas
              </Button>
            </div>

            <div className="flex items-center justify-between pt-2 border-t border-[#E7E9EF] dark:border-[#1E2330]">
              <div className="flex items-center gap-1.5">
                {[
                  { id: 'active', label: 'Pending & Ready' },
                  { id: 'published', label: 'Published' },
                  { id: 'all', label: 'All' },
                ].map((f) => (
                  <button
                    key={f.id}
                    type="button"
                    onClick={() => setStatusFilter(f.id)}
                    className={`px-2.5 py-1 rounded-lg text-[11px] font-semibold transition-colors cursor-pointer ${
                      statusFilter === f.id
                        ? 'bg-[#FFF1F4] text-[#E81140] dark:bg-[#E81140]/15 dark:text-[#FF5D88]'
                        : 'text-[#647084] dark:text-[#8B93A9] hover:text-[#0C0E14] dark:hover:text-white'
                    }`}
                  >
                    {f.label}
                  </button>
                ))}
              </div>
              <Button variant="secondary" size="xs" onClick={() => loadAll(statusFilter)}>
                <RefreshCw className="w-3 h-3" /> Refresh
              </Button>
            </div>
          </Card>

          {/* Suggestions Feed */}
          {loading ? (
            <Card className="p-12 flex items-center justify-center gap-2 text-xs text-[#8B93A9]">
              <Loader2 className="w-4 h-4 animate-spin" /> Loading daily AI suggestions...
            </Card>
          ) : suggestions.length === 0 ? (
            <Card className="p-12 text-center space-y-3 border-dashed">
              <Sparkles className="w-8 h-8 text-[#E81140] mx-auto" />
              <h3 className="text-sm font-bold text-[#0C0E14] dark:text-white">No AI post suggestions yet</h3>
              <p className="text-xs text-[#647084] dark:text-[#8B93A9] max-w-md mx-auto">
                Configure a <strong>Content Profile</strong> + add your <strong>Reference YouTube Channels / Pages</strong>, then click <strong>Generate Daily Ideas</strong> (or let the daily scheduler generate them automatically!).
              </p>
              <div className="flex justify-center gap-2 pt-1">
                {profiles.length === 0 ? (
                  <Button size="sm" onClick={() => { setActiveTab('profiles'); openNewProfileModal(); }}>
                    <Plus className="w-4 h-4" /> Create Content Profile
                  </Button>
                ) : (
                  <Button size="sm" loading={generating} onClick={handleGenerateSuggestions}>
                    <Sparkles className="w-4 h-4" /> Generate Now
                  </Button>
                )}
              </div>
            </Card>
          ) : (
            <div className="space-y-5">
              {suggestions.map((sug) => {
                const d = drafts[sug.id] || {
                  caption: sug.caption || '',
                  hashtags: sug.hashtags || '',
                  image_prompt: sug.image_prompt || '',
                  selected_targets: sug.selected_targets || [],
                };
                const isPublished = sug.status === 'published';

                return (
                  <Card key={sug.id} className="p-5 space-y-4">
                    {/* Card Header */}
                    <div className="flex flex-wrap items-start justify-between gap-2 pb-3 border-b border-[#E7E9EF] dark:border-[#1E2330]">
                      <div className="space-y-1">
                        <div className="flex flex-wrap items-center gap-2">
                          <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-[#FFF1F4] text-[#E81140] dark:bg-[#E81140]/15 dark:text-[#FF5D88]">
                            {sug.profile?.name || 'Profile'}
                          </span>
                          {sug.post_type && (
                            <span className="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-[#F4F5F7] dark:bg-[#171B26] text-[#4A5464] dark:text-[#CBD5E1]">
                              {sug.post_type}
                            </span>
                          )}
                          <span
                            className={`px-2 py-0.5 rounded-full text-[10px] font-bold uppercase ${
                              isPublished
                                ? 'bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-400'
                                : sug.image_url
                                ? 'bg-blue-50 text-blue-700 border border-blue-200 dark:bg-blue-500/15 dark:text-blue-400'
                                : 'bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-500/15 dark:text-amber-400'
                            }`}
                          >
                            {isPublished ? 'Published' : sug.image_url ? 'Image Ready' : 'Needs Image'}
                          </span>
                          <span className="text-[11px] text-[#8B93A9] font-mono">
                            {String(sug.suggested_for_date || '').slice(0, 10)}
                          </span>
                        </div>
                        <h3 className="text-sm font-bold text-[#0C0E14] dark:text-white">{sug.topic_title}</h3>
                        {sug.inspiration_source && (
                          <p className="text-[11px] text-[#647084] dark:text-[#8B93A9]">
                            💡 {sug.inspiration_source}
                          </p>
                        )}
                      </div>

                      <button
                        type="button"
                        onClick={() => handleDismissSuggestion(sug.id)}
                        title="Delete suggestion"
                        className="p-1.5 rounded-lg text-[#8B93A9] hover:text-[#E81140] hover:bg-[#FFF1F4] dark:hover:bg-[#E81140]/10"
                      >
                        <Trash2 className="w-4 h-4" />
                      </button>
                    </div>

                    {/* Card Body: Left Caption + Prompt, Right Image + Destinations */}
                    <div className="grid grid-cols-1 lg:grid-cols-12 gap-5">
                      {/* Left Column */}
                      <div className="lg:col-span-7 space-y-3.5">
                        <div>
                          <label className="block text-[10.5px] font-semibold uppercase tracking-wide text-[#647084] dark:text-[#8B93A9] mb-1">
                            Post Caption (Editable)
                          </label>
                          <textarea
                            rows={6}
                            value={d.caption}
                            onChange={(e) => updateDraftField(sug.id, 'caption', e.target.value)}
                            className="w-full rounded-xl border border-[#E7E9EF] dark:border-[#1E2330] bg-[#F8F9FB] dark:bg-[#0B0D13] px-3.5 py-2.5 text-xs leading-relaxed text-[#0C0E14] dark:text-[#F4F5F7] focus:border-[#E81140]"
                          />
                        </div>

                        <div>
                          <label className="block text-[10.5px] font-semibold uppercase tracking-wide text-[#647084] dark:text-[#8B93A9] mb-1">
                            Hashtags
                          </label>
                          <input
                            type="text"
                            value={d.hashtags}
                            onChange={(e) => updateDraftField(sug.id, 'hashtags', e.target.value)}
                            className="w-full rounded-xl border border-[#E7E9EF] dark:border-[#1E2330] bg-[#F8F9FB] dark:bg-[#0B0D13] px-3 py-1.5 text-xs text-[#0C0E14] dark:text-[#F4F5F7]"
                          />
                        </div>

                        {/* Image Generation Prompt Box */}
                        <div className="rounded-xl border border-purple-200/80 dark:border-purple-900/40 bg-purple-50/50 dark:bg-purple-950/20 p-3.5 space-y-2">
                          <div className="flex flex-wrap items-center justify-between gap-2">
                            <span className="text-[11px] font-bold text-purple-800 dark:text-purple-300 flex items-center gap-1.5">
                              <Wand2 className="w-3.5 h-3.5" /> Image Generation Prompt ({sug.image_aspect_ratio || '4:5'})
                            </span>
                            <div className="flex items-center gap-1.5">
                              <button
                                type="button"
                                onClick={() => handleCopyPrompt(sug.id, d.image_prompt)}
                                className="px-2.5 py-1 rounded-lg bg-white dark:bg-[#171B26] border border-purple-200 dark:border-purple-800/50 text-[11px] font-semibold text-purple-700 dark:text-purple-300 hover:border-purple-400 inline-flex items-center gap-1 cursor-pointer"
                              >
                                {copiedId === sug.id ? <Check className="w-3 h-3 text-emerald-500" /> : <Copy className="w-3 h-3" />}
                                {copiedId === sug.id ? 'Copied!' : 'Copy Prompt'}
                              </button>
                              <Button
                                size="xs"
                                loading={genImageId === sug.id}
                                disabled={genImageId === sug.id}
                                onClick={() => handleGenerateImage(sug.id)}
                              >
                                <Sparkles className="w-3 h-3" /> Generate Image (AI)
                              </Button>
                            </div>
                          </div>
                          <textarea
                            rows={3}
                            value={d.image_prompt}
                            onChange={(e) => updateDraftField(sug.id, 'image_prompt', e.target.value)}
                            className="w-full rounded-lg border border-purple-200/70 dark:border-purple-900/40 bg-white dark:bg-[#0B0D13] px-3 py-2 text-[11.5px] text-[#374151] dark:text-[#CBD5E1] font-mono leading-relaxed"
                          />
                        </div>
                      </div>

                      {/* Right Column: Image Attach + Destinations + Publish */}
                      <div className="lg:col-span-5 flex flex-col justify-between gap-4">
                        <div className="space-y-4">
                          {/* Image Upload / Preview */}
                          <div>
                            <label className="block text-[10.5px] font-semibold uppercase tracking-wide text-[#647084] dark:text-[#8B93A9] mb-1.5">
                              Static Post Image (Upload Yours or Generate via OpenAI)
                            </label>
                            <div className="relative rounded-xl overflow-hidden border border-dashed border-[#D2D6E0] dark:border-[#262B3B] bg-[#F6F7F9] dark:bg-[#0B0D13]/70">
                              {sug.image_url ? (
                                <div className="relative">
                                  <img
                                    src={sug.image_url}
                                    alt={sug.topic_title}
                                    className="w-full max-h-56 object-contain bg-[#0C0E14] mx-auto"
                                  />
                                  <label className="absolute bottom-2 right-2 px-2.5 py-1 rounded-lg bg-black/75 hover:bg-[#E81140] text-white text-[11px] font-semibold inline-flex items-center gap-1 cursor-pointer transition-colors">
                                    <Upload className="w-3 h-3" /> Replace Image
                                    <input
                                      type="file"
                                      accept="image/*"
                                      className="hidden"
                                      onChange={(e) => handleUploadImage(sug.id, e.target.files?.[0])}
                                    />
                                  </label>
                                  <span className="absolute top-2 left-2 px-2 py-0.5 rounded-full bg-black/75 text-white text-[10px] font-semibold">
                                    {sug.image_source === 'ai_generated' ? 'OpenAI Generated' : 'Uploaded'}
                                  </span>
                                </div>
                              ) : (
                                <label className="py-8 px-4 flex flex-col items-center justify-center text-center cursor-pointer hover:bg-[#FFF1F4]/60 dark:hover:bg-[#E81140]/5 transition-colors">
                                  {uploadingId === sug.id || genImageId === sug.id ? (
                                    <Loader2 className="w-6 h-6 animate-spin text-[#E81140] mb-2" />
                                  ) : (
                                    <ImageIcon className="w-6 h-6 text-[#8B93A9] mb-2" />
                                  )}
                                  <span className="text-xs font-semibold text-[#0C0E14] dark:text-white">
                                    {uploadingId === sug.id
                                      ? 'Uploading image...'
                                      : genImageId === sug.id
                                      ? 'Generating AI image...'
                                      : 'Click to upload your generated image'}
                                  </span>
                                  <span className="text-[10.5px] text-[#647084] dark:text-[#8B93A9] mt-0.5">
                                    PNG, JPG, WEBP • Or click "Generate Image (AI)" on the left
                                  </span>
                                  <input
                                    type="file"
                                    accept="image/*"
                                    className="hidden"
                                    onChange={(e) => handleUploadImage(sug.id, e.target.files?.[0])}
                                  />
                                </label>
                              )}
                            </div>
                          </div>

                          {/* Destination Picker */}
                          <div className="space-y-1.5">
                            <label className="block text-[10.5px] font-semibold uppercase tracking-wide text-[#647084] dark:text-[#8B93A9]">
                              Select Pages &amp; Channels to Publish ({(d.selected_targets || []).length} selected)
                            </label>
                            {staticDestinations.length === 0 ? (
                              <p className="text-[11px] text-[#8B93A9]">No Facebook Pages, Instagram, or Telegram channels connected yet.</p>
                            ) : (
                              <div className="flex flex-wrap gap-1.5">
                                {staticDestinations.map((dest) => {
                                  const key = `${dest.platform}:${dest.id}`;
                                  const active = (d.selected_targets || []).some((t) => `${t.platform}:${t.id}` === key);
                                  return (
                                    <button
                                      key={key}
                                      type="button"
                                      onClick={() => toggleSuggestionTarget(sug.id, dest)}
                                      className={`inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-[11px] font-semibold transition-all cursor-pointer ${
                                        active
                                          ? 'border-[#E81140] bg-[#FFF1F4] text-[#0C0E14] dark:bg-[#E81140]/15 dark:text-white'
                                          : 'border-[#E7E9EF] dark:border-[#1E2330] bg-white dark:bg-[#11141D] text-[#647084] dark:text-[#98A1B5]'
                                      }`}
                                    >
                                      <DestIcon platform={dest.platform} />
                                      <span className="max-w-[140px] truncate">{dest.name}</span>
                                      {active && <CheckCircle2 className="w-3 h-3 text-[#E81140]" />}
                                    </button>
                                  );
                                })}
                              </div>
                            )}
                          </div>

                          {/* Published Links if Published */}
                          {sug.published_post?.target_results?.length > 0 && (
                            <div className="flex flex-wrap gap-1.5 pt-1">
                              {sug.published_post.target_results.map((tr) => (
                                <div
                                  key={tr.id}
                                  className="inline-flex items-center gap-1.5 px-2 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/30 text-[10.5px]"
                                  title={tr.error_message || ''}
                                >
                                  <DestIcon platform={tr.platform} className="w-3 h-3" />
                                  <span className="font-semibold">{tr.account_name}</span>
                                  {tr.status === 'published' ? (
                                    <CheckCircle2 className="w-3 h-3 text-emerald-600" />
                                  ) : (
                                    <XCircle className="w-3 h-3 text-rose-500" />
                                  )}
                                  {tr.permalink && (
                                    <a href={tr.permalink} target="_blank" rel="noreferrer" className="text-[#E81140] hover:underline inline-flex items-center gap-0.5">
                                      View <ExternalLink className="w-2.5 h-2.5" />
                                    </a>
                                  )}
                                </div>
                              ))}
                            </div>
                          )}
                        </div>

                        <Button
                          className="w-full"
                          loading={publishingId === sug.id}
                          disabled={publishingId === sug.id || (d.selected_targets || []).length === 0}
                          onClick={() => handlePublishSuggestion(sug)}
                        >
                          <Send className="w-4 h-4" />
                          {isPublished
                            ? `Publish Again (${(d.selected_targets || []).length})`
                            : `Publish Now (${(d.selected_targets || []).length} selected)`}
                        </Button>
                      </div>
                    </div>
                  </Card>
                );
              })}
            </div>
          )}
        </div>
      )}

      {/* TAB 2: PROFILES & REFERENCES */}
      {activeTab === 'profiles' && (
        <div className="space-y-6">
          {/* Content Profiles Section */}
          <div className="space-y-3">
            <div className="flex items-center justify-between">
              <div>
                <h2 className="text-sm font-bold text-[#0C0E14] dark:text-white">Page &amp; Channel Content Profiles</h2>
                <p className="text-xs text-[#647084] dark:text-[#8B93A9]">
                  Configure what kind of static posts OpenAI should suggest every day for each Page/Channel.
                </p>
              </div>
              <Button size="sm" onClick={openNewProfileModal}>
                <Plus className="w-4 h-4" /> New Content Profile
              </Button>
            </div>

            {profiles.length === 0 ? (
              <Card className="p-8 text-center border-dashed space-y-2">
                <p className="text-xs text-[#647084] dark:text-[#8B93A9]">No content profiles configured yet.</p>
                <Button size="xs" onClick={openNewProfileModal}>
                  <Plus className="w-3.5 h-3.5" /> Create Profile
                </Button>
              </Card>
            ) : (
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                {profiles.map((p) => (
                  <Card key={p.id} className="p-5 flex flex-col justify-between gap-3">
                    <div className="space-y-2">
                      <div className="flex items-start justify-between gap-2">
                        <div>
                          <h3 className="text-sm font-bold text-[#0C0E14] dark:text-white">{p.name}</h3>
                          <p className="text-xs text-[#647084] dark:text-[#8B93A9]">{p.niche}</p>
                        </div>
                        <span
                          className={`px-2 py-0.5 rounded-full text-[10px] font-semibold ${
                            p.auto_generate_enabled
                              ? 'bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-400'
                              : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400'
                          }`}
                        >
                          {p.auto_generate_enabled ? `Daily ${p.daily_post_count}/day @ ${p.schedule_time}` : 'Manual Only'}
                        </span>
                      </div>

                      <div className="flex flex-wrap gap-1.5 text-[10.5px]">
                        <span className="px-2 py-0.5 rounded bg-[#F4F5F7] dark:bg-[#171B26] font-semibold uppercase">{p.language}</span>
                        <span className="px-2 py-0.5 rounded bg-[#F4F5F7] dark:bg-[#171B26]">{p.references_count || 0} references</span>
                        <span className="px-2 py-0.5 rounded bg-[#F4F5F7] dark:bg-[#171B26]">{p.suggestions_count || 0} generated</span>
                      </div>

                      {p.default_targets?.length > 0 && (
                        <div className="flex flex-wrap gap-1 pt-1">
                          {p.default_targets.map((t, i) => (
                            <span key={i} className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-[#FFF1F4] dark:bg-[#E81140]/12 text-[10px] font-medium">
                              <DestIcon platform={t.platform} className="w-3 h-3" /> {t.name}
                            </span>
                          ))}
                        </div>
                      )}
                    </div>

                    <div className="flex items-center justify-end gap-2 pt-3 border-t border-[#E7E9EF] dark:border-[#1E2330]">
                      <Button variant="secondary" size="xs" onClick={() => openEditProfileModal(p)}>
                        <Edit3 className="w-3 h-3" /> Edit
                      </Button>
                      <Button variant="secondary" size="xs" onClick={() => handleDeleteProfile(p)}>
                        <Trash2 className="w-3 h-3 text-[#E81140]" /> Delete
                      </Button>
                    </div>
                  </Card>
                ))}
              </div>
            )}
          </div>

          {/* Reference Channels & Pages Section */}
          <div className="space-y-3">
            <div className="flex items-center justify-between">
              <div>
                <h2 className="text-sm font-bold text-[#0C0E14] dark:text-white">Reference Channels &amp; Pages</h2>
                <p className="text-xs text-[#647084] dark:text-[#8B93A9]">
                  Add YouTube channels, Facebook pages, Telegram channels, or blogs — AI reads fresh topics from them for daily post inspiration.
                </p>
              </div>
              <Button size="sm" variant="secondary" onClick={() => setRefModalOpen(true)}>
                <Plus className="w-4 h-4" /> Add Reference Channel / Page
              </Button>
            </div>

            {references.length === 0 ? (
              <Card className="p-8 text-center border-dashed space-y-2">
                <p className="text-xs text-[#647084] dark:text-[#8B93A9]">
                  No reference channels or pages added yet. Add a YouTube channel or reference Facebook page so AI can draw fresh daily ideas!
                </p>
                <Button size="xs" variant="secondary" onClick={() => setRefModalOpen(true)}>
                  <Plus className="w-3.5 h-3.5" /> Add Reference
                </Button>
              </Card>
            ) : (
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                {references.map((ref) => (
                  <Card key={ref.id} className="p-4 space-y-2.5">
                    <div className="flex items-start justify-between gap-2">
                      <div className="flex items-center gap-2 min-w-0">
                        {ref.type === 'youtube_channel' ? (
                          <YouTube className="w-4 h-4 text-red-600 shrink-0" />
                        ) : ref.type === 'facebook_page' ? (
                          <Facebook className="w-4 h-4 text-blue-600 shrink-0" />
                        ) : ref.type === 'telegram_channel' ? (
                          <TelegramSvg className="w-4 h-4 text-sky-500 shrink-0" />
                        ) : (
                          <Globe className="w-4 h-4 text-emerald-600 shrink-0" />
                        )}
                        <div className="min-w-0">
                          <h4 className="text-xs font-bold text-[#0C0E14] dark:text-white truncate">{ref.title}</h4>
                          <p className="text-[10.5px] text-[#647084] dark:text-[#8B93A9] truncate">
                            {ref.profile?.name || 'All Profiles'} • {ref.url_or_handle || ref.type}
                          </p>
                        </div>
                      </div>
                      <div className="flex items-center gap-1 shrink-0">
                        <Button
                          variant="secondary"
                          size="xs"
                          loading={refreshingRefId === ref.id}
                          onClick={() => handleRefreshRef(ref.id)}
                          title="Fetch latest topics"
                        >
                          <RefreshCw className="w-3 h-3" />
                        </Button>
                        <button
                          type="button"
                          onClick={() => handleDeleteRef(ref.id)}
                          className="p-1.5 rounded-lg text-[#8B93A9] hover:text-[#E81140]"
                        >
                          <Trash2 className="w-3.5 h-3.5" />
                        </button>
                      </div>
                    </div>

                    {ref.cached_items?.length > 0 && (
                      <div className="rounded-lg bg-[#F6F7F9] dark:bg-[#0B0D13] p-2.5 space-y-1">
                        <p className="text-[10px] font-semibold uppercase text-[#8B93A9]">
                          Latest Fetched Topics ({ref.cached_items.length})
                        </p>
                        <ul className="text-[11px] text-[#374151] dark:text-[#CBD5E1] space-y-0.5 list-disc list-inside">
                          {ref.cached_items.slice(0, 3).map((it, idx) => (
                            <li key={idx} className="truncate">{it.title}</li>
                          ))}
                        </ul>
                      </div>
                    )}

                    {ref.sample_notes && (
                      <p className="text-[11px] text-[#647084] dark:text-[#8B93A9] line-clamp-2 italic">
                        Notes: {ref.sample_notes}
                      </p>
                    )}
                  </Card>
                ))}
              </div>
            )}
          </div>
        </div>
      )}

      {/* TAB 3: OPENAI API SETTINGS */}
      {activeTab === 'settings' && (
        <Card className="p-6 max-w-2xl space-y-5">
          <div className="flex items-start justify-between gap-3">
            <div>
              <h2 className="text-base font-bold text-[#0C0E14] dark:text-white flex items-center gap-2">
                <Settings2 className="w-4 h-4 text-[#E81140]" /> OpenAI (ChatGPT) API Configuration
              </h2>
              <p className="text-xs text-[#647084] dark:text-[#8B93A9] mt-1">
                Your API key is encrypted at rest in the database and powers daily static post writing, image prompt generation, and optional 1-click AI images.
              </p>
            </div>
            {config.configured && (
              <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-400 shrink-0">
                <CheckCircle2 className="w-3.5 h-3.5" /> Connected ({config.masked_key})
              </span>
            )}
          </div>

          <form onSubmit={handleSaveConfig} className="space-y-4">
            <Input
              label={config.configured ? 'OpenAI API Key (leave blank to keep saved key)' : 'OpenAI API Key (from platform.openai.com)'}
              type="password"
              required={!config.configured}
              value={apiKeyInput}
              onChange={(e) => setApiKeyInput(e.target.value)}
              placeholder="sk-proj-..."
            />

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label className="block text-xs font-semibold uppercase tracking-wide text-[#64748B] dark:text-slate-400 mb-1">
                  Post &amp; Prompt Model
                </label>
                <select
                  value={textModel}
                  onChange={(e) => setTextModel(e.target.value)}
                  className="w-full rounded-xl border border-[#D2D6E0] dark:border-[#262B3B] bg-white dark:bg-slate-950 px-3 py-2 text-sm text-[#0F172A] dark:text-slate-100"
                >
                  {(config.available_text_models || ['gpt-4o-mini', 'gpt-4o']).map((m) => (
                    <option key={m} value={m}>
                      {m}{m === 'gpt-4o-mini' ? ' (Fast & Low Cost — Recommended)' : ''}
                    </option>
                  ))}
                </select>
              </div>

              <div>
                <label className="block text-xs font-semibold uppercase tracking-wide text-[#64748B] dark:text-slate-400 mb-1">
                  1-Click AI Image Model
                </label>
                <select
                  value={imageModel}
                  onChange={(e) => setImageModel(e.target.value)}
                  className="w-full rounded-xl border border-[#D2D6E0] dark:border-[#262B3B] bg-white dark:bg-slate-950 px-3 py-2 text-sm text-[#0F172A] dark:text-slate-100"
                >
                  {(config.available_image_models || ['gpt-image-1', 'dall-e-3']).map((m) => (
                    <option key={m} value={m}>
                      {m}{m === 'gpt-image-1' ? ' (Best Text & Poster Quality — Recommended)' : ''}
                    </option>
                  ))}
                </select>
              </div>
            </div>

            <div className="flex flex-wrap items-center gap-2.5 pt-2">
              <Button type="submit" loading={savingConfig}>
                Save OpenAI Settings
              </Button>
              {config.configured && (
                <Button variant="secondary" loading={testingConfig} onClick={handleTestOpenAi}>
                  Test OpenAI Connection
                </Button>
              )}
            </div>
          </form>
        </Card>
      )}

      {/* Create / Edit Content Profile Modal */}
      <Modal
        open={profileModalOpen}
        onClose={() => setProfileModalOpen(false)}
        title={editingProfile ? `Edit Profile: ${editingProfile.name}` : 'Create Page / Channel Content Profile'}
        subtitle="Define what kind of daily static posts AI should write for this Page or Channel."
        size="lg"
      >
        <form onSubmit={handleSaveProfile} className="space-y-4">
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <Input
              label="Profile Name"
              required
              value={profileForm.name}
              onChange={(e) => setProfileForm((f) => ({ ...f, name: e.target.value }))}
              placeholder="e.g. EdGenie Medical & HSC Daily"
            />
            <Input
              label="Niche / Industry"
              required
              value={profileForm.niche}
              onChange={(e) => setProfileForm((f) => ({ ...f, niche: e.target.value }))}
              placeholder="e.g. HSC & Medical Admission Coaching BD"
            />
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <Input
              label="Target Audience"
              value={profileForm.target_audience}
              onChange={(e) => setProfileForm((f) => ({ ...f, target_audience: e.target.value }))}
              placeholder="HSC 26/27 & Admission students"
            />
            <div>
              <label className="block text-xs font-semibold uppercase tracking-wide text-[#64748B] dark:text-slate-400 mb-1">
                Post Language
              </label>
              <select
                value={profileForm.language}
                onChange={(e) => setProfileForm((f) => ({ ...f, language: e.target.value }))}
                className="w-full rounded-xl border border-[#D2D6E0] dark:border-[#262B3B] bg-white dark:bg-slate-950 px-3 py-2 text-sm"
              >
                <option value="bangla">Bangla (বাংলা)</option>
                <option value="banglish">Banglish</option>
                <option value="english">English</option>
              </select>
            </div>
            <Input
              label="Tone"
              value={profileForm.tone}
              onChange={(e) => setProfileForm((f) => ({ ...f, tone: e.target.value }))}
              placeholder="motivational, concise, friendly"
            />
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <Input
              label="Preferred Post Types (comma separated)"
              value={profileForm.post_types_text}
              onChange={(e) => setProfileForm((f) => ({ ...f, post_types_text: e.target.value }))}
              placeholder="Study Tips, MCQ Quiz, Motivation, Offer"
            />
            <Input
              label="Default Hashtags"
              value={profileForm.default_hashtags}
              onChange={(e) => setProfileForm((f) => ({ ...f, default_hashtags: e.target.value }))}
              placeholder="#EdGenie #MedicalAdmission #HSC"
            />
          </div>

          <div>
            <label className="block text-xs font-semibold uppercase tracking-wide text-[#64748B] dark:text-slate-400 mb-1">
              Image Style Guide (used to craft Image Prompts)
            </label>
            <textarea
              rows={2}
              value={profileForm.image_style_guide}
              onChange={(e) => setProfileForm((f) => ({ ...f, image_style_guide: e.target.value }))}
              placeholder="e.g. Clean EdGenie red & dark navy infographic poster, bold headline space, modern flat vector illustration..."
              className="w-full rounded-xl border border-[#D2D6E0] dark:border-[#262B3B] bg-white dark:bg-slate-950 px-3.5 py-2 text-xs"
            />
          </div>

          <div>
            <label className="block text-xs font-semibold uppercase tracking-wide text-[#64748B] dark:text-slate-400 mb-1">
              Custom Brand Instructions / Rules (CTA, Offers, Topics to cover or avoid)
            </label>
            <textarea
              rows={3}
              value={profileForm.custom_instructions}
              onChange={(e) => setProfileForm((f) => ({ ...f, custom_instructions: e.target.value }))}
              placeholder="e.g. Always end with a question to boost comments. Mention our free mock test when relevant..."
              className="w-full rounded-xl border border-[#D2D6E0] dark:border-[#262B3B] bg-white dark:bg-slate-950 px-3.5 py-2 text-xs"
            />
          </div>

          {/* Default Destinations */}
          {staticDestinations.length > 0 && (
            <div className="space-y-1.5">
              <label className="block text-xs font-semibold uppercase tracking-wide text-[#64748B] dark:text-slate-400">
                Default Publish Destinations (Pre-selected on suggestions)
              </label>
              <div className="flex flex-wrap gap-1.5">
                {staticDestinations.map((dest) => {
                  const key = `${dest.platform}:${dest.id}`;
                  const active = profileForm.default_targets.some((t) => `${t.platform}:${t.id}` === key);
                  return (
                    <button
                      key={key}
                      type="button"
                      onClick={() => toggleProfileDefaultTarget(dest)}
                      className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-xs font-medium cursor-pointer ${
                        active
                          ? 'border-[#E81140] bg-[#FFF1F4] dark:bg-[#E81140]/15'
                          : 'border-[#E7E9EF] dark:border-[#1E2330]'
                      }`}
                    >
                      <DestIcon platform={dest.platform} /> {dest.name}
                    </button>
                  );
                })}
              </div>
            </div>
          )}

          {/* Daily Schedule */}
          <div className="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-1">
            <Input
              label="Daily Suggestions Count"
              type="number"
              min={1}
              max={8}
              value={profileForm.daily_post_count}
              onChange={(e) => setProfileForm((f) => ({ ...f, daily_post_count: Number(e.target.value) }))}
            />
            <Input
              label="Auto-Generate Time (BD)"
              type="time"
              value={profileForm.schedule_time}
              onChange={(e) => setProfileForm((f) => ({ ...f, schedule_time: e.target.value }))}
            />
            <div className="flex items-end pb-2">
              <label className="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer">
                <input
                  type="checkbox"
                  checked={profileForm.auto_generate_enabled}
                  onChange={(e) => setProfileForm((f) => ({ ...f, auto_generate_enabled: e.target.checked }))}
                  className="rounded border-slate-300 text-[#E81140]"
                />
                Auto-suggest daily
              </label>
            </div>
          </div>

          <div className="flex justify-end gap-2 pt-2 border-t border-[#E7E9EF] dark:border-[#1E2330]">
            <Button variant="secondary" onClick={() => setProfileModalOpen(false)}>Cancel</Button>
            <Button type="submit" loading={savingProfile}>Save Profile</Button>
          </div>
        </form>
      </Modal>

      {/* Add Reference Channel / Page Modal */}
      <Modal
        open={refModalOpen}
        onClose={() => setRefModalOpen(false)}
        title="Add Reference Channel or Page"
        subtitle="AI will monitor fresh topics from YouTube channels, Telegram channels, websites, or your reference Facebook page notes."
      >
        <form onSubmit={handleSaveReference} className="space-y-4">
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label className="block text-xs font-semibold uppercase tracking-wide text-[#64748B] dark:text-slate-400 mb-1">
                Reference Type
              </label>
              <select
                value={refForm.type}
                onChange={(e) => setRefForm((f) => ({ ...f, type: e.target.value }))}
                className="w-full rounded-xl border border-[#D2D6E0] dark:border-[#262B3B] bg-white dark:bg-slate-950 px-3 py-2 text-sm"
              >
                <option value="youtube_channel">YouTube Channel (Auto-Fetch Videos)</option>
                <option value="facebook_page">Reference Facebook Page</option>
                <option value="telegram_channel">Public Telegram Channel (Auto-Fetch)</option>
                <option value="website_rss">Website / Blog / RSS Feed</option>
                <option value="manual_notes">Manual Inspiration Notes</option>
              </select>
            </div>

            <div>
              <label className="block text-xs font-semibold uppercase tracking-wide text-[#64748B] dark:text-slate-400 mb-1">
                Apply To Profile
              </label>
              <select
                value={refForm.content_profile_id}
                onChange={(e) => setRefForm((f) => ({ ...f, content_profile_id: e.target.value }))}
                className="w-full rounded-xl border border-[#D2D6E0] dark:border-[#262B3B] bg-white dark:bg-slate-950 px-3 py-2 text-sm"
              >
                <option value="">All Profiles (Global)</option>
                {profiles.map((p) => (
                  <option key={p.id} value={p.id}>{p.name}</option>
                ))}
              </select>
            </div>
          </div>

          <Input
            label="Reference Name"
            required
            value={refForm.title}
            onChange={(e) => setRefForm((f) => ({ ...f, title: e.target.value }))}
            placeholder="e.g. 10 Minute School YouTube / Top Competitor FB Page"
          />

          <Input
            label="Channel Handle or URL"
            value={refForm.url_or_handle}
            onChange={(e) => setRefForm((f) => ({ ...f, url_or_handle: e.target.value }))}
            placeholder={
              refForm.type === 'youtube_channel'
                ? 'https://youtube.com/@channelhandle or UC...'
                : refForm.type === 'telegram_channel'
                ? '@channelusername or https://t.me/channelusername'
                : 'https://...'
            }
          />

          <div>
            <label className="block text-xs font-semibold uppercase tracking-wide text-[#64748B] dark:text-slate-400 mb-1">
              Sample Posts / Style Notes (optional — especially helpful for Reference Facebook Pages)
            </label>
            <textarea
              rows={4}
              value={refForm.sample_notes}
              onChange={(e) => setRefForm((f) => ({ ...f, sample_notes: e.target.value }))}
              placeholder="Paste 2-3 example post styles or topics you like from this reference page/channel..."
              className="w-full rounded-xl border border-[#D2D6E0] dark:border-[#262B3B] bg-white dark:bg-slate-950 px-3.5 py-2 text-xs"
            />
          </div>

          <div className="flex justify-end gap-2 pt-2">
            <Button variant="secondary" onClick={() => setRefModalOpen(false)}>Cancel</Button>
            <Button type="submit" loading={savingRef}>Add &amp; Fetch Topics</Button>
          </div>
        </form>
      </Modal>
    </div>
  );
}
