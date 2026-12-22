import React, { useEffect, useState, useRef } from 'react';
import { Link } from 'react-router-dom';
import {
  Send, Upload, X, Image as ImageIcon, Film, FileText,
  CheckCircle2, XCircle, AlertTriangle, Clock, ExternalLink,
  RefreshCw, Trash2, Youtube, Plus, Loader2, Hash
} from 'lucide-react';
import api, { extractErrorMessage } from '../../services/api';
import { useToast } from '../../contexts/ToastContext';
import { Button, Card, PageHeader, Modal, Input } from '../../components/ui/Primitives';
import { Facebook, Instagram } from '../../components/common/SocialIcons';

function PlatformIcon({ platform, className = 'w-4 h-4' }) {
  if (platform === 'facebook_page') return <Facebook className={`${className} text-blue-600`} />;
  if (platform === 'instagram_business') return <Instagram className={`${className} text-pink-600`} />;
  if (platform === 'youtube') return <Youtube className={`${className} text-red-600`} />;
  return null;
}

function StatusPill({ status }) {
  const key = String(status || '').toLowerCase();
  if (key === 'published') {
    return (
      <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-emerald-50 text-[#16A34A] border border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-400 dark:border-emerald-500/30">
        <CheckCircle2 className="w-3 h-3" /> Published
      </span>
    );
  }
  if (key === 'failed') {
    return (
      <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-rose-50 text-[#C70D36] border border-rose-200 dark:bg-rose-500/15 dark:text-rose-400 dark:border-rose-500/30">
        <XCircle className="w-3 h-3" /> Failed
      </span>
    );
  }
  if (key === 'skipped' || key === 'partial') {
    return (
      <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-500/15 dark:text-amber-400 dark:border-amber-500/30">
        <AlertTriangle className="w-3 h-3" /> {key === 'partial' ? 'Partial' : 'Skipped'}
      </span>
    );
  }
  return (
    <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-[#F4F5F7] text-[#4A5464] border border-[#D2D6E0] dark:bg-[#171B26] dark:text-[#CBD5E1] dark:border-[#262B3B]">
      <Clock className="w-3 h-3" /> {key || 'Draft'}
    </span>
  );
}

export function SocialPublisherPage() {
  const toast = useToast();
  const fileInputRef = useRef(null);

  const [accounts, setAccounts] = useState({ facebook: [], instagram: [], youtube: [] });
  const [posts, setPosts] = useState([]);
  const [loading, setLoading] = useState(true);
  const [publishing, setPublishing] = useState(false);
  const [retryingId, setRetryingId] = useState(null);

  // Composer state
  const [title, setTitle] = useState('');
  const [caption, setCaption] = useState('');
  const [hashtags, setHashtags] = useState('');
  const [mediaFile, setMediaFile] = useState(null);
  const [mediaPreview, setMediaPreview] = useState(null);
  const [mediaKind, setMediaKind] = useState('text'); // 'text' | 'image' | 'video'
  const [selectedTargets, setSelectedTargets] = useState([]);
  const [youtubeVisibility, setYoutubeVisibility] = useState('public');
  const [youtubeIsShort, setYoutubeIsShort] = useState(false);

  // Connect YouTube Modal
  const [ytModalOpen, setYtModalOpen] = useState(false);
  const [ytSaving, setYtSaving] = useState(false);
  const [ytForm, setYtForm] = useState({
    channel_title: '',
    channel_id: '',
    client_id: '',
    client_secret: '',
    refresh_token: '',
  });

  const fetchAll = async () => {
    setLoading(true);
    try {
      const [accRes, postsRes] = await Promise.all([
        api.get('/publisher/accounts'),
        api.get('/publisher/posts'),
      ]);
      setAccounts(accRes.data?.data || { facebook: [], instagram: [], youtube: [] });
      setPosts(postsRes.data?.data || []);
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to load publisher data.'));
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    fetchAll();
  }, []);

  useEffect(() => {
    return () => {
      if (mediaPreview) URL.revokeObjectURL(mediaPreview);
    };
  }, [mediaPreview]);

  const handleFileChange = (file) => {
    if (!file) return;
    if (mediaPreview) URL.revokeObjectURL(mediaPreview);
    const isVideo = file.type.startsWith('video/');
    setMediaFile(file);
    setMediaKind(isVideo ? 'video' : 'image');
    setMediaPreview(URL.createObjectURL(file));
  };

  const clearMedia = () => {
    if (mediaPreview) URL.revokeObjectURL(mediaPreview);
    setMediaFile(null);
    setMediaPreview(null);
    setMediaKind('text');
    if (fileInputRef.current) fileInputRef.current.value = '';
  };

  const toggleTarget = (platform, id, name) => {
    const key = `${platform}:${id}`;
    setSelectedTargets((prev) => {
      const exists = prev.some((t) => `${t.platform}:${t.id}` === key);
      if (exists) return prev.filter((t) => `${t.platform}:${t.id}` !== key);
      return [...prev, { platform, id, name }];
    });
  };

  const isTargetSelected = (platform, id) =>
    selectedTargets.some((t) => t.platform === platform && t.id === id);

  const hasYoutubeSelected = selectedTargets.some((t) => t.platform === 'youtube');
  const hasInstagramSelected = selectedTargets.some((t) => t.platform === 'instagram_business');

  const handleSubmit = async (publishNow = true) => {
    if (selectedTargets.length === 0) {
      toast.error('Please select at least one destination (Facebook, Instagram, or YouTube).');
      return;
    }
    if (!mediaFile && !caption.trim()) {
      toast.error('Please write a caption or upload an image/video.');
      return;
    }

    setPublishing(true);
    try {
      const fd = new FormData();
      fd.append('title', title);
      fd.append('caption', caption);
      fd.append('hashtags', hashtags);
      fd.append('youtube_visibility', youtubeVisibility);
      fd.append('youtube_is_short', youtubeIsShort ? '1' : '0');
      fd.append('publish_now', publishNow ? '1' : '0');
      fd.append('targets', JSON.stringify(selectedTargets));
      if (mediaFile) fd.append('media', mediaFile);

      const res = await api.post('/publisher/posts', fd);
      const resultPost = res.data?.data;
      if (resultPost?.status === 'published') {
        toast.success(res.data?.message || 'Published to all platforms!');
      } else if (resultPost?.status === 'partial') {
        toast.warning(res.data?.message || 'Published to some platforms with warnings.');
      } else {
        toast.success(res.data?.message || 'Post processed.');
      }

      // Reset composer
      setTitle('');
      setCaption('');
      setHashtags('');
      clearMedia();
      setSelectedTargets([]);
      fetchAll();
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Publishing failed. Please check credentials and try again.'));
    } finally {
      setPublishing(false);
    }
  };

  const handleRetry = async (postId) => {
    setRetryingId(postId);
    try {
      await api.post(`/publisher/posts/${postId}/publish`);
      toast.success('Retry completed.');
      fetchAll();
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Retry failed.'));
    } finally {
      setRetryingId(null);
    }
  };

  const handleDelete = async (postId) => {
    try {
      await api.delete(`/publisher/posts/${postId}`);
      toast.success('Post removed.');
      setPosts((prev) => prev.filter((p) => p.id !== postId));
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to delete post.'));
    }
  };

  const handleConnectYoutube = async (e) => {
    e.preventDefault();
    setYtSaving(true);
    try {
      const res = await api.post('/publisher/youtube', ytForm);
      toast.success(res.data?.message || 'YouTube channel connected!');
      setYtModalOpen(false);
      setYtForm({ channel_title: '', channel_id: '', client_id: '', client_secret: '', refresh_token: '' });
      fetchAll();
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to connect YouTube channel.'));
    } finally {
      setYtSaving(false);
    }
  };

  const handleRemoveYoutube = async (id) => {
    try {
      await api.delete(`/publisher/youtube/${id}`);
      toast.success('YouTube channel removed.');
      setSelectedTargets((prev) => prev.filter((t) => !(t.platform === 'youtube' && t.id === id)));
      fetchAll();
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to remove channel.'));
    }
  };

  const totalConnected =
    accounts.facebook.length + accounts.instagram.length + accounts.youtube.length;

  return (
    <div className="space-y-6">
      <PageHeader
        title="Multi-Platform Publisher"
        subtitle="Upload an image or video once and publish simultaneously to Facebook, Instagram & YouTube."
        actions={
          <>
            <Button variant="secondary" size="sm" onClick={() => setYtModalOpen(true)}>
              <Youtube className="w-4 h-4 text-red-600" /> Connect YouTube
            </Button>
            <Link to="/social-connections">
              <Button variant="secondary" size="sm">
                <Plus className="w-4 h-4" /> Manage Meta Channels
              </Button>
            </Link>
            <Button variant="secondary" size="sm" onClick={fetchAll}>
              <RefreshCw className="w-3.5 h-3.5" /> Refresh
            </Button>
          </>
        }
      />

      {/* Composer Grid */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
        {/* Left: Media & Caption Composer */}
        <Card className="lg:col-span-7 p-6 space-y-5">
          {/* Media Dropzone */}
          <div>
            <label className="block text-xs font-semibold uppercase tracking-[0.06em] text-[#647084] dark:text-[#8B93A9] mb-2">
              Media (Photo or Video — up to 100 MB)
            </label>
            <input
              ref={fileInputRef}
              type="file"
              accept="image/*,video/mp4,video/webm,video/quicktime,video/x-m4v"
              className="hidden"
              onChange={(e) => handleFileChange(e.target.files?.[0])}
            />
            {mediaPreview ? (
              <div className="relative rounded-2xl overflow-hidden border border-[#E7E9EF] dark:border-[#1E2330] bg-[#0C0E14]">
                {mediaKind === 'video' ? (
                  <video src={mediaPreview} controls className="w-full max-h-[340px] object-contain mx-auto" />
                ) : (
                  <img src={mediaPreview} alt="Upload preview" className="w-full max-h-[340px] object-contain mx-auto" />
                )}
                <button
                  type="button"
                  onClick={clearMedia}
                  aria-label="Remove media"
                  className="absolute top-3 right-3 p-1.5 rounded-full bg-black/70 text-white hover:bg-[#E81140] transition-colors"
                >
                  <X className="w-4 h-4" />
                </button>
                <div className="absolute bottom-3 left-3 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-black/70 text-white text-[11px] font-medium">
                  {mediaKind === 'video' ? <Film className="w-3.5 h-3.5" /> : <ImageIcon className="w-3.5 h-3.5" />}
                  {mediaFile?.name}
                </div>
              </div>
            ) : (
              <button
                type="button"
                onClick={() => fileInputRef.current?.click()}
                onDragOver={(e) => e.preventDefault()}
                onDrop={(e) => {
                  e.preventDefault();
                  handleFileChange(e.dataTransfer.files?.[0]);
                }}
                className="w-full rounded-2xl border-2 border-dashed border-[#D2D6E0] dark:border-[#262B3B] hover:border-[#E81140] bg-[#F6F7F9] dark:bg-[#0B0D13]/60 hover:bg-[#FFF1F4]/60 dark:hover:bg-[#E81140]/5 py-10 px-6 flex flex-col items-center justify-center text-center transition-all cursor-pointer"
              >
                <div className="w-12 h-12 rounded-2xl bg-[#FFF1F4] dark:bg-[#E81140]/15 text-[#E81140] flex items-center justify-center mb-3">
                  <Upload className="w-5 h-5" />
                </div>
                <p className="text-sm font-semibold text-[#0C0E14] dark:text-white">
                  Click to upload or drag & drop image / video
                </p>
                <p className="text-xs text-[#647084] dark:text-[#8B93A9] mt-1">
                  JPG, PNG, WEBP, GIF, MP4, MOV, WEBM • Max 100 MB
                </p>
              </button>
            )}
          </div>

          {/* Caption */}
          <div className="space-y-1.5">
            <div className="flex items-center justify-between">
              <label className="text-xs font-semibold uppercase tracking-[0.06em] text-[#647084] dark:text-[#8B93A9]">
                Caption / Description
              </label>
              <span className="text-[11px] tabular-nums text-[#8B93A9]">{caption.length} chars</span>
            </div>
            <textarea
              rows={5}
              value={caption}
              onChange={(e) => setCaption(e.target.value)}
              placeholder="Write your post caption in Bangla or English..."
              className="w-full rounded-xl border border-[#E7E9EF] dark:border-[#1E2330] bg-white dark:bg-[#0B0D13] px-3.5 py-2.5 text-sm text-[#0C0E14] dark:text-[#F4F5F7] placeholder-[#8B93A9] focus:border-[#E81140] transition-colors"
            />
          </div>

          {/* Hashtags */}
          <div className="space-y-1.5">
            <label className="text-xs font-semibold uppercase tracking-[0.06em] text-[#647084] dark:text-[#8B93A9] flex items-center gap-1">
              <Hash className="w-3.5 h-3.5" /> Hashtags (optional)
            </label>
            <input
              type="text"
              value={hashtags}
              onChange={(e) => setHashtags(e.target.value)}
              placeholder="#Thuhashop #EdGenie #Reels #Shorts"
              className="w-full rounded-xl border border-[#E7E9EF] dark:border-[#1E2330] bg-white dark:bg-[#0B0D13] px-3.5 py-2 text-sm text-[#0C0E14] dark:text-[#F4F5F7] placeholder-[#8B93A9] focus:border-[#E81140]"
            />
          </div>

          {/* YouTube Extra Fields */}
          {hasYoutubeSelected && (
            <div className="rounded-2xl border border-red-200 dark:border-red-900/40 bg-red-50/60 dark:bg-red-950/20 p-4 space-y-3">
              <p className="text-xs font-semibold text-red-700 dark:text-red-400 flex items-center gap-1.5">
                <Youtube className="w-4 h-4" /> YouTube Video Settings
              </p>
              <Input
                label="Video Title"
                value={title}
                onChange={(e) => setTitle(e.target.value)}
                placeholder="Catchy title for YouTube..."
              />
              <div className="flex flex-wrap items-center justify-between gap-3">
                <select
                  value={youtubeVisibility}
                  onChange={(e) => setYoutubeVisibility(e.target.value)}
                  className="rounded-xl border border-[#E7E9EF] dark:border-[#1E2330] bg-white dark:bg-[#11141D] px-3 py-1.5 text-xs font-medium"
                >
                  <option value="public">Public</option>
                  <option value="unlisted">Unlisted</option>
                  <option value="private">Private</option>
                </select>
                <label className="inline-flex items-center gap-2 text-xs font-medium cursor-pointer">
                  <input
                    type="checkbox"
                    checked={youtubeIsShort}
                    onChange={(e) => setYoutubeIsShort(e.target.checked)}
                    className="rounded border-slate-300 text-[#E81140] focus:ring-[#E81140]"
                  />
                  Mark as YouTube #Shorts
                </label>
              </div>
            </div>
          )}
        </Card>

        {/* Right: Destinations & Publish */}
        <Card className="lg:col-span-5 p-6 flex flex-col justify-between gap-5">
          <div className="space-y-5">
            <div>
              <h3 className="text-sm font-semibold text-[#0C0E14] dark:text-white">Select Destinations</h3>
              <p className="text-xs text-[#647084] dark:text-[#8B93A9] mt-0.5">
                {selectedTargets.length} selected of {totalConnected} connected accounts
              </p>
            </div>

            {totalConnected === 0 ? (
              <div className="rounded-2xl border border-dashed border-[#D2D6E0] dark:border-[#262B3B] p-6 text-center space-y-3">
                <p className="text-xs text-[#647084] dark:text-[#8B93A9]">
                  No channels connected yet. Connect your Facebook Page, Instagram Business, or YouTube Channel first.
                </p>
                <div className="flex flex-wrap justify-center gap-2">
                  <Link to="/social-connections">
                    <Button size="xs">Connect FB / IG</Button>
                  </Link>
                  <Button variant="secondary" size="xs" onClick={() => setYtModalOpen(true)}>
                    Connect YouTube
                  </Button>
                </div>
              </div>
            ) : (
              <div className="space-y-4">
                {/* Facebook Pages */}
                {accounts.facebook.length > 0 && (
                  <div className="space-y-1.5">
                    <p className="text-[10.5px] font-semibold uppercase tracking-[0.06em] text-[#8B93A9]">Facebook Pages</p>
                    {accounts.facebook.map((acc) => {
                      const active = isTargetSelected('facebook_page', acc.id);
                      return (
                        <button
                          key={`fb-${acc.id}`}
                          type="button"
                          onClick={() => toggleTarget('facebook_page', acc.id, acc.name)}
                          className={`w-full flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl border text-left transition-all ${
                            active
                              ? 'border-[#E81140] bg-[#FFF1F4] dark:bg-[#E81140]/12'
                              : 'border-[#E7E9EF] dark:border-[#1E2330] hover:border-[#D2D6E0] dark:hover:border-[#2E3548]'
                          }`}
                        >
                          <div className="flex items-center gap-2.5 min-w-0">
                            <PlatformIcon platform="facebook_page" />
                            <span className="text-xs font-semibold text-[#0C0E14] dark:text-white truncate">{acc.name}</span>
                          </div>
                          <span className={`w-4 h-4 rounded-full border flex items-center justify-center shrink-0 ${active ? 'border-[#E81140] bg-[#E81140] text-white' : 'border-[#D2D6E0] dark:border-[#2E3548]'}`}>
                            {active && <CheckCircle2 className="w-3 h-3" />}
                          </span>
                        </button>
                      );
                    })}
                  </div>
                )}

                {/* Instagram */}
                {accounts.instagram.length > 0 && (
                  <div className="space-y-1.5">
                    <p className="text-[10.5px] font-semibold uppercase tracking-[0.06em] text-[#8B93A9]">Instagram Business</p>
                    {accounts.instagram.map((acc) => {
                      const active = isTargetSelected('instagram_business', acc.id);
                      return (
                        <button
                          key={`ig-${acc.id}`}
                          type="button"
                          onClick={() => toggleTarget('instagram_business', acc.id, acc.name)}
                          className={`w-full flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl border text-left transition-all ${
                            active
                              ? 'border-[#E81140] bg-[#FFF1F4] dark:bg-[#E81140]/12'
                              : 'border-[#E7E9EF] dark:border-[#1E2330] hover:border-[#D2D6E0] dark:hover:border-[#2E3548]'
                          }`}
                        >
                          <div className="flex items-center gap-2.5 min-w-0">
                            <PlatformIcon platform="instagram_business" />
                            <span className="text-xs font-semibold text-[#0C0E14] dark:text-white truncate">{acc.name}</span>
                          </div>
                          <span className={`w-4 h-4 rounded-full border flex items-center justify-center shrink-0 ${active ? 'border-[#E81140] bg-[#E81140] text-white' : 'border-[#D2D6E0] dark:border-[#2E3548]'}`}>
                            {active && <CheckCircle2 className="w-3 h-3" />}
                          </span>
                        </button>
                      );
                    })}
                  </div>
                )}

                {/* YouTube */}
                {accounts.youtube.length > 0 && (
                  <div className="space-y-1.5">
                    <p className="text-[10.5px] font-semibold uppercase tracking-[0.06em] text-[#8B93A9]">YouTube Channels</p>
                    {accounts.youtube.map((yt) => {
                      const active = isTargetSelected('youtube', yt.id);
                      return (
                        <div key={`yt-${yt.id}`} className="flex items-center gap-1.5">
                          <button
                            type="button"
                            onClick={() => toggleTarget('youtube', yt.id, yt.channel_title)}
                            className={`flex-1 flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl border text-left transition-all ${
                              active
                                ? 'border-[#E81140] bg-[#FFF1F4] dark:bg-[#E81140]/12'
                                : 'border-[#E7E9EF] dark:border-[#1E2330] hover:border-[#D2D6E0] dark:hover:border-[#2E3548]'
                            }`}
                          >
                            <div className="flex items-center gap-2.5 min-w-0">
                              <PlatformIcon platform="youtube" />
                              <span className="text-xs font-semibold text-[#0C0E14] dark:text-white truncate">{yt.channel_title}</span>
                            </div>
                            <span className={`w-4 h-4 rounded-full border flex items-center justify-center shrink-0 ${active ? 'border-[#E81140] bg-[#E81140] text-white' : 'border-[#D2D6E0] dark:border-[#2E3548]'}`}>
                              {active && <CheckCircle2 className="w-3 h-3" />}
                            </span>
                          </button>
                          <button
                            type="button"
                            onClick={() => handleRemoveYoutube(yt.id)}
                            title="Disconnect channel"
                            className="p-2 rounded-lg text-[#8B93A9] hover:text-[#E81140] hover:bg-[#FFF1F4] dark:hover:bg-[#E81140]/10"
                          >
                            <Trash2 className="w-3.5 h-3.5" />
                          </button>
                        </div>
                      );
                    })}
                  </div>
                )}
              </div>
            )}

            {/* Compatibility Hints */}
            {hasYoutubeSelected && mediaKind !== 'video' && (
              <div className="flex items-start gap-2 rounded-xl bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/25 px-3 py-2.5 text-[11px] text-amber-800 dark:text-amber-300">
                <AlertTriangle className="w-3.5 h-3.5 shrink-0 mt-0.5" />
                <span>YouTube Data API only accepts <strong>video/Shorts</strong> uploads. Images & text posts will be skipped on YouTube automatically.</span>
              </div>
            )}
            {hasInstagramSelected && mediaKind === 'text' && (
              <div className="flex items-start gap-2 rounded-xl bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/25 px-3 py-2.5 text-[11px] text-amber-800 dark:text-amber-300">
                <AlertTriangle className="w-3.5 h-3.5 shrink-0 mt-0.5" />
                <span>Instagram requires an <strong>image or video</strong>. Text-only posts will be skipped on Instagram.</span>
              </div>
            )}
          </div>

          <div className="flex flex-col sm:flex-row gap-2.5 pt-4 border-t border-[#E7E9EF] dark:border-[#1E2330]">
            <Button
              variant="secondary"
              className="sm:w-auto"
              disabled={publishing}
              onClick={() => handleSubmit(false)}
            >
              <FileText className="w-4 h-4" /> Save Draft
            </Button>
            <Button
              className="flex-1 shadow-brand-sm"
              loading={publishing}
              disabled={publishing}
              onClick={() => handleSubmit(true)}
            >
              <Send className="w-4 h-4" /> Publish Now ({selectedTargets.length})
            </Button>
          </div>
        </Card>
      </div>

      {/* Publish History */}
      <Card className="overflow-hidden">
        <div className="px-6 py-4 border-b border-[#E7E9EF] dark:border-[#1E2330] flex items-center justify-between">
          <div>
            <h3 className="text-sm font-semibold text-[#0C0E14] dark:text-white">Publish History</h3>
            <p className="text-xs text-[#647084] dark:text-[#8B93A9] mt-0.5">
              Live status & links for every cross-posted image and video.
            </p>
          </div>
          <span className="text-xs tabular-nums text-[#8B93A9]">{posts.length} posts</span>
        </div>

        {loading ? (
          <div className="p-10 flex items-center justify-center text-xs text-[#8B93A9] gap-2">
            <Loader2 className="w-4 h-4 animate-spin" /> Loading posts...
          </div>
        ) : posts.length === 0 ? (
          <div className="p-12 text-center text-xs text-[#8B93A9]">
            No posts published yet. Upload your first photo or video above!
          </div>
        ) : (
          <div className="divide-y divide-[#E7E9EF] dark:divide-[#1E2330]">
            {posts.map((post) => (
              <div key={post.id} className="p-5 flex flex-col md:flex-row gap-4 items-start">
                <div className="w-full md:w-28 h-20 rounded-xl overflow-hidden bg-[#F4F5F7] dark:bg-[#171B26] border border-[#E7E9EF] dark:border-[#1E2330] shrink-0 flex items-center justify-center">
                  {post.media_type === 'image' && post.media_url ? (
                    <img src={post.media_url} alt="" className="w-full h-full object-cover" />
                  ) : post.media_type === 'video' ? (
                    <Film className="w-6 h-6 text-[#E81140]" />
                  ) : (
                    <FileText className="w-6 h-6 text-[#8B93A9]" />
                  )}
                </div>

                <div className="flex-1 min-w-0 space-y-2">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                      <StatusPill status={post.status} />
                      <span className="text-[11px] text-[#8B93A9] uppercase font-medium">{post.media_type}</span>
                    </div>
                    <div className="flex items-center gap-1.5">
                      {['draft', 'failed', 'partial'].includes(post.status) && (
                        <Button
                          variant="secondary"
                          size="xs"
                          loading={retryingId === post.id}
                          onClick={() => handleRetry(post.id)}
                        >
                          <RefreshCw className="w-3 h-3" /> Retry
                        </Button>
                      )}
                      <button
                        type="button"
                        onClick={() => handleDelete(post.id)}
                        className="p-1.5 rounded-lg text-[#8B93A9] hover:text-[#E81140] hover:bg-[#FFF1F4] dark:hover:bg-[#E81140]/10"
                      >
                        <Trash2 className="w-3.5 h-3.5" />
                      </button>
                    </div>
                  </div>

                  {post.title && (
                    <p className="text-sm font-semibold text-[#0C0E14] dark:text-white truncate">{post.title}</p>
                  )}
                  <p className="text-xs text-[#4A5464] dark:text-[#98A1B5] line-clamp-2">{post.caption || 'No caption'}</p>

                  <div className="flex flex-wrap gap-2 pt-1">
                    {(post.target_results || []).map((t) => (
                      <div
                        key={t.id}
                        className="inline-flex items-center gap-2 px-2.5 py-1 rounded-xl border border-[#E7E9EF] dark:border-[#1E2330] bg-[#F6F7F9] dark:bg-[#0B0D13]/60 text-[11px]"
                        title={t.error_message || ''}
                      >
                        <PlatformIcon platform={t.platform} className="w-3.5 h-3.5" />
                        <span className="font-medium text-[#0C0E14] dark:text-white">{t.account_name}</span>
                        <StatusPill status={t.status} />
                        {t.permalink && (
                          <a
                            href={t.permalink}
                            target="_blank"
                            rel="noreferrer"
                            className="text-[#E81140] hover:underline inline-flex items-center gap-0.5"
                          >
                            View <ExternalLink className="w-3 h-3" />
                          </a>
                        )}
                      </div>
                    ))}
                  </div>
                </div>
              </div>
            ))}
          </div>
        )}
      </Card>

      {/* Connect YouTube Modal */}
      <Modal
        open={ytModalOpen}
        onClose={() => setYtModalOpen(false)}
        title="Connect YouTube Channel"
        subtitle="Enter your Google Cloud OAuth 2.0 credentials and permanent refresh token for YouTube Data API v3."
      >
        <form onSubmit={handleConnectYoutube} className="space-y-4">
          <Input
            label="Channel Name"
            required
            value={ytForm.channel_title}
            onChange={(e) => setYtForm((f) => ({ ...f, channel_title: e.target.value }))}
            placeholder="e.g. Thuhashop Official"
          />
          <Input
            label="Channel ID (optional — auto-fetched)"
            value={ytForm.channel_id}
            onChange={(e) => setYtForm((f) => ({ ...f, channel_id: e.target.value }))}
            placeholder="UCxxxxxxxxxxxx"
          />
          <Input
            label="Google OAuth Client ID"
            required
            value={ytForm.client_id}
            onChange={(e) => setYtForm((f) => ({ ...f, client_id: e.target.value }))}
            placeholder="xxxx.apps.googleusercontent.com"
          />
          <Input
            label="Google OAuth Client Secret"
            type="password"
            required
            value={ytForm.client_secret}
            onChange={(e) => setYtForm((f) => ({ ...f, client_secret: e.target.value }))}
            placeholder="GOCSPX-..."
          />
          <Input
            label="OAuth Refresh Token"
            type="password"
            required
            value={ytForm.refresh_token}
            onChange={(e) => setYtForm((f) => ({ ...f, refresh_token: e.target.value }))}
            placeholder="1//0..."
          />
          <div className="flex justify-end gap-2 pt-2">
            <Button variant="secondary" onClick={() => setYtModalOpen(false)}>Cancel</Button>
            <Button type="submit" loading={ytSaving}>Verify & Connect</Button>
          </div>
        </form>
      </Modal>
    </div>
  );
}
