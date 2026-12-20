import React, { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, MessageSquarePlus, UserCheck, Users, Calendar } from 'lucide-react';
import api, { downloadApiFile, extractErrorMessage } from '../services/api';
import { useAuth } from '../contexts/AuthContext';
import { useToast } from '../contexts/ToastContext';
import { FOLLOW_UP_STATUSES, formatDateTime } from '../utilities/formatters';
import { Button, Card, EmptyState, Input, Modal, PageHeader, Pagination, Select, Skeleton, StatusBadge, Textarea } from '../components/ui/Primitives';

export default function FollowUpsPage({ defaultTab = 'leads' }) {
  const { hasPermission } = useAuth();
  const toast = useToast();
  const queryClient = useQueryClient();

  const [tab, setTab] = useState(defaultTab);
  const [page, setPage] = useState(1);
  const [filters, setFilters] = useState({ campaign_id: '', status: '', due: defaultTab === 'tasks' ? 'upcoming' : '', search: '' });
  const [activeLead, setActiveLead] = useState(null);
  const [noteText, setNoteText] = useState('');
  const [nextDate, setNextDate] = useState('');

  const { data, isLoading } = useQuery({
    queryKey: ['follow-ups', page, filters],
    queryFn: async () =>
      (await api.get('/follow-ups', {
        params: { page, ...Object.fromEntries(Object.entries(filters).filter(([, v]) => v)) },
      })).data,
  });

  const { data: workload } = useQuery({
    queryKey: ['follow-up-workload'],
    queryFn: async () => (await api.get('/follow-ups/workload')).data.data,
  });

  const { data: campaigns } = useQuery({
    queryKey: ['campaigns-mini'],
    queryFn: async () => (await api.get('/campaigns', { params: { per_page: 50 } })).data.data,
  });

  const updateMutation = useMutation({
    mutationFn: async ({ id, payload }) => (await api.put(`/follow-ups/${id}`, payload)).data,
    onSuccess: () => {
      toast.success('Follow-up lead updated.');
      queryClient.invalidateQueries({ queryKey: ['follow-ups'] });
      queryClient.invalidateQueries({ queryKey: ['follow-up-workload'] });
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  const noteMutation = useMutation({
    mutationFn: async ({ id, note }) => (await api.post(`/follow-ups/${id}/notes`, { note })).data,
    onSuccess: (res) => {
      toast.success('Note added.');
      setNoteText('');
      setActiveLead((prev) => (prev ? { ...prev, notes: [res.data, ...(prev.notes || [])] } : prev));
      queryClient.invalidateQueries({ queryKey: ['follow-ups'] });
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  const leads = data?.data || [];

  return (
    <div className="space-y-6">
      <PageHeader
        title={tab === 'tasks' ? 'Follow-up Tasks & Schedule' : 'Interested Students CRM'}
        subtitle="Students who pressed 1 are automatically placed here (deduplicated per campaign). Press 1 represents interest — update Enrolled manually after actual enrollment."
        actions={
          <>
            <div className="inline-flex rounded-xl border border-[#E2E8F0] dark:border-slate-800 bg-white dark:bg-slate-900 p-1">
              <button
                type="button"
                onClick={() => { setTab('leads'); setFilters((f) => ({ ...f, due: '' })); }}
                className={`px-3 py-1.5 text-xs font-medium rounded-lg ${tab === 'leads' ? 'bg-[#6366F1] text-white' : 'text-[#64748B]'}`}
              >
                All Leads
              </button>
              <button
                type="button"
                onClick={() => { setTab('tasks'); setFilters((f) => ({ ...f, due: 'overdue' })); }}
                className={`px-3 py-1.5 text-xs font-medium rounded-lg ${tab === 'tasks' ? 'bg-[#6366F1] text-white' : 'text-[#64748B]'}`}
              >
                Overdue Tasks
              </button>
              <button
                type="button"
                onClick={() => setTab('workload')}
                className={`px-3 py-1.5 text-xs font-medium rounded-lg ${tab === 'workload' ? 'bg-[#6366F1] text-white' : 'text-[#64748B]'}`}
              >
                Agent Workload
              </button>
            </div>
            {hasPermission('reports.export') && (
              <Button
                variant="secondary"
                size="sm"
                onClick={() => downloadApiFile('/follow-ups/export?format=csv', 'nexcall-interested-students.csv')}
              >
                <Download className="w-4 h-4" /> Export CSV
              </Button>
            )}
          </>
        }
      />

      {tab === 'workload' ? (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
          {(workload || []).map((agent) => (
            <Card key={agent.id} className="p-5 space-y-3">
              <div className="flex items-center gap-3">
                <div className="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-950/50 text-[#6366F1] flex items-center justify-center font-bold">
                  {agent.name.charAt(0)}
                </div>
                <div>
                  <p className="font-semibold text-sm">{agent.name}</p>
                  <p className="text-xs text-[#64748B]">{agent.email}</p>
                </div>
              </div>
              <div className="grid grid-cols-3 gap-2 pt-2 border-t border-[#E2E8F0] dark:border-slate-800 text-center text-xs">
                <div><p className="text-[#64748B]">Open</p><p className="text-base font-bold text-[#6366F1]">{agent.open_count}</p></div>
                <div><p className="text-[#64748B]">Overdue</p><p className="text-base font-bold text-[#DC2626]">{agent.overdue_count}</p></div>
                <div><p className="text-[#64748B]">Enrolled</p><p className="text-base font-bold text-[#16A34A]">{agent.enrolled_count}</p></div>
              </div>
            </Card>
          ))}
        </div>
      ) : (
        <>
          <Card className="p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <Input placeholder="Search student name or phone..." value={filters.search} onChange={(e) => setFilters({ ...filters, search: e.target.value })} />
            <Select value={filters.campaign_id} onChange={(e) => setFilters({ ...filters, campaign_id: e.target.value })}>
              <option value="">All Campaigns</option>
              {(campaigns || []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </Select>
            <Select value={filters.status} onChange={(e) => setFilters({ ...filters, status: e.target.value })}>
              <option value="">All Follow-up Statuses</option>
              {FOLLOW_UP_STATUSES.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
            </Select>
            <Select value={filters.due} onChange={(e) => setFilters({ ...filters, due: e.target.value })}>
              <option value="">Any Due Date</option>
              <option value="overdue">Past Due</option>
              <option value="today">Due Today</option>
              <option value="upcoming">Upcoming</option>
            </Select>
          </Card>

          <Card className="overflow-hidden">
            {isLoading ? (
              <div className="p-6 space-y-3">{Array.from({ length: 5 }).map((_, i) => <Skeleton key={i} className="h-12" />)}</div>
            ) : leads.length === 0 ? (
              <EmptyState title="No interested leads yet" description="Students who press 1 during IVR campaigns automatically appear here." icon={UserCheck} />
            ) : (
              <>
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-xs">
                    <thead className="bg-slate-50 dark:bg-slate-800/50 text-[#64748B] uppercase text-[11px]">
                      <tr>
                        <th className="px-5 py-3">Student</th>
                        <th className="px-4 py-3">Campaign</th>
                        <th className="px-4 py-3">Assigned Agent</th>
                        <th className="px-4 py-3">Lead Status</th>
                        <th className="px-4 py-3">Next Follow-up</th>
                        <th className="px-4 py-3 text-right">Notes & Schedule</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-[#E2E8F0] dark:divide-slate-800">
                      {leads.map((lead) => (
                        <tr key={lead.id} className="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                          <td className="px-5 py-3">
                            <p className="font-semibold">{lead.student?.full_name}</p>
                            <p className="text-[11px] font-mono text-[#64748B]">{lead.student?.mobile_number}</p>
                          </td>
                          <td className="px-4 py-3 max-w-[180px] truncate">{lead.campaign_name}</td>
                          <td className="px-4 py-3">
                            {hasPermission('followups.assign') ? (
                              <select
                                value={lead.assigned_to || ''}
                                onChange={(e) =>
                                  updateMutation.mutate({
                                    id: lead.id,
                                    payload: { assigned_to: e.target.value ? Number(e.target.value) : null },
                                  })
                                }
                                className="rounded-lg border border-[#E2E8F0] dark:border-slate-700 bg-white dark:bg-slate-950 px-2 py-1 text-xs"
                              >
                                <option value="">Unassigned</option>
                                {(workload || []).map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}
                              </select>
                            ) : (
                              <span>{lead.assignee?.name || 'Unassigned'}</span>
                            )}
                          </td>
                          <td className="px-4 py-3">
                            {hasPermission('followups.manage') ? (
                              <select
                                value={lead.status}
                                onChange={(e) => updateMutation.mutate({ id: lead.id, payload: { status: e.target.value } })}
                                className="rounded-lg border border-[#E2E8F0] dark:border-slate-700 bg-white dark:bg-slate-950 px-2 py-1 text-xs font-medium"
                              >
                                {FOLLOW_UP_STATUSES.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
                              </select>
                            ) : (
                              <StatusBadge value={lead.status} />
                            )}
                          </td>
                          <td className="px-4 py-3 text-[#64748B]">{formatDateTime(lead.next_follow_up_at)}</td>
                          <td className="px-4 py-3 text-right">
                            <Button
                              size="xs"
                              variant="secondary"
                              onClick={() => {
                                setActiveLead(lead);
                                setNextDate(lead.next_follow_up_at ? lead.next_follow_up_at.slice(0, 16) : '');
                              }}
                            >
                              <MessageSquarePlus className="w-3.5 h-3.5" /> Notes ({(lead.notes || []).length})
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
        </>
      )}

      <Modal
        open={!!activeLead}
        onClose={() => setActiveLead(null)}
        title={`Follow-up: ${activeLead?.student?.full_name || ''}`}
        subtitle={`${activeLead?.student?.mobile_number || ''} • ${activeLead?.campaign_name || ''}`}
      >
        {activeLead && (
          <div className="space-y-5">
            <div className="flex items-end gap-2">
              <div className="flex-1">
                <Input
                  label="Schedule Next Follow-up Date"
                  type="datetime-local"
                  value={nextDate}
                  onChange={(e) => setNextDate(e.target.value)}
                />
              </div>
              <Button
                size="sm"
                onClick={() =>
                  updateMutation.mutate({
                    id: activeLead.id,
                    payload: { next_follow_up_at: nextDate || null },
                  })
                }
              >
                <Calendar className="w-3.5 h-3.5" /> Save Date
              </Button>
            </div>

            <form
              onSubmit={(e) => {
                e.preventDefault();
                if (!noteText.trim()) return;
                noteMutation.mutate({ id: activeLead.id, note: noteText });
              }}
              className="space-y-2"
            >
              <Textarea
                label="Add Staff Call / Follow-up Note"
                rows={3}
                placeholder="Record conversation details, questions asked, or next steps..."
                value={noteText}
                onChange={(e) => setNoteText(e.target.value)}
              />
              <Button type="submit" size="sm" loading={noteMutation.isPending}>Add Note</Button>
            </form>

            <div className="space-y-2 max-h-60 overflow-y-auto pt-2 border-t border-[#E2E8F0] dark:border-slate-800">
              {(activeLead.notes || []).length === 0 ? (
                <p className="text-xs text-[#64748B]">No notes yet.</p>
              ) : (
                activeLead.notes.map((n) => (
                  <div key={n.id} className="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 text-xs">
                    <p>{n.note}</p>
                    <p className="text-[11px] text-[#64748B] mt-1">{n.author_name || n.author?.name} • {formatDateTime(n.created_at)}</p>
                  </div>
                ))
              )}
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}
