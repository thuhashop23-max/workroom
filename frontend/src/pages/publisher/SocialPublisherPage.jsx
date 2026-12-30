import React, { useEffect, useState, useRef } from 'react';
import { Link } from 'react-router-dom';
import {
  Send, Upload, X, Image as ImageIcon, Film, FileText, Video, Clapperboard,
  CheckCircle2, XCircle, AlertTriangle, Clock, ExternalLink,
  RefreshCw, Trash2, Youtube, Plus, Loader2, Hash
} from 'lucide-react';
import api, { extractErrorMessage } from '../../services/api';
import { useToast } from '../../contexts/ToastContext';
import { Button, Card, PageHeader, Modal, Input } from '../../components/ui/Primitives';
import { Facebook, Instagram } from '../../components/common/SocialIcons';
import { YoutubeConnectModal } from '../../components/social/YoutubeConnectModal';

function TelegramIcon({ className = 'w-4 h-4' }) {
  return (
    <svg viewBox="0 0 24 24" fill="currentColor" className={className} aria-hidden="true">
      <path d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z" />
    </svg>
  );
}

function PlatformIcon({ platform, className = 'w-4 h-4' }) {
  if (platform === 'facebook_page') return <Facebook className={`${className} text-blue-600`} />;
  if (platform === 'instagram_business') return <Instagram className={`${className} text-pink-600`} />;
  if (platform === 'youtube') return <Youtube className={`${className} text-red-600`} />;
  if (platform === 'telegram') return <TelegramIcon className={`${className} text-sky-500`} />;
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

const MAX_UPLOAD_BYTES = 5 * 1024 * 1024 * 1024; // 5 GB
const CHUNK_SIZE_BYTES = 16 * 1024 * 1024; // 16 MB per chunk

function formatBytes(bytes) {
  if (!bytes || bytes <= 0) return '0 B';
  if (bytes >= 1024 ** 3) return `${(bytes / 1024 ** 3).toFixed(2)} GB`;
  if (bytes >= 1024 ** 2) return `${(bytes / 1024 ** 2).toFixed(1)} MB`;
  if (bytes >= 1024) return `${(bytes / 1024).toFixed(0)} KB`;
  return `${bytes} B`;
}

export function SocialPublisherPage() {
  const toast = useToast();
  const fileInputRef = useRef(null);

  const [accounts, setAccounts] = useState({ facebook: [], instagram: [], youtube: [], telegram: [] });
  const [posts, setPosts] = useState([]);
  const [loading, setLoading] = useState(true);
  const [publishing, setPublishing] = useState(false);
  const [uploadProgress, setUploadProgress] = useState(0);
  const [uploadStatusText, setUploadStatusText] = useState('');
  const [retryingId, setRetryingId] = useState(null);

  // Composer state
  const [postFormat, setPostFormat] = useState('post'); // 'post' | 'video' | 'reel'
  const [title, setTitle] = useState('');
  const [caption, setCaption] = useState('');
  const [hashtags, setHashtags] = useState('');
  const [mediaFile, setMediaFile] = useState(null);
  const [mediaPreview, setMediaPreview] = useState(null);
  const [mediaKind, setMediaKind] = useState('text'); // 'text' | 'image' | 'video'
  const [selectedTargets, setSelectedTargets] = useState([]);
  const [youtubeVisibility, setYoutubeVisibility] = useState('public');
  const [youtubeIsShort, setYoutubeIsShort] = useState(false);

  const getDefaultTargetFormat = (platform, globalFmt) => {
    if (platform === 'youtube') return globalFmt === 'reel' ? 'reel' : 'video';
    if (platform === 'instagram_business') return globalFmt === 'post' ? 'post' : 'reel';
    if (platform === 'telegram') return globalFmt === 'post' ? 'post' : 'video';
    return globalFmt; // facebook_page supports 'post' | 'video' | 'reel'
  };

  const handleGlobalFormatChange = (nextFormat) => {
    setPostFormat(nextFormat);
    setYoutubeIsShort(nextFormat === 'reel');
    setSelectedTargets((prev) =>
      prev.map((t) => ({
        ...t,
        format: getDefaultTargetFormat(t.platform, nextFormat),
      }))
    );
  };

  const setTargetFormat = (platform, id, nextFmt) => {
    setSelectedTargets((prev) =>
      prev.map((t) => (t.platform === platform && t.id === id ? { ...t, format: nextFmt } : t))
    );
    if (platform === 'youtube') {
      setYoutubeIsShort(nextFmt === 'reel');
    }
  };

  // Connect YouTube Modal
  const [ytModalOpen, setYtModalOpen] = useState(false);

  // Connect Telegram Modal
  const [tgModalOpen, setTgModalOpen] = useState(false);
  const [tgSaving, setTgSaving] = useState(false);
  const [tgForm, setTgForm] = useState({
    title: '',
    chat_id: '',
    bot_token: '',
  });

  const fetchAll = async () => {
    setLoading(true);
    try {
      const [accRes, postsRes] = await Promise.all([
        api.get('/publisher/accounts'),
        api.get('/publisher/posts'),
      ]);
      setAccounts(accRes.data?.data || { facebook: [], instagram: [], youtube: [], telegram: [] });
      setPosts(postsRes.data?.data || []);
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to load publisher data.'));
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    const params = new URLSearchParams(window.location.search);
    if (params.get('youtube_connected') === '1') {
      const ch = params.get('channel') || 'YouTube Channel';
      const vids = params.get('videos');
      const cmts = params.get('comments');
      const extra = vids || cmts ? ` (${vids || 0} videos, ${cmts || 0} comments synced)` : '';
      toast.success(`YouTube channel "${ch}" connected with Google!${extra}`);
      window.history.replaceState({}, '', window.location.pathname);
    } else if (params.get('youtube_error')) {
      toast.error(params.get('youtube_error'));
      window.history.replaceState({}, '', window.location.pathname);
    }
    fetchAll();
  }, []);

  useEffect(() => {
    return () => {
      if (mediaPreview) URL.revokeObjectURL(mediaPreview);
    };
  }, [mediaPreview]);

  useEffect(() => {
    const hasActivePublishing = posts.some((p) => p.status === 'publishing');
    if (!hasActivePublishing) return;
    const timer = setInterval(async () => {
      try {
        const res = await api.get('/publisher/posts');
        setPosts(res.data?.data || []);
      } catch {
        // Ignore transient poll errors
      }
    }, 5000);
    return () => clearInterval(timer);
  }, [posts]);

  const handleFileChange = (file) => {
    if (!file) return;
    if (file.size > MAX_UPLOAD_BYTES) {
      toast.error(`File is ${formatBytes(file.size)}. Maximum allowed video/media size is 5 GB.`);
      if (fileInputRef.current) fileInputRef.current.value = '';
      return;
    }
    if (mediaPreview) URL.revokeObjectURL(mediaPreview);
    const isVideo = file.type.startsWith('video/') || /\.(mp4|mov|webm|m4v|mkv|avi)$/i.test(file.name);
    const objUrl = URL.createObjectURL(file);
    setMediaFile(file);
    setMediaKind(isVideo ? 'video' : 'image');
    setMediaPreview(objUrl);

    if (!isVideo) {
      handleGlobalFormatChange('post');
    } else {
      // Auto-detect vertical short video (<= 90s) as Reel/Shorts, otherwise standard Video
      const probe = document.createElement('video');
      probe.preload = 'metadata';
      probe.onloadedmetadata = () => {
        const isVerticalShort = probe.videoHeight > probe.videoWidth && (!probe.duration || probe.duration <= 90);
        handleGlobalFormatChange(isVerticalShort ? 'reel' : 'video');
      };
      probe.onerror = () => {
        handleGlobalFormatChange(postFormat === 'reel' ? 'reel' : 'video');
      };
      probe.src = objUrl;
    }
  };

  const clearMedia = () => {
    if (mediaPreview) URL.revokeObjectURL(mediaPreview);
    setMediaFile(null);
    setMediaPreview(null);
    setMediaKind('text');
    setPostFormat('post');
    setYoutubeIsShort(false);
    if (fileInputRef.current) fileInputRef.current.value = '';
  };

  const toggleTarget = (platform, id, name) => {
    const key = `${platform}:${id}`;
    setSelectedTargets((prev) => {
      const exists = prev.some((t) => `${t.platform}:${t.id}` === key);
      if (exists) return prev.filter((t) => `${t.platform}:${t.id}` !== key);
      return [...prev, { platform, id, name, format: getDefaultTargetFormat(platform, postFormat) }];
    });
  };

  const getSelectedTarget = (platform, id) =>
    selectedTargets.find((t) => t.platform === platform && t.id === id);

  const isTargetSelected = (platform, id) => Boolean(getSelectedTarget(platform, id));

  const hasYoutubeSelected = selectedTargets.some((t) => t.platform === 'youtube');
  const hasInstagramSelected = selectedTargets.some((t) => t.platform === 'instagram_business');
  const hasTelegramSelected = selectedTargets.some((t) => t.platform === 'telegram');

  const uploadFileInChunks = async (file) => {
    const totalChunks = Math.ceil(file.size / CHUNK_SIZE_BYTES);
    const uploadId = `u_${Date.now()}_${Math.random().toString(36).slice(2, 10)}`;
    let uploadToken = null;

    for (let idx = 0; idx < totalChunks; idx++) {
      const start = idx * CHUNK_SIZE_BYTES;
      const end = Math.min(start + CHUNK_SIZE_BYTES, file.size);
      const blob = file.slice(start, end);

      const chunkFd = new FormData();
      chunkFd.append('upload_id', uploadId);
      chunkFd.append('chunk_index', String(idx));
      chunkFd.append('total_chunks', String(totalChunks));
      chunkFd.append('total_size', String(file.size));
      chunkFd.append('filename', file.name);
      chunkFd.append('mime_type', file.type || 'video/mp4');
      chunkFd.append('chunk', blob, file.name);

      const res = await api.post('/publisher/upload-chunk', chunkFd, {
        onUploadProgress: (evt) => {
          const loadedInChunk = Math.min(evt.loaded || 0, end - start);
          const totalUploaded = start + loadedInChunk;
          const pct = Math.min(99, Math.round((totalUploaded / file.size) * 100));
          setUploadProgress(pct);
          setUploadStatusText(
            `Uploading part ${idx + 1}/${totalChunks} — ${pct}% (${formatBytes(totalUploaded)} / ${formatBytes(file.size)})`
          );
        },
      });

      if (res.data?.data?.done && res.data?.data?.upload_token) {
        uploadToken = res.data.data.upload_token;
      }
    }

    if (!uploadToken) {
      throw new Error('Server did not finalize the chunked upload. Please try again.');
    }
    setUploadProgress(100);
    setUploadStatusText('Upload complete! Publishing to selected destinations...');
    return uploadToken;
  };

  const handleSubmit = async (publishNow = true) => {
    if (selectedTargets.length === 0) {
      toast.error('Please select at least one destination (Facebook, Instagram, or YouTube).');
      return;
    }
    if (!mediaFile && !caption.trim()) {
      toast.error('Please write a caption or upload an image/video.');
      return;
    }
    if (mediaFile && mediaFile.size > MAX_UPLOAD_BYTES) {
      toast.error('Maximum allowed file size is 5 GB.');
      return;
    }

    setPublishing(true);
    setUploadProgress(0);
    setUploadStatusText('');
    try {
      let uploadToken = null;
      if (mediaFile && mediaFile.size > CHUNK_SIZE_BYTES) {
        uploadToken = await uploadFileInChunks(mediaFile);
      }

      const fd = new FormData();
      fd.append('title', title);
      fd.append('caption', caption);
      fd.append('hashtags', hashtags);
      fd.append('post_format', postFormat);
      fd.append('youtube_visibility', youtubeVisibility);
      fd.append('youtube_is_short', youtubeIsShort || postFormat === 'reel' ? '1' : '0');
      fd.append('publish_now', publishNow ? '1' : '0');
      fd.append('targets', JSON.stringify(selectedTargets));
      if (uploadToken) {
        fd.append('upload_token', uploadToken);
      } else if (mediaFile) {
        fd.append('media', mediaFile);
      }

      const res = await api.post('/publisher/posts', fd, {
        onUploadProgress: (evt) => {
          if (!uploadToken && mediaFile && evt.total) {
            const pct = Math.min(99, Math.round((evt.loaded / evt.total) * 100));
            setUploadProgress(pct);
            setUploadStatusText(`Uploading ${pct}% (${formatBytes(evt.loaded)} / ${formatBytes(evt.total)})`);
          }
        },
      });
      const resultPost = res.data?.data;
      if (resultPost?.status === 'published') {
        toast.success(res.data?.message || 'Published to all platforms!');
      } else if (resultPost?.status === 'publishing') {
        toast.success(res.data?.message || 'Video uploaded! Publishing in background...');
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
      setUploadProgress(0);
      setUploadStatusText('');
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

  const handleConnectTelegram = async (e) => {
    e.preventDefault();
    setTgSaving(true);
    try {
      const res = await api.post('/publisher/telegram', tgForm);
      toast.success(res.data?.message || 'Telegram channel connected!');
      setTgModalOpen(false);
      setTgForm({ title: '', chat_id: '', bot_token: '' });
      fetchAll();
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to connect Telegram channel.'));
    } finally {
      setTgSaving(false);
    }
  };

  const handleRemoveTelegram = async (id) => {
    try {
      await api.delete(`/publisher/telegram/${id}`);
      toast.success('Telegram channel removed.');
      setSelectedTargets((prev) => prev.filter((t) => !(t.platform === 'telegram' && t.id === id)));
      fetchAll();
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Failed to remove Telegram channel.'));
    }
  };

  const allAvailableTargets = [
    ...accounts.facebook.map((a) => ({ platform: 'facebook_page', id: a.id, name: a.name })),
    ...accounts.instagram.map((a) => ({ platform: 'instagram_business', id: a.id, name: a.name })),
    ...accounts.youtube.map((a) => ({ platform: 'youtube', id: a.id, name: a.channel_title })),
    ...accounts.telegram.map((a) => ({ platform: 'telegram', id: a.id, name: a.title })),
  ];

  const totalConnected = allAvailableTargets.length;

  const selectAllTargets = () => {
    if (selectedTargets.length === allAvailableTargets.length) {
      setSelectedTargets([]);
    } else {
      setSelectedTargets(
        allAvailableTargets.map((t) => ({
          ...t,
          format: getDefaultTargetFormat(t.platform, postFormat),
        }))
      );
    }
  };

  const formatBadgeLabel = (platform, fmt) => {
    if (fmt === 'reel') return platform === 'youtube' ? 'Shorts' : 'Reel';
    if (fmt === 'video') return 'Video';
    return 'Post';
  };

  return (
    <div className="space-y-6">
      <PageHeader
        title="Multi-Platform Publisher"
        subtitle="StreamYard-style cross-posting — upload once and broadcast to Facebook, Instagram, YouTube & Telegram."
        actions={
          <>
            <Button variant="secondary" size="sm" onClick={() => setTgModalOpen(true)}>
              <TelegramIcon className="w-4 h-4 text-sky-500" /> Connect Telegram
            </Button>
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
          {/* Publish Format Selector: Post / Video / Reel & Shorts */}
          <div className="space-y-2">
            <div className="flex items-center justify-between">
              <label className="block text-xs font-semibold uppercase tracking-[0.06em] text-[#647084] dark:text-[#8B93A9]">
                Publish Format (Post / Video / Reels &amp; Shorts)
              </label>
              <span className="text-[11px] text-[#8B93A9]">Per-channel override available on the right</span>
            </div>
            <div className="grid grid-cols-3 gap-2.5">
              {[
                {
                  id: 'post',
                  label: 'Post',
                  desc: 'Text or Photo Feed Post',
                  icon: FileText,
                  disabled: false,
                },
                {
                  id: 'video',
                  label: 'Video',
                  desc: 'FB Video & YT Video',
                  icon: Video,
                  disabled: mediaKind === 'image',
                },
                {
                  id: 'reel',
                  label: 'Reel / Shorts',
                  desc: 'FB/IG Reel & YT #Shorts',
                  icon: Clapperboard,
                  disabled: mediaKind === 'image',
                },
              ].map((opt) => {
                const Icon = opt.icon;
                const active = postFormat === opt.id;
                return (
                  <button
                    key={opt.id}
                    type="button"
                    disabled={opt.disabled}
                    onClick={() => handleGlobalFormatChange(opt.id)}
                    className={`p-3 rounded-xl border text-left transition-all cursor-pointer disabled:opacity-45 disabled:cursor-not-allowed ${
                      active
                        ? 'border-[#E81140] bg-[#FFF1F4] dark:bg-[#E81140]/14 ring-1 ring-[#E81140]/30'
                        : 'border-[#E7E9EF] dark:border-[#1E2330] bg-[#F8F9FB] dark:bg-[#0B0D13]/60 hover:border-[#D2D6E0] dark:hover:border-[#2E3548]'
                    }`}
                  >
                    <div className="flex items-center gap-2">
                      <Icon className={`w-4 h-4 shrink-0 ${active ? 'text-[#E81140] dark:text-[#FF5D88]' : 'text-[#647084] dark:text-[#8B93A9]'}`} />
                      <span className={`text-xs font-bold ${active ? 'text-[#E81140] dark:text-[#FF5D88]' : 'text-[#0C0E14] dark:text-white'}`}>
                        {opt.label}
                      </span>
                    </div>
                    <p className="text-[10.5px] text-[#647084] dark:text-[#8B93A9] mt-1 leading-tight">{opt.desc}</p>
                  </button>
                );
              })}
            </div>
          </div>

          {/* Media Dropzone */}
          <div>
            <label className="block text-xs font-semibold uppercase tracking-[0.06em] text-[#647084] dark:text-[#8B93A9] mb-2">
              Media (Photo or Video — up to 5 GB)
            </label>
            <input
              ref={fileInputRef}
              type="file"
              accept="image/*,video/mp4,video/webm,video/quicktime,video/x-m4v,video/x-matroska,video/x-msvideo,.mkv,.avi"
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
                  {mediaFile?.name} {mediaFile?.size ? `(${formatBytes(mediaFile.size)})` : ''}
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
                  JPG, PNG, WEBP, GIF, MP4, MOV, WEBM, MKV, AVI • Max 5 GB (Chunked Resumable Upload)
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
            <div className="flex items-start justify-between gap-2">
              <div>
                <h3 className="text-sm font-semibold text-[#0C0E14] dark:text-white">Broadcast Destinations</h3>
                <p className="text-xs text-[#647084] dark:text-[#8B93A9] mt-0.5">
                  {selectedTargets.length} selected of {totalConnected} connected
                </p>
              </div>
              {totalConnected > 0 && (
                <button
                  type="button"
                  onClick={selectAllTargets}
                  className="text-[11px] font-semibold text-[#E81140] hover:text-[#C70D36] px-2.5 py-1 rounded-lg bg-[#FFF1F4] dark:bg-[#E81140]/12 transition-colors"
                >
                  {selectedTargets.length === totalConnected ? 'Clear All' : 'Select All'}
                </button>
              )}
            </div>

            {totalConnected === 0 ? (
              <div className="rounded-2xl border border-dashed border-[#D2D6E0] dark:border-[#262B3B] p-6 text-center space-y-3">
                <p className="text-xs text-[#647084] dark:text-[#8B93A9]">
                  Add your destinations once — Facebook, Instagram, YouTube, or Telegram — then toggle where each post goes.
                </p>
                <div className="flex flex-wrap justify-center gap-2">
                  <Link to="/social-connections">
                    <Button size="xs">Connect FB / IG</Button>
                  </Link>
                  <Button variant="secondary" size="xs" onClick={() => setYtModalOpen(true)}>
                    Connect YouTube
                  </Button>
                  <Button variant="secondary" size="xs" onClick={() => setTgModalOpen(true)}>
                    Connect Telegram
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
                      const targetObj = getSelectedTarget('facebook_page', acc.id);
                      const active = Boolean(targetObj);
                      const curFmt = targetObj?.format || postFormat;
                      return (
                        <div key={`fb-${acc.id}`} className="space-y-1.5">
                          <button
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
                          {active && (
                            <div className="flex items-center gap-1 pl-2">
                              <span className="text-[10px] text-[#8B93A9] mr-1">Publish as:</span>
                              {[
                                { id: 'post', label: 'Post' },
                                { id: 'video', label: 'Video', disabled: mediaKind === 'image' },
                                { id: 'reel', label: 'Reel', disabled: mediaKind !== 'video' },
                              ].map((f) => (
                                <button
                                  key={f.id}
                                  type="button"
                                  disabled={f.disabled}
                                  onClick={() => setTargetFormat('facebook_page', acc.id, f.id)}
                                  className={`px-2 py-0.5 rounded-md text-[10.5px] font-semibold border transition-colors cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed ${
                                    curFmt === f.id
                                      ? 'bg-blue-600 text-white border-blue-600'
                                      : 'bg-white dark:bg-[#11141D] text-[#4A5464] dark:text-[#98A1B5] border-[#E7E9EF] dark:border-[#262B3B] hover:border-blue-400'
                                  }`}
                                >
                                  {f.label}
                                </button>
                              ))}
                            </div>
                          )}
                        </div>
                      );
                    })}
                  </div>
                )}

                {/* Instagram */}
                {accounts.instagram.length > 0 && (
                  <div className="space-y-1.5">
                    <p className="text-[10.5px] font-semibold uppercase tracking-[0.06em] text-[#8B93A9]">Instagram Business</p>
                    {accounts.instagram.map((acc) => {
                      const targetObj = getSelectedTarget('instagram_business', acc.id);
                      const active = Boolean(targetObj);
                      const curFmt = targetObj?.format || (mediaKind === 'video' ? 'reel' : 'post');
                      return (
                        <div key={`ig-${acc.id}`} className="space-y-1.5">
                          <button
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
                          {active && (
                            <div className="flex items-center gap-1 pl-2">
                              <span className="text-[10px] text-[#8B93A9] mr-1">Publish as:</span>
                              {[
                                { id: 'post', label: 'Post', disabled: mediaKind === 'video' },
                                { id: 'reel', label: 'Reel', disabled: mediaKind !== 'video' },
                              ].map((f) => (
                                <button
                                  key={f.id}
                                  type="button"
                                  disabled={f.disabled}
                                  onClick={() => setTargetFormat('instagram_business', acc.id, f.id)}
                                  className={`px-2 py-0.5 rounded-md text-[10.5px] font-semibold border transition-colors cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed ${
                                    curFmt === f.id
                                      ? 'bg-pink-600 text-white border-pink-600'
                                      : 'bg-white dark:bg-[#11141D] text-[#4A5464] dark:text-[#98A1B5] border-[#E7E9EF] dark:border-[#262B3B] hover:border-pink-400'
                                  }`}
                                >
                                  {f.label}
                                </button>
                              ))}
                            </div>
                          )}
                        </div>
                      );
                    })}
                  </div>
                )}

                {/* YouTube */}
                {accounts.youtube.length > 0 && (
                  <div className="space-y-1.5">
                    <p className="text-[10.5px] font-semibold uppercase tracking-[0.06em] text-[#8B93A9]">YouTube Channels</p>
                    {accounts.youtube.map((yt) => {
                      const targetObj = getSelectedTarget('youtube', yt.id);
                      const active = Boolean(targetObj);
                      const curFmt = targetObj?.format || (youtubeIsShort ? 'reel' : 'video');
                      return (
                        <div key={`yt-${yt.id}`} className="space-y-1.5">
                          <div className="flex items-center gap-1.5">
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
                          {active && (
                            <div className="flex items-center gap-1 pl-2">
                              <span className="text-[10px] text-[#8B93A9] mr-1">Publish as:</span>
                              {[
                                { id: 'video', label: 'Video' },
                                { id: 'reel', label: 'Shorts' },
                              ].map((f) => (
                                <button
                                  key={f.id}
                                  type="button"
                                  onClick={() => setTargetFormat('youtube', yt.id, f.id)}
                                  className={`px-2 py-0.5 rounded-md text-[10.5px] font-semibold border transition-colors cursor-pointer ${
                                    curFmt === f.id
                                      ? 'bg-red-600 text-white border-red-600'
                                      : 'bg-white dark:bg-[#11141D] text-[#4A5464] dark:text-[#98A1B5] border-[#E7E9EF] dark:border-[#262B3B] hover:border-red-400'
                                  }`}
                                >
                                  {f.label}
                                </button>
                              ))}
                            </div>
                          )}
                        </div>
                      );
                    })}
                  </div>
                )}

                {/* Telegram */}
                {accounts.telegram.length > 0 && (
                  <div className="space-y-1.5">
                    <p className="text-[10.5px] font-semibold uppercase tracking-[0.06em] text-[#8B93A9]">Telegram Channels</p>
                    {accounts.telegram.map((tg) => {
                      const active = isTargetSelected('telegram', tg.id);
                      return (
                        <div key={`tg-${tg.id}`} className="flex items-center gap-1.5">
                          <button
                            type="button"
                            onClick={() => toggleTarget('telegram', tg.id, tg.title)}
                            className={`flex-1 flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl border text-left transition-all ${
                              active
                                ? 'border-[#E81140] bg-[#FFF1F4] dark:bg-[#E81140]/12'
                                : 'border-[#E7E9EF] dark:border-[#1E2330] hover:border-[#D2D6E0] dark:hover:border-[#2E3548]'
                            }`}
                          >
                            <div className="flex items-center gap-2.5 min-w-0">
                              <PlatformIcon platform="telegram" />
                              <div className="min-w-0">
                                <span className="text-xs font-semibold text-[#0C0E14] dark:text-white truncate block">{tg.title}</span>
                                <span className="text-[10px] text-[#8B93A9] truncate block">{tg.chat_id}</span>
                              </div>
                            </div>
                            <span className={`w-4 h-4 rounded-full border flex items-center justify-center shrink-0 ${active ? 'border-[#E81140] bg-[#E81140] text-white' : 'border-[#D2D6E0] dark:border-[#2E3548]'}`}>
                              {active && <CheckCircle2 className="w-3 h-3" />}
                            </span>
                          </button>
                          <button
                            type="button"
                            onClick={() => handleRemoveTelegram(tg.id)}
                            title="Disconnect Telegram channel"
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
            {hasInstagramSelected && mediaFile && mediaKind === 'video' && mediaFile.size > 314572800 && (
              <div className="flex items-start gap-2 rounded-xl bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/25 px-3 py-2.5 text-[11px] text-amber-800 dark:text-amber-300">
                <AlertTriangle className="w-3.5 h-3.5 shrink-0 mt-0.5" />
                <span>Instagram Reels max size is <strong>300 MB</strong>. This {formatBytes(mediaFile.size)} video will publish to YouTube/Facebook and skip Instagram.</span>
              </div>
            )}
            {hasTelegramSelected && mediaFile && mediaKind === 'video' && mediaFile.size > 52428800 && (
              <div className="flex items-start gap-2 rounded-xl bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/25 px-3 py-2.5 text-[11px] text-amber-800 dark:text-amber-300">
                <AlertTriangle className="w-3.5 h-3.5 shrink-0 mt-0.5" />
                <span>Telegram Bot API max video size is <strong>50 MB</strong>. Larger videos will skip Telegram automatically.</span>
              </div>
            )}
          </div>

          {publishing && uploadStatusText && (
            <div className="space-y-1.5 pt-2">
              <div className="flex items-center justify-between text-[11px] font-medium text-[#4A5464] dark:text-[#CBD5E1]">
                <span className="truncate">{uploadStatusText}</span>
                <span className="tabular-nums font-bold text-[#E81140]">{uploadProgress}%</span>
              </div>
              <div className="w-full h-2 rounded-full bg-[#E7E9EF] dark:bg-[#1E2330] overflow-hidden">
                <div
                  className="h-full bg-gradient-to-r from-[#E81140] to-[#FF5D88] transition-all duration-200"
                  style={{ width: `${uploadProgress}%` }}
                />
              </div>
            </div>
          )}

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
                      {post.post_format && (
                        <span className="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase bg-[#FFF1F4] text-[#E81140] dark:bg-[#E81140]/15 dark:text-[#FF5D88]">
                          {post.post_format === 'reel' ? 'Reel / Shorts' : post.post_format}
                        </span>
                      )}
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
                        {t.post_format && (
                          <span className="px-1.5 py-0.5 rounded text-[9.5px] font-semibold bg-white dark:bg-[#171B26] border border-[#E7E9EF] dark:border-[#262B3B] text-[#647084] dark:text-[#CBD5E1]">
                            {formatBadgeLabel(t.platform, t.post_format)}
                          </span>
                        )}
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

      {/* Connect YouTube Modal (StreamYard-style Continue with Google + Manual Fallback) */}
      <YoutubeConnectModal
        open={ytModalOpen}
        onClose={() => setYtModalOpen(false)}
        returnPath="/publisher"
        onConnected={fetchAll}
      />

      {/* Connect Telegram Modal */}
      <Modal
        open={tgModalOpen}
        onClose={() => setTgModalOpen(false)}
        title="Connect Telegram Channel / Group"
        subtitle="Create a bot with @BotFather, add it as Admin in your Telegram channel, then enter the Bot Token & Chat ID."
      >
        <form onSubmit={handleConnectTelegram} className="space-y-4">
          <Input
            label="Telegram Bot Token"
            type="password"
            required
            value={tgForm.bot_token}
            onChange={(e) => setTgForm((f) => ({ ...f, bot_token: e.target.value }))}
            placeholder="123456789:ABCdefGHIjklMNO..."
          />
          <Input
            label="Channel Username or Chat ID"
            required
            value={tgForm.chat_id}
            onChange={(e) => setTgForm((f) => ({ ...f, chat_id: e.target.value }))}
            placeholder="@mychannel or -1001234567890"
          />
          <Input
            label="Display Name (optional — auto-fetched)"
            value={tgForm.title}
            onChange={(e) => setTgForm((f) => ({ ...f, title: e.target.value }))}
            placeholder="e.g. Thuhashop Updates"
          />
          <div className="flex justify-end gap-2 pt-2">
            <Button variant="secondary" onClick={() => setTgModalOpen(false)}>Cancel</Button>
            <Button type="submit" loading={tgSaving}>Verify & Connect</Button>
          </div>
        </form>
      </Modal>
    </div>
  );
}
