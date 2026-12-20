import React, { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ShieldBan, Plus, Trash2 } from 'lucide-react';
import api, { extractErrorMessage } from '../services/api';
import { useAuth } from '../contexts/AuthContext';
import { useToast } from '../contexts/ToastContext';
import { formatDateTime } from '../utilities/formatters';
import { Button, Card, EmptyState, Input, Modal, PageHeader, Pagination, Skeleton } from '../components/ui/Primitives';

export default function SuppressionListPage() {
  const { hasPermission } = useAuth();
  const toast = useToast();
  const queryClient = useQueryClient();

  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [open, setOpen] = useState(false);
  const [form, setForm] = useState({ phone_number: '', reason: '' });

  const { data, isLoading } = useQuery({
    queryKey: ['suppression', page, search],
    queryFn: async () => (await api.get('/suppression', { params: { page, search: search || undefined } })).data,
  });

  const addMutation = useMutation({
    mutationFn: async () => api.post('/suppression', form),
    onSuccess: () => {
      toast.success('Number added to global suppression list.');
      setOpen(false);
      setForm({ phone_number: '', reason: '' });
      queryClient.invalidateQueries({ queryKey: ['suppression'] });
      queryClient.invalidateQueries({ queryKey: ['students'] });
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  const removeMutation = useMutation({
    mutationFn: async (id) => api.delete(`/suppression/${id}`),
    onSuccess: () => {
      toast.success('Removed from suppression list.');
      queryClient.invalidateQueries({ queryKey: ['suppression'] });
    },
  });

  const rows = data?.data || [];

  return (
    <div className="space-y-5">
      <PageHeader
        title="Global Suppression List (Do Not Call)"
        subtitle="Suppressed phone numbers are automatically blocked across every campaign and retry."
        actions={
          hasPermission('suppression.manage') && (
            <Button size="sm" variant="danger" onClick={() => setOpen(true)}>
              <Plus className="w-4 h-4" /> Add Suppression
            </Button>
          )
        }
      />

      <Card className="p-4">
        <Input
          placeholder="Search suppressed phone number or reason..."
          value={search}
          onChange={(e) => { setSearch(e.target.value); setPage(1); }}
        />
      </Card>

      <Card className="overflow-hidden">
        {isLoading ? (
          <div className="p-6 space-y-3">{Array.from({ length: 4 }).map((_, i) => <Skeleton key={i} className="h-10" />)}</div>
        ) : rows.length === 0 ? (
          <EmptyState title="No suppressed numbers" description="Contacts who request permanent opt-out appear here." icon={ShieldBan} />
        ) : (
          <>
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs">
                <thead className="bg-slate-50 dark:bg-slate-800/50 text-[#64748B] uppercase text-[11px]">
                  <tr>
                    <th className="px-5 py-3">Phone Number</th>
                    <th className="px-4 py-3">Student</th>
                    <th className="px-4 py-3">Reason</th>
                    <th className="px-4 py-3">Source</th>
                    <th className="px-4 py-3">Suppressed At</th>
                    <th className="px-4 py-3 text-right">Action</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#E2E8F0] dark:divide-slate-800">
                  {rows.map((r) => (
                    <tr key={r.id}>
                      <td className="px-5 py-3 font-mono font-semibold text-[#DC2626]">{r.phone_number}</td>
                      <td className="px-4 py-3">{r.student_name || '—'}</td>
                      <td className="px-4 py-3">{r.reason}</td>
                      <td className="px-4 py-3 uppercase text-[10px] font-semibold text-[#64748B]">{r.source}</td>
                      <td className="px-4 py-3 text-[#64748B]">{formatDateTime(r.suppressed_at)}</td>
                      <td className="px-4 py-3 text-right">
                        {hasPermission('suppression.manage') && (
                          <Button size="xs" variant="ghost" onClick={() => removeMutation.mutate(r.id)}>
                            <Trash2 className="w-3.5 h-3.5 text-[#DC2626]" />
                          </Button>
                        )}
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

      <Modal open={open} onClose={() => setOpen(false)} title="Add Number to Global Suppression" size="sm">
        <form
          onSubmit={(e) => {
            e.preventDefault();
            addMutation.mutate();
          }}
          className="space-y-4"
        >
          <Input
            label="Bangladeshi Mobile Number *"
            required
            placeholder="01712345678"
            value={form.phone_number}
            onChange={(e) => setForm({ ...form, phone_number: e.target.value })}
          />
          <Input
            label="Reason *"
            required
            placeholder="e.g., Permanent opt-out requested by student"
            value={form.reason}
            onChange={(e) => setForm({ ...form, reason: e.target.value })}
          />
          <div className="flex justify-end gap-2">
            <Button variant="secondary" onClick={() => setOpen(false)}>Cancel</Button>
            <Button type="submit" variant="danger" loading={addMutation.isPending}>Suppress Number</Button>
          </div>
        </form>
      </Modal>
    </div>
  );
}
