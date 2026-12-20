import React, { useEffect, useMemo, useRef, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import {
  Award,
  Building2,
  Calendar,
  Check,
  CheckCircle2,
  ChevronDown,
  ChevronUp,
  Copy,
  ExternalLink,
  FileCheck2,
  GraduationCap,
  Info,
  MapPin,
  Moon,
  Search,
  Share2,
  ShieldCheck,
  Sparkles,
  Sun,
  X,
  XCircle,
} from 'lucide-react';
import { useTheme } from '../contexts/ThemeContext';

const BN_DIGITS = {
  '০': '0',
  '১': '1',
  '২': '2',
  '৩': '3',
  '৪': '4',
  '৫': '5',
  '৬': '6',
  '৭': '7',
  '৮': '8',
  '৯': '9',
};

export function normalizeRollInput(raw) {
  if (!raw) return '';
  return String(raw)
    .replace(/[০-৯]/g, (ch) => BN_DIGITS[ch] || ch)
    .replace(/\D/g, '')
    .slice(0, 7);
}

const REQUIRED_DOCUMENTS_BN = [
  '২০২৬-২০২৭ শিক্ষাবর্ষের এমবিবিএস এবং বিডিএস ভর্তি পরীক্ষার প্রবেশপত্র (Admit Card)',
  'এইচএসসি পরীক্ষার মূল রেজিস্ট্রেশন কার্ড',
  'এসএসসি ও এইচএসসি বা সমমান পরীক্ষার একাডেমিক ট্রান্সক্রিপ্ট / নম্বরপত্র',
  'এসএসসি ও এইচএসসি বা সমমান পরীক্ষা পাসের মূল সনদপত্র ও প্রশংসাপত্র (২০২৬ সালে উত্তীর্ণদের ক্ষেত্রে এইচএসসি মূল সনদ সাময়িকভাবে শিথিলযোগ্য)',
  'স্থানীয় সিটি কর্পোরেশনের মেয়র / পৌরসভার চেয়ারম্যান / ইউনিয়ন পরিষদের চেয়ারম্যান / ওয়ার্ড কমিশনার প্রদত্ত মূল নাগরিক সনদপত্র',
  'চার কপি সদ্য তোলা পাসপোর্ট সাইজের সত্যায়িত রঙিন ছবি',
  'পার্বত্য জেলার উপজাতীয় প্রার্থীদের ক্ষেত্রে সার্কেল চীফ ও জেলা প্রশাসকের সনদ এবং অন্যান্য জেলার উপজাতীয় প্রার্থীদের ক্ষেত্রে গোত্র প্রধান ও জেলা প্রশাসকের মূল সনদপত্র (প্রযোজ্য ক্ষেত্রে)',
];

const TRIBAL_CODE_LABELS = {
  '71': 'Tribal Quota (Code 71)',
  '72': 'Tribal Quota (Code 72)',
  '73': 'Tribal Quota (Code 73)',
  '74': 'Tribal Quota (Code 74)',
  '75': 'Tribal Quota (Code 75)',
  '76': 'Tribal Quota (Code 76)',
  '77': 'Tribal Quota (Code 77)',
  TD: 'Tribal District Quota (TD)',
};

export default function ResultLookupPage() {
  const { dark, toggleTheme } = useTheme();
  const [searchParams, setSearchParams] = useSearchParams();
  const [dataset, setDataset] = useState(null);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState('');

  const initialRoll = normalizeRollInput(searchParams.get('roll') || '');
  const [inputValue, setInputValue] = useState(initialRoll);
  const [searchedRoll, setSearchedRoll] = useState(initialRoll);
  const [validationMsg, setValidationMsg] = useState('');

  const [copiedType, setCopiedType] = useState('');
  const [programFilter, setProgramFilter] = useState('ALL');
  const [collegeQuery, setCollegeQuery] = useState('');
  const [expandedCollegeCode, setExpandedCollegeCode] = useState(null);
  const [collegeRollSearch, setCollegeRollSearch] = useState('');
  const [showTribalModal, setShowTribalModal] = useState(false);

  const resultRef = useRef(null);
  const directoryRef = useRef(null);

  useEffect(() => {
    const prevTitle = document.title;
    document.title = 'MBBS & BDS Admission Result 2026-2027 — Medical College Result Finder';
    return () => {
      document.title = prevTitle;
    };
  }, []);

  useEffect(() => {
    let active = true;
    setLoading(true);
    setLoadError('');
    fetch('/data/mbbs-bds-2026-2027.json')
      .then((res) => {
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        return res.json();
      })
      .then((json) => {
        if (!active) return;
        setDataset(json);
        setLoading(false);
      })
      .catch(() => {
        if (!active) return;
        setLoadError('ফলাফলের ডেটা লোড করা সম্ভব হয়নি। অনুগ্রহ করে পেজটি রিলোড করুন।');
        setLoading(false);
      });
    return () => {
      active = false;
    };
  }, []);

  // Build O(1) lookup map once dataset loads
  const lookupIndex = useMemo(() => {
    if (!dataset) return new Map();
    const map = new Map();
    for (const college of dataset.colleges || []) {
      for (const roll of college.rolls || []) {
        map.set(roll, {
          type: 'SELECTED',
          roll,
          college,
          criterion: 'M',
          criterionLabel: 'Merit (M)',
        });
      }
    }
    for (const entry of dataset.tribalVerification?.candidates || []) {
      const [roll, code] = entry.split(':');
      if (roll) {
        map.set(roll, {
          type: 'TRIBAL_VERIFICATION',
          roll,
          tribalCode: code || 'TD',
          criterionLabel: TRIBAL_CODE_LABELS[code] || `Tribal Quota (${code})`,
          verification: dataset.tribalVerification,
        });
      }
    }
    return map;
  }, [dataset]);

  // Sync if URL query param changes externally
  useEffect(() => {
    const paramRoll = normalizeRollInput(searchParams.get('roll') || '');
    if (paramRoll && paramRoll !== searchedRoll) {
      setInputValue(paramRoll);
      setSearchedRoll(paramRoll);
      setValidationMsg('');
    }
  }, [searchParams, searchedRoll]);

  const searchResult = useMemo(() => {
    if (!searchedRoll || searchedRoll.length !== 7 || !dataset) return null;
    return lookupIndex.get(searchedRoll) || { type: 'NOT_FOUND', roll: searchedRoll };
  }, [searchedRoll, dataset, lookupIndex]);

  const handleSearch = (e) => {
    e?.preventDefault();
    const cleaned = normalizeRollInput(inputValue);
    setInputValue(cleaned);
    if (!cleaned) {
      setValidationMsg('অনুগ্রহ করে আপনার ৭ সংখ্যার ভর্তি পরীক্ষার রোল নম্বর লিখুন।');
      setSearchedRoll('');
      setSearchParams({});
      return;
    }
    if (cleaned.length !== 7) {
      setValidationMsg(`রোল নম্বর অবশ্যই ৭ সংখ্যার হতে হবে (আপনি ${cleaned.length} সংখ্যা দিয়েছেন)।`);
      setSearchedRoll('');
      return;
    }
    setValidationMsg('');
    setSearchedRoll(cleaned);
    setSearchParams({ roll: cleaned });
    setTimeout(() => {
      resultRef.current?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }, 60);
  };

  const handleReset = () => {
    setInputValue('');
    setSearchedRoll('');
    setValidationMsg('');
    setSearchParams({});
  };

  const handleQuickPickRoll = (roll) => {
    setInputValue(roll);
    setSearchedRoll(roll);
    setValidationMsg('');
    setSearchParams({ roll });
    setShowTribalModal(false);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  const copyToClipboard = async (text, type) => {
    try {
      await navigator.clipboard.writeText(text);
      setCopiedType(type);
      setTimeout(() => setCopiedType(''), 2200);
    } catch {
      // fallback ignored
    }
  };

  const handleCopyResultSummary = () => {
    if (!searchResult) return;
    const shareUrl = `${window.location.origin}/result?roll=${searchResult.roll}`;
    if (searchResult.type === 'SELECTED') {
      const text =
        `MBBS & BDS Admission Result 2026-2027\n` +
        `Roll No: ${searchResult.roll}\n` +
        `Status: Provisionally Selected (${searchResult.college.program})\n` +
        `College: [${searchResult.college.code}] ${searchResult.college.name}\n` +
        `Criterion: Merit (M)\n` +
        `Admission: 03/01/2027 - 10/01/2027\n` +
        `Check: ${shareUrl}`;
      copyToClipboard(text, 'summary');
    } else if (searchResult.type === 'TRIBAL_VERIFICATION') {
      const text =
        `MBBS & BDS Admission Result 2026-2027\n` +
        `Roll No: ${searchResult.roll}\n` +
        `Status: Provisionally Selected under Tribal Quota for Document Verification (${searchResult.tribalCode})\n` +
        `Viva/Verification Date: 24/12/2026\n` +
        `Check: ${shareUrl}`;
      copyToClipboard(text, 'summary');
    }
  };

  const handleShareLink = () => {
    if (!searchResult) return;
    const shareUrl = `${window.location.origin}/result?roll=${searchResult.roll}`;
    if (navigator.share) {
      navigator
        .share({
          title: `MBBS & BDS Result 2026-2027 — Roll ${searchResult.roll}`,
          url: shareUrl,
        })
        .catch(() => copyToClipboard(shareUrl, 'link'));
    } else {
      copyToClipboard(shareUrl, 'link');
    }
  };

  const filteredColleges = useMemo(() => {
    if (!dataset?.colleges) return [];
    const q = collegeQuery.trim().toLowerCase();
    return dataset.colleges.filter((c) => {
      if (programFilter !== 'ALL' && c.program !== programFilter) return false;
      if (!q) return true;
      return (
        c.name.toLowerCase().includes(q) ||
        c.code.toLowerCase().includes(q) ||
        c.program.toLowerCase().includes(q)
      );
    });
  }, [dataset, programFilter, collegeQuery]);

  const meta = dataset?.meta;

  return (
    <div className="min-h-screen bg-[#F8FAFC] dark:bg-slate-950 text-[#0F172A] dark:text-slate-100 flex flex-col">
      {/* Top Navbar */}
      <header className="sticky top-0 z-30 border-b border-slate-200/80 dark:border-slate-800 bg-white/90 dark:bg-slate-900/90 backdrop-blur-md">
        <div className="max-w-5xl mx-auto px-4 sm:px-6 h-14 flex items-center justify-between gap-3">
          <div className="flex items-center gap-2.5 min-w-0">
            <div className="h-9 w-9 rounded-xl bg-gradient-to-br from-emerald-600 to-teal-700 text-white flex items-center justify-center shadow-sm shrink-0">
              <GraduationCap className="h-5 w-5" />
            </div>
            <div className="min-w-0">
              <div className="text-sm font-bold tracking-tight truncate">
                MBBS &amp; BDS Result 2026–2027
              </div>
              <div className="text-[11px] text-[#64748B] dark:text-slate-400 truncate">
                স্বাস্থ্য শিক্ষা অধিদপ্তর (DGME) • সরকারি মেডিকেল ও ডেন্টাল ফলাফল
              </div>
            </div>
          </div>

          <button
            type="button"
            onClick={toggleTheme}
            aria-label="Toggle color theme"
            className="p-2 rounded-lg border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
          >
            {dark ? <Sun className="h-4 w-4" /> : <Moon className="h-4 w-4" />}
          </button>
        </div>
      </header>

      {/* Hero Search Section */}
      <section className="relative overflow-hidden bg-gradient-to-br from-emerald-700 via-teal-700 to-indigo-800 text-white">
        <div
          className="absolute inset-0 opacity-15 pointer-events-none"
          style={{
            backgroundImage:
              'radial-gradient(circle at 20% 25%, #ffffff 0, transparent 45%), radial-gradient(circle at 85% 80%, #a7f3d0 0, transparent 40%)',
          }}
        />
        <div className="relative max-w-4xl mx-auto px-4 sm:px-6 py-10 sm:py-14 text-center">
          <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/15 backdrop-blur-sm border border-white/20 text-xs font-medium mb-4">
            <ShieldCheck className="h-3.5 w-3.5 text-emerald-200" />
            <span>প্রকাশিত: ২০ ডিসেম্বর ২০২৬ • পরীক্ষা: ১৮ ডিসেম্বর ২০২৬</span>
          </div>

          <h1 className="text-2xl sm:text-4xl font-bold tracking-tight leading-tight">
            মেডিকেল ও ডেন্টাল ভর্তি পরীক্ষার ফলাফল ২০২৬–২০২৭
          </h1>
          <p className="mt-2.5 text-sm sm:text-base text-emerald-50/90 max-w-2xl mx-auto">
            আপনার ৭ সংখ্যার ভর্তি পরীক্ষার রোল নম্বর লিখে সাথে সাথে জেনে নিন কোন সরকারি মেডিকেল বা ডেন্টাল কলেজে নির্বাচিত হয়েছেন।
          </p>

          {/* Search Box */}
          <form onSubmit={handleSearch} className="mt-7 max-w-xl mx-auto">
            <div className="flex flex-col sm:flex-row gap-2.5 bg-white dark:bg-slate-900 p-2 rounded-2xl shadow-xl shadow-emerald-950/20 border border-white/20">
              <div className="relative flex-1 flex items-center">
                <Search className="h-5 w-5 text-slate-400 absolute left-3.5 pointer-events-none" />
                <input
                  type="text"
                  inputMode="numeric"
                  autoComplete="off"
                  value={inputValue}
                  onChange={(e) => {
                    const cleaned = normalizeRollInput(e.target.value);
                    setInputValue(cleaned);
                    if (validationMsg) setValidationMsg('');
                  }}
                  placeholder="রোল নম্বর লিখুন (যেমন: 1100410)"
                  aria-label="Admission Test Roll Number"
                  className="w-full pl-11 pr-9 py-3.5 rounded-xl bg-transparent text-slate-900 dark:text-white placeholder:text-slate-400 text-base sm:text-lg font-semibold tracking-wider focus:outline-none"
                />
                {inputValue && (
                  <button
                    type="button"
                    onClick={handleReset}
                    aria-label="Clear roll number"
                    className="absolute right-2.5 p-1 rounded-full text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800"
                  >
                    <X className="h-4 w-4" />
                  </button>
                )}
              </div>
              <button
                type="submit"
                disabled={loading}
                className="px-6 py-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 disabled:opacity-60 text-white font-semibold text-base shadow-sm transition-colors flex items-center justify-center gap-2 shrink-0"
              >
                <Search className="h-4 w-4" />
                <span>ফলাফল দেখুন</span>
              </button>
            </div>

            {validationMsg && (
              <p className="mt-2.5 text-sm text-amber-200 font-medium" role="alert">
                {validationMsg}
              </p>
            )}
            <p className="mt-2.5 text-xs text-emerald-100/80">
              ইংরেজি (0-9) বা বাংলা (০-৯) — যেকোনো সংখ্যায় রোল নম্বর লিখতে পারবেন।
            </p>
          </form>

          {/* Summary Stats Strip */}
          <div className="mt-7 grid grid-cols-3 gap-2 sm:gap-4 max-w-2xl mx-auto">
            <div className="rounded-xl bg-white/10 backdrop-blur-sm border border-white/15 px-3 py-2.5">
              <div className="text-lg sm:text-2xl font-bold">
                {meta ? meta.totals.mbbsSeats.toLocaleString() : '5,217'}
              </div>
              <div className="text-[11px] sm:text-xs text-emerald-100">
                এমবিবিএস ({meta?.totals.mbbsColleges || 40} মেডিকেল)
              </div>
            </div>
            <div className="rounded-xl bg-white/10 backdrop-blur-sm border border-white/15 px-3 py-2.5">
              <div className="text-lg sm:text-2xl font-bold">
                {meta ? meta.totals.bdsSeats.toLocaleString() : '540'}
              </div>
              <div className="text-[11px] sm:text-xs text-emerald-100">
                বিডিএস ({meta?.totals.bdsColleges || 9} ডেন্টাল ইউনিট)
              </div>
            </div>
            <button
              type="button"
              onClick={() => setShowTribalModal(true)}
              className="rounded-xl bg-white/10 hover:bg-white/20 transition-colors backdrop-blur-sm border border-white/15 px-3 py-2.5 text-center"
            >
              <div className="text-lg sm:text-2xl font-bold">
                {meta ? meta.totals.tribalVerification : '58'}
              </div>
              <div className="text-[11px] sm:text-xs text-emerald-100 underline decoration-dotted">
                উপজাতীয় কোটা যাচাই
              </div>
            </button>
          </div>
        </div>
      </section>

      {/* Main Content */}
      <main className="flex-1 max-w-5xl w-full mx-auto px-4 sm:px-6 py-8 space-y-8">
        {loadError && (
          <div className="rounded-2xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 p-5 text-red-700 dark:text-red-300 text-sm flex items-center gap-3">
            <XCircle className="h-5 w-5 shrink-0" />
            <span>{loadError}</span>
          </div>
        )}

        {/* Loading skeleton when searching before JSON finishes */}
        {loading && searchedRoll && (
          <div className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-8 text-center animate-pulse">
            <div className="h-5 w-48 bg-slate-200 dark:bg-slate-800 rounded mx-auto mb-3" />
            <div className="h-8 w-80 bg-slate-200 dark:bg-slate-800 rounded mx-auto" />
          </div>
        )}

        {/* Search Result Area */}
        <div ref={resultRef}>
          {searchResult?.type === 'SELECTED' && (
            <div className="rounded-2xl border-2 border-emerald-500/40 dark:border-emerald-500/30 bg-white dark:bg-slate-900 shadow-lg shadow-emerald-500/5 overflow-hidden">
              {/* Top Celebration Banner */}
              <div className="bg-gradient-to-r from-emerald-600 to-teal-600 px-6 py-4 text-white flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-2.5">
                  <div className="h-9 w-9 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                    <CheckCircle2 className="h-5 w-5 text-white" />
                  </div>
                  <div>
                    <div className="text-xs uppercase tracking-wider font-semibold text-emerald-100">
                      Provisionally Selected • প্রাথমিকভাবে নির্বাচিত
                    </div>
                    <div className="text-base sm:text-lg font-bold">
                      অভিনন্দন! আপনি সরকারি {searchResult.college.program === 'MBBS' ? 'মেডিকেল কলেজে' : 'ডেন্টাল কলেজ/ইউনিটে'} নির্বাচিত হয়েছেন
                    </div>
                  </div>
                </div>
                <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/20 text-xs font-bold tracking-wide">
                  <Sparkles className="h-3.5 w-3.5" />
                  {searchResult.college.program === 'MBBS' ? 'MBBS (মেডিকেল)' : 'BDS (ডেন্টাল)'}
                </span>
              </div>

              {/* College Details */}
              <div className="p-6 sm:p-8 space-y-6">
                <div className="rounded-2xl bg-emerald-50/70 dark:bg-emerald-950/30 border border-emerald-200/80 dark:border-emerald-800/60 p-5 sm:p-6">
                  <div className="text-xs font-semibold uppercase tracking-wider text-emerald-700 dark:text-emerald-400 mb-1.5">
                    নির্বাচিত প্রতিষ্ঠান (Selected Institution)
                  </div>
                  <div className="text-xl sm:text-3xl font-bold text-slate-900 dark:text-white leading-snug">
                    {searchResult.college.name}
                  </div>
                  <div className="mt-3 flex flex-wrap items-center gap-2 text-xs sm:text-sm">
                    <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-white dark:bg-slate-800 border border-emerald-200 dark:border-emerald-800 font-semibold text-emerald-800 dark:text-emerald-300">
                      <Building2 className="h-3.5 w-3.5" />
                      College Code: {searchResult.college.code}
                    </span>
                    <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 font-semibold text-slate-700 dark:text-slate-200">
                      <Award className="h-3.5 w-3.5 text-amber-500" />
                      Selection Criterion: {searchResult.criterionLabel}
                    </span>
                    <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300">
                      মোট নির্বাচিত শিক্ষার্থী: {searchResult.college.seats} জন
                    </span>
                  </div>
                </div>

                {/* Key Info Grid */}
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                  <div className="rounded-xl border border-slate-200 dark:border-slate-800 p-4 bg-slate-50/60 dark:bg-slate-800/40">
                    <div className="text-xs text-[#64748B] dark:text-slate-400">ভর্তি পরীক্ষার রোল নম্বর</div>
                    <div className="mt-1 text-2xl font-bold font-mono tracking-wider text-slate-900 dark:text-white">
                      {searchResult.roll}
                    </div>
                  </div>
                  <div className="rounded-xl border border-slate-200 dark:border-slate-800 p-4 bg-slate-50/60 dark:bg-slate-800/40">
                    <div className="text-xs text-[#64748B] dark:text-slate-400">কোর্স (Program)</div>
                    <div className="mt-1 text-lg font-bold text-slate-900 dark:text-white">
                      {searchResult.college.program === 'MBBS' ? 'MBBS (এমবিবিএস)' : 'BDS (বিডিএস)'}
                    </div>
                  </div>
                  <div className="rounded-xl border border-slate-200 dark:border-slate-800 p-4 bg-slate-50/60 dark:bg-slate-800/40">
                    <div className="text-xs text-[#64748B] dark:text-slate-400 flex items-center gap-1">
                      <Calendar className="h-3.5 w-3.5" /> ভর্তির সময়সীমা
                    </div>
                    <div className="mt-1 text-base font-bold text-emerald-700 dark:text-emerald-400">
                      ০৩/০১/২০২৭ – ১০/০১/২০২৭
                    </div>
                  </div>
                </div>

                {/* Action Buttons */}
                <div className="flex flex-wrap items-center gap-2.5">
                  <button
                    type="button"
                    onClick={handleCopyResultSummary}
                    className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold transition-colors"
                  >
                    {copiedType === 'summary' ? <Check className="h-4 w-4" /> : <Copy className="h-4 w-4" />}
                    <span>{copiedType === 'summary' ? 'কপি হয়েছে!' : 'ফলাফল কপি করুন'}</span>
                  </button>
                  <button
                    type="button"
                    onClick={handleShareLink}
                    className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-sm font-semibold transition-colors"
                  >
                    {copiedType === 'link' ? <Check className="h-4 w-4 text-emerald-600" /> : <Share2 className="h-4 w-4" />}
                    <span>{copiedType === 'link' ? 'লিংক কপি হয়েছে!' : 'ডিরেক্ট লিংক শেয়ার করুন'}</span>
                  </button>
                  <button
                    type="button"
                    onClick={() => {
                      setProgramFilter(searchResult.college.program);
                      setCollegeQuery('');
                      setExpandedCollegeCode(searchResult.college.code);
                      setTimeout(() => {
                        directoryRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                      }, 80);
                    }}
                    className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 text-sm font-medium transition-colors"
                  >
                    <Building2 className="h-4 w-4" />
                    <span>এই কলেজের সকল রোল দেখুন</span>
                  </button>
                </div>

                {/* Required Documents Checklist */}
                <div className="rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/30 p-5">
                  <h3 className="text-sm font-bold flex items-center gap-2 text-slate-900 dark:text-white mb-3">
                    <FileCheck2 className="h-4 w-4 text-emerald-600" />
                    ভর্তির সময় যে কাগজপত্র প্রয়োজন হবে (০৩/০১/২০২৭ – ১০/০১/২০২৭, অফিস চলাকালীন)
                  </h3>
                  <ul className="space-y-1.5 text-xs sm:text-sm text-slate-600 dark:text-slate-300">
                    {REQUIRED_DOCUMENTS_BN.map((doc, idx) => (
                      <li key={idx} className="flex items-start gap-2">
                        <span className="mt-1.5 h-1.5 w-1.5 rounded-full bg-emerald-500 shrink-0" />
                        <span>{doc}</span>
                      </li>
                    ))}
                  </ul>
                  <p className="mt-3 text-xs text-[#64748B] dark:text-slate-400">
                    বি.দ্র.: সংশ্লিষ্ট কলেজে ভর্তির পর মাইগ্রেশনে (কলেজ পরিবর্তন) ইচ্ছুক শিক্ষার্থীদের অনলাইন আবেদনের পরিপ্রেক্ষিতে মাইগ্রেশন সম্পন্ন করা হবে।
                  </p>
                </div>
              </div>
            </div>
          )}

          {searchResult?.type === 'TRIBAL_VERIFICATION' && (
            <div className="rounded-2xl border-2 border-indigo-500/40 bg-white dark:bg-slate-900 shadow-lg overflow-hidden">
              <div className="bg-gradient-to-r from-indigo-600 to-violet-600 px-6 py-4 text-white flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-2.5">
                  <div className="h-9 w-9 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                    <CheckCircle2 className="h-5 w-5 text-white" />
                  </div>
                  <div>
                    <div className="text-xs uppercase tracking-wider font-semibold text-indigo-100">
                      Tribal Quota — Document Verification
                    </div>
                    <div className="text-base sm:text-lg font-bold">
                      অভিনন্দন! পশ্চাৎপদ জনগোষ্ঠী (উপজাতীয় কোটা) সনদ যাচাইয়ের জন্য নির্বাচিত
                    </div>
                  </div>
                </div>
                <span className="px-3 py-1 rounded-full bg-white/20 text-xs font-bold">
                  Code: {searchResult.tribalCode}
                </span>
              </div>

              <div className="p-6 sm:p-8 space-y-5">
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                  <div className="rounded-xl border border-slate-200 dark:border-slate-800 p-4 bg-slate-50/60 dark:bg-slate-800/40">
                    <div className="text-xs text-[#64748B] dark:text-slate-400">রোল নম্বর</div>
                    <div className="mt-1 text-2xl font-bold font-mono">{searchResult.roll}</div>
                  </div>
                  <div className="rounded-xl border border-slate-200 dark:border-slate-800 p-4 bg-slate-50/60 dark:bg-slate-800/40">
                    <div className="text-xs text-[#64748B] dark:text-slate-400">কোটা কোড</div>
                    <div className="mt-1 text-base font-bold text-indigo-700 dark:text-indigo-400">
                      {searchResult.criterionLabel}
                    </div>
                  </div>
                  <div className="rounded-xl border border-slate-200 dark:border-slate-800 p-4 bg-slate-50/60 dark:bg-slate-800/40">
                    <div className="text-xs text-[#64748B] dark:text-slate-400">সাক্ষাৎকার / যাচাই তারিখ</div>
                    <div className="mt-1 text-base font-bold text-emerald-700 dark:text-emerald-400">
                      ২৪ ডিসেম্বর ২০২৬
                    </div>
                  </div>
                </div>

                <div className="rounded-xl bg-indigo-50/70 dark:bg-indigo-950/30 border border-indigo-200 dark:border-indigo-800/60 p-4 text-sm text-slate-700 dark:text-slate-200 space-y-2">
                  <div className="font-semibold flex items-center gap-2 text-indigo-900 dark:text-indigo-200">
                    <MapPin className="h-4 w-4 text-indigo-600 shrink-0" />
                    সাক্ষাৎকারের স্থান: {searchResult.verification.venueBn}
                  </div>
                  <p className="text-xs sm:text-sm text-slate-600 dark:text-slate-300">
                    পশ্চাৎপদ জনগোষ্ঠীর জন্য সরকারি প্রতিষ্ঠানসমূহে এমবিবিএস কোর্সে ৫৩টি এবং বিডিএস কোর্সে ৫টি আসন সংরক্ষিত রয়েছে।
                    আগামী <strong>২৪/১২/২০২৬ খ্রি.</strong> তারিখে মূল সনদ ও প্রমাণকসমূহ স্বাস্থ্য শিক্ষা অধিদপ্তর কর্তৃক যাচাই-বাছাই শেষে যোগ্য প্রার্থীদের কলেজ ভিত্তিক তালিকা প্রকাশ করা হবে।
                  </p>
                </div>

                <div className="flex flex-wrap gap-2.5">
                  <button
                    type="button"
                    onClick={handleCopyResultSummary}
                    className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold transition-colors"
                  >
                    {copiedType === 'summary' ? <Check className="h-4 w-4" /> : <Copy className="h-4 w-4" />}
                    <span>{copiedType === 'summary' ? 'কপি হয়েছে!' : 'ফলাফল কপি করুন'}</span>
                  </button>
                  <button
                    type="button"
                    onClick={handleShareLink}
                    className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-sm font-semibold transition-colors"
                  >
                    {copiedType === 'link' ? <Check className="h-4 w-4 text-emerald-600" /> : <Share2 className="h-4 w-4" />}
                    <span>{copiedType === 'link' ? 'লিংক কপি হয়েছে!' : 'ডিরেক্ট লিংক শেয়ার করুন'}</span>
                  </button>
                </div>
              </div>
            </div>
          )}

          {searchResult?.type === 'NOT_FOUND' && (
            <div className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
              <div className="bg-slate-100/80 dark:bg-slate-800/60 px-6 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center gap-3">
                <div className="h-9 w-9 rounded-full bg-amber-100 dark:bg-amber-900/40 text-amber-700 dark:text-amber-400 flex items-center justify-center shrink-0">
                  <Info className="h-5 w-5" />
                </div>
                <div>
                  <div className="text-xs font-semibold text-[#64748B] dark:text-slate-400">
                    Roll No: <span className="font-mono text-slate-900 dark:text-white">{searchResult.roll}</span>
                  </div>
                  <div className="text-base font-bold text-slate-900 dark:text-white">
                    সরকারি মেডিকেল/ডেন্টাল প্রাথমিকভাবে নির্বাচিত তালিকায় এই রোলটি পাওয়া যায়নি
                  </div>
                </div>
              </div>

              <div className="p-6 space-y-5">
                <p className="text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
                  অনুগ্রহ করে আপনার প্রবেশপত্র (Admit Card) দেখে ৭ সংখ্যার রোল নম্বরটি সঠিকভাবে লিখেছেন কিনা পুনরায় যাচাই করুন।
                  এছাড়াও চূড়ান্ত নিশ্চিতকরণের জন্য স্বাস্থ্য শিক্ষা অধিদপ্তরের অফিসিয়াল ওয়েবসাইট ও টেলিটক পোর্টালে ফলাফল যাচাই করতে পারেন।
                </p>

                {/* Recheck SMS Instructions */}
                <div className="rounded-xl border border-indigo-200/70 dark:border-indigo-900/60 bg-indigo-50/50 dark:bg-indigo-950/20 p-5 space-y-3">
                  <h3 className="text-sm font-bold text-indigo-950 dark:text-indigo-200">
                    ভর্তি পরীক্ষার ফল পুনঃনিরীক্ষণ (Recheck) পদ্ধতি
                  </h3>
                  <p className="text-xs sm:text-sm text-slate-600 dark:text-slate-300">
                    আগামী <strong>২১/১২/২০২৬ খ্রি. হতে ২৬/১২/২০২৬ খ্রি.</strong> তারিখের মধ্যে <strong>১,০০০/- (এক হাজার) টাকা</strong> (অফেরতযোগ্য) টেলিটক প্রিপেইড সিম থেকে SMS এর মাধ্যমে জমা দিয়ে ফল পুনঃনিরীক্ষণের আবেদন করা যাবে:
                  </p>
                  <div className="space-y-2 text-xs sm:text-sm">
                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 px-3.5 py-2.5">
                      <div>
                        <span className="font-semibold text-slate-700 dark:text-slate-200">১ম SMS (16222 নম্বরে): </span>
                        <code className="font-mono font-bold text-indigo-700 dark:text-indigo-400">
                          DGME RSC {searchResult.roll}
                        </code>
                      </div>
                      <button
                        type="button"
                        onClick={() => copyToClipboard(`DGME RSC ${searchResult.roll}`, 'sms')}
                        className="inline-flex items-center gap-1 text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline"
                      >
                        {copiedType === 'sms' ? <Check className="h-3.5 w-3.5" /> : <Copy className="h-3.5 w-3.5" />}
                        {copiedType === 'sms' ? 'কপি হয়েছে' : 'SMS কপি'}
                      </button>
                    </div>
                    <div className="rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 px-3.5 py-2.5">
                      <span className="font-semibold text-slate-700 dark:text-slate-200">২য় SMS (16222 নম্বরে): </span>
                      <code className="font-mono font-bold text-indigo-700 dark:text-indigo-400">
                        DGME RSC YES &lt;PIN&gt;
                      </code>
                      <span className="text-xs text-[#64748B] dark:text-slate-400 ml-2">
                        (ফিরতি SMS-এ প্রাপ্ত PIN নম্বর বসিয়ে)
                      </span>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          )}
        </div>

        {/* College Directory Section */}
        <section ref={directoryRef} className="space-y-4">
          <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
              <h2 className="text-lg sm:text-xl font-bold text-slate-900 dark:text-white">
                কলেজ ভিত্তিক তালিকা (College Directory)
              </h2>
              <p className="text-xs sm:text-sm text-[#64748B] dark:text-slate-400">
                ৪০টি সরকারি মেডিকেল কলেজ ও ৯টি সরকারি ডেন্টাল কলেজ/ইউনিটের আসন ও নির্বাচিত রোল তালিকা
              </p>
            </div>

            <div className="flex items-center gap-1.5 bg-white dark:bg-slate-900 p-1 rounded-xl border border-slate-200 dark:border-slate-800 self-start">
              {[
                { id: 'ALL', label: 'সকল (49)' },
                { id: 'MBBS', label: 'MBBS (40)' },
                { id: 'BDS', label: 'BDS (9)' },
              ].map((tab) => (
                <button
                  key={tab.id}
                  type="button"
                  onClick={() => setProgramFilter(tab.id)}
                  className={`px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors ${
                    programFilter === tab.id
                      ? 'bg-emerald-600 text-white shadow-sm'
                      : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'
                  }`}
                >
                  {tab.label}
                </button>
              ))}
            </div>
          </div>

          {/* Filter Colleges Input */}
          <div className="relative">
            <Search className="h-4 w-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              type="text"
              value={collegeQuery}
              onChange={(e) => setCollegeQuery(e.target.value)}
              placeholder="কলেজের নাম, জেলা বা কোড দিয়ে খুঁজুন (যেমন: Dhaka, Sylhet, 11, Dental)..."
              className="w-full pl-10 pr-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500/40"
            />
          </div>

          {/* Colleges List */}
          <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
            {filteredColleges.map((college) => {
              const isOpen = expandedCollegeCode === college.code;
              const filteredRolls = isOpen
                ? college.rolls.filter((r) =>
                    collegeRollSearch ? r.includes(normalizeRollInput(collegeRollSearch)) : true
                  )
                : [];

              return (
                <div
                  key={college.code}
                  className={`rounded-xl border transition-all bg-white dark:bg-slate-900 ${
                    isOpen
                      ? 'md:col-span-2 border-emerald-400 dark:border-emerald-700 shadow-md'
                      : 'border-slate-200 dark:border-slate-800 hover:border-slate-300 dark:hover:border-slate-700'
                  }`}
                >
                  <button
                    type="button"
                    onClick={() => {
                      setExpandedCollegeCode(isOpen ? null : college.code);
                      setCollegeRollSearch('');
                    }}
                    className="w-full px-4 py-3.5 flex items-center justify-between gap-3 text-left"
                  >
                    <div className="flex items-center gap-3 min-w-0">
                      <span
                        className={`h-9 w-9 rounded-lg flex items-center justify-center text-xs font-bold shrink-0 ${
                          college.program === 'MBBS'
                            ? 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200/70 dark:border-emerald-800'
                            : 'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-800'
                        }`}
                      >
                        {college.code}
                      </span>
                      <div className="min-w-0">
                        <div className="text-sm font-semibold text-slate-900 dark:text-white truncate">
                          {college.name}
                        </div>
                        <div className="text-xs text-[#64748B] dark:text-slate-400 flex items-center gap-2 mt-0.5">
                          <span
                            className={`font-semibold ${
                              college.program === 'MBBS'
                                ? 'text-emerald-600 dark:text-emerald-400'
                                : 'text-indigo-600 dark:text-indigo-400'
                            }`}
                          >
                            {college.program}
                          </span>
                          <span>•</span>
                          <span>{college.seats} জন নির্বাচিত</span>
                        </div>
                      </div>
                    </div>
                    {isOpen ? (
                      <ChevronUp className="h-4 w-4 text-slate-400 shrink-0" />
                    ) : (
                      <ChevronDown className="h-4 w-4 text-slate-400 shrink-0" />
                    )}
                  </button>

                  {isOpen && (
                    <div className="px-4 pb-4 pt-2 border-t border-slate-100 dark:border-slate-800 space-y-3">
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <span className="text-xs text-[#64748B] dark:text-slate-400">
                          যেকোনো রোল নম্বরে ক্লিক করলে বিস্তারিত কার্ড ওপেন হবে ({filteredRolls.length} / {college.seats})
                        </span>
                        <input
                          type="text"
                          inputMode="numeric"
                          value={collegeRollSearch}
                          onChange={(e) => setCollegeRollSearch(e.target.value)}
                          placeholder="এই কলেজে রোল খুঁজুন..."
                          className="px-3 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs w-48 focus:outline-none focus:ring-2 focus:ring-emerald-500/40"
                        />
                      </div>

                      <div className="grid grid-cols-3 sm:grid-cols-5 md:grid-cols-7 gap-1.5 max-h-72 overflow-y-auto pr-1">
                        {filteredRolls.map((roll) => (
                          <button
                            key={roll}
                            type="button"
                            onClick={() => handleQuickPickRoll(roll)}
                            className={`px-2 py-1.5 rounded-md font-mono text-xs font-medium text-center transition-colors border ${
                              searchedRoll === roll
                                ? 'bg-emerald-600 text-white border-emerald-600 font-bold'
                                : 'bg-slate-50 dark:bg-slate-800/70 text-slate-700 dark:text-slate-200 border-slate-200/70 dark:border-slate-700/70 hover:bg-emerald-50 dark:hover:bg-emerald-950/50 hover:border-emerald-300'
                            }`}
                          >
                            {roll}
                          </button>
                        ))}
                      </div>
                    </div>
                  )}
                </div>
              );
            })}
          </div>
        </section>

        {/* Official Links & Disclaimer */}
        <section className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 sm:p-6 space-y-3">
          <div className="text-xs sm:text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
            <ShieldCheck className="h-4 w-4 text-emerald-600" />
            অফিসিয়াল সূত্র ও সতর্কীকরণ (Official Sources &amp; Disclaimer)
          </div>
          <p className="text-xs text-[#64748B] dark:text-slate-400 leading-relaxed">
            এই ফলাফল স্বাস্থ্য শিক্ষা অধিদপ্তরের (DGME) ২০/১২/২০২৬ তারিখের প্রকাশিত বিজ্ঞপ্তি (স্মারক নং: ৫৯.১৪.০০০০.০০০.১০৩.৩১.০০০১.২৬.২৫৪১)
            অনুসারে তৈরি করা হয়েছে। যেকোনো ভর্তি কার্যক্রম বা চূড়ান্ত সিদ্ধান্তের আগে অনুগ্রহ করে অফিসিয়াল ওয়েবসাইটে নিজের ফলাফল নিশ্চিত করে নিন।
          </p>
          <div className="flex flex-wrap gap-2 pt-1">
            {[
              { label: 'dgme.gov.bd', href: 'https://www.dgme.gov.bd' },
              { label: 'dgme.teletalk.com.bd', href: 'http://dgme.teletalk.com.bd' },
              { label: 'dghs.gov.bd', href: 'https://www.dghs.gov.bd' },
              { label: 'mefwd.gov.bd', href: 'https://www.mefwd.gov.bd' },
            ].map((link) => (
              <a
                key={link.label}
                href={link.href}
                target="_blank"
                rel="noopener noreferrer"
                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 text-xs font-medium text-slate-700 dark:text-slate-300 hover:border-emerald-400 hover:text-emerald-700 dark:hover:text-emerald-400 transition-colors"
              >
                <span>{link.label}</span>
                <ExternalLink className="h-3 w-3" />
              </a>
            ))}
          </div>
        </section>
      </main>

      {/* Tribal Quota Verification Modal */}
      {showTribalModal && dataset?.tribalVerification && (
        <div
          className="fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4"
          onClick={() => setShowTribalModal(false)}
        >
          <div
            className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 max-w-2xl w-full max-h-[85vh] flex flex-col shadow-2xl overflow-hidden"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between gap-3">
              <div>
                <h3 className="text-base font-bold">
                  পশ্চাৎপদ জনগোষ্ঠী (উপজাতীয় কোটা) — সনদ যাচাই তালিকা (৫৮ জন)
                </h3>
                <p className="text-xs text-[#64748B] dark:text-slate-400">
                  সাক্ষাৎকার: ২৪/১২/২০২৬ • ৫৩টি এমবিবিএস ও ৫টি বিডিএস আসন
                </p>
              </div>
              <button
                type="button"
                onClick={() => setShowTribalModal(false)}
                className="p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800"
              >
                <X className="h-4 w-4" />
              </button>
            </div>
            <div className="p-5 overflow-y-auto grid grid-cols-2 sm:grid-cols-4 gap-2">
              {dataset.tribalVerification.candidates.map((entry) => {
                const [roll, code] = entry.split(':');
                return (
                  <button
                    key={roll}
                    type="button"
                    onClick={() => handleQuickPickRoll(roll)}
                    className="px-3 py-2 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/70 hover:border-indigo-400 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 text-left transition-colors"
                  >
                    <div className="font-mono text-sm font-bold">{roll}</div>
                    <div className="text-[11px] text-indigo-600 dark:text-indigo-400 font-medium">
                      Code: {code}
                    </div>
                  </button>
                );
              })}
            </div>
          </div>
        </div>
      )}

      <footer className="py-5 text-center text-xs text-[#64748B] dark:text-slate-500 border-t border-slate-200/70 dark:border-slate-800/70">
        MBBS &amp; BDS Admission Test Result Portal (2026–2027) • Powered by NovoNex
      </footer>
    </div>
  );
}
