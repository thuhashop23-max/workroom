import React, { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Plug, Copy, RefreshCw, PhoneCall, ShieldCheck, Activity, Save } from 'lucide-react';
import api, { extractErrorMessage } from '../services/api';
import { useAuth } from '../contexts/AuthContext';
import { useToast } from '../contexts/ToastContext';
import { formatCurrency, formatDateTime } from '../utilities/formatters';
import { Button, Card, Input, PageHeader, Select, Skeleton, StatusBadge } from '../components/ui/Primitives';

export default function EpbxIntegrationPage() {
  const { setEpbxMode } = useAuth();
  const toast = useToast();
  const queryClient = useQueryClient();

  const [form, setForm] = useState({
    mode: 'mock',
    base_url: 'https://epbx.bd/api/v1',
    api_token: '',
    caller_id: '',
    webhook_base_url: '',
    calls_per_minute: 10,
    max_concurrent_calls: 1,
    balance_warning_threshold: 100,
    estimated_rate_per_minute: '',
    retry_enabled_default: false,
    retry_max_attempts_default: 2,
    retry_delay_minutes_default: 30,
  });

  const [testPhone, setTestPhone] = useState('');
  const [confirmTest, setConfirmTest] = useState(false);

  const { data: config, isLoading } = useQuery({
    queryKey: ['epbx-config'],
    queryFn: async () => (await api.get('/integrations/epbx')).data.data,
  });

  const { data: webhooksRes, refetch: refetchWebhooks } = useQuery({
    queryKey: ['webhook-events'],
    queryFn: async () => (await api.get('/webhooks/events')).data,
  });

  useEffect(() => {
    if (!config) return;
    setForm((prev) => ({
      ...prev,
      mode: config.mode || 'mock',
      base_url: config.base_url || 'https://epbx.bd/api/v1',
      api_token: '',
      caller_id: config.caller_id || '',
      webhook_base_url: config.webhook_base_url || '',
      calls_per_minute: config.calls_per_minute ?? 10,
      max_concurrent_calls: config.max_concurrent_calls ?? 1,
      balance_warning_threshold: config.balance_warning_threshold ?? 100,
      estimated_rate_per_minute: config.estimated_rate_per_minute ?? '',
      retry_enabled_default: !!config.retry_enabled_default,
      retry_max_attempts_default: config.retry_max_attempts_default ?? 2,
      retry_delay_minutes_default: config.retry_delay_minutes_default ?? 30,
    }));
  }, [config]);

  const saveMutation = useMutation({
    mutationFn: async () =>
      (await api.put('/integrations/epbx', {
        ...form,
        api_token: form.api_token.trim() || undefined,
        estimated_rate_per_minute: form.estimated_rate_per_minute !== '' ? Number(form.estimated_rate_per_minute) : null,
      })).data,
    onSuccess: (res) => {
      toast.success('ePBX configuration saved securely.');
      setEpbxMode(res.data.mode);
      setForm((f) => ({ ...f, api_token: '' }));
      queryClient.invalidateQueries({ queryKey: ['epbx-config'] });
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  const testConnMutation = useMutation({
    mutationFn: async () => (await api.post('/integrations/epbx/test')).data,
    onSuccess: (res) => {
      toast.success(res.message);
      queryClient.invalidateQueries({ queryKey: ['epbx-config'] });
    },
    onError: (err) => {
      toast.error(extractErrorMessage(err));
      queryClient.invalidateQueries({ queryKey: ['epbx-config'] });
    },
  });

  const refreshBalMutation = useMutation({
    mutationFn: async () => (await api.get('/integrations/epbx/balance')).data,
    onSuccess: (res) => {
      toast.success(res.message);
      queryClient.invalidateQueries({ queryKey: ['epbx-config'] });
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  const testCallMutation = useMutation({
    mutationFn: async () =>
      (await api.post('/integrations/epbx/test-call', { phone_number: testPhone, confirm_test_call: confirmTest })).data,
    onSuccess: (res) => {
      toast.success(res.message);
      queryClient.invalidateQueries({ queryKey: ['epbx-config'] });
      refetchWebhooks();
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  if (isLoading) return <Skeleton className="h-96" />;

  const copyWebhookUrl = () => {
    navigator.clipboard?.writeText(config?.webhook_endpoint_url || '');
    toast.success('Webhook endpoint URL copied.');
  };

  return (
    <div className="space-y-6">
      <PageHeader
        title="ePBX Integration & Webhook Monitor"
        subtitle="Super Admin console for official ePBX REST API (v1) credentials, SSRF-allowlisted host, and callback health."
        actions={
          <>
            <Button variant="secondary" size="sm" loading={testConnMutation.isPending} onClick={() => testConnMutation.mutate()}>
              <Plug className="w-4 h-4" /> Test Connection
            </Button>
            <Button variant="secondary" size="sm" loading={refreshBalMutation.isPending} onClick={() => refreshBalMutation.mutate()}>
              <RefreshCw className="w-4 h-4" /> Refresh Balance
            </Button>
          </>
        }
      />

      {/* Status Overview Row */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <Card className="p-4">
          <p className="text-[11px] uppercase font-semibold text-[#64748B]">Active Mode</p>
          <div className="mt-2"><StatusBadge value={config?.mode || 'mock'} /></div>
          <p className="text-[11px] text-[#64748B] mt-2">Default is MOCK for safety</p>
        </Card>
        <Card className="p-4">
          <p className="text-[11px] uppercase font-semibold text-[#64748B]">Connection Status</p>
          <div className="mt-2"><StatusBadge value={config?.last_connection_status || 'untested'} /></div>
          <p className="text-[11px] text-[#64748B] mt-2">Tested: {formatDateTime(config?.last_connection_tested_at)}</p>
        </Card>
        <Card className="p-4">
          <p className="text-[11px] uppercase font-semibold text-[#64748B]">Last Webhook</p>
          <p className="text-sm font-semibold mt-2">{formatDateTime(config?.last_webhook_received_at)}</p>
          <p className="text-[11px] text-[#64748B] mt-1">Rejected (24h): {webhooksRes?.stats?.rejected_24h ?? 0}</p>
        </Card>
        <Card className="p-4">
          <p className="text-[11px] uppercase font-semibold text-[#64748B]">Latest Balance</p>
          <p className="text-lg font-bold mt-1">{formatCurrency(config?.latest_balance?.global_balance, config?.latest_balance?.currency)}</p>
          <p className="text-[11px] text-[#64748B]">IP Trunk: {formatCurrency(config?.latest_balance?.ip_balance, config?.latest_balance?.currency)}</p>
        </Card>
      </div>

      {config?.last_connection_error && (
        <div className="p-4 rounded-2xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-900 text-xs text-[#DC2626]">
          <strong>Last Connection Error:</strong> {config.last_connection_error}
        </div>
      )}

      {/* Configuration Form */}
      <Card className="p-6">
        <form
          onSubmit={(e) => {
            e.preventDefault();
            saveMutation.mutate();
          }}
          className="space-y-5"
        >
          <div className="flex items-center justify-between border-b border-[#E2E8F0] dark:border-slate-800 pb-3">
            <h2 className="text-base font-semibold flex items-center gap-2">
              <ShieldCheck className="w-5 h-5 text-[#6366F1]" /> Provider Credentials & Throttling
            </h2>
            {config?.has_api_token && (
              <span className="text-xs font-mono px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800">
                Saved Token: {config.masked_api_token}
              </span>
            )}
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <Select label="Operating Mode *" value={form.mode} onChange={(e) => setForm({ ...form, mode: e.target.value })}>
              <option value="mock">MOCK MODE (Simulated — Zero Billable Calls)</option>
              <option value="live">LIVE MODE (Real ePBX Telephony)</option>
            </Select>
            <Input
              label="Official ePBX API Base URL *"
              value={form.base_url}
              onChange={(e) => setForm({ ...form, base_url: e.target.value })}
              hint={`Allowlisted hosts: ${(config?.allowed_hosts || []).join(', ')}`}
            />
            <Input
              label="Tenant API Token (Leave blank to keep saved)"
              type="password"
              placeholder={config?.has_api_token ? '•••••••••••• (encrypted in DB)' : 'Paste Bearer token'}
              value={form.api_token}
              onChange={(e) => setForm({ ...form, api_token: e.target.value })}
              hint="Stored encrypted with Laravel Crypt; never exposed to the browser."
            />
            <Input
              label="Authorized Caller ID (Optional)"
              placeholder="e.g., 09612XXXXXX"
              value={form.caller_id}
              onChange={(e) => setForm({ ...form, caller_id: e.target.value })}
            />
            <div className="md:col-span-2 flex items-end gap-2">
              <div className="flex-1">
                <Input
                  label="Public Webhook Base URL (HTTPS required for Live)"
                  placeholder="https://nexcall.novonex.tech"
                  value={form.webhook_base_url}
                  onChange={(e) => setForm({ ...form, webhook_base_url: e.target.value })}
                  hint={`Callback Route: ${config?.webhook_endpoint_url || ''}`}
                />
              </div>
              <Button variant="secondary" size="md" onClick={copyWebhookUrl}>
                <Copy className="w-4 h-4" /> Copy Webhook URL
              </Button>
            </div>
            <Input
              label="Calls Per Minute (Rate Limit)"
              type="number"
              min={1}
              max={120}
              value={form.calls_per_minute}
              onChange={(e) => setForm({ ...form, calls_per_minute: Number(e.target.value) })}
            />
            <Input
              label="Max Concurrent Calls (Channel Capacity)"
              type="number"
              min={1}
              max={50}
              value={form.max_concurrent_calls}
              onChange={(e) => setForm({ ...form, max_concurrent_calls: Number(e.target.value) })}
            />
            <Input
              label="Low Balance Warning Threshold (BDT)"
              type="number"
              min={0}
              value={form.balance_warning_threshold}
              onChange={(e) => setForm({ ...form, balance_warning_threshold: Number(e.target.value) })}
            />
            <Input
              label="Verified Manual Rate per Minute (Optional, BDT)"
              type="number"
              min={0}
              step="0.01"
              placeholder="Leave blank if unverified"
              value={form.estimated_rate_per_minute}
              onChange={(e) => setForm({ ...form, estimated_rate_per_minute: e.target.value })}
            />
          </div>

          <div className="flex justify-end pt-2">
            <Button type="submit" loading={saveMutation.isPending}>
              <Save className="w-4 h-4" /> Save Configuration
            </Button>
          </div>
        </form>
      </Card>

      {/* Authorized Test Call Panel */}
      <Card className="p-6 space-y-4">
        <h2 className="text-base font-semibold flex items-center gap-2">
          <PhoneCall className="w-5 h-5 text-[#6366F1]" /> Send Authorized Test Call
        </h2>
        <p className="text-xs text-[#64748B]">
          Required at least once in LIVE mode before bulk campaign launches.
          {config?.live_test_call_verified_at && (
            <span className="text-[#16A34A] font-medium ml-1">
              Last live test verified on {formatDateTime(config.live_test_call_verified_at)} ({config.live_test_call_phone}).
            </span>
          )}
        </p>
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
          <Input placeholder="01712345678" label="Authorized Test Phone" value={testPhone} onChange={(e) => setTestPhone(e.target.value)} />
          <label className="flex items-center gap-2 text-xs pb-2 cursor-pointer">
            <input type="checkbox" checked={confirmTest} onChange={(e) => setConfirmTest(e.target.checked)} />
            I authorize this test call
          </label>
          <Button disabled={!testPhone || !confirmTest} loading={testCallMutation.isPending} onClick={() => testCallMutation.mutate()}>
            Send Test Call ({(config?.mode || 'mock').toUpperCase()})
          </Button>
        </div>
      </Card>

      {/* Webhook Monitoring Panel */}
      <Card className="overflow-hidden">
        <div className="px-5 py-4 border-b border-[#E2E8F0] dark:border-slate-800 flex flex-wrap items-center justify-between gap-2">
          <div className="flex items-center gap-2">
            <Activity className="w-4 h-4 text-[#6366F1]" />
            <h2 className="text-sm font-semibold">Incoming Webhook Monitor</h2>
          </div>
          <div className="flex items-center gap-3 text-xs">
            <span>24h Total: <strong>{webhooksRes?.stats?.total_24h ?? 0}</strong></span>
            <span className="text-[#16A34A]">Processed: <strong>{webhooksRes?.stats?.processed_24h ?? 0}</strong></span>
            <span className="text-[#D97706]">Duplicates: <strong>{webhooksRes?.stats?.duplicates_24h ?? 0}</strong></span>
            <span className="text-[#DC2626]">Rejected: <strong>{webhooksRes?.stats?.rejected_24h ?? 0}</strong></span>
            <Button size="xs" variant="secondary" onClick={() => refetchWebhooks()}>Refresh</Button>
          </div>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 dark:bg-slate-800/50 text-[#64748B] uppercase text-[11px]">
              <tr>
                <th className="px-4 py-2.5">Received</th>
                <th className="px-4 py-2.5">Method</th>
                <th className="px-4 py-2.5">Attempt UUID</th>
                <th className="px-4 py-2.5">Raw Status / Digit</th>
                <th className="px-4 py-2.5">Mapped Outcome</th>
                <th className="px-4 py-2.5">Processing</th>
                <th className="px-4 py-2.5">Validation Note</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#E2E8F0] dark:divide-slate-800">
              {(webhooksRes?.data || []).length === 0 ? (
                <tr><td colSpan={7} className="px-4 py-8 text-center text-[#64748B]">No webhook events recorded yet.</td></tr>
              ) : (
                webhooksRes.data.map((w) => (
                  <tr key={w.id}>
                    <td className="px-4 py-2.5 text-[#64748B]">{formatDateTime(w.received_at)}</td>
                    <td className="px-4 py-2.5 font-mono">{w.http_method}</td>
                    <td className="px-4 py-2.5 font-mono text-[11px]">{w.attempt_uuid_received || '—'}</td>
                    <td className="px-4 py-2.5 font-mono">{w.raw_status || '—'} / {w.raw_digit || '—'}</td>
                    <td className="px-4 py-2.5">{w.mapped_outcome ? <StatusBadge value={w.mapped_outcome} /> : '—'}</td>
                    <td className="px-4 py-2.5"><StatusBadge value={w.processing_status} /></td>
                    <td className="px-4 py-2.5 text-[#DC2626] max-w-[220px] truncate">{w.validation_error || '—'}</td>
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
