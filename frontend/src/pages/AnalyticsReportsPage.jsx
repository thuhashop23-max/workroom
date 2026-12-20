import React, { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Download, FileSpreadsheet } from 'lucide-react';
import api, { downloadApiFile } from '../services/api';
import { useAuth } from '../contexts/AuthContext';
import { useToast } from '../contexts/ToastContext';
import { formatCurrency, formatRate } from '../utilities/formatters';
import { Button, Card, PageHeader, Select, Skeleton, StatusBadge } from '../components/ui/Primitives';

export default function AnalyticsReportsPage({ mode = 'analytics' }) {
  const { hasPermission } = useAuth();
  const toast = useToast();
  const [range, setRange] = useState('30d');
  const [selectedCampaignId, setSelectedCampaignId] = useState('');

  const { data, isLoading } = useQuery({
    queryKey: ['analytics-overview', range],
    queryFn: async () => (await api.get('/analytics/overview', { params: { range } })).data.data,
  });

  const campaigns = data?.campaigns || [];
  const summary = data?.dashboard?.summary;

  const downloadReport = async (reportType, format) => {
    const qs = new URLSearchParams({ report_type: reportType, format, range });
    if (selectedCampaignId) qs.set('campaign_id', selectedCampaignId);
    await downloadApiFile(`/reports/export?${qs.toString()}`, `nexcall-${reportType}-report.${format}`);
    toast.success(`Downloaded ${reportType} report (${format.toUpperCase()}).`);
  };

  return (
    <div className="space-y-6">
      <PageHeader
        title={mode === 'reports' ? 'Downloadable Reports' : 'Campaign Analytics & Performance'}
        subtitle="Strict database-driven conversion metrics with transparent denominators (unique recipients separated from total attempts)."
        actions={
          <Select value={range} onChange={(e) => setRange(e.target.value)}>
            <option value="today">Today</option>
            <option value="7d">Last 7 Days</option>
            <option value="30d">Last 30 Days</option>
            <option value="all">All Time</option>
          </Select>
        }
      />

      {/* Export Center */}
      {hasPermission('reports.export') && (
        <Card className="p-5 space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div className="flex items-center gap-2">
              <FileSpreadsheet className="w-5 h-5 text-[#6366F1]" />
              <div>
                <h2 className="text-sm font-semibold">Filtered Report Exports (Formula-Injection Protected)</h2>
                <p className="text-xs text-[#64748B]">Export confirmed, cancelled, no-answer, or follow-up datasets as CSV or XLSX.</p>
              </div>
            </div>
            <div className="w-60">
              <Select value={selectedCampaignId} onChange={(e) => setSelectedCampaignId(e.target.value)}>
                <option value="">All Campaigns (Active Mode)</option>
                {campaigns.map((c) => <option key={c.campaign_id} value={c.campaign_id}>{c.campaign_name}</option>)}
              </Select>
            </div>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            {[
              { key: 'confirmed', title: 'Confirmed-Only (Press 1)', desc: 'Students who confirmed interest' },
              { key: 'cancelled', title: 'Cancelled-Only (Press 2)', desc: 'Students who opted out of campaign' },
              { key: 'no_answer', title: 'No-Answer Report', desc: 'Recipients unreachable on call' },
              { key: 'followup', title: 'Follow-up CRM Report', desc: 'Lead assignment, status & enrollments' },
            ].map((rep) => (
              <div key={rep.key} className="p-4 rounded-xl border border-[#E2E8F0] dark:border-slate-800 space-y-3">
                <div>
                  <p className="text-xs font-semibold">{rep.title}</p>
                  <p className="text-[11px] text-[#64748B]">{rep.desc}</p>
                </div>
                <div className="flex gap-2">
                  <Button size="xs" variant="secondary" onClick={() => downloadReport(rep.key, 'csv')}>
                    <Download className="w-3 h-3" /> CSV
                  </Button>
                  <Button size="xs" variant="secondary" onClick={() => downloadReport(rep.key, 'xlsx')}>
                    <Download className="w-3 h-3" /> XLSX
                  </Button>
                </div>
              </div>
            ))}
          </div>
        </Card>
      )}

      {/* Formula Reference & Summary */}
      <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
        <Card className="p-5">
          <p className="text-xs font-semibold uppercase text-[#64748B]">Confirmation Rate</p>
          <p className="text-3xl font-bold text-[#16A34A] mt-1">{formatRate(summary?.confirmation_rate)}</p>
          <p className="text-[11px] text-[#64748B] mt-2">Unique confirmed recipients ÷ Total eligible recipients × 100</p>
        </Card>
        <Card className="p-5">
          <p className="text-xs font-semibold uppercase text-[#64748B]">Response Rate</p>
          <p className="text-3xl font-bold text-[#6366F1] mt-1">{formatRate(summary?.response_rate)}</p>
          <p className="text-[11px] text-[#64748B] mt-2">Unique valid keypad inputs (1 or 2) ÷ Unique attempted recipients × 100</p>
        </Card>
        <Card className="p-5">
          <p className="text-xs font-semibold uppercase text-[#64748B]">Answer Rate</p>
          <p className="text-3xl font-bold text-teal-600 mt-1">{formatRate(summary?.answer_rate)}</p>
          <p className="text-[11px] text-[#64748B] mt-2">Verified answered unique recipients ÷ Unique attempted recipients × 100</p>
        </Card>
      </div>

      {/* Per-Campaign Breakdown Table */}
      <Card className="overflow-hidden">
        <div className="px-5 py-4 border-b border-[#E2E8F0] dark:border-slate-800">
          <h2 className="text-sm font-semibold">Campaign-Level Performance Comparison</h2>
        </div>
        {isLoading ? (
          <div className="p-6"><Skeleton className="h-48" /></div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-50 dark:bg-slate-800/50 text-[#64748B] uppercase text-[11px]">
                <tr>
                  <th className="px-5 py-3">Campaign</th>
                  <th className="px-3 py-3">Status</th>
                  <th className="px-3 py-3">Eligible</th>
                  <th className="px-3 py-3">Attempted (Uniq / Total)</th>
                  <th className="px-3 py-3">Confirmed</th>
                  <th className="px-3 py-3">Cancelled</th>
                  <th className="px-3 py-3">Confirm Rate</th>
                  <th className="px-3 py-3">Cost / Lead</th>
                  <th className="px-3 py-3">Enrolled</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#E2E8F0] dark:divide-slate-800">
                {campaigns.length === 0 ? (
                  <tr><td colSpan={9} className="px-5 py-8 text-center text-[#64748B]">No campaigns in this mode.</td></tr>
                ) : (
                  campaigns.map((c) => (
                    <tr key={c.campaign_id}>
                      <td className="px-5 py-3 font-semibold">{c.campaign_name}</td>
                      <td className="px-3 py-3"><StatusBadge value={c.status} /></td>
                      <td className="px-3 py-3">{c.metrics.eligible_recipients}</td>
                      <td className="px-3 py-3">{c.metrics.unique_attempted_recipients} / {c.metrics.total_call_attempts}</td>
                      <td className="px-3 py-3 font-semibold text-[#16A34A]">{c.metrics.confirmed_recipients}</td>
                      <td className="px-3 py-3 font-semibold text-[#DC2626]">{c.metrics.cancelled_recipients}</td>
                      <td className="px-3 py-3 font-semibold">{formatRate(c.metrics.confirmation_rate)}</td>
                      <td className="px-3 py-3">{formatCurrency(c.metrics.cost_per_confirmed_lead)}</td>
                      <td className="px-3 py-3 font-semibold text-[#6366F1]">{c.metrics.recorded_enrollments}</td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        )}
      </Card>
    </div>
  );
}
