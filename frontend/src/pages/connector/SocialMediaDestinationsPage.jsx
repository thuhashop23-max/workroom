import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  CheckCircle2,
  AlertTriangle,
  RefreshCw,
  Settings2,
  Trash2,
  Send,
  MessageCircle,
  Loader2,
  PlugZap,
  Sparkles,
  Check,
} from 'lucide-react';
import api, { extractErrorMessage } from '../../services/api';
import { useToast } from '../../contexts/ToastContext';
import { Button, Card, Modal, PageHeader } from '../../components/ui/Primitives';
import { Facebook, GoogleLogo, Instagram, WhatsApp, YouTube } from '../../components/common/SocialIcons';
import { YoutubeConnectModal } from '../../components/social/YoutubeConnectModal';
import { FacebookConnectModal } from '../../components/social/FacebookConnectModal';

export function SocialMediaDestinationsPage() {
  const toast = useToast();

  const [accounts, setAccounts] = useState([]);
  const [loading, setLoading] = useState(true);
  const [syncingAll, setSyncingAll] = useState(false);
  const [syncingId, setSyncingId] = useState(null);
  const [deletingId, setDeletingId] = useState(null);

  // OAuth status for instant 1-click StreamYard launch
  const [ytConfig, setYtConfig] = useState({ configured: false });
  const [fbConfig, setFbConfig] = useState({ configured: false });
  const [launchingPlatform, setLaunchingPlatform] = useState(null); // 'youtube' | 'facebook' | null

  // Setup / Connect Modals
  const [ytModalOpen, setYtModalOpen] = useState(false);
  const [fbModalOpen, setFbModalOpen] = useState(false);

  // Facebook Page Picker Modal (after returning from Continue with Facebook)
  const [fbSelectionToken, setFbSelectionToken] = useState(null);
  const [fbPendingPages, setFbPendingPages] = useState([]);
  const [fbPendingLoading, setFbPendingLoading] = useState(false);
  const [selectedFbPageIds, setSelectedFbPageIds] = useState([]);
  const [connectLinkedIg, setConnectLinkedIg] = useState(true);
  const [savingFbPages, setSavingFbPages] = useState(false);

  const loadAll = async () => {
    setLoading(true);
    try {
      const [accRes, ytCfgRes, fbCfgRes] = await Promise.all([
        api.get('/social-accounts'),
        api.get('/oauth/youtube/config').catch(() => ({ data: { data: { configured: false } } })),
        api.get('/oauth/facebook/config').catch(() => ({ data: { data: { configured: false } } })),
      ]);
      setAccounts(accRes.data?.data || []);
      setYtConfig(ytCfgRes.data?.data || { configured: false });
      setFbConfig(fbCfgRes.data?.data || { configured: false });
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to load destinations.'));
    } finally {
      setLoading(false);
    }
  };

  const loadPendingFacebookPages = async (token) => {
    setFbSelectionToken(token);
    setFbPendingLoading(true);
    try {
      const res = await api.get(`/oauth/facebook/pending/${encodeURIComponent(token)}`);
      const pages = res.data?.data || [];
      setFbPendingPages(pages);
      setSelectedFbPageIds(pages.map((p) => p.page_id));
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to load Facebook Pages from login session.'));
      setFbSelectionToken(null);
    } finally {
      setFbPendingLoading(false);
    }
  };

  useEffect(() => {
    const params = new URLSearchParams(window.location.search);
    if (params.get('youtube_connected') === '1') {
      const ch = params.get('channel') || 'YouTube Channel';
      const vids = params.get('videos') || 0;
      const cmts = params.get('comments') || 0;
      toast.success(`YouTube channel "${ch}" connected! (${vids} videos & ${cmts} comments synced)`);
      window.history.replaceState({}, '', window.location.pathname);
    } else if (params.get('youtube_error')) {
      toast.error(params.get('youtube_error'));
      window.history.replaceState({}, '', window.location.pathname);
    } else if (params.get('fb_select')) {
      const token = params.get('fb_select');
      window.history.replaceState({}, '', window.location.pathname);
      loadPendingFacebookPages(token);
    } else if (params.get('fb_error')) {
      toast.error(params.get('fb_error'));
      window.history.replaceState({}, '', window.location.pathname);
    }

    loadAll();
  }, []);

  const handleQuickConnectYouTube = async () => {
    if (!ytConfig.configured) {
      setYtModalOpen(true);
      return;
    }
    setLaunchingPlatform('youtube');
    try {
      const res = await api.post('/oauth/youtube/start', { return_path: '/connector/destinations' });
      const authUrl = res.data?.data?.auth_url;
      if (!authUrl) throw new Error('Could not build Google authorization URL.');
      window.location.href = authUrl;
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Could not start Google sign-in.'));
      setLaunchingPlatform(null);
      setYtModalOpen(true);
    }
  };

  const handleQuickConnectFacebook = async () => {
    if (!fbConfig.configured) {
      setFbModalOpen(true);
      return;
    }
    setLaunchingPlatform('facebook');
    try {
      const res = await api.post('/oauth/facebook/start', {
        return_path: '/connector/destinations',
        include_instagram: true,
      });
      const authUrl = res.data?.data?.auth_url;
      if (!authUrl) throw new Error('Could not build Facebook authorization URL.');
      window.location.href = authUrl;
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Could not start Facebook Login.'));
      setLaunchingPlatform(null);
      setFbModalOpen(true);
    }
  };

  const toggleFbPageSelection = (pageId) => {
    setSelectedFbPageIds((prev) =>
      prev.includes(pageId) ? prev.filter((id) => id !== pageId) : [...prev, pageId]
    );
  };

  const handleConfirmFacebookPages = async () => {
    if (selectedFbPageIds.length === 0) {
      toast.error('Please select at least one Facebook Page.');
      return;
    }
    setSavingFbPages(true);
    try {
      const res = await api.post('/oauth/facebook/connect-pages', {
        selection_token: fbSelectionToken,
        page_ids: selectedFbPageIds,
        connect_linked_instagram: connectLinkedIg,
      });
      toast.success(res.data?.message || 'Facebook Pages connected!');
      setFbSelectionToken(null);
      setFbPendingPages([]);
      loadAll();
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to connect selected pages.'));
    } finally {
      setSavingFbPages(false);
    }
  };

  const handleSyncAll = async () => {
    setSyncingAll(true);
    try {
      const res = await api.post('/posts/sync');
      toast.success(res.data?.message || 'All destinations synced!');
      loadAll();
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Sync failed.'));
    } finally {
      setSyncingAll(false);
    }
  };

  const handleSyncSingle = async (acc) => {
    setSyncingId(acc.id);
    try {
      if (acc.platform === 'youtube_channel') {
        const res = await api.post('/oauth/youtube/sync');
        toast.success(res.data?.message || 'YouTube videos & comments synced!');
      } else {
        const res = await api.post('/posts/sync', { social_account_id: acc.id });
        toast.success(res.data?.message || 'Facebook Page synced!');
      }
      loadAll();
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to sync destination.'));
    } finally {
      setSyncingId(null);
    }
  };

  const handleRemoveDestination = async (acc) => {
    const ok = window.confirm(`Remove "${acc.name}" from Social Media Destinations?`);
    if (!ok) return;
    setDeletingId(acc.id);
    try {
      await api.delete(`/social-accounts/${acc.id}`);
      toast.success(`"${acc.name}" disconnected and removed.`);
      loadAll();
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to remove destination.'));
    } finally {
      setDeletingId(null);
    }
  };

  const ytCount = accounts.filter((a) => a.platform === 'youtube_channel' && a.status === 'connected').length;
  const fbCount = accounts.filter((a) => a.platform === 'facebook_page' && a.status === 'connected').length;

  return (
    <div className="space-y-7">
      <PageHeader
        title="Social Media Destination"
        subtitle="StreamYard-style 1-click destination connector — connect YouTube with Google and Facebook Pages with Facebook Login."
        actions={
          <>
            <Button variant="secondary" size="sm" loading={syncingAll} onClick={handleSyncAll}>
              <RefreshCw className="w-3.5 h-3.5" /> Sync All Posts & Comments
            </Button>
            <Link to="/publisher">
              <Button size="sm">
                <Send className="w-3.5 h-3.5" /> Go to Publisher
              </Button>
            </Link>
          </>
        }
      />

      {/* StreamYard-Style "Add a Destination" Hero Tiles */}
      <div className="space-y-3">
        <div className="flex items-center justify-between">
          <h2 className="text-xs font-bold uppercase tracking-[0.08em] text-[#647084] dark:text-[#8B93A9] flex items-center gap-1.5">
            <PlugZap className="w-3.5 h-3.5 text-[#E81140]" /> Add a Destination
          </h2>
          <span className="text-[11px] text-[#8B93A9]">
            One-click OAuth — no manual Page IDs or Refresh Tokens needed
          </span>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-2 gap-5">
          {/* YouTube Destination Card */}
          <Card className="p-6 relative overflow-hidden border-[#E7E9EF] dark:border-[#1E2330] hover:border-red-300 dark:hover:border-red-800/70 transition-all">
            <div className="flex items-start justify-between gap-3">
              <div className="flex items-center gap-3.5">
                <div className="w-12 h-12 rounded-2xl bg-red-50 dark:bg-red-500/15 border border-red-200/80 dark:border-red-500/30 flex items-center justify-center shrink-0">
                  <YouTube className="w-6 h-6 text-red-600" />
                </div>
                <div>
                  <div className="flex items-center gap-2">
                    <h3 className="text-base font-bold text-[#0C0E14] dark:text-white">YouTube Channel</h3>
                    {ytCount > 0 && (
                      <span className="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-400 dark:border-emerald-500/30">
                        {ytCount} Connected
                      </span>
                    )}
                  </div>
                  <p className="text-xs text-[#647084] dark:text-[#8B93A9] mt-0.5">
                    Full Access: Video & #Shorts upload, auto video sync, comment reading & live replies.
                  </p>
                </div>
              </div>

              <button
                type="button"
                onClick={() => setYtModalOpen(true)}
                title="Google OAuth App Settings"
                className="p-2 rounded-xl text-[#8B93A9] hover:text-[#0C0E14] dark:hover:text-white hover:bg-[#F4F5F7] dark:hover:bg-[#171B26] transition-colors shrink-0"
              >
                <Settings2 className="w-4 h-4" />
              </button>
            </div>

            <div className="mt-5 flex flex-wrap gap-1.5">
              {['Upload Videos & Shorts', 'Sync All Videos', 'Read Comments', 'Live Comment Reply'].map((cap) => (
                <span
                  key={cap}
                  className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-medium bg-[#F4F5F7] dark:bg-[#171B26] text-[#4A5464] dark:text-[#CBD5E1]"
                >
                  <CheckCircle2 className="w-3 h-3 text-emerald-500" /> {cap}
                </span>
              ))}
            </div>

            <div className="mt-5 pt-4 border-t border-[#E7E9EF] dark:border-[#1E2330] flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
              <button
                type="button"
                disabled={launchingPlatform === 'youtube'}
                onClick={handleQuickConnectYouTube}
                className="flex-1 flex items-center justify-center gap-2.5 px-4 py-2.5 rounded-xl bg-white hover:bg-[#F8F9FA] text-[#1F1F1F] border border-[#DADCE0] shadow-xs font-semibold text-xs sm:text-sm transition-all cursor-pointer disabled:opacity-60"
              >
                {launchingPlatform === 'youtube' ? (
                  <Loader2 className="w-4 h-4 animate-spin text-[#4285F4]" />
                ) : (
                  <GoogleLogo className="w-4 h-4" />
                )}
                <span>
                  {launchingPlatform === 'youtube'
                    ? 'Opening Google...'
                    : ytConfig.configured
                    ? 'Continue with Google'
                    : 'Setup & Continue with Google'}
                </span>
              </button>
              <Button variant="secondary" size="sm" onClick={() => setYtModalOpen(true)}>
                {ytConfig.configured ? 'App Settings' : 'Configure'}
              </Button>
            </div>
          </Card>

          {/* Facebook Page Destination Card */}
          <Card className="p-6 relative overflow-hidden border-[#E7E9EF] dark:border-[#1E2330] hover:border-blue-300 dark:hover:border-blue-800/70 transition-all">
            <div className="flex items-start justify-between gap-3">
              <div className="flex items-center gap-3.5">
                <div className="w-12 h-12 rounded-2xl bg-blue-50 dark:bg-blue-500/15 border border-blue-200/80 dark:border-blue-500/30 flex items-center justify-center shrink-0">
                  <Facebook className="w-6 h-6 text-[#1877F2]" />
                </div>
                <div>
                  <div className="flex items-center gap-2">
                    <h3 className="text-base font-bold text-[#0C0E14] dark:text-white">Facebook Page</h3>
                    {fbCount > 0 && (
                      <span className="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-400 dark:border-emerald-500/30">
                        {fbCount} Connected
                      </span>
                    )}
                  </div>
                  <p className="text-xs text-[#647084] dark:text-[#8B93A9] mt-0.5">
                    Full Access: Publish posts/videos, Messenger inbox, webhooks, comments & linked Instagram.
                  </p>
                </div>
              </div>

              <button
                type="button"
                onClick={() => setFbModalOpen(true)}
                title="Meta App Settings"
                className="p-2 rounded-xl text-[#8B93A9] hover:text-[#0C0E14] dark:hover:text-white hover:bg-[#F4F5F7] dark:hover:bg-[#171B26] transition-colors shrink-0"
              >
                <Settings2 className="w-4 h-4" />
              </button>
            </div>

            <div className="mt-5 flex flex-wrap gap-1.5">
              {['Permanent Page Token', 'Auto Webhooks', 'Posts & Reels Publish', 'Inbox & Comments'].map((cap) => (
                <span
                  key={cap}
                  className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-medium bg-[#F4F5F7] dark:bg-[#171B26] text-[#4A5464] dark:text-[#CBD5E1]"
                >
                  <CheckCircle2 className="w-3 h-3 text-emerald-500" /> {cap}
                </span>
              ))}
            </div>

            <div className="mt-5 pt-4 border-t border-[#E7E9EF] dark:border-[#1E2330] flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
              <button
                type="button"
                disabled={launchingPlatform === 'facebook'}
                onClick={handleQuickConnectFacebook}
                className="flex-1 flex items-center justify-center gap-2.5 px-4 py-2.5 rounded-xl bg-[#1877F2] hover:bg-[#166FE5] text-white shadow-sm font-semibold text-xs sm:text-sm transition-all cursor-pointer disabled:opacity-60"
              >
                {launchingPlatform === 'facebook' ? (
                  <Loader2 className="w-4 h-4 animate-spin text-white" />
                ) : (
                  <Facebook className="w-4 h-4 text-white" />
                )}
                <span>
                  {launchingPlatform === 'facebook'
                    ? 'Opening Facebook...'
                    : fbConfig.configured
                    ? 'Continue with Facebook'
                    : 'Setup & Continue with Facebook'}
                </span>
              </button>
              <Button variant="secondary" size="sm" onClick={() => setFbModalOpen(true)}>
                {fbConfig.configured ? 'Options & IG' : 'Configure'}
              </Button>
            </div>
          </Card>
        </div>
      </div>

      {/* Connected Destinations List */}
      <div className="space-y-3">
        <div className="flex items-center justify-between">
          <h2 className="text-xs font-bold uppercase tracking-[0.08em] text-[#647084] dark:text-[#8B93A9]">
            Connected Destinations ({accounts.length})
          </h2>
          <Link to="/social-connections" className="text-xs font-semibold text-[#E81140] hover:underline">
            Advanced Channel Diagnostics &rarr;
          </Link>
        </div>

        {loading ? (
          <Card className="p-10 flex items-center justify-center gap-2 text-xs text-[#8B93A9]">
            <Loader2 className="w-4 h-4 animate-spin" /> Loading connected destinations...
          </Card>
        ) : accounts.length === 0 ? (
          <Card className="p-10 text-center space-y-2 border-dashed">
            <Sparkles className="w-8 h-8 text-[#E81140] mx-auto" />
            <p className="text-sm font-semibold text-[#0C0E14] dark:text-white">No destinations connected yet</p>
            <p className="text-xs text-[#647084] dark:text-[#8B93A9] max-w-md mx-auto">
              Click <strong>Continue with Google</strong> or <strong>Continue with Facebook</strong> above to connect your first channel in seconds.
            </p>
          </Card>
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            {accounts.map((acc) => {
              const isYT = acc.platform === 'youtube_channel';
              const isFB = acc.platform === 'facebook_page';
              const isIG = acc.platform === 'instagram_business';
              const isExpired = acc.status === 'expired' || acc.is_token_expired || Boolean(acc.last_error);

              return (
                <Card key={acc.id} className="p-5 flex flex-col justify-between gap-4">
                  <div className="space-y-3.5">
                    <div className="flex items-start justify-between gap-2">
                      <div className="flex items-center gap-3 min-w-0">
                        <div className="relative shrink-0">
                          {acc.profile_picture_url ? (
                            <img
                              src={acc.profile_picture_url}
                              alt={acc.name}
                              referrerPolicy="no-referrer"
                              className="w-11 h-11 rounded-xl object-cover border border-[#E7E9EF] dark:border-[#262B3B]"
                            />
                          ) : (
                            <div className="w-11 h-11 rounded-xl bg-[#F4F5F7] dark:bg-[#171B26] flex items-center justify-center">
                              {isYT ? (
                                <YouTube className="w-5 h-5 text-red-600" />
                              ) : isFB ? (
                                <Facebook className="w-5 h-5 text-[#1877F2]" />
                              ) : isIG ? (
                                <Instagram className="w-5 h-5 text-pink-600" />
                              ) : (
                                <WhatsApp className="w-5 h-5 text-emerald-600" />
                              )}
                            </div>
                          )}
                          <span
                            className={`absolute -bottom-1 -right-1 p-1 rounded-full text-white ${
                              isYT ? 'bg-red-600' : isFB ? 'bg-[#1877F2]' : isIG ? 'bg-pink-600' : 'bg-emerald-600'
                            }`}
                          >
                            {isYT ? (
                              <YouTube className="w-2.5 h-2.5" />
                            ) : isFB ? (
                              <Facebook className="w-2.5 h-2.5" />
                            ) : isIG ? (
                              <Instagram className="w-2.5 h-2.5" />
                            ) : (
                              <WhatsApp className="w-2.5 h-2.5" />
                            )}
                          </span>
                        </div>

                        <div className="min-w-0">
                          <h4 className="text-sm font-bold text-[#0C0E14] dark:text-white truncate">{acc.name}</h4>
                          <p className="text-[11px] text-[#647084] dark:text-[#8B93A9] truncate">
                            {isYT ? 'YouTube Channel' : isFB ? 'Facebook Page' : isIG ? 'Instagram Business' : 'WhatsApp Cloud'}
                            {acc.username ? ` • @${acc.username}` : ''}
                          </p>
                        </div>
                      </div>

                      {isExpired ? (
                        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-500/15 dark:text-rose-400 dark:border-rose-500/30 shrink-0">
                          <AlertTriangle className="w-3 h-3" /> Reconnect
                        </span>
                      ) : (
                        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-400 dark:border-emerald-500/30 shrink-0">
                          <span className="w-1.5 h-1.5 rounded-full bg-emerald-500" /> Connected
                        </span>
                      )}
                    </div>

                    <div className="grid grid-cols-2 gap-2 py-2.5 px-3 rounded-xl bg-[#F6F7F9] dark:bg-[#0B0D13]/70 border border-[#E7E9EF] dark:border-[#1E2330] text-center">
                      <div>
                        <span className="text-sm font-bold text-[#0C0E14] dark:text-white">{acc.posts_count || 0}</span>
                        <span className="block text-[10px] text-[#647084] dark:text-[#8B93A9]">
                          {isYT ? 'Videos Synced' : 'Posts Synced'}
                        </span>
                      </div>
                      <div>
                        <span className="text-sm font-bold text-[#0C0E14] dark:text-white">
                          {isYT ? 'Permanent' : acc.conversations_count || 0}
                        </span>
                        <span className="block text-[10px] text-[#647084] dark:text-[#8B93A9]">
                          {isYT ? 'Google OAuth' : 'Inbox Chats'}
                        </span>
                      </div>
                    </div>
                  </div>

                  <div className="flex items-center justify-between gap-2 pt-3 border-t border-[#E7E9EF] dark:border-[#1E2330]">
                    <div className="flex items-center gap-1.5">
                      {(isYT || isFB || isIG) && (
                        <Button
                          variant="secondary"
                          size="xs"
                          loading={syncingId === acc.id}
                          onClick={() => handleSyncSingle(acc)}
                        >
                          <RefreshCw className="w-3 h-3" /> Sync
                        </Button>
                      )}
                      <Link to="/comments">
                        <Button variant="secondary" size="xs">
                          <MessageCircle className="w-3 h-3" /> Comments
                        </Button>
                      </Link>
                    </div>

                    <button
                      type="button"
                      disabled={deletingId === acc.id}
                      onClick={() => handleRemoveDestination(acc)}
                      title="Remove destination"
                      className="p-1.5 rounded-lg text-[#8B93A9] hover:text-[#E81140] hover:bg-[#FFF1F4] dark:hover:bg-[#E81140]/10 transition-colors"
                    >
                      {deletingId === acc.id ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <Trash2 className="w-3.5 h-3.5" />}
                    </button>
                  </div>
                </Card>
              );
            })}
          </div>
        )}
      </div>

      {/* YouTube Connect Modal */}
      <YoutubeConnectModal
        open={ytModalOpen}
        onClose={() => setYtModalOpen(false)}
        returnPath="/connector/destinations"
        onConnected={loadAll}
      />

      {/* Facebook Connect Modal */}
      <FacebookConnectModal
        open={fbModalOpen}
        onClose={() => setFbModalOpen(false)}
        returnPath="/connector/destinations"
      />

      {/* StreamYard-Style Facebook Page Picker Modal */}
      <Modal
        open={Boolean(fbSelectionToken)}
        onClose={() => setFbSelectionToken(null)}
        title="Select Facebook Pages to Connect"
        subtitle="Choose which Facebook Pages you want to connect as permanent destinations in Workroom."
      >
        {fbPendingLoading ? (
          <div className="py-10 flex items-center justify-center gap-2 text-xs text-[#647084]">
            <Loader2 className="w-4 h-4 animate-spin text-[#1877F2]" /> Loading your Facebook Pages...
          </div>
        ) : fbPendingPages.length === 0 ? (
          <p className="py-6 text-center text-xs text-[#647084]">No Facebook Pages found in this session.</p>
        ) : (
          <div className="space-y-4">
            <div className="space-y-2 max-h-72 overflow-y-auto pr-1">
              {fbPendingPages.map((page) => {
                const checked = selectedFbPageIds.includes(page.page_id);
                return (
                  <button
                    key={page.page_id}
                    type="button"
                    onClick={() => toggleFbPageSelection(page.page_id)}
                    className={`w-full flex items-center justify-between gap-3 p-3 rounded-xl border text-left transition-all cursor-pointer ${
                      checked
                        ? 'border-[#1877F2] bg-blue-50/70 dark:bg-blue-500/12'
                        : 'border-[#E7E9EF] dark:border-[#1E2330] hover:border-[#D2D6E0]'
                    }`}
                  >
                    <div className="flex items-center gap-3 min-w-0">
                      {page.picture_url ? (
                        <img
                          src={page.picture_url}
                          alt={page.name}
                          className="w-10 h-10 rounded-xl object-cover shrink-0"
                        />
                      ) : (
                        <div className="w-10 h-10 rounded-xl bg-blue-100 dark:bg-blue-500/20 flex items-center justify-center shrink-0">
                          <Facebook className="w-5 h-5 text-[#1877F2]" />
                        </div>
                      )}
                      <div className="min-w-0">
                        <div className="flex items-center gap-1.5">
                          <span className="text-sm font-semibold text-[#0C0E14] dark:text-white truncate">
                            {page.name}
                          </span>
                          {page.already_connected && (
                            <span className="px-1.5 py-0.5 rounded text-[9.5px] font-semibold bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300">
                              Connected
                            </span>
                          )}
                        </div>
                        <p className="text-[11px] text-[#647084] dark:text-[#8B93A9] truncate">
                          {page.category || 'Facebook Page'}
                          {page.username ? ` • @${page.username}` : ''}
                        </p>
                        {page.instagram && (
                          <p className="text-[10.5px] text-pink-600 dark:text-pink-400 flex items-center gap-1 mt-0.5">
                            <Instagram className="w-3 h-3" /> Linked IG: @{page.instagram.username || page.instagram.name}
                          </p>
                        )}
                      </div>
                    </div>

                    <span
                      className={`w-5 h-5 rounded-md border flex items-center justify-center shrink-0 ${
                        checked
                          ? 'bg-[#1877F2] border-[#1877F2] text-white'
                          : 'border-[#D2D6E0] dark:border-[#2E3548]'
                      }`}
                    >
                      {checked && <Check className="w-3.5 h-3.5" />}
                    </span>
                  </button>
                );
              })}
            </div>

            {fbPendingPages.some((p) => p.instagram) && (
              <label className="flex items-center gap-2 text-xs text-[#374151] dark:text-[#CBD5E1] cursor-pointer px-1">
                <input
                  type="checkbox"
                  checked={connectLinkedIg}
                  onChange={(e) => setConnectLinkedIg(e.target.checked)}
                  className="rounded border-slate-300 text-pink-600 focus:ring-pink-600"
                />
                <span>Also automatically connect linked Instagram Business accounts</span>
              </label>
            )}

            <div className="flex justify-end gap-2 pt-2 border-t border-[#E7E9EF] dark:border-[#1E2330]">
              <Button variant="secondary" onClick={() => setFbSelectionToken(null)}>
                Cancel
              </Button>
              <Button
                loading={savingFbPages}
                disabled={selectedFbPageIds.length === 0}
                onClick={handleConfirmFacebookPages}
              >
                Connect {selectedFbPageIds.length} Selected Page{selectedFbPageIds.length === 1 ? '' : 's'}
              </Button>
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}
