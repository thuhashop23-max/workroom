import React, { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Plus, Users, Download, Megaphone, Trash2, UserPlus, Edit2 } from 'lucide-react';
import api, { downloadApiFile, extractErrorMessage } from '../services/api';
import { useAuth } from '../contexts/AuthContext';
import { useToast } from '../contexts/ToastContext';
import { Button, Card, EmptyState, Input, Modal, PageHeader, Skeleton, StatusBadge, Textarea } from '../components/ui/Primitives';

export default function StudentGroupsPage() {
  const { hasPermission } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  const [selectedGroupId, setSelectedGroupId] = useState(null);
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState(null);
  const [form, setForm] = useState({ name: '', description: '', color: '#6366F1' });
  const [addMembersOpen, setAddMembersOpen] = useState(false);
  const [memberSearch, setMemberSearch] = useState('');
  const [pickedStudentIds, setPickedStudentIds] = useState([]);

  const { data: groups, isLoading } = useQuery({
    queryKey: ['groups'],
    queryFn: async () => (await api.get('/groups')).data.data,
  });

  const activeGroupId = selectedGroupId || groups?.[0]?.id;

  const { data: groupDetail } = useQuery({
    queryKey: ['group-detail', activeGroupId],
    enabled: !!activeGroupId,
    queryFn: async () => (await api.get(`/groups/${activeGroupId}`)).data.data,
  });

  const { data: candidateStudents } = useQuery({
    queryKey: ['students-picker', memberSearch],
    enabled: addMembersOpen,
    queryFn: async () => (await api.get('/students', { params: { search: memberSearch || undefined, per_page: 30 } })).data.data,
  });

  const saveGroup = useMutation({
    mutationFn: async () => {
      if (editing) return (await api.put(`/groups/${editing.id}`, form)).data;
      return (await api.post('/groups', form)).data;
    },
    onSuccess: (res) => {
      toast.success(editing ? 'Group updated.' : 'Student group created.');
      queryClient.invalidateQueries({ queryKey: ['groups'] });
      if (!editing && res?.data?.id) setSelectedGroupId(res.data.id);
      setModalOpen(false);
      setEditing(null);
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  const addMembersMutation = useMutation({
    mutationFn: async () => api.post(`/groups/${activeGroupId}/members`, { student_ids: pickedStudentIds }),
    onSuccess: () => {
      toast.success('Members assigned to group.');
      queryClient.invalidateQueries({ queryKey: ['groups'] });
      queryClient.invalidateQueries({ queryKey: ['group-detail', activeGroupId] });
      setPickedStudentIds([]);
      setAddMembersOpen(false);
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  const removeMemberMutation = useMutation({
    mutationFn: async (studentId) => api.delete(`/groups/${activeGroupId}/members/${studentId}`),
    onSuccess: () => {
      toast.success('Member removed.');
      queryClient.invalidateQueries({ queryKey: ['groups'] });
      queryClient.invalidateQueries({ queryKey: ['group-detail', activeGroupId] });
    },
  });

  const archiveGroupMutation = useMutation({
    mutationFn: async (id) => api.delete(`/groups/${id}`),
    onSuccess: () => {
      toast.success('Group archived.');
      setSelectedGroupId(null);
      queryClient.invalidateQueries({ queryKey: ['groups'] });
    },
  });

  const activeGroup = groupDetail?.group;
  const members = groupDetail?.members || [];

  return (
    <div className="space-y-6">
      <PageHeader
        title="Student Groups"
        subtitle="Segment students across universities, cohorts, and courses. Students can belong to multiple groups."
        actions={
          hasPermission('groups.manage') && (
            <Button
              size="sm"
              onClick={() => {
                setEditing(null);
                setForm({ name: '', description: '', color: '#6366F1' });
                setModalOpen(true);
              }}
            >
              <Plus className="w-4 h-4" /> Create Group
            </Button>
          )
        }
      />

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Left List of Groups */}
        <div className="space-y-2.5">
          {isLoading ? (
            Array.from({ length: 4 }).map((_, i) => <Skeleton key={i} className="h-20" />)
          ) : (groups || []).length === 0 ? (
            <Card className="p-6">
              <EmptyState title="No groups yet" description="Create your first student segment." icon={Users} />
            </Card>
          ) : (
            groups.map((g) => (
              <button
                key={g.id}
                type="button"
                onClick={() => setSelectedGroupId(g.id)}
                className={`w-full text-left p-4 rounded-2xl border transition-all ${
                  activeGroupId === g.id
                    ? 'bg-indigo-50/70 dark:bg-indigo-950/40 border-[#6366F1] shadow-sm'
                    : 'bg-white dark:bg-slate-900 border-[#E2E8F0] dark:border-slate-800 hover:border-indigo-300'
                }`}
              >
                <div className="flex items-center justify-between gap-2">
                  <div className="flex items-center gap-2 min-w-0">
                    <span className="w-3 h-3 rounded-full shrink-0" style={{ backgroundColor: g.color || '#6366F1' }} />
                    <span className="font-semibold text-sm truncate">{g.name}</span>
                  </div>
                  <span className="text-xs font-bold text-[#6366F1]">{g.members_count}</span>
                </div>
                {g.description && <p className="text-xs text-[#64748B] mt-1 line-clamp-2">{g.description}</p>}
                <p className="text-[11px] text-[#16A34A] mt-2 font-medium">
                  {g.eligible_members_count} marketing eligible
                </p>
              </button>
            ))
          )}
        </div>

        {/* Right Group Detail & Members */}
        <Card className="lg:col-span-2 overflow-hidden">
          {!activeGroup ? (
            <EmptyState title="Select a group" description="Choose a group on the left to manage its members." />
          ) : (
            <>
              <div className="p-5 border-b border-[#E2E8F0] dark:border-slate-800 flex flex-wrap items-start justify-between gap-3">
                <div>
                  <h2 className="text-lg font-bold">{activeGroup.name}</h2>
                  <p className="text-xs text-[#64748B] mt-0.5">
                    {activeGroup.description || 'No description'} • {activeGroup.members_count} members ({activeGroup.eligible_members_count} eligible)
                  </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                  {hasPermission('campaigns.manage') && (
                    <Button
                      size="xs"
                      onClick={() => navigate(`/campaigns/create?group_id=${activeGroup.id}`)}
                    >
                      <Megaphone className="w-3.5 h-3.5" /> Launch Campaign
                    </Button>
                  )}
                  {hasPermission('groups.manage') && (
                    <Button size="xs" variant="secondary" onClick={() => setAddMembersOpen(true)}>
                      <UserPlus className="w-3.5 h-3.5" /> Add Members
                    </Button>
                  )}
                  {hasPermission('reports.export') && (
                    <Button
                      size="xs"
                      variant="secondary"
                      onClick={() => downloadApiFile(`/groups/${activeGroup.id}/export?format=csv`, `${activeGroup.slug}.csv`)}
                    >
                      <Download className="w-3.5 h-3.5" /> Export
                    </Button>
                  )}
                  {hasPermission('groups.manage') && (
                    <>
                      <Button
                        size="xs"
                        variant="ghost"
                        onClick={() => {
                          setEditing(activeGroup);
                          setForm({ name: activeGroup.name, description: activeGroup.description || '', color: activeGroup.color || '#6366F1' });
                          setModalOpen(true);
                        }}
                      >
                        <Edit2 className="w-3.5 h-3.5" />
                      </Button>
                      <Button size="xs" variant="ghost" onClick={() => archiveGroupMutation.mutate(activeGroup.id)}>
                        <Trash2 className="w-3.5 h-3.5 text-[#DC2626]" />
                      </Button>
                    </>
                  )}
                </div>
              </div>

              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs">
                  <thead className="bg-slate-50 dark:bg-slate-800/50 text-[#64748B] uppercase text-[11px]">
                    <tr>
                      <th className="px-5 py-3">Student</th>
                      <th className="px-4 py-3">Mobile</th>
                      <th className="px-4 py-3">University</th>
                      <th className="px-4 py-3">Eligibility</th>
                      <th className="px-4 py-3 text-right">Action</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#E2E8F0] dark:divide-slate-800">
                    {members.length === 0 ? (
                      <tr>
                        <td colSpan={5} className="px-5 py-10 text-center text-[#64748B]">
                          No members in this group yet.
                        </td>
                      </tr>
                    ) : (
                      members.map((m) => (
                        <tr key={m.id}>
                          <td className="px-5 py-3 font-medium">{m.full_name}</td>
                          <td className="px-4 py-3 font-mono">{m.mobile_number}</td>
                          <td className="px-4 py-3">{m.university || '—'}</td>
                          <td className="px-4 py-3">
                            <StatusBadge value={m.is_marketing_eligible ? 'eligible' : m.consent_status} />
                          </td>
                          <td className="px-4 py-3 text-right">
                            {hasPermission('groups.manage') && (
                              <Button
                                size="xs"
                                variant="ghost"
                                onClick={() => removeMemberMutation.mutate(m.id)}
                              >
                                Remove
                              </Button>
                            )}
                          </td>
                        </tr>
                      ))
                    )}
                  </tbody>
                </table>
              </div>
            </>
          )}
        </Card>
      </div>

      {/* Create/Edit Group Modal */}
      <Modal open={modalOpen} onClose={() => setModalOpen(false)} title={editing ? 'Edit Group' : 'Create Student Group'} size="sm">
        <form
          onSubmit={(e) => {
            e.preventDefault();
            saveGroup.mutate();
          }}
          className="space-y-4"
        >
          <Input label="Group Name *" required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} placeholder="e.g., UIU CSE Students" />
          <Textarea label="Description" rows={3} value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} />
          <div>
            <label className="block text-xs font-semibold uppercase tracking-wide text-[#64748B] mb-1">Badge Color</label>
            <input type="color" value={form.color} onChange={(e) => setForm({ ...form, color: e.target.value })} className="h-9 w-16 rounded-lg border border-[#E2E8F0]" />
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <Button variant="secondary" onClick={() => setModalOpen(false)}>Cancel</Button>
            <Button type="submit" loading={saveGroup.isPending}>Save Group</Button>
          </div>
        </form>
      </Modal>

      {/* Add Members Modal */}
      <Modal open={addMembersOpen} onClose={() => setAddMembersOpen(false)} title={`Add Members to ${activeGroup?.name || ''}`}>
        <div className="space-y-4">
          <Input
            placeholder="Search students by name or mobile..."
            value={memberSearch}
            onChange={(e) => setMemberSearch(e.target.value)}
          />
          <div className="max-h-72 overflow-y-auto divide-y divide-[#E2E8F0] dark:divide-slate-800 border border-[#E2E8F0] dark:border-slate-800 rounded-xl">
            {(candidateStudents || []).map((s) => {
              const checked = pickedStudentIds.includes(s.id);
              return (
                <label key={s.id} className="flex items-center justify-between px-3.5 py-2.5 text-xs hover:bg-slate-50 dark:hover:bg-slate-800 cursor-pointer">
                  <div className="flex items-center gap-2.5">
                    <input
                      type="checkbox"
                      checked={checked}
                      onChange={() =>
                        setPickedStudentIds((prev) => (checked ? prev.filter((x) => x !== s.id) : [...prev, s.id]))
                      }
                    />
                    <div>
                      <p className="font-medium">{s.full_name}</p>
                      <p className="text-[11px] text-[#64748B] font-mono">{s.mobile_number}</p>
                    </div>
                  </div>
                  <StatusBadge value={s.is_marketing_eligible ? 'eligible' : s.consent_status} />
                </label>
              );
            })}
          </div>
          <div className="flex justify-end gap-2">
            <Button variant="secondary" onClick={() => setAddMembersOpen(false)}>Cancel</Button>
            <Button
              disabled={pickedStudentIds.length === 0}
              loading={addMembersMutation.isPending}
              onClick={() => addMembersMutation.mutate()}
            >
              Add {pickedStudentIds.length} Student(s)
            </Button>
          </div>
        </div>
      </Modal>
    </div>
  );
}
