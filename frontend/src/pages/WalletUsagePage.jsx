import React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Wallet, RefreshCw, AlertTriangle } from 'lucide-react';
import api, { extractErrorMessage } from '../services/api';
import { useToast } from '../contexts/ToastContext';
import { formatCurrency, formatDateTime } from '../utilities/formatters';
import { Button, Card, PageHeader, Skeleton, StatusBadge } from '../components/ui/Primitives';

export default function WalletUsagePage() {
  const toast = useToast();
  const queryClient = useQueryClient();

  const { data, isLoading } = useQuery({
    queryKey: ['wallet-usage'],
    queryFn: async () => (await api.get('/wallet/usage')).data.data,
  });

  const syncMutation = useMutation({
    mutationFn: async () => (await api.get('/integrations/epbx/balance')).data,
    onSuccess: (res) => {
      toast.success(res.message);
      queryClient.invalidateQueries({ queryKey: ['wallet-usage'] });
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  if (isLoading) return <Skeleton className="h-80" />;

  const snap = data?.latest_snapshot;
  const currency = data?.usage?.currency || 'BDT';

  return (
    <div className="space-y-6">
      <PageHeader
        title="Wallet & Call Usage"
        subtitle="Synchronized ePBX Global & SIP Trunk balances alongside clearly separated actual vs estimated call charges."
        actions={
          <Button size="sm" loading={syncMutation.isPending} onClick={() => syncMutation.mutate()}>
            <RefreshCw className="w-4 h-4" /> Sync Balances Now
          </Button>
        }
      />

      {data?.low_balance_warning && (
        <div className="flex items-center gap-2.5 p-4 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-900 text-xs text-amber-800 dark:text-amber-300">
          <AlertTriangle className="w-4 h-4 shrink-0" />
          <span>
            <strong>Low Balance Warning:</strong> Available global wallet balance is at or below the configured threshold ({formatCurrency(data.balance_warning_threshold, currency)}).
          </span>
        </div>
      )}

      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <Card className="p-5">
          <p className="text-xs uppercase font-semibold text-[#64748B]">Main Wallet Balance (Global)</p>
          <p className="text-2xl font-bold mt-1.5 text-[#0F172A] dark:text-white">{formatCurrency(snap?.global_balance, currency)}</p>
          <p className="text-[11px] text-[#64748B] mt-1">Last sync: {formatDateTime(snap?.fetched_at)}</p>
        </Card>
        <Card className="p-5">
          <p className="text-xs uppercase font-semibold text-[#64748B]">SIP Trunk Balance (IP)</p>
          <p className="text-2xl font-bold mt-1.5 text-[#6366F1]">{formatCurrency(snap?.ip_balance, currency)}</p>
          <p className="text-[11px] text-[#64748B] mt-1">Mode: {(data?.mode || 'mock').toUpperCase()}</p>
        </Card>
        <Card className="p-5">
          <p className="text-xs uppercase font-semibold text-[#64748B]">Confirmed Actual Charges</p>
          <p className="text-2xl font-bold mt-1.5 text-[#16A34A]">{formatCurrency(data?.usage?.confirmed_actual_charges, currency)}</p>
          <p className="text-[11px] text-[#64748B] mt-1">{data?.usage?.total_call_minutes ?? 0} billed minutes</p>
        </Card>
        <Card className="p-5">
          <p className="text-xs uppercase font-semibold text-[#64748B]">Estimated Charges (Non-Billed)</p>
          <p className="text-2xl font-bold mt-1.5 text-[#D97706]">{formatCurrency(data?.usage?.estimated_charges, currency)}</p>
          <p className="text-[11px] text-[#64748B] mt-1">
            Manual rate: {data?.estimated_rate_per_minute ? `${formatCurrency(data.estimated_rate_per_minute, currency)}/min` : 'Not configured'}
          </p>
        </Card>
      </div>

      <Card className="overflow-hidden">
        <div className="px-5 py-4 border-b border-[#E2E8F0] dark:border-slate-800 flex items-center gap-2">
          <Wallet className="w-4 h-4 text-[#6366F1]" />
          <h2 className="text-sm font-semibold">Balance Synchronization History</h2>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 dark:bg-slate-800/50 text-[#64748B] uppercase text-[11px]">
              <tr>
                <th className="px-5 py-3">Timestamp</th>
                <th className="px-4 py-3">Mode</th>
                <th className="px-4 py-3">Global Balance</th>
                <th className="px-4 py-3">IP Balance</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3">Notes</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#E2E8F0] dark:divide-slate-800">
              {(data?.history || []).length === 0 ? (
                <tr><td colSpan={6} className="px-5 py-8 text-center text-[#64748B]">No balance snapshots recorded yet. Click Sync Balances Now.</td></tr>
              ) : (
                data.history.map((h) => (
                  <tr key={h.id}>
                    <td className="px-5 py-3">{formatDateTime(h.fetched_at)}</td>
                    <td className="px-4 py-3"><StatusBadge value={h.mode} /></td>
                    <td className="px-4 py-3 font-semibold">{formatCurrency(h.global_balance, h.currency)}</td>
                    <td className="px-4 py-3">{formatCurrency(h.ip_balance, h.currency)}</td>
                    <td className="px-4 py-3"><StatusBadge value={h.status} /></td>
                    <td className="px-4 py-3 text-[#DC2626]">{h.error_message || (h.raw_summary?.simulated ? 'Simulated mock balance' : 'Synced')}</td>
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
