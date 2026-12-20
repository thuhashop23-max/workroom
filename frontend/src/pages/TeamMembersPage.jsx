import React, { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Plus, Edit2, Trash2 } from 'lucide-react';
import api, { extractErrorMessage } from '../services/api';
import { useToast } from '../contexts/ToastContext';
import { formatDateTime } from '../utilities/formatters';
import { Button, Card, Input, Modal, PageHeader, Select, Skeleton, StatusBadge } from '../components/ui/Primitives';

export default function TeamMembersPage() {
  const toast = useToast();
  const queryClient = useQueryClient();

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState(null);
  const [form, setForm] = useState({ name: '', email: '', phone: '', role: 'follow_up_agent', password: '', is_active: true });

  const { data: team, isLoading } = useQuery({
    queryKey: ['team'],
    queryFn: async () => (await api.get('/team')).data.data,
  });

  const { data: roles } = useQuery({
    queryKey: ['roles'],
    queryFn: async () => (await api.get('/roles')).data.data,
  });

  const saveMutation = useMutation({
    mutationFn: async () => {
      const payload = { ...form };
      if (editing && !payload.password) delete payload.password;
      if (editing) return (await api.put(`/team/${editing.id}`, payload)).data;
      return (await api.post('/team', payload)).data;
    },
    onSuccess: () => {
      toast.success(editing ? 'Team member updated.' : 'Team member created.');
      queryClient.invalidateQueries({ queryKey: ['team'] });
      setModalOpen(false);
      setEditing(null);
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  const deleteMutation = useMutation({
    mutationFn: async (id) => api.delete(`/team/${id}`),
    onSuccess: () => {
      toast.success('Team member archived and sessions revoked.');
      queryClient.invalidateQueries({ queryKey: ['team'] });
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  return (
    <div className="space-y-6">
      <PageHeader
        title="Team Members & Roles"
        subtitle="Manage internal NovoNex administrators, campaign managers, follow-up agents, and read-only viewers."
        actions={
          <Button
            size="sm"
            onClick={() => {
              setEditing(null);
              setForm({ name: '', email: '', phone: '', role: 'follow_up_agent', password: '', is_active: true });
              setModalOpen(true);
            }}
          >
            <Plus className="w-4 h-4" /> Add Team Member
          </Button>
        }
      />

      <Card className="overflow-hidden">
        {isLoading ? (
          <div className="p-6"><Skeleton className="h-48" /></div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-50 dark:bg-slate-800/50 text-[#64748B] uppercase text-[11px]">
                <tr>
                  <th className="px-5 py-3">Name</th>
                  <th className="px-4 py-3">Email</th>
                  <th className="px-4 py-3">Role</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3">Last Login</th>
                  <th className="px-4 py-3 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#E2E8F0] dark:divide-slate-800">
                {(team || []).map((member) => (
                  <tr key={member.id}>
                    <td className="px-5 py-3 font-semibold">{member.name}</td>
                    <td className="px-4 py-3">{member.email}</td>
                    <td className="px-4 py-3"><StatusBadge value={member.primary_role?.display_name || 'Staff'} /></td>
                    <td className="px-4 py-3"><StatusBadge value={member.is_active ? 'active' : 'stopped'} /></td>
                    <td className="px-4 py-3 text-[#64748B]">{formatDateTime(member.last_login_at)}</td>
                    <td className="px-4 py-3 text-right">
                      <Button
                        size="xs"
                        variant="ghost"
                        onClick={() => {
                          setEditing(member);
                          setForm({
                            name: member.name,
                            email: member.email,
                            phone: member.phone || '',
                            role: member.primary_role?.name || 'viewer',
                            password: '',
                            is_active: member.is_active,
                          });
                          setModalOpen(true);
                        }}
                      >
                        <Edit2 className="w-3.5 h-3.5" />
                      </Button>
                      <Button size="xs" variant="ghost" onClick={() => deleteMutation.mutate(member.id)}>
                        <Trash2 className="w-3.5 h-3.5 text-[#DC2626]" />
                      </Button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>

      <Modal open={modalOpen} onClose={() => setModalOpen(false)} title={editing ? 'Edit Team Member' : 'Add Team Member'} size="sm">
        <form
          onSubmit={(e) => {
            e.preventDefault();
            saveMutation.mutate();
          }}
          className="space-y-4"
        >
          <Input label="Full Name *" required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
          {!editing && (
            <Input label="Email *" type="email" required value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} />
          )}
          <Input label="Phone" value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} />
          <Select label="Role *" value={form.role} onChange={(e) => setForm({ ...form, role: e.target.value })}>
            {(roles || []).map((r) => <option key={r.name} value={r.name}>{r.display_name}</option>)}
          </Select>
          <Input
            label={editing ? 'Reset Password (Optional)' : 'Temporary Password *'}
            type="password"
            required={!editing}
            value={form.password}
            onChange={(e) => setForm({ ...form, password: e.target.value })}
            hint="Min 8 chars, mixed case + number"
          />
          <label className="flex items-center gap-2 text-xs">
            <input type="checkbox" checked={form.is_active} onChange={(e) => setForm({ ...form, is_active: e.target.checked })} />
            Account Active
          </label>
          <div className="flex justify-end gap-2">
            <Button variant="secondary" onClick={() => setModalOpen(false)}>Cancel</Button>
            <Button type="submit" loading={saveMutation.isPending}>Save Member</Button>
          </div>
        </form>
      </Modal>
    </div>
  );
}
