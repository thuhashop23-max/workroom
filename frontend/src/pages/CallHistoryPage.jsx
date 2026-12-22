import React, { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, RefreshCw, Eye, PhoneCall } from 'lucide-react';
import api, { downloadApiFile, extractErrorMessage } from '../services/api';
import { useAuth } from '../contexts/AuthContext';
import { useToast } from '../contexts/ToastContext';
import { formatDateTime } from '../utilities/formatters';
import { Button, Card, EmptyState, Input, Modal, PageHeader, Pagination, Select, Skeleton, StatusBadge } from '../components/ui/Primitives';

export default function CallHistoryPage() {
  const { hasPermission } = useAuth();
  const toast = useToast();
  const queryClient = useQueryClient();

  const [page, setPage] = useState(1);
  const [filters, setFilters] = useState({ campaign_id: '', outcome: '', phone: '', attempt_number: '', from: '', to: '' });
  const [selectedCallId, setSelectedCallId] = useState(null);

  const { data, isLoading } = useQuery({
    queryKey: ['calls', page, filters],
    queryFn: async () =>
      (await api.get('/calls', {
        params: { page, ...Object.fromEntries(Object.entries(filters).filter(([, v]) => v)) },
      })).data,
  });

  const { data: campaigns } = useQuery({
    queryKey: ['campaigns-list-mini'],
    queryFn: async () => (await api.get('/campaigns', { params: { per_page: 50 } })).data.data,
  });

  const { data: callDetail } = useQuery({
    queryKey: ['call-detail', selectedCallId],
    enabled: !!selectedCallId,
    queryFn: async () => (await api.get(`/calls/${selectedCallId}`)).data.data,
  });

  const reconcileMutation = useMutation({
    mutationFn: async () => (await api.post('/calls/reconcile-cdr', { from: filters.from || undefined, to: filters.to || undefined })).data,
    onSuccess: (res) => {
      toast.success(res.message);
      queryClient.invalidateQueries({ queryKey: ['calls'] });
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  const calls = data?.data || [];

  const handleExport = async (format) => {
    const qs = new URLSearchParams({ format, ...Object.fromEntries(Object.entries(filters).filter(([, v]) => v)) });
    await downloadApiFile(`/calls/export?${qs.toString()}`, `nexcall-call-history.${format}`);
    toast.success(`Exported call history as ${format.toUpperCase()}.`);
  };

  return (
    <div className="space-y-5">
      <PageHeader
        title="Call History & CDR Reconciliation"
        subtitle="Inspect every individual outbound call attempt, keypad DTMF response, duration, and ePBX CDR sync."
        actions={
          <>
            {hasPermission('calls.reconcile') && (
              <Button variant="secondary" size="sm" loading={reconcileMutation.isPending} onClick={() => reconcileMutation.mutate()}>
                <RefreshCw className="w-4 h-4" /> Sync ePBX CDR
              </Button>
            )}
            {hasPermission('reports.export') && (
              <>
                <Button variant="secondary" size="sm" onClick={() => handleExport('csv')}>
                  <Download className="w-4 h-4" /> CSV
                </Button>
                <Button variant="secondary" size="sm" onClick={() => handleExport('xlsx')}>
                  <Download className="w-4 h-4" /> XLSX
                </Button>
              </>
            )}
          </>
        }
      />

      <Card className="p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
        <Select value={filters.campaign_id} onChange={(e) => { setFilters({ ...filters, campaign_id: e.target.value }); setPage(1); }}>
          <option value="">All Campaigns</option>
          {(campaigns || []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
        </Select>
        <Select value={filters.outcome} onChange={(e) => { setFilters({ ...filters, outcome: e.target.value }); setPage(1); }}>
          <option value="">All Outcomes</option>
          {['CONFIRMED', 'CANCELLED', 'NO_RESPONSE', 'NO_ANSWER', 'BUSY', 'FAILED', 'CARRIER_CANCELLED', 'INVALID_INPUT', 'BROADCAST_COMPLETED', 'REQUIRES_REVIEW'].map((o) => (
            <option key={o} value={o}>{o}</option>
          ))}
        </Select>
        <Input placeholder="Phone number..." value={filters.phone} onChange={(e) => { setFilters({ ...filters, phone: e.target.value }); setPage(1); }} />
        <Input type="number" min={1} placeholder="Attempt #" value={filters.attempt_number} onChange={(e) => { setFilters({ ...filters, attempt_number: e.target.value }); setPage(1); }} />
        <Input type="date" value={filters.from} onChange={(e) => { setFilters({ ...filters, from: e.target.value }); setPage(1); }} />
        <Input type="date" value={filters.to} onChange={(e) => { setFilters({ ...filters, to: e.target.value }); setPage(1); }} />
      </Card>

      <Card className="overflow-hidden">
        {isLoading ? (
          <div className="p-6 space-y-3">{Array.from({ length: 6 }).map((_, i) => <Skeleton key={i} className="h-10" />)}</div>
        ) : calls.length === 0 ? (
          <EmptyState title="No call attempts found" description="Launch a mock or live campaign to view call logs." icon={PhoneCall} />
        ) : (
          <>
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs">
                <thead className="bg-slate-50 dark:bg-slate-800/50 text-[#64748B] uppercase text-[11px]">
                  <tr>
                    <th className="px-4 py-3">Student</th>
                    <th className="px-4 py-3">Phone</th>
                    <th className="px-4 py-3">Campaign</th>
                    <th className="px-3 py-3">#</th>
                    <th className="px-4 py-3">Outcome / Status</th>
                    <th className="px-3 py-3">DTMF</th>
                    <th className="px-4 py-3">Duration</th>
                    <th className="px-4 py-3">Provider ID</th>
                    <th className="px-4 py-3">Started</th>
                    <th className="px-4 py-3 text-right">Details</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#E2E8F0] dark:divide-slate-800">
                  {calls.map((c) => (
                    <tr key={c.id} className="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                      <td className="px-4 py-3 font-medium">
                        {c.student_name}
                        {c.is_test_call && <span className="ml-1.5 text-[10px] px-1.5 py-0.5 rounded bg-indigo-50 text-[#E81140]">TEST</span>}
                      </td>
                      <td className="px-4 py-3 font-mono">{c.phone_number}</td>
                      <td className="px-4 py-3 max-w-[180px] truncate">{c.campaign_name}</td>
                      <td className="px-3 py-3">#{c.attempt_number}</td>
                      <td className="px-4 py-3">
                        <StatusBadge value={c.normalized_outcome || c.status} />
                      </td>
                      <td className="px-3 py-3 font-mono font-semibold">{c.dtmf_digit || '—'}</td>
                      <td className="px-4 py-3">{c.duration_seconds !== null ? `${c.duration_seconds}s` : '—'}</td>
                      <td className="px-4 py-3 font-mono text-[11px] text-[#64748B]">{c.provider_call_id || '—'}</td>
                      <td className="px-4 py-3 text-[#64748B]">{formatDateTime(c.started_at)}</td>
                      <td className="px-4 py-3 text-right">
                        <Button size="xs" variant="ghost" onClick={() => setSelectedCallId(c.id)}>
                          <Eye className="w-3.5 h-3.5" />
                        </Button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <Pagination meta={data?.meta} onPageChange={setPage} />
          </>
        )}
      </Card>

      <Modal open={!!selectedCallId} onClose={() => setSelectedCallId(null)} title="Call Attempt Trace" size="lg">
        {callDetail ? (
          <div className="space-y-4 text-xs">
            <div className="grid grid-cols-2 sm:grid-cols-3 gap-3">
              <div><span className="text-[#64748B]">Attempt UUID</span><p className="font-mono break-all">{callDetail.attempt_uuid}</p></div>
              <div><span className="text-[#64748B]">Phone</span><p className="font-mono font-semibold">{callDetail.phone_number}</p></div>
              <div><span className="text-[#64748B]">Mode</span><p><StatusBadge value={callDetail.execution_mode} /></p></div>
              <div><span className="text-[#64748B]">Status</span><p><StatusBadge value={callDetail.status} /></p></div>
              <div><span className="text-[#64748B]">Outcome</span><p><StatusBadge value={callDetail.normalized_outcome || 'pending'} /></p></div>
              <div><span className="text-[#64748B]">Callback Time</span><p>{formatDateTime(callDetail.callback_received_at)}</p></div>
            </div>
            {callDetail.error_message && (
              <div className="p-3 rounded-xl bg-red-50 text-[#DC2626]">{callDetail.error_message}</div>
            )}
            <div>
              <p className="font-semibold mb-1.5">Received Webhook Events ({(callDetail.webhook_events || []).length})</p>
              <div className="space-y-2">
                {(callDetail.webhook_events || []).map((w) => (
                  <div key={w.id} className="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 flex justify-between items-center">
                    <div>
                      <span className="font-mono font-semibold">{w.http_method}</span> • status: <code>{w.raw_status || '—'}</code> • digit: <code>{w.raw_digit || '—'}</code>
                      <p className="text-[11px] text-[#64748B]">{formatDateTime(w.received_at)}</p>
                    </div>
                    <StatusBadge value={w.processing_status} />
                  </div>
                ))}
              </div>
            </div>
          </div>
        ) : (
          <Skeleton className="h-40" />
        )}
      </Modal>
    </div>
  );
}
