import React, { useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { PlusCircle, Play, Pause, Square, Copy, Eye, Megaphone } from 'lucide-react';
import api, { extractErrorMessage } from '../services/api';
import { useAuth } from '../contexts/AuthContext';
import { useToast } from '../contexts/ToastContext';
import { formatDateTime, formatLabel } from '../utilities/formatters';
import { Button, Card, EmptyState, Input, PageHeader, Pagination, Select, Skeleton, StatusBadge } from '../components/ui/Primitives';

export default function CampaignsPage() {
  const { hasPermission } = useAuth();
  const toast = useToast();
  const queryClient = useQueryClient();

  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('');

  const { data, isLoading } = useQuery({
    queryKey: ['campaigns', page, search, status],
    queryFn: async () =>
      (await api.get('/campaigns', { params: { page, search: search || undefined, status: status || undefined } })).data,
    refetchInterval: 10000,
  });

  const actionMutation = useMutation({
    mutationFn: async ({ id, action }) => (await api.post(`/campaigns/${id}/${action}`)).data,
    onSuccess: (res) => {
      toast.success(res.message || 'Campaign updated.');
      queryClient.invalidateQueries({ queryKey: ['campaigns'] });
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  const campaigns = data?.data || [];

  return (
    <div className="space-y-5">
      <PageHeader
        title="Voice Marketing Campaigns"
        subtitle="Manage draft, scheduled, running, paused, and completed campaigns."
        actions={
          hasPermission('campaigns.manage') && (
            <Link to="/campaigns/create">
              <Button size="sm">
                <PlusCircle className="w-4 h-4" /> Create Campaign
              </Button>
            </Link>
          )
        }
      />

      <Card className="p-4 flex flex-wrap gap-3">
        <div className="flex-1 min-w-[220px]">
          <Input placeholder="Search campaigns by name..." value={search} onChange={(e) => { setSearch(e.target.value); setPage(1); }} />
        </div>
        <div className="w-48">
          <Select value={status} onChange={(e) => { setStatus(e.target.value); setPage(1); }}>
            <option value="">All Statuses</option>
            {['draft', 'scheduled', 'running', 'paused', 'completed', 'stopped', 'failed'].map((s) => (
              <option key={s} value={s}>{formatLabel(s)}</option>
            ))}
          </Select>
        </div>
      </Card>

      <Card className="overflow-hidden">
        {isLoading ? (
          <div className="p-6 space-y-3">{Array.from({ length: 5 }).map((_, i) => <Skeleton key={i} className="h-14" />)}</div>
        ) : campaigns.length === 0 ? (
          <EmptyState
            title="No campaigns yet"
            description="Create your first Bangla or English AI voice marketing campaign."
            icon={Megaphone}
            action={
              hasPermission('campaigns.manage') && (
                <Link to="/campaigns/create"><Button size="sm">Create Campaign</Button></Link>
              )
            }
          />
        ) : (
          <>
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs">
                <thead className="bg-slate-50 dark:bg-slate-800/50 text-[#64748B] uppercase text-[11px]">
                  <tr>
                    <th className="px-5 py-3">Campaign</th>
                    <th className="px-4 py-3">Mode</th>
                    <th className="px-4 py-3">Status</th>
                    <th className="px-4 py-3">Progress</th>
                    <th className="px-4 py-3">Confirmed / Cancelled</th>
                    <th className="px-4 py-3">Created</th>
                    <th className="px-4 py-3 text-right">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#E2E8F0] dark:divide-slate-800">
                  {campaigns.map((c) => {
                    const eligible = c.eligible_count || c.eligible_recipients_count || 0;
                    const attempted = c.attempted_count || 0;
                    const pct = eligible > 0 ? Math.min(100, Math.round((attempted / eligible) * 100)) : 0;

                    return (
                      <tr key={c.id} className="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                        <td className="px-5 py-3.5">
                          <Link to={`/campaigns/${c.id}`} className="font-semibold text-sm text-[#0F172A] dark:text-white hover:text-[#6366F1]">
                            {c.name}
                          </Link>
                          <p className="text-[11px] text-[#64748B]">{formatLabel(c.type)} • {c.language.toUpperCase()}</p>
                        </td>
                        <td className="px-4 py-3.5"><StatusBadge value={c.execution_mode} /></td>
                        <td className="px-4 py-3.5"><StatusBadge value={c.status} /></td>
                        <td className="px-4 py-3.5 w-40">
                          <div className="flex justify-between text-[11px] mb-1">
                            <span>{attempted} / {eligible}</span>
                            <span className="font-semibold">{pct}%</span>
                          </div>
                          <div className="h-2 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                            <div className="h-full bg-[#6366F1] rounded-full" style={{ width: `${pct}%` }} />
                          </div>
                        </td>
                        <td className="px-4 py-3.5">
                          <span className="text-[#16A34A] font-semibold">{c.confirmed_count ?? 0}</span>
                          <span className="text-[#64748B] mx-1">/</span>
                          <span className="text-[#DC2626] font-semibold">{c.cancelled_count ?? 0}</span>
                        </td>
                        <td className="px-4 py-3.5 text-[#64748B]">{formatDateTime(c.created_at)}</td>
                        <td className="px-4 py-3.5 text-right">
                          <div className="inline-flex items-center gap-1">
                            <Link to={`/campaigns/${c.id}`}>
                              <Button variant="ghost" size="xs" title="View details"><Eye className="w-3.5 h-3.5" /></Button>
                            </Link>
                            {hasPermission('campaigns.control') && c.status === 'running' && (
                              <Button variant="ghost" size="xs" title="Pause" onClick={() => actionMutation.mutate({ id: c.id, action: 'pause' })}>
                                <Pause className="w-3.5 h-3.5 text-[#D97706]" />
                              </Button>
                            )}
                            {hasPermission('campaigns.control') && c.status === 'paused' && (
                              <Button variant="ghost" size="xs" title="Resume" onClick={() => actionMutation.mutate({ id: c.id, action: 'resume' })}>
                                <Play className="w-3.5 h-3.5 text-[#16A34A]" />
                              </Button>
                            )}
                            {hasPermission('campaigns.control') && ['running', 'paused', 'scheduled'].includes(c.status) && (
                              <Button variant="ghost" size="xs" title="Stop future calls" onClick={() => actionMutation.mutate({ id: c.id, action: 'stop' })}>
                                <Square className="w-3.5 h-3.5 text-[#DC2626]" />
                              </Button>
                            )}
                            {hasPermission('campaigns.manage') && (
                              <Button variant="ghost" size="xs" title="Duplicate" onClick={() => actionMutation.mutate({ id: c.id, action: 'duplicate' })}>
                                <Copy className="w-3.5 h-3.5" />
                              </Button>
                            )}
                          </div>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
            <Pagination meta={data?.meta} onPageChange={setPage} />
          </>
        )}
      </Card>
    </div>
  );
}
