import React, { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Pause, Play, Square, Download, Rocket } from 'lucide-react';
import api, { downloadApiFile, extractErrorMessage } from '../services/api';
import { useAuth } from '../contexts/AuthContext';
import { useToast } from '../contexts/ToastContext';
import { formatCurrency, formatDateTime, formatRate } from '../utilities/formatters';
import { Button, Card, ConfirmDialog, PageHeader, Pagination, Select, Skeleton, StatusBadge } from '../components/ui/Primitives';

export default function CampaignDetailPage() {
  const { id } = useParams();
  const { hasPermission } = useAuth();
  const toast = useToast();
  const queryClient = useQueryClient();

  const [recPage, setRecPage] = useState(1);
  const [outcomeFilter, setOutcomeFilter] = useState('');
  const [launchConfirmOpen, setLaunchConfirmOpen] = useState(false);

  const { data, isLoading } = useQuery({
    queryKey: ['campaign-detail', id],
    queryFn: async () => (await api.get(`/campaigns/${id}`)).data.data,
    refetchInterval: 8000,
  });

  const { data: recRes } = useQuery({
    queryKey: ['campaign-recipients', id, recPage, outcomeFilter],
    queryFn: async () =>
      (await api.get(`/campaigns/${id}/recipients`, { params: { page: recPage, outcome: outcomeFilter || undefined } })).data,
    refetchInterval: 8000,
  });

  const controlMutation = useMutation({
    mutationFn: async ({ action, body }) => (await api.post(`/campaigns/${id}/${action}`, body || {})).data,
    onSuccess: (res) => {
      toast.success(res.message);
      setLaunchConfirmOpen(false);
      queryClient.invalidateQueries({ queryKey: ['campaign-detail', id] });
      queryClient.invalidateQueries({ queryKey: ['campaign-recipients', id] });
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  if (isLoading) return <Skeleton className="h-96" />;

  const campaign = data?.campaign;
  const analytics = data?.analytics;
  const m = analytics?.metrics;

  if (!campaign) return <Card className="p-8 text-center">Campaign not found.</Card>;

  return (
    <div className="space-y-6">
      <PageHeader
        title={campaign.name}
        subtitle={`Mode: ${campaign.execution_mode.toUpperCase()} • Calling Window: ${campaign.calling_window_start}–${campaign.calling_window_end} (Asia/Dhaka)`}
        actions={
          <>
            <Link to="/campaigns"><Button variant="secondary" size="sm"><ArrowLeft className="w-4 h-4" /> Back</Button></Link>
            {hasPermission('campaigns.control') && campaign.status === 'draft' && (
              <Button variant="success" size="sm" onClick={() => setLaunchConfirmOpen(true)}>
                <Rocket className="w-4 h-4" /> Launch Campaign
              </Button>
            )}
            {hasPermission('campaigns.control') && campaign.status === 'running' && (
              <Button variant="warning" size="sm" onClick={() => controlMutation.mutate({ action: 'pause' })}>
                <Pause className="w-4 h-4" /> Pause Future Calls
              </Button>
            )}
            {hasPermission('campaigns.control') && campaign.status === 'paused' && (
              <Button variant="success" size="sm" onClick={() => controlMutation.mutate({ action: 'resume' })}>
                <Play className="w-4 h-4" /> Resume
              </Button>
            )}
            {hasPermission('campaigns.control') && ['running', 'paused', 'scheduled'].includes(campaign.status) && (
              <Button variant="danger" size="sm" onClick={() => controlMutation.mutate({ action: 'stop' })}>
                <Square className="w-4 h-4" /> Stop
              </Button>
            )}
            {hasPermission('reports.export') && (
              <Button
                variant="secondary"
                size="sm"
                onClick={() => downloadApiFile(`/campaigns/${id}/export?format=csv&filter=all`, `campaign-${id}-results.csv`)}
              >
                <Download className="w-4 h-4" /> Export CSV
              </Button>
            )}
          </>
        }
      />

      {/* Progress Banner */}
      <Card className="p-5 space-y-3">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="flex items-center gap-2">
            <StatusBadge value={campaign.status} />
            <StatusBadge value={campaign.execution_mode} />
            {campaign.status_reason && <span className="text-xs text-[#64748B]">{campaign.status_reason}</span>}
          </div>
          <span className="text-sm font-bold text-[#E81140]">{analytics?.progress_percent ?? 0}% Completed</span>
        </div>
        <div className="h-3 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
          <div className="h-full bg-[#E81140] rounded-full transition-all" style={{ width: `${analytics?.progress_percent ?? 0}%` }} />
        </div>
      </Card>

      {/* Metrics Grid */}
      <div className="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-3">
        {[
          ['Eligible Recipients', m?.eligible_recipients ?? 0],
          ['Unique Attempted', m?.unique_attempted_recipients ?? 0],
          ['Total Call Attempts', m?.total_call_attempts ?? 0],
          ['Confirmed (Press 1)', m?.confirmed_recipients ?? 0],
          ['Cancelled (Press 2)', m?.cancelled_recipients ?? 0],
          ['No Answer', m?.no_answer_recipients ?? 0],
          ['Confirmation Rate', formatRate(m?.confirmation_rate)],
          ['Response Rate', formatRate(m?.response_rate)],
          ['Answer Rate', formatRate(m?.answer_rate)],
          ['Cost / Confirmed Lead', formatCurrency(m?.cost_per_confirmed_lead)],
          ['Actual Cost', formatCurrency(m?.actual_cost)],
          ['Recorded Enrollments', m?.recorded_enrollments ?? 0],
        ].map(([label, val]) => (
          <Card key={label} className="p-4">
            <p className="text-[11px] uppercase font-semibold text-[#64748B]">{label}</p>
            <p className="text-lg font-bold mt-1">{val}</p>
          </Card>
        ))}
      </div>

      {/* Recipients Snapshot Table */}
      <Card className="overflow-hidden">
        <div className="px-5 py-4 border-b border-[#E2E8F0] dark:border-slate-800 flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 className="text-sm font-semibold">Audience Snapshot Recipients</h2>
            <p className="text-xs text-[#64748B]">Frozen at launch ({formatDateTime(campaign.snapshot_taken_at)})</p>
          </div>
          <div className="flex items-center gap-2">
            <Select value={outcomeFilter} onChange={(e) => { setOutcomeFilter(e.target.value); setRecPage(1); }}>
              <option value="">All Outcomes</option>
              <option value="CONFIRMED">Confirmed (Press 1)</option>
              <option value="CANCELLED">Cancelled (Press 2)</option>
              <option value="NO_RESPONSE">No Response</option>
              <option value="NO_ANSWER">No Answer</option>
              <option value="BUSY">Busy</option>
              <option value="FAILED">Failed</option>
              <option value="CARRIER_CANCELLED">Carrier Cancelled</option>
            </Select>
            {hasPermission('reports.export') && (
              <Button
                variant="secondary"
                size="sm"
                onClick={() => downloadApiFile(`/campaigns/${id}/export?format=csv&filter=confirmed`, `campaign-${id}-confirmed.csv`)}
              >
                <Download className="w-3.5 h-3.5" /> Confirmed CSV
              </Button>
            )}
          </div>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 dark:bg-slate-800/50 text-[#64748B] uppercase text-[11px]">
              <tr>
                <th className="px-5 py-3">Student</th>
                <th className="px-4 py-3">Phone</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3">Outcome</th>
                <th className="px-4 py-3">DTMF</th>
                <th className="px-4 py-3">Attempts</th>
                <th className="px-4 py-3">Responded</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#E2E8F0] dark:divide-slate-800">
              {(recRes?.data || []).map((r) => (
                <tr key={r.id}>
                  <td className="px-5 py-3 font-medium">
                    {r.student_name}
                    {r.exclusion_reason && <p className="text-[11px] text-[#D97706]">{r.exclusion_reason}</p>}
                  </td>
                  <td className="px-4 py-3 font-mono">{r.phone_number}</td>
                  <td className="px-4 py-3"><StatusBadge value={r.status} /></td>
                  <td className="px-4 py-3">{r.final_outcome ? <StatusBadge value={r.final_outcome} /> : '—'}</td>
                  <td className="px-4 py-3 font-mono">{r.dtmf_digit || '—'}</td>
                  <td className="px-4 py-3">{r.attempts_count}</td>
                  <td className="px-4 py-3 text-[#64748B]">{formatDateTime(r.responded_at)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <Pagination meta={recRes?.meta} onPageChange={setRecPage} />
      </Card>

      <ConfirmDialog
        open={launchConfirmOpen}
        onClose={() => setLaunchConfirmOpen(false)}
        onConfirm={() => controlMutation.mutate({ action: 'launch', body: { confirm_launch: true } })}
        loading={controlMutation.isPending}
        variant="success"
        title="Launch Draft Campaign"
        message={`Launch "${campaign.name}" in ${campaign.execution_mode.toUpperCase()} mode?`}
        confirmText="Confirm & Launch"
      />
    </div>
  );
}
