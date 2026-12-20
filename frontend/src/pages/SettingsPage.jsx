import React, { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Lock, Monitor, Save, Trash2 } from 'lucide-react';
import api, { extractErrorMessage } from '../services/api';
import { useAuth } from '../contexts/AuthContext';
import { useToast } from '../contexts/ToastContext';
import { formatDateTime } from '../utilities/formatters';
import { Button, Card, Input, PageHeader } from '../components/ui/Primitives';

export default function SettingsPage() {
  const { hasPermission } = useAuth();
  const toast = useToast();
  const queryClient = useQueryClient();

  const [pwdForm, setPwdForm] = useState({ current_password: '', password: '', password_confirmation: '', revoke_other_sessions: true });
  const [sysValues, setSysValues] = useState({});

  const { data: sessions } = useQuery({
    queryKey: ['auth-sessions'],
    queryFn: async () => (await api.get('/auth/sessions')).data.data,
  });

  const { data: systemSettings } = useQuery({
    queryKey: ['system-settings'],
    enabled: hasPermission('settings.manage'),
    queryFn: async () => (await api.get('/settings')).data.data,
  });

  useEffect(() => {
    if (!systemSettings) return;
    const map = {};
    systemSettings.forEach((s) => { map[s.key] = s.value; });
    setSysValues(map);
  }, [systemSettings]);

  const pwdMutation = useMutation({
    mutationFn: async () => (await api.post('/auth/change-password', pwdForm)).data,
    onSuccess: () => {
      toast.success('Password updated successfully.');
      setPwdForm({ current_password: '', password: '', password_confirmation: '', revoke_other_sessions: true });
      queryClient.invalidateQueries({ queryKey: ['auth-sessions'] });
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  const revokeMutation = useMutation({
    mutationFn: async (tokenId) => api.delete(`/auth/sessions/${tokenId}`),
    onSuccess: () => {
      toast.success('Session revoked.');
      queryClient.invalidateQueries({ queryKey: ['auth-sessions'] });
    },
  });

  const saveSysMutation = useMutation({
    mutationFn: async () => {
      const settings = Object.entries(sysValues).map(([key, value]) => ({ key, value }));
      return (await api.put('/settings', { settings })).data;
    },
    onSuccess: () => {
      toast.success('System settings saved.');
      queryClient.invalidateQueries({ queryKey: ['system-settings'] });
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  return (
    <div className="space-y-6">
      <PageHeader title="Settings & Account Security" subtitle="Manage your password, active sessions, and organization-wide calling policies." />

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <Card className="p-6">
          <h2 className="text-base font-semibold flex items-center gap-2 mb-4">
            <Lock className="w-4 h-4 text-[#6366F1]" /> Change Password
          </h2>
          <form
            onSubmit={(e) => {
              e.preventDefault();
              pwdMutation.mutate();
            }}
            className="space-y-4"
          >
            <Input label="Current Password" type="password" required value={pwdForm.current_password} onChange={(e) => setPwdForm({ ...pwdForm, current_password: e.target.value })} />
            <Input label="New Password" type="password" required value={pwdForm.password} onChange={(e) => setPwdForm({ ...pwdForm, password: e.target.value })} />
            <Input label="Confirm New Password" type="password" required value={pwdForm.password_confirmation} onChange={(e) => setPwdForm({ ...pwdForm, password_confirmation: e.target.value })} />
            <label className="flex items-center gap-2 text-xs">
              <input type="checkbox" checked={pwdForm.revoke_other_sessions} onChange={(e) => setPwdForm({ ...pwdForm, revoke_other_sessions: e.target.checked })} />
              Sign out other active devices
            </label>
            <Button type="submit" loading={pwdMutation.isPending}>Update Password</Button>
          </form>
        </Card>

        <Card className="p-6 space-y-4">
          <h2 className="text-base font-semibold flex items-center gap-2">
            <Monitor className="w-4 h-4 text-[#6366F1]" /> Active Sessions
          </h2>
          <div className="space-y-2.5">
            {(sessions || []).map((s) => (
              <div key={s.id} className="flex items-center justify-between p-3 rounded-xl border border-[#E2E8F0] dark:border-slate-800 text-xs">
                <div>
                  <p className="font-semibold">
                    {s.name} {s.is_current && <span className="text-[#16A34A] ml-1">(Current)</span>}
                  </p>
                  <p className="text-[11px] text-[#64748B]">Last active: {formatDateTime(s.last_used_at || s.created_at)}</p>
                </div>
                {!s.is_current && (
                  <Button size="xs" variant="ghost" onClick={() => revokeMutation.mutate(s.id)}>
                    <Trash2 className="w-3.5 h-3.5 text-[#DC2626]" />
                  </Button>
                )}
              </div>
            ))}
          </div>
        </Card>
      </div>

      {hasPermission('settings.manage') && (systemSettings || []).length > 0 && (
        <Card className="p-6 space-y-4">
          <h2 className="text-base font-semibold">Organization & Compliance Settings (Super Admin)</h2>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            {systemSettings.map((s) => (
              <Input
                key={s.key}
                label={s.key.replace(/_/g, ' ')}
                hint={s.description}
                value={sysValues[s.key] ?? ''}
                onChange={(e) => setSysValues((prev) => ({ ...prev, [s.key]: e.target.value }))}
              />
            ))}
          </div>
          <div className="flex justify-end">
            <Button loading={saveSysMutation.isPending} onClick={() => saveSysMutation.mutate()}>
              <Save className="w-4 h-4" /> Save System Settings
            </Button>
          </div>
        </Card>
      )}
    </div>
  );
}
