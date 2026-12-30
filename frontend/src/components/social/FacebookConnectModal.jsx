import React, { useEffect, useState } from 'react';
import { Check, CheckCircle2, Copy, Loader2, Settings2 } from 'lucide-react';
import api, { extractErrorMessage } from '../../services/api';
import { useToast } from '../../contexts/ToastContext';
import { Button, Input, Modal } from '../ui/Primitives';
import { Facebook } from '../common/SocialIcons';

export function FacebookConnectModal({ open, onClose, returnPath = '/connector/destinations' }) {
  const toast = useToast();
  const [loadingConfig, setLoadingConfig] = useState(false);
  const [oauthConfig, setOauthConfig] = useState({
    configured: false,
    app_id: '',
    has_app_secret: false,
    redirect_uri: `${window.location.origin}/api/oauth/facebook/callback`,
    source: 'none',
  });

  const [includeInstagram, setIncludeInstagram] = useState(false);
  const [showSetupForm, setShowSetupForm] = useState(false);
  const [setupAppId, setSetupAppId] = useState('');
  const [setupAppSecret, setSetupAppSecret] = useState('');
  const [savingConfig, setSavingConfig] = useState(false);
  const [startingOAuth, setStartingOAuth] = useState(false);
  const [copiedUri, setCopiedUri] = useState(false);

  const fetchConfig = async () => {
    setLoadingConfig(true);
    try {
      const res = await api.get('/oauth/facebook/config');
      const data = res.data?.data || {};
      setOauthConfig({
        configured: Boolean(data.configured),
        app_id: data.app_id || '',
        has_app_secret: Boolean(data.has_app_secret),
        redirect_uri: data.redirect_uri || `${window.location.origin}/api/oauth/facebook/callback`,
        source: data.source || 'none',
      });
      setSetupAppId(data.app_id || '');
      setSetupAppSecret('');
      setShowSetupForm(!data.configured);
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to load Facebook OAuth settings.'));
    } finally {
      setLoadingConfig(false);
    }
  };

  useEffect(() => {
    if (open) {
      fetchConfig();
    }
  }, [open]);

  const handleCopyRedirectUri = async () => {
    try {
      await navigator.clipboard.writeText(oauthConfig.redirect_uri);
      setCopiedUri(true);
      setTimeout(() => setCopiedUri(false), 2000);
    } catch {
      toast.error('Could not copy URL — please copy it manually.');
    }
  };

  const handleSaveMetaApp = async (e) => {
    e.preventDefault();
    setSavingConfig(true);
    try {
      const res = await api.post('/oauth/facebook/config', {
        app_id: setupAppId.trim(),
        app_secret: setupAppSecret.trim() || undefined,
      });
      toast.success(res.data?.message || 'Meta App credentials saved!');
      await fetchConfig();
      setShowSetupForm(false);
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to save Meta App credentials.'));
    } finally {
      setSavingConfig(false);
    }
  };

  const handleContinueWithFacebook = async () => {
    setStartingOAuth(true);
    try {
      const res = await api.post('/oauth/facebook/start', {
        return_path: returnPath,
        include_instagram: includeInstagram,
      });
      const authUrl = res.data?.data?.auth_url;
      if (!authUrl) {
        throw new Error('Could not build Facebook authorization URL.');
      }
      window.location.href = authUrl;
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Could not start Facebook Login.'));
      setStartingOAuth(false);
    }
  };

  return (
    <Modal
      open={open}
      onClose={onClose}
      title="Connect Facebook Page"
      subtitle="StreamYard-style 1-click Facebook Login — automatically fetches permanent Page tokens, subscribes webhooks & syncs posts."
    >
      {loadingConfig ? (
        <div className="py-10 flex items-center justify-center gap-2 text-xs text-[#647084] dark:text-[#8B93A9]">
          <Loader2 className="w-4 h-4 animate-spin" /> Checking Meta OAuth configuration...
        </div>
      ) : (
        <div className="space-y-4">
          {/* Capabilities Summary */}
          <div className="rounded-xl border border-blue-200/80 dark:border-blue-900/40 bg-blue-50/60 dark:bg-blue-950/20 p-3.5 space-y-2">
            <div className="flex items-center gap-2 text-xs font-semibold text-blue-700 dark:text-blue-400">
              <Facebook className="w-4 h-4" /> Full Facebook Page Access (No Manual Tokens)
            </div>
            <ul className="text-[11px] text-[#374151] dark:text-[#CBD5E1] space-y-1">
              <li className="flex items-center gap-1.5">
                <CheckCircle2 className="w-3.5 h-3.5 text-emerald-500 shrink-0" />
                <span>Publish text, photos, Reels & videos from Social Publisher</span>
              </li>
              <li className="flex items-center gap-1.5">
                <CheckCircle2 className="w-3.5 h-3.5 text-emerald-500 shrink-0" />
                <span>Receive Messenger messages in Unified Inbox & auto-subscribe webhooks</span>
              </li>
              <li className="flex items-center gap-1.5">
                <CheckCircle2 className="w-3.5 h-3.5 text-emerald-500 shrink-0" />
                <span>Sync Page posts & reply live to comments automatically</span>
              </li>
            </ul>
          </div>

          {oauthConfig.configured && (
            <div className="space-y-3">
              <label className="flex items-center gap-2 text-xs text-[#374151] dark:text-[#CBD5E1] cursor-pointer select-none px-1">
                <input
                  type="checkbox"
                  checked={includeInstagram}
                  onChange={(e) => setIncludeInstagram(e.target.checked)}
                  className="rounded border-slate-300 text-[#1877F2] focus:ring-[#1877F2]"
                />
                <span>Also request Instagram Business permissions (connect linked IG accounts)</span>
              </label>

              <button
                type="button"
                disabled={startingOAuth}
                onClick={handleContinueWithFacebook}
                className="w-full flex items-center justify-center gap-3 px-4 py-3 rounded-xl bg-[#1877F2] hover:bg-[#166FE5] text-white shadow-sm font-semibold text-sm transition-all cursor-pointer disabled:opacity-60"
              >
                {startingOAuth ? (
                  <Loader2 className="w-4 h-4 animate-spin text-white" />
                ) : (
                  <Facebook className="w-5 h-5 text-white" />
                )}
                <span>{startingOAuth ? 'Redirecting to Facebook...' : 'Continue with Facebook'}</span>
              </button>

              <div className="flex items-center justify-between text-[11px] text-[#647084] dark:text-[#8B93A9] px-1">
                <span className="flex items-center gap-1 text-emerald-600 dark:text-emerald-400 font-medium">
                  <CheckCircle2 className="w-3.5 h-3.5" /> Meta App Ready ({oauthConfig.source === 'env' ? 'from server config' : 'saved'})
                </span>
                <button
                  type="button"
                  onClick={() => setShowSetupForm((v) => !v)}
                  className="inline-flex items-center gap-1 hover:text-[#1877F2] transition-colors"
                >
                  <Settings2 className="w-3 h-3" />
                  {showSetupForm ? 'Hide App Setup' : 'Edit Meta App Keys'}
                </button>
              </div>
            </div>
          )}

          {showSetupForm && (
            <form
              onSubmit={handleSaveMetaApp}
              className="rounded-xl border border-[#E7E9EF] dark:border-[#1E2330] bg-[#F8F9FB] dark:bg-[#0B0D13]/70 p-4 space-y-3"
            >
              <div className="space-y-1">
                <p className="text-xs font-semibold text-[#0C0E14] dark:text-white">
                  {oauthConfig.configured ? 'Update Meta App Credentials' : 'One-Time Meta App Setup'}
                </p>
                <p className="text-[11px] text-[#647084] dark:text-[#8B93A9] leading-relaxed">
                  শুধু প্রথমবার আপনার Meta App-এর App ID ও App Secret সেভ করুন — এরপর থেকে কখনো ম্যানুয়াল টোকেন কপি করতে হবে না, ১ ক্লিকে <strong>Continue with Facebook</strong> দিয়ে পেইজ কানেক্ট করতে পারবেন।
                </p>
              </div>

              <div className="space-y-1">
                <label className="block text-[10.5px] font-semibold uppercase tracking-[0.05em] text-[#647084] dark:text-[#8B93A9]">
                  Valid OAuth Redirect URI (Meta App &rarr; Facebook Login &rarr; Settings-এ দিন)
                </label>
                <div className="flex items-center gap-1.5">
                  <code className="flex-1 text-[11px] font-mono bg-white dark:bg-[#11141D] border border-[#E7E9EF] dark:border-[#262B3B] rounded-lg px-2.5 py-2 text-[#0C0E14] dark:text-[#E9EBF0] truncate">
                    {oauthConfig.redirect_uri}
                  </code>
                  <button
                    type="button"
                    onClick={handleCopyRedirectUri}
                    className="px-2.5 py-2 rounded-lg border border-[#E7E9EF] dark:border-[#262B3B] bg-white dark:bg-[#11141D] text-xs font-medium text-[#374151] dark:text-[#CBD5E1] hover:border-[#1877F2] inline-flex items-center gap-1 shrink-0"
                  >
                    {copiedUri ? <Check className="w-3.5 h-3.5 text-emerald-500" /> : <Copy className="w-3.5 h-3.5" />}
                    {copiedUri ? 'Copied' : 'Copy'}
                  </button>
                </div>
              </div>

              <ol className="list-decimal list-inside text-[11px] text-[#647084] dark:text-[#8B93A9] space-y-0.5">
                <li><strong>developers.facebook.com</strong> &rarr; আপনার অ্যাপে <strong>Facebook Login for Business</strong> / Facebook Login যোগ করুন</li>
                <li>Settings &rarr; <strong>Valid OAuth Redirect URIs</strong>-এ উপরের URL দিন</li>
                <li>App Settings &rarr; Basic থেকে <strong>App ID</strong> ও <strong>App Secret</strong> নিচে সেভ করুন</li>
              </ol>

              <Input
                label="Meta App ID"
                required
                value={setupAppId}
                onChange={(e) => setSetupAppId(e.target.value)}
                placeholder="e.g. 123456789012345"
              />
              <Input
                label={oauthConfig.has_app_secret ? 'Meta App Secret (leave blank to keep existing)' : 'Meta App Secret'}
                type="password"
                required={!oauthConfig.has_app_secret}
                value={setupAppSecret}
                onChange={(e) => setSetupAppSecret(e.target.value)}
                placeholder="xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx"
              />

              <div className="flex justify-end gap-2 pt-1">
                {oauthConfig.configured && (
                  <Button variant="secondary" size="sm" onClick={() => setShowSetupForm(false)}>
                    Cancel
                  </Button>
                )}
                <Button type="submit" size="sm" loading={savingConfig}>
                  Save & Enable Continue with Facebook
                </Button>
              </div>
            </form>
          )}
        </div>
      )}
    </Modal>
  );
}
