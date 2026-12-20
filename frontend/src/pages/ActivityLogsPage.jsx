import React, { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { ScrollText } from 'lucide-react';
import api from '../services/api';
import { formatDateTime } from '../utilities/formatters';
import { Card, EmptyState, Input, PageHeader, Pagination, Skeleton } from '../components/ui/Primitives';

export default function ActivityLogsPage() {
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');

  const { data, isLoading } = useQuery({
    queryKey: ['activity-logs', page, search],
    queryFn: async () => (await api.get('/activity-logs', { params: { page, search: search || undefined } })).data,
  });

  const logs = data?.data || [];

  return (
    <div className="space-y-5">
      <PageHeader title="System Activity & Audit Logs" subtitle="Immutable log of authentication, campaign controls, exports, and credential changes." />

      <Card className="p-4">
        <Input placeholder="Filter activity description..." value={search} onChange={(e) => { setSearch(e.target.value); setPage(1); }} />
      </Card>

      <Card className="overflow-hidden">
        {isLoading ? (
          <div className="p-6"><Skeleton className="h-48" /></div>
        ) : logs.length === 0 ? (
          <EmptyState title="No activity logs yet" icon={ScrollText} />
        ) : (
          <>
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs">
                <thead className="bg-slate-50 dark:bg-slate-800/50 text-[#64748B] uppercase text-[11px]">
                  <tr>
                    <th className="px-5 py-3">Timestamp (Asia/Dhaka)</th>
                    <th className="px-4 py-3">Actor</th>
                    <th className="px-4 py-3">Action</th>
                    <th className="px-4 py-3">Description</th>
                    <th className="px-4 py-3">IP Address</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#E2E8F0] dark:divide-slate-800">
                  {logs.map((l) => (
                    <tr key={l.id}>
                      <td className="px-5 py-3 text-[#64748B] whitespace-nowrap">{formatDateTime(l.created_at)}</td>
                      <td className="px-4 py-3 font-medium">{l.user?.name || 'System'}</td>
                      <td className="px-4 py-3 font-mono text-[11px] text-[#6366F1]">{l.action}</td>
                      <td className="px-4 py-3">{l.description}</td>
                      <td className="px-4 py-3 font-mono text-[#64748B]">{l.ip_address || '—'}</td>
                    </tr>
                  ))}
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
