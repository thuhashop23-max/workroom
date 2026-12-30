import React, { useEffect, useState } from 'react';
import { Check, CheckCircle2, Copy, KeyRound, Loader2, Settings2, Youtube } from 'lucide-react';
import api, { extractErrorMessage } from '../../services/api';
import { useToast } from '../../contexts/ToastContext';
import { Button, Input, Modal } from '../ui/Primitives';
import { GoogleLogo } from '../common/SocialIcons';

export function YoutubeConnectModal({ open, onClose, returnPath = '/publisher', onConnected }) {
  const toast = useToast();
  const [mode, setMode] = useState('google'); // 'google' | 'manual'
  const [loadingConfig, setLoadingConfig] = useState(false);
  const [oauthConfig, setOauthConfig] = useState({
    configured: false,
    client_id: '',
    has_client_secret: false,
    redirect_uri: `${window.location.origin}/api/oauth/youtube/callback`,
    source: 'none',
  });

  const [showSetupForm, setShowSetupForm] = useState(false);
  const [setupClientId, setSetupClientId] = useState('');
  const [setupClientSecret, setSetupClientSecret] = useState('');
  const [savingConfig, setSavingConfig] = useState(false);
  const [startingOAuth, setStartingOAuth] = useState(false);
  const [copiedUri, setCopiedUri] = useState(false);

  // Manual fallback state
  const [manualSaving, setManualSaving] = useState(false);
  const [manualForm, setManualForm] = useState({
    channel_title: '',
    channel_id: '',
    client_id: '',
    client_secret: '',
    refresh_token: '',
  });

  const fetchConfig = async () => {
    setLoadingConfig(true);
    try {
      const res = await api.get('/oauth/youtube/config');
      const data = res.data?.data || {};
      setOauthConfig({
        configured: Boolean(data.configured),
        client_id: data.client_id || '',
        has_client_secret: Boolean(data.has_client_secret),
        redirect_uri: data.redirect_uri || `${window.location.origin}/api/oauth/youtube/callback`,
        source: data.source || 'none',
      });
      setSetupClientId(data.client_id || '');
      setSetupClientSecret('');
      setShowSetupForm(!data.configured);
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to load YouTube OAuth settings.'));
    } finally {
      setLoadingConfig(false);
    }
  };

  useEffect(() => {
    if (open) {
      setMode('google');
      fetchConfig();
    }
  }, [open]);

  const handleCopyRedirectUri = async () => {
    try {
      await navigator.clipboard.writeText(oauthConfig.redirect_uri);
      setCopiedUri(true);
      setTimeout(() => setCopiedUri(false), 2000);
    } catch {
      toast.error('Could not copy URL — please select and copy it manually.');
    }
  };

  const handleSaveOAuthApp = async (e) => {
    e.preventDefault();
    setSavingConfig(true);
    try {
      const res = await api.post('/oauth/youtube/config', {
        client_id: setupClientId.trim(),
        client_secret: setupClientSecret.trim() || undefined,
      });
      toast.success(res.data?.message || 'Google OAuth app saved!');
      await fetchConfig();
      setShowSetupForm(false);
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to save Google OAuth settings.'));
    } finally {
      setSavingConfig(false);
    }
  };

  const handleContinueWithGoogle = async () => {
    setStartingOAuth(true);
    try {
      const res = await api.post('/oauth/youtube/start', { return_path: returnPath });
      const authUrl = res.data?.data?.auth_url;
      if (!authUrl) {
        throw new Error('Could not build Google authorization URL.');
      }
      window.location.href = authUrl;
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Could not start Google sign-in.'));
      setStartingOAuth(false);
    }
  };

  const handleManualSubmit = async (e) => {
    e.preventDefault();
    setManualSaving(true);
    try {
      const res = await api.post('/publisher/youtube', manualForm);
      toast.success(res.data?.message || 'YouTube channel connected!');
      setManualForm({ channel_title: '', channel_id: '', client_id: '', client_secret: '', refresh_token: '' });
      onConnected?.();
      onClose();
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to connect YouTube channel.'));
    } finally {
      setManualSaving(false);
    }
  };

  return (
    <Modal
      open={open}
      onClose={onClose}
      title="Connect YouTube Channel"
      subtitle="StreamYard-style 1-click Google sign-in for video uploads, Shorts, video sync & live comment replies."
    >
      <div className="space-y-4">
        {/* Mode Switcher */}
        <div className="grid grid-cols-2 gap-1.5 p-1 rounded-xl bg-[#F4F5F7] dark:bg-[#0B0D13] border border-[#E7E9EF] dark:border-[#1E2330]">
          <button
            type="button"
            onClick={() => setMode('google')}
            className={`px-3 py-1.5 rounded-lg text-xs font-semibold transition-all flex items-center justify-center gap-1.5 ${
              mode === 'google'
                ? 'bg-white dark:bg-[#171B26] text-[#0C0E14] dark:text-white shadow-xs'
                : 'text-[#647084] dark:text-[#8B93A9] hover:text-[#0C0E14] dark:hover:text-white'
            }`}
          >
            <GoogleLogo className="w-3.5 h-3.5" /> Continue with Google
          </button>
          <button
            type="button"
            onClick={() => setMode('manual')}
            className={`px-3 py-1.5 rounded-lg text-xs font-semibold transition-all flex items-center justify-center gap-1.5 ${
              mode === 'manual'
                ? 'bg-white dark:bg-[#171B26] text-[#0C0E14] dark:text-white shadow-xs'
                : 'text-[#647084] dark:text-[#8B93A9] hover:text-[#0C0E14] dark:hover:text-white'
            }`}
          >
            <KeyRound className="w-3.5 h-3.5" /> Manual Token
          </button>
        </div>

        {mode === 'google' ? (
          loadingConfig ? (
            <div className="py-10 flex items-center justify-center gap-2 text-xs text-[#647084] dark:text-[#8B93A9]">
              <Loader2 className="w-4 h-4 animate-spin" /> Checking Google OAuth configuration...
            </div>
          ) : (
            <div className="space-y-4">
              {/* Feature Summary */}
              <div className="rounded-xl border border-red-200/80 dark:border-red-900/40 bg-red-50/60 dark:bg-red-950/20 p-3.5 space-y-2">
                <div className="flex items-center gap-2 text-xs font-semibold text-red-700 dark:text-red-400">
                  <Youtube className="w-4 h-4" /> All-in-One YouTube Permissions
                </div>
                <ul className="text-[11px] text-[#374151] dark:text-[#CBD5E1] space-y-1">
                  <li className="flex items-center gap-1.5">
                    <CheckCircle2 className="w-3.5 h-3.5 text-emerald-500 shrink-0" />
                    <span>Upload Videos & YouTube #Shorts from Social Publisher</span>
                  </li>
                  <li className="flex items-center gap-1.5">
                    <CheckCircle2 className="w-3.5 h-3.5 text-emerald-500 shrink-0" />
                    <span>Auto-sync channel videos & incoming comments every 5 minutes</span>
                  </li>
                  <li className="flex items-center gap-1.5">
                    <CheckCircle2 className="w-3.5 h-3.5 text-emerald-500 shrink-0" />
                    <span>Reply live to YouTube comments (manual or AI) from Social Comments</span>
                  </li>
                </ul>
              </div>

              {/* Primary StreamYard-style Continue with Google Button */}
              {oauthConfig.configured && (
                <div className="space-y-2.5">
                  <button
                    type="button"
                    disabled={startingOAuth}
                    onClick={handleContinueWithGoogle}
                    className="w-full flex items-center justify-center gap-3 px-4 py-3 rounded-xl bg-white hover:bg-[#F8F9FA] text-[#1F1F1F] border border-[#DADCE0] shadow-xs font-semibold text-sm transition-all cursor-pointer disabled:opacity-60"
                  >
                    {startingOAuth ? (
                      <Loader2 className="w-4 h-4 animate-spin text-[#4285F4]" />
                    ) : (
                      <GoogleLogo className="w-5 h-5" />
                    )}
                    <span>{startingOAuth ? 'Redirecting to Google...' : 'Continue with Google'}</span>
                  </button>

                  <div className="flex items-center justify-between text-[11px] text-[#647084] dark:text-[#8B93A9] px-1">
                    <span className="flex items-center gap-1 text-emerald-600 dark:text-emerald-400 font-medium">
                      <CheckCircle2 className="w-3.5 h-3.5" /> Google OAuth App Ready
                    </span>
                    <button
                      type="button"
                      onClick={() => setShowSetupForm((v) => !v)}
                      className="inline-flex items-center gap-1 hover:text-[#E81140] transition-colors"
                    >
                      <Settings2 className="w-3 h-3" />
                      {showSetupForm ? 'Hide App Setup' : 'Edit Google App Keys'}
                    </button>
                  </div>
                </div>
              )}

              {/* One-Time Google Cloud App Setup */}
              {showSetupForm && (
                <form
                  onSubmit={handleSaveOAuthApp}
                  className="rounded-xl border border-[#E7E9EF] dark:border-[#1E2330] bg-[#F8F9FB] dark:bg-[#0B0D13]/70 p-4 space-y-3"
                >
                  <div className="space-y-1">
                    <p className="text-xs font-semibold text-[#0C0E14] dark:text-white">
                      {oauthConfig.configured ? 'Update Google OAuth App Credentials' : 'One-Time Google OAuth App Setup'}
                    </p>
                    <p className="text-[11px] text-[#647084] dark:text-[#8B93A9] leading-relaxed">
                      শুধু প্রথমবার আপনার Google Cloud OAuth App-এর Client ID ও Secret সেভ করুন — এরপর থেকে সবসময় ১ ক্লিকে <strong>Continue with Google</strong> দিয়ে চ্যানেল কানেক্ট করতে পারবেন।
                    </p>
                  </div>

                  {/* Copyable Redirect URI */}
                  <div className="space-y-1">
                    <label className="block text-[10.5px] font-semibold uppercase tracking-[0.05em] text-[#647084] dark:text-[#8B93A9]">
                      Authorized Redirect URI (Google Cloud-এ দিন)
                    </label>
                    <div className="flex items-center gap-1.5">
                      <code className="flex-1 text-[11px] font-mono bg-white dark:bg-[#11141D] border border-[#E7E9EF] dark:border-[#262B3B] rounded-lg px-2.5 py-2 text-[#0C0E14] dark:text-[#E9EBF0] truncate">
                        {oauthConfig.redirect_uri}
                      </code>
                      <button
                        type="button"
                        onClick={handleCopyRedirectUri}
                        className="px-2.5 py-2 rounded-lg border border-[#E7E9EF] dark:border-[#262B3B] bg-white dark:bg-[#11141D] text-xs font-medium text-[#374151] dark:text-[#CBD5E1] hover:border-[#E81140] inline-flex items-center gap-1 shrink-0"
                      >
                        {copiedUri ? <Check className="w-3.5 h-3.5 text-emerald-500" /> : <Copy className="w-3.5 h-3.5" />}
                        {copiedUri ? 'Copied' : 'Copy'}
                      </button>
                    </div>
                  </div>

                  <ol className="list-decimal list-inside text-[11px] text-[#647084] dark:text-[#8B93A9] space-y-0.5">
                    <li>Google Cloud Console &rarr; <strong>YouTube Data API v3</strong> Enable করুন</li>
                    <li>Credentials &rarr; <strong>OAuth Client ID (Web application)</strong> তৈরি করে উপরের Redirect URI যোগ করুন</li>
                    <li>নিচে Client ID ও Client Secret দিয়ে সেভ করুন</li>
                  </ol>

                  <Input
                    label="Google OAuth Client ID"
                    required
                    value={setupClientId}
                    onChange={(e) => setSetupClientId(e.target.value)}
                    placeholder="xxxx.apps.googleusercontent.com"
                  />
                  <Input
                    label={oauthConfig.has_client_secret ? 'Google OAuth Client Secret (leave blank to keep existing)' : 'Google OAuth Client Secret'}
                    type="password"
                    required={!oauthConfig.has_client_secret}
                    value={setupClientSecret}
                    onChange={(e) => setSetupClientSecret(e.target.value)}
                    placeholder="GOCSPX-..."
                  />

                  <div className="flex justify-end gap-2 pt-1">
                    {oauthConfig.configured && (
                      <Button variant="secondary" size="sm" onClick={() => setShowSetupForm(false)}>
                        Cancel
                      </Button>
                    )}
                    <Button type="submit" size="sm" loading={savingConfig}>
                      Save & Enable Continue with Google
                    </Button>
                  </div>
                </form>
              )}
            </div>
          )
        ) : (
          <form onSubmit={handleManualSubmit} className="space-y-3.5">
            <Input
              label="Channel Name"
              required
              value={manualForm.channel_title}
              onChange={(e) => setManualForm((f) => ({ ...f, channel_title: e.target.value }))}
              placeholder="e.g. Thuhashop Official"
            />
            <Input
              label="Channel ID (optional — auto-fetched)"
              value={manualForm.channel_id}
              onChange={(e) => setManualForm((f) => ({ ...f, channel_id: e.target.value }))}
              placeholder="UCxxxxxxxxxxxx"
            />
            <Input
              label="Google OAuth Client ID"
              required
              value={manualForm.client_id}
              onChange={(e) => setManualForm((f) => ({ ...f, client_id: e.target.value }))}
              placeholder="xxxx.apps.googleusercontent.com"
            />
            <Input
              label="Google OAuth Client Secret"
              type="password"
              required
              value={manualForm.client_secret}
              onChange={(e) => setManualForm((f) => ({ ...f, client_secret: e.target.value }))}
              placeholder="GOCSPX-..."
            />
            <Input
              label="OAuth Refresh Token"
              type="password"
              required
              value={manualForm.refresh_token}
              onChange={(e) => setManualForm((f) => ({ ...f, refresh_token: e.target.value }))}
              placeholder="1//0..."
            />
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="secondary" onClick={onClose}>
                Cancel
              </Button>
              <Button type="submit" loading={manualSaving}>
                Verify & Connect
              </Button>
            </div>
          </form>
        )}
      </div>
    </Modal>
  );
}
