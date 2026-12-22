import React, { useState } from 'react';
import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import {
  ResponsiveContainer, LineChart, Line, BarChart, Bar, PieChart, Pie, Cell,
  XAxis, YAxis, Tooltip, CartesianGrid, Legend
} from 'recharts';
import {
  Users, Megaphone, PhoneCall, CheckCircle2, XCircle, TrendingUp,
  Percent, Wallet, AlertTriangle, Server, Plug, RefreshCw, PlusCircle, Info,
  MessageSquare, Award, Bot, PhoneOutgoing, ArrowUpRight
} from 'lucide-react';
import api from '../services/api';
import { useAuth } from '../contexts/AuthContext';
import { formatCurrency, formatDateTime, formatRate } from '../utilities/formatters';
import { Button, Card, PageHeader, Skeleton, StatusBadge } from '../components/ui/Primitives';

export default function DashboardPage() {
  const { hasPermission } = useAuth();
  const [range, setRange] = useState('30d');
  const [customFrom, setCustomFrom] = useState('');
  const [customTo, setCustomTo] = useState('');

  const { data: statsRes, isLoading, isError, refetch } = useQuery({
    queryKey: ['dashboard-stats', range, customFrom, customTo],
    queryFn: async () => {
      const params = { range };
      if (range === 'custom' && customFrom && customTo) {
        params.from = customFrom;
        params.to = customTo;
      }
      const { data } = await api.get('/dashboard/stats', { params });
      return data.data;
    },
    refetchInterval: 15000,
  });

  const { data: activityRes } = useQuery({
    queryKey: ['dashboard-activity'],
    queryFn: async () => {
      const { data } = await api.get('/dashboard/activity');
      return data.data;
    },
    refetchInterval: 15000,
  });

  const summary = statsRes?.summary;
  const charts = statsRes?.charts;
  const health = statsRes?.health;

  const kpiCards = [
    {
      label: 'Total Students',
      value: summary?.total_students ?? 0,
      sub: `${summary?.eligible_students ?? 0} marketing eligible`,
      icon: Users,
      accent: 'text-[#E81140] bg-[#FFF1F4] dark:bg-[#E81140]/15',
    },
    {
      label: 'Active Campaigns',
      value: summary?.active_campaigns ?? 0,
      sub: statsRes?.is_simulated ? 'Mock mode dataset' : 'Live mode dataset',
      icon: Megaphone,
      accent: 'text-sky-600 bg-sky-50 dark:bg-sky-950/50',
    },
    {
      label: 'Total Calls Attempted',
      value: summary?.total_calls_attempted ?? 0,
      sub: `${summary?.unique_attempted_recipients ?? 0} unique recipients`,
      icon: PhoneCall,
      accent: 'text-violet-600 bg-violet-50 dark:bg-violet-950/50',
    },
    {
      label: 'Confirmed Interest',
      value: summary?.confirmed_interest ?? 0,
      sub: 'Press 1 keypad responses (interest only)',
      icon: CheckCircle2,
      accent: 'text-[#16A34A] bg-green-50 dark:bg-green-950/50',
    },
    {
      label: 'Cancelled',
      value: summary?.cancelled ?? 0,
      sub: 'Press 2 keypad responses',
      icon: XCircle,
      accent: 'text-[#DC2626] bg-red-50 dark:bg-red-950/50',
    },
    {
      label: 'Answer Rate',
      value: formatRate(summary?.answer_rate),
      sub: 'Answered / Unique attempted recipients',
      icon: TrendingUp,
      accent: 'text-teal-600 bg-teal-50 dark:bg-teal-950/50',
    },
    {
      label: 'Confirmation Rate',
      value: formatRate(summary?.confirmation_rate),
      sub: 'Confirmed / Eligible recipients',
      icon: Percent,
      accent: 'text-[#16A34A] bg-emerald-50 dark:bg-emerald-950/50',
    },
    {
      label: 'Available Wallet Balance',
      value: formatCurrency(summary?.wallet_balance, summary?.wallet_currency),
      sub: summary?.wallet_error
        ? 'Balance sync error'
        : summary?.wallet_last_synced_at
        ? `Synced ${formatDateTime(summary.wallet_last_synced_at)}`
        : 'Not synced yet',
      icon: Wallet,
      accent: 'text-[#D97706] bg-amber-50 dark:bg-amber-950/50',
    },
  ];

  return (
    <div className="space-y-6">
      <PageHeader
        title="Executive Dashboard"
        subtitle="Real-time database-driven voice campaign metrics, responses, and system health."
        actions={
          <>
            <div className="inline-flex rounded-xl border border-[#E2E8F0] dark:border-slate-800 bg-white dark:bg-slate-900 p-1">
              {[
                { key: 'today', label: 'Today' },
                { key: '7d', label: '7 Days' },
                { key: '30d', label: '30 Days' },
                { key: 'custom', label: 'Custom' },
              ].map((opt) => (
                <button
                  key={opt.key}
                  type="button"
                  onClick={() => setRange(opt.key)}
                  className={`px-3 py-1.5 text-xs font-medium rounded-lg transition-colors ${
                    range === opt.key
                      ? 'bg-[#E81140] text-white'
                      : 'text-[#64748B] hover:text-[#0F172A] dark:hover:text-white'
                  }`}
                >
                  {opt.label}
                </button>
              ))}
            </div>
            <Button variant="secondary" size="sm" onClick={() => refetch()}>
              <RefreshCw className="w-3.5 h-3.5" /> Refresh
            </Button>
            {hasPermission('campaigns.manage') && (
              <Link to="/campaigns/create">
                <Button size="sm">
                  <PlusCircle className="w-4 h-4" /> New Campaign
                </Button>
              </Link>
            )}
          </>
        }
      />

      {range === 'custom' && (
        <Card className="p-4 flex flex-wrap items-end gap-3">
          <div>
            <label className="block text-xs font-semibold text-[#64748B] mb-1">From Date</label>
            <input
              type="date"
              value={customFrom}
              onChange={(e) => setCustomFrom(e.target.value)}
              className="rounded-xl border border-[#E2E8F0] dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-1.5 text-sm"
            />
          </div>
          <div>
            <label className="block text-xs font-semibold text-[#64748B] mb-1">To Date</label>
            <input
              type="date"
              value={customTo}
              onChange={(e) => setCustomTo(e.target.value)}
              className="rounded-xl border border-[#E2E8F0] dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-1.5 text-sm"
            />
          </div>
          <Button size="sm" onClick={() => refetch()}>Apply Range</Button>
        </Card>
      )}

      {statsRes?.is_simulated && (
        <div className="flex items-center gap-2.5 rounded-2xl bg-[#FFF1F4] dark:bg-[#E81140]/10 border border-[#FFC5D3] dark:border-[#E81140]/30 px-4 py-3 text-xs text-[#850D29] dark:text-[#FF98B2]">
          <Info className="w-4 h-4 shrink-0" />
          <span>
            <strong>Mock Mode Active:</strong> Metrics below reflect simulated <code>mock</code> campaign records only and are strictly separated from live telephony data.
          </span>
        </div>
      )}

      {summary?.wallet_error && (
        <div className="flex items-center gap-2.5 rounded-2xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-900 px-4 py-3 text-xs text-[#DC2626] dark:text-red-300">
          <AlertTriangle className="w-4 h-4 shrink-0" />
          <span><strong>Wallet Sync Warning:</strong> {summary.wallet_error}</span>
        </div>
      )}

      {isError && (
        <Card className="p-6 text-center text-sm text-[#DC2626]">
          Failed to load dashboard statistics. Verify your backend API connection and click Refresh.
        </Card>
      )}

      {/* Quick Workspace Shortcuts */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
        {[
          { to: '/inbox', label: 'Unified Inbox', sub: 'FB, IG & WhatsApp', icon: MessageSquare, perm: 'inbox.view' },
          { to: '/moderator-performance', label: 'Moderator Replies', sub: 'Speed & reply counts', icon: Award, perm: 'moderators.view' },
          { to: '/ai-calling', label: 'AI Calling Studio', sub: 'TTS scripts & tests', icon: Bot, perm: 'calls.view' },
          { to: '/ip-call', label: 'IP Dialer', sub: 'WebRTC & Click-to-Call', icon: PhoneOutgoing, perm: 'calls.view' },
        ]
          .filter((item) => hasPermission(item.perm))
          .map((item) => {
            const Icon = item.icon;
            return (
              <Link
                key={item.to}
                to={item.to}
                className="group flex items-center justify-between gap-3 rounded-2xl bg-white dark:bg-[#11141D] border border-[#E7E9EF] dark:border-[#1E2330] hover:border-[#FFC5D3] dark:hover:border-[#E81140]/40 px-4 py-3.5 elevated-card transition-all duration-150 hover:-translate-y-0.5"
              >
                <div className="flex items-center gap-3 min-w-0">
                  <div className="w-9 h-9 rounded-xl bg-[#FFF1F4] dark:bg-[#E81140]/15 text-[#E81140] dark:text-[#FF5D88] flex items-center justify-center shrink-0 group-hover:bg-[#E81140] group-hover:text-white transition-colors">
                    <Icon className="w-4 h-4" />
                  </div>
                  <div className="min-w-0">
                    <p className="text-[13px] font-semibold text-[#0C0E14] dark:text-white truncate">{item.label}</p>
                    <p className="text-[11px] text-[#647084] dark:text-[#7D869C] truncate">{item.sub}</p>
                  </div>
                </div>
                <ArrowUpRight className="w-4 h-4 text-[#B0B7C6] group-hover:text-[#E81140] shrink-0 transition-colors" />
              </Link>
            );
          })}
      </div>

      {/* 8 Summary KPI Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        {isLoading
          ? Array.from({ length: 8 }).map((_, i) => <Skeleton key={i} className="h-28" />)
          : kpiCards.map((kpi) => {
              const Icon = kpi.icon;
              return (
                <Card
                  key={kpi.label}
                  className="p-5 flex items-start justify-between gap-3 hover:border-[#FFC5D3] dark:hover:border-[#E81140]/35 hover:-translate-y-0.5 transition-all duration-150"
                >
                  <div className="min-w-0">
                    <p className="text-[11px] font-semibold uppercase tracking-[0.06em] text-[#647084] dark:text-[#8B93A9]">
                      {kpi.label}
                    </p>
                    <p className="text-2xl font-bold tracking-[-0.02em] tabular-nums text-[#0C0E14] dark:text-white mt-1.5 truncate">
                      {kpi.value}
                    </p>
                    <p className="text-[11px] text-[#647084] dark:text-[#7D869C] mt-1 truncate" title={kpi.sub}>
                      {kpi.sub}
                    </p>
                  </div>
                  <div className={`w-10 h-10 rounded-xl flex items-center justify-center shrink-0 ${kpi.accent}`}>
                    <Icon className="w-[18px] h-[18px]" />
                  </div>
                </Card>
              );
            })}
      </div>

      {/* Charts Row 1: Daily Call Activity & Confirmed vs Cancelled */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <Card className="p-5 lg:col-span-2">
          <div className="mb-4">
            <h2 className="text-sm font-semibold">Daily Call Activity</h2>
            <p className="text-xs text-[#64748B]">Total call attempts vs Press 1 confirmed & Press 2 cancelled</p>
          </div>
          <div className="h-64">
            {(charts?.daily_call_activity || []).length === 0 ? (
              <div className="h-full flex items-center justify-center text-xs text-[#64748B]">
                No call attempts recorded in this date range.
              </div>
            ) : (
              <ResponsiveContainer width="100%" height="100%">
                <LineChart data={charts.daily_call_activity}>
                  <CartesianGrid strokeDasharray="3 3" stroke="#E2E8F0" />
                  <XAxis dataKey="date" tick={{ fontSize: 11 }} />
                  <YAxis allowDecimals={false} tick={{ fontSize: 11 }} />
                  <Tooltip />
                  <Legend />
                  <Line type="monotone" dataKey="attempts" name="Attempts" stroke="#E81140" strokeWidth={2.5} dot={{ r: 3 }} />
                  <Line type="monotone" dataKey="confirmed" name="Confirmed (1)" stroke="#16A34A" strokeWidth={2} />
                  <Line type="monotone" dataKey="cancelled" name="Cancelled (2)" stroke="#DC2626" strokeWidth={2} />
                </LineChart>
              </ResponsiveContainer>
            )}
          </div>
        </Card>

        <Card className="p-5">
          <div className="mb-4">
            <h2 className="text-sm font-semibold">Confirmed vs Cancelled</h2>
            <p className="text-xs text-[#64748B]">Unique recipients with valid keypad input</p>
          </div>
          <div className="h-64">
            {(summary?.confirmed_interest || 0) + (summary?.cancelled || 0) === 0 ? (
              <div className="h-full flex items-center justify-center text-xs text-[#64748B]">
                No keypad decisions yet.
              </div>
            ) : (
              <ResponsiveContainer width="100%" height="100%">
                <PieChart>
                  <Pie
                    data={charts?.confirmed_vs_cancelled || []}
                    dataKey="value"
                    nameKey="name"
                    innerRadius={52}
                    outerRadius={84}
                    paddingAngle={4}
                  >
                    {(charts?.confirmed_vs_cancelled || []).map((entry, idx) => (
                      <Cell key={idx} fill={entry.color} />
                    ))}
                  </Pie>
                  <Tooltip />
                  <Legend />
                </PieChart>
              </ResponsiveContainer>
            )}
          </div>
        </Card>
      </div>

      {/* Charts Row 2: Campaign Comparison, Outcome Distribution, Funnel */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <Card className="p-5">
          <h2 className="text-sm font-semibold mb-1">Campaign Performance</h2>
          <p className="text-xs text-[#64748B] mb-4">Confirmed vs Cancelled per campaign</p>
          <div className="h-60">
            {(charts?.campaign_comparison || []).length === 0 ? (
              <div className="h-full flex items-center justify-center text-xs text-[#64748B]">No campaigns yet.</div>
            ) : (
              <ResponsiveContainer width="100%" height="100%">
                <BarChart data={charts.campaign_comparison}>
                  <CartesianGrid strokeDasharray="3 3" stroke="#E2E8F0" />
                  <XAxis dataKey="name" tick={{ fontSize: 10 }} />
                  <YAxis allowDecimals={false} tick={{ fontSize: 11 }} />
                  <Tooltip />
                  <Bar dataKey="confirmed" name="Confirmed" fill="#16A34A" radius={[4, 4, 0, 0]} />
                  <Bar dataKey="cancelled" name="Cancelled" fill="#DC2626" radius={[4, 4, 0, 0]} />
                </BarChart>
              </ResponsiveContainer>
            )}
          </div>
        </Card>

        <Card className="p-5">
          <h2 className="text-sm font-semibold mb-1">Call Outcome Distribution</h2>
          <p className="text-xs text-[#64748B] mb-4">Final recipient disposition breakdown</p>
          <div className="h-60">
            {(charts?.outcome_distribution || []).length === 0 ? (
              <div className="h-full flex items-center justify-center text-xs text-[#64748B]">No outcomes yet.</div>
            ) : (
              <ResponsiveContainer width="100%" height="100%">
                <PieChart>
                  <Pie
                    data={charts.outcome_distribution}
                    dataKey="value"
                    nameKey="name"
                    outerRadius={80}
                  >
                    {charts.outcome_distribution.map((entry, idx) => (
                      <Cell key={idx} fill={entry.color} />
                    ))}
                  </Pie>
                  <Tooltip />
                </PieChart>
              </ResponsiveContainer>
            )}
          </div>
        </Card>

        <Card className="p-5">
          <h2 className="text-sm font-semibold mb-1">Contact-to-Confirmation Funnel</h2>
          <p className="text-xs text-[#64748B] mb-4">Unique recipients across campaign stages</p>
          <div className="space-y-3 mt-4">
            {(charts?.funnel || []).map((stage, idx) => {
              const max = Math.max(1, charts?.funnel?.[0]?.count || 1);
              const pct = Math.round((stage.count / max) * 100);
              return (
                <div key={stage.stage}>
                  <div className="flex justify-between text-xs mb-1">
                    <span className="font-medium text-[#0F172A] dark:text-slate-200">{stage.stage}</span>
                    <span className="font-semibold">{stage.count} ({pct}%)</span>
                  </div>
                  <div className="h-2.5 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                    <div
                      className="h-full rounded-full transition-all"
                      style={{
                        width: `${pct}%`,
                        backgroundColor: idx === 3 ? '#16A34A' : '#E81140',
                      }}
                    />
                  </div>
                </div>
              );
            })}
          </div>
        </Card>
      </div>

      {/* Operational Health & Recent Activity */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <Card className="p-5">
          <div className="flex items-center justify-between mb-4">
            <h2 className="text-sm font-semibold flex items-center gap-2">
              <Server className="w-4 h-4 text-[#E81140]" /> System & Queue Health
            </h2>
            <StatusBadge value={health?.integration_mode || 'mock'} />
          </div>
          <dl className="space-y-2.5 text-xs">
            <div className="flex justify-between">
              <dt className="text-[#64748B]">Queue Driver</dt>
              <dd className="font-mono font-medium">{health?.queue_connection || 'database'}</dd>
            </div>
            <div className="flex justify-between">
              <dt className="text-[#64748B]">Pending Jobs</dt>
              <dd className="font-semibold">{health?.pending_jobs ?? 0}</dd>
            </div>
            <div className="flex justify-between">
              <dt className="text-[#64748B]">Failed Jobs</dt>
              <dd className={`font-semibold ${(health?.failed_jobs || 0) > 0 ? 'text-[#DC2626]' : 'text-[#16A34A]'}`}>
                {health?.failed_jobs ?? 0}
              </dd>
            </div>
            <div className="flex justify-between">
              <dt className="text-[#64748B]">Stale Attempts</dt>
              <dd className="font-semibold">{health?.stale_attempts ?? 0}</dd>
            </div>
            <div className="flex justify-between pt-2 border-t border-[#E2E8F0] dark:border-slate-800">
              <dt className="text-[#64748B] flex items-center gap-1"><Plug className="w-3.5 h-3.5" /> ePBX Status</dt>
              <dd><StatusBadge value={health?.last_connection_status || 'untested'} /></dd>
            </div>
            <div className="flex justify-between">
              <dt className="text-[#64748B]">Last Webhook</dt>
              <dd className="font-medium">{formatDateTime(health?.last_webhook_received_at)}</dd>
            </div>
          </dl>
        </Card>

        <Card className="p-5">
          <div className="flex items-center justify-between mb-3">
            <h2 className="text-sm font-semibold">Recent Campaigns</h2>
            <Link to="/campaigns" className="text-xs text-[#E81140] hover:underline font-medium">View all</Link>
          </div>
          <div className="space-y-2.5">
            {(activityRes?.recent_campaigns || []).length === 0 ? (
              <p className="text-xs text-[#64748B] py-6 text-center">No campaigns created yet.</p>
            ) : (
              activityRes.recent_campaigns.map((c) => (
                <Link
                  key={c.id}
                  to={`/campaigns/${c.id}`}
                  className="flex items-center justify-between p-2.5 rounded-xl border border-[#E2E8F0] dark:border-slate-800 hover:bg-slate-50 dark:hover:bg-slate-800/50 transition-colors"
                >
                  <div className="min-w-0 pr-2">
                    <p className="text-xs font-semibold truncate">{c.name}</p>
                    <p className="text-[11px] text-[#64748B]">
                      {c.confirmed_count} confirmed • {c.cancelled_count} cancelled / {c.eligible_count} eligible
                    </p>
                  </div>
                  <StatusBadge value={c.status} />
                </Link>
              ))
            )}
          </div>
        </Card>

        <Card className="p-5">
          <div className="flex items-center justify-between mb-3">
            <h2 className="text-sm font-semibold">Follow-up Queue</h2>
            <Link to="/follow-up-tasks" className="text-xs text-[#E81140] hover:underline font-medium">Manage</Link>
          </div>
          <div className="space-y-2.5">
            {(activityRes?.todays_follow_ups || []).length === 0 ? (
              <p className="text-xs text-[#64748B] py-6 text-center">No pending follow-up tasks.</p>
            ) : (
              activityRes.todays_follow_ups.slice(0, 6).map((t) => (
                <div key={t.id} className="flex items-center justify-between p-2.5 rounded-xl border border-[#E2E8F0] dark:border-slate-800">
                  <div className="min-w-0 pr-2">
                    <p className="text-xs font-semibold truncate">{t.student_name}</p>
                    <p className="text-[11px] text-[#64748B] truncate">{t.phone_number} • {t.campaign_name}</p>
                  </div>
                  <StatusBadge value={t.status} />
                </div>
              ))
            )}
          </div>
        </Card>
      </div>

      {/* Recent Call Activity Table */}
      <Card className="overflow-hidden">
        <div className="px-5 py-4 border-b border-[#E2E8F0] dark:border-slate-800 flex items-center justify-between">
          <h2 className="text-sm font-semibold">Recent Call Activity</h2>
          <Link to="/calls" className="text-xs text-[#E81140] hover:underline font-medium">Open Call History</Link>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 dark:bg-slate-800/50 text-[#64748B] uppercase text-[11px]">
              <tr>
                <th className="px-5 py-3">Student</th>
                <th className="px-4 py-3">Phone</th>
                <th className="px-4 py-3">Campaign</th>
                <th className="px-4 py-3">Attempt</th>
                <th className="px-4 py-3">Outcome</th>
                <th className="px-4 py-3">Digit</th>
                <th className="px-4 py-3">Started (Asia/Dhaka)</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#E2E8F0] dark:divide-slate-800">
              {(activityRes?.recent_calls || []).length === 0 ? (
                <tr>
                  <td colSpan={7} className="px-5 py-8 text-center text-[#64748B]">
                    No recent call attempts yet.
                  </td>
                </tr>
              ) : (
                activityRes.recent_calls.map((call) => (
                  <tr key={call.id} className="hover:bg-slate-50/60 dark:hover:bg-slate-800/40">
                    <td className="px-5 py-3 font-medium">{call.student_name}</td>
                    <td className="px-4 py-3 font-mono">{call.phone_number}</td>
                    <td className="px-4 py-3 max-w-[220px] truncate">{call.campaign_name}</td>
                    <td className="px-4 py-3">#{call.attempt_number}</td>
                    <td className="px-4 py-3">
                      <StatusBadge value={call.normalized_outcome || call.status} />
                    </td>
                    <td className="px-4 py-3 font-mono">{call.dtmf_digit || '—'}</td>
                    <td className="px-4 py-3 text-[#64748B]">{formatDateTime(call.started_at)}</td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </Card>
    </div>
  );
}
