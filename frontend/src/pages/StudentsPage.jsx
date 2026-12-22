import React, { useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
  Plus, Search, Download, Archive, Eye, Edit2, Upload, GitMerge, ShieldCheck
} from 'lucide-react';
import api, { downloadApiFile, extractErrorMessage } from '../services/api';
import { useAuth } from '../contexts/AuthContext';
import { useToast } from '../contexts/ToastContext';
import {
  Button, Card, ConfirmDialog, EmptyState, Input, Modal, PageHeader, Pagination, Select, Skeleton, StatusBadge, Textarea
} from '../components/ui/Primitives';

const EMPTY_STUDENT = {
  full_name: '',
  mobile_number: '',
  alt_mobile_number: '',
  email: '',
  university: '',
  department: '',
  batch: '',
  student_code: '',
  interested_course: '',
  district: '',
  lead_source: 'Manual Entry',
  consent_status: 'unknown',
  consent_source: '',
  notes: '',
  group_ids: [],
};

export default function StudentsPage() {
  const { hasPermission } = useAuth();
  const toast = useToast();
  const queryClient = useQueryClient();

  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [filters, setFilters] = useState({ university: '', department: '', batch: '', interested_course: '', group_id: '', eligibility: '' });
  const [selectedIds, setSelectedIds] = useState([]);
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState(null);
  const [form, setForm] = useState(EMPTY_STUDENT);
  const [archiveTarget, setArchiveTarget] = useState(null);
  const [mergeOpen, setMergeOpen] = useState(false);
  const [mergePrimaryId, setMergePrimaryId] = useState('');
  const [mergeSecondaryId, setMergeSecondaryId] = useState('');

  const { data, isLoading } = useQuery({
    queryKey: ['students', page, search, filters],
    queryFn: async () => {
      const { data: res } = await api.get('/students', {
        params: { page, search: search || undefined, ...Object.fromEntries(Object.entries(filters).filter(([, v]) => v)) },
      });
      return res;
    },
  });

  const { data: filterOpts } = useQuery({
    queryKey: ['student-filter-options'],
    queryFn: async () => (await api.get('/students/filter-options')).data.data,
  });

  const { data: groups } = useQuery({
    queryKey: ['groups'],
    queryFn: async () => (await api.get('/groups')).data.data,
  });

  const saveMutation = useMutation({
    mutationFn: async (payload) => {
      if (editing) {
        return (await api.put(`/students/${editing.id}`, payload)).data;
      }
      return (await api.post('/students', payload)).data;
    },
    onSuccess: () => {
      toast.success(editing ? 'Student updated.' : 'Student created.');
      queryClient.invalidateQueries({ queryKey: ['students'] });
      queryClient.invalidateQueries({ queryKey: ['student-filter-options'] });
      setModalOpen(false);
      setEditing(null);
      setForm(EMPTY_STUDENT);
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  const archiveMutation = useMutation({
    mutationFn: async (id) => api.delete(`/students/${id}`),
    onSuccess: () => {
      toast.success('Student archived.');
      queryClient.invalidateQueries({ queryKey: ['students'] });
      setArchiveTarget(null);
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  const bulkArchiveMutation = useMutation({
    mutationFn: async (ids) => api.post('/students/bulk-archive', { student_ids: ids }),
    onSuccess: (res) => {
      toast.success(res.data.message);
      setSelectedIds([]);
      queryClient.invalidateQueries({ queryKey: ['students'] });
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  const bulkVerifyMutation = useMutation({
    mutationFn: async (ids) => api.post('/students/bulk-verify-consent', { student_ids: ids, consent_source: 'Admin Bulk Verification' }),
    onSuccess: (res) => {
      toast.success(res.data.message);
      setSelectedIds([]);
      queryClient.invalidateQueries({ queryKey: ['students'] });
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  const mergeMutation = useMutation({
    mutationFn: async () => api.post(`/students/${mergePrimaryId}/merge`, { secondary_student_id: Number(mergeSecondaryId) }),
    onSuccess: () => {
      toast.success('Students merged safely without losing consent history.');
      setMergeOpen(false);
      setMergePrimaryId('');
      setMergeSecondaryId('');
      queryClient.invalidateQueries({ queryKey: ['students'] });
    },
    onError: (err) => toast.error(extractErrorMessage(err)),
  });

  const students = data?.data || [];
  const meta = data?.meta;

  const openCreate = () => {
    setEditing(null);
    setForm(EMPTY_STUDENT);
    setModalOpen(true);
  };

  const openEdit = (student) => {
    setEditing(student);
    setForm({
      full_name: student.full_name || '',
      mobile_number: student.mobile_number || '',
      alt_mobile_number: student.alt_mobile_number || '',
      email: student.email || '',
      university: student.university || '',
      department: student.department || '',
      batch: student.batch || '',
      student_code: student.student_code || '',
      interested_course: student.interested_course || '',
      district: student.district || '',
      lead_source: student.lead_source || '',
      consent_status: student.consent_status || 'unknown',
      consent_source: student.consent_source || '',
      notes: student.notes || '',
      group_ids: (student.groups || []).map((g) => g.id),
    });
    setModalOpen(true);
  };

  const toggleSelect = (id) => {
    setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
  };

  const toggleSelectAll = () => {
    if (selectedIds.length === students.length) {
      setSelectedIds([]);
    } else {
      setSelectedIds(students.map((s) => s.id));
    }
  };

  const handleExport = async (format) => {
    try {
      const qs = new URLSearchParams({ format });
      if (selectedIds.length > 0) qs.set('ids', selectedIds.join(','));
      await downloadApiFile(`/students/export?${qs.toString()}`, `nexcall-students.${format}`);
      toast.success(`Exported students as ${format.toUpperCase()}.`);
    } catch (err) {
      toast.error(extractErrorMessage(err, 'Export failed.'));
    }
  };

  return (
    <div className="space-y-5">
      <PageHeader
        title="All Students"
        subtitle="Manage student contacts, Bangladeshi phone normalization, marketing consent, and group memberships."
        actions={
          <>
            {hasPermission('students.import') && (
              <Link to="/import-students">
                <Button variant="secondary" size="sm">
                  <Upload className="w-4 h-4" /> Import CSV/XLSX
                </Button>
              </Link>
            )}
            {hasPermission('reports.export') && (
              <>
                <Button variant="secondary" size="sm" onClick={() => handleExport('csv')}>
                  <Download className="w-4 h-4" /> Export CSV
                </Button>
                <Button variant="secondary" size="sm" onClick={() => handleExport('xlsx')}>
                  <Download className="w-4 h-4" /> XLSX
                </Button>
              </>
            )}
            {hasPermission('students.manage') && (
              <Button size="sm" onClick={openCreate}>
                <Plus className="w-4 h-4" /> Add Student
              </Button>
            )}
          </>
        }
      />

      {/* Search & Multi-Filters */}
      <Card className="p-4 space-y-3">
        <div className="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-6 gap-3">
          <div className="md:col-span-2 relative">
            <Search className="w-4 h-4 text-[#64748B] absolute left-3 top-2.5" />
            <input
              type="text"
              placeholder="Search name, phone (+880/01...), email..."
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                setPage(1);
              }}
              className="w-full pl-9 pr-3 py-2 text-sm rounded-xl border border-[#E2E8F0] dark:border-slate-700 bg-white dark:bg-slate-950"
            />
          </div>

          <Select
            value={filters.university}
            onChange={(e) => { setFilters((f) => ({ ...f, university: e.target.value })); setPage(1); }}
          >
            <option value="">All Universities</option>
            {(filterOpts?.universities || []).map((u) => <option key={u} value={u}>{u}</option>)}
          </Select>

          <Select
            value={filters.department}
            onChange={(e) => { setFilters((f) => ({ ...f, department: e.target.value })); setPage(1); }}
          >
            <option value="">All Departments</option>
            {(filterOpts?.departments || []).map((d) => <option key={d} value={d}>{d}</option>)}
          </Select>

          <Select
            value={filters.group_id}
            onChange={(e) => { setFilters((f) => ({ ...f, group_id: e.target.value })); setPage(1); }}
          >
            <option value="">All Groups</option>
            {(groups || []).map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
          </Select>

          <Select
            value={filters.eligibility}
            onChange={(e) => { setFilters((f) => ({ ...f, eligibility: e.target.value })); setPage(1); }}
          >
            <option value="">All Eligibility</option>
            <option value="eligible">Marketing Eligible</option>
            <option value="ineligible">Ineligible / Unverified</option>
            <option value="suppressed">Suppressed (DNC)</option>
          </Select>
        </div>

        {selectedIds.length > 0 && hasPermission('students.manage') && (
          <div className="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-[#E2E8F0] dark:border-slate-800">
            <span className="text-xs font-medium text-[#E81140]">{selectedIds.length} student(s) selected</span>
            <div className="flex items-center gap-2">
              <Button
                size="xs"
                variant="success"
                loading={bulkVerifyMutation.isPending}
                onClick={() => bulkVerifyMutation.mutate(selectedIds)}
              >
                <ShieldCheck className="w-3.5 h-3.5" /> Verify Consent (Make Eligible)
              </Button>
              {selectedIds.length === 2 && (
                <Button
                  size="xs"
                  variant="secondary"
                  onClick={() => {
                    setMergePrimaryId(String(selectedIds[0]));
                    setMergeSecondaryId(String(selectedIds[1]));
                    setMergeOpen(true);
                  }}
                >
                  <GitMerge className="w-3.5 h-3.5" /> Safe Merge Selected (2)
                </Button>
              )}
              <Button
                size="xs"
                variant="danger"
                loading={bulkArchiveMutation.isPending}
                onClick={() => bulkArchiveMutation.mutate(selectedIds)}
              >
                <Archive className="w-3.5 h-3.5" /> Bulk Archive
              </Button>
            </div>
          </div>
        )}
      </Card>

      {/* Students Data Table */}
      <Card className="overflow-hidden">
        {isLoading ? (
          <div className="p-6 space-y-3">
            {Array.from({ length: 6 }).map((_, i) => <Skeleton key={i} className="h-12" />)}
          </div>
        ) : students.length === 0 ? (
          <EmptyState
            title="No students found"
            description="Add students manually or import a CSV/XLSX spreadsheet to start building your audience."
            action={
              hasPermission('students.manage') && (
                <Button size="sm" onClick={openCreate}>
                  <Plus className="w-4 h-4" /> Add First Student
                </Button>
              )
            }
          />
        ) : (
          <>
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs">
                <thead className="bg-slate-50 dark:bg-slate-800/50 text-[#64748B] uppercase text-[11px]">
                  <tr>
                    <th className="px-4 py-3 w-8">
                      <input
                        type="checkbox"
                        checked={selectedIds.length === students.length && students.length > 0}
                        onChange={toggleSelectAll}
                        aria-label="Select all visible students"
                      />
                    </th>
                    <th className="px-4 py-3">Student</th>
                    <th className="px-4 py-3">Mobile</th>
                    <th className="px-4 py-3">Institution / Dept</th>
                    <th className="px-4 py-3">Course</th>
                    <th className="px-4 py-3">Groups</th>
                    <th className="px-4 py-3">Eligibility</th>
                    <th className="px-4 py-3 text-right">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#E2E8F0] dark:divide-slate-800">
                  {students.map((s) => (
                    <tr key={s.id} className="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                      <td className="px-4 py-3">
                        <input
                          type="checkbox"
                          checked={selectedIds.includes(s.id)}
                          onChange={() => toggleSelect(s.id)}
                          aria-label={`Select ${s.full_name}`}
                        />
                      </td>
                      <td className="px-4 py-3">
                        <Link to={`/students/${s.id}`} className="font-semibold text-[#0F172A] dark:text-white hover:text-[#E81140]">
                          {s.full_name}
                        </Link>
                        {s.email && <p className="text-[11px] text-[#64748B]">{s.email}</p>}
                      </td>
                      <td className="px-4 py-3 font-mono">{s.mobile_number}</td>
                      <td className="px-4 py-3">
                        <span>{s.university || '—'}</span>
                        {(s.department || s.batch) && (
                          <p className="text-[11px] text-[#64748B]">
                            {[s.department, s.batch ? `Batch ${s.batch}` : null].filter(Boolean).join(' • ')}
                          </p>
                        )}
                      </td>
                      <td className="px-4 py-3">{s.interested_course || '—'}</td>
                      <td className="px-4 py-3">
                        <div className="flex flex-wrap gap-1">
                          {(s.groups || []).slice(0, 2).map((g) => (
                            <span
                              key={g.id}
                              className="px-2 py-0.5 rounded-md text-[10px] font-medium bg-indigo-50 dark:bg-indigo-950/50 text-[#E81140]"
                            >
                              {g.name}
                            </span>
                          ))}
                          {(s.groups || []).length > 2 && (
                            <span className="text-[10px] text-[#64748B]">+{s.groups.length - 2}</span>
                          )}
                        </div>
                      </td>
                      <td className="px-4 py-3">
                        {s.is_suppressed ? (
                          <StatusBadge value="suppressed" />
                        ) : s.is_marketing_eligible ? (
                          <StatusBadge value="eligible" />
                        ) : (
                          <StatusBadge value={s.consent_status} />
                        )}
                      </td>
                      <td className="px-4 py-3 text-right">
                        <div className="inline-flex items-center gap-1">
                          <Link to={`/students/${s.id}`}>
                            <Button variant="ghost" size="xs" aria-label="View student">
                              <Eye className="w-3.5 h-3.5" />
                            </Button>
                          </Link>
                          {hasPermission('students.manage') && (
                            <>
                              <Button variant="ghost" size="xs" onClick={() => openEdit(s)} aria-label="Edit student">
                                <Edit2 className="w-3.5 h-3.5" />
                              </Button>
                              <Button variant="ghost" size="xs" onClick={() => setArchiveTarget(s)} aria-label="Archive student">
                                <Archive className="w-3.5 h-3.5 text-[#DC2626]" />
                              </Button>
                            </>
                          )}
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <Pagination meta={meta} onPageChange={setPage} />
          </>
        )}
      </Card>

      {/* Add/Edit Student Modal */}
      <Modal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        title={editing ? 'Edit Student' : 'Add New Student'}
        subtitle="Bangladeshi numbers (+880, 880, 01) are automatically normalized and checked for duplicates."
        size="lg"
      >
        <form
          onSubmit={(e) => {
            e.preventDefault();
            saveMutation.mutate(form);
          }}
          className="space-y-4"
        >
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <Input
              label="Full Name *"
              required
              value={form.full_name}
              onChange={(e) => setForm({ ...form, full_name: e.target.value })}
            />
            <Input
              label="Mobile Number *"
              required
              placeholder="01712345678 or +8801712345678"
              value={form.mobile_number}
              onChange={(e) => setForm({ ...form, mobile_number: e.target.value })}
            />
            <Input
              label="Alternative Mobile"
              value={form.alt_mobile_number}
              onChange={(e) => setForm({ ...form, alt_mobile_number: e.target.value })}
            />
            <Input
              label="Email"
              type="email"
              value={form.email}
              onChange={(e) => setForm({ ...form, email: e.target.value })}
            />
            <Input
              label="University / Institution"
              value={form.university}
              onChange={(e) => setForm({ ...form, university: e.target.value })}
            />
            <Input
              label="Department"
              value={form.department}
              onChange={(e) => setForm({ ...form, department: e.target.value })}
            />
            <Input
              label="Batch"
              value={form.batch}
              onChange={(e) => setForm({ ...form, batch: e.target.value })}
            />
            <Input
              label="Student ID (Optional)"
              value={form.student_code}
              onChange={(e) => setForm({ ...form, student_code: e.target.value })}
            />
            <Input
              label="Interested Course"
              value={form.interested_course}
              onChange={(e) => setForm({ ...form, interested_course: e.target.value })}
            />
            <Input
              label="District"
              value={form.district}
              onChange={(e) => setForm({ ...form, district: e.target.value })}
            />
            <Select
              label="Marketing Consent Status"
              value={form.consent_status}
              onChange={(e) => setForm({ ...form, consent_status: e.target.value })}
            >
              <option value="verified">Verified (Eligible for Calls)</option>
              <option value="pending">Pending Verification (Ineligible)</option>
              <option value="unknown">Unknown (Ineligible)</option>
              <option value="revoked">Revoked / Opted Out</option>
            </Select>
            <Input
              label="Consent Source"
              placeholder="e.g., Webinar Registration Form"
              value={form.consent_source}
              onChange={(e) => setForm({ ...form, consent_source: e.target.value })}
            />
          </div>

          <div>
            <label className="block text-xs font-semibold uppercase tracking-wide text-[#64748B] mb-2">
              Assign to Groups
            </label>
            <div className="flex flex-wrap gap-2">
              {(groups || []).map((g) => {
                const checked = form.group_ids.includes(g.id);
                return (
                  <button
                    key={g.id}
                    type="button"
                    onClick={() =>
                      setForm((prev) => ({
                        ...prev,
                        group_ids: checked
                          ? prev.group_ids.filter((id) => id !== g.id)
                          : [...prev.group_ids, g.id],
                      }))
                    }
                    className={`px-3 py-1.5 rounded-xl text-xs font-medium border transition-colors ${
                      checked
                        ? 'bg-[#E81140] text-white border-[#E81140]'
                        : 'border-[#E2E8F0] dark:border-slate-700 text-[#64748B] hover:border-[#E81140]'
                    }`}
                  >
                    {g.name}
                  </button>
                );
              })}
            </div>
          </div>

          <Textarea
            label="Notes"
            rows={3}
            value={form.notes}
            onChange={(e) => setForm({ ...form, notes: e.target.value })}
          />

          <div className="flex justify-end gap-2 pt-3 border-t border-[#E2E8F0] dark:border-slate-800">
            <Button variant="secondary" onClick={() => setModalOpen(false)}>Cancel</Button>
            <Button type="submit" loading={saveMutation.isPending}>
              <ShieldCheck className="w-4 h-4" /> {editing ? 'Save Changes' : 'Create Student'}
            </Button>
          </div>
        </form>
      </Modal>

      {/* Safe Merge Modal */}
      <Modal
        open={mergeOpen}
        onClose={() => setMergeOpen(false)}
        title="Safe Student Merge"
        subtitle="Preserves consent revocations, merges groups & notes, and archives the secondary duplicate."
        size="sm"
      >
        <div className="space-y-4">
          <p className="text-xs text-[#64748B]">
            Primary Student ID <strong>#{mergePrimaryId}</strong> will absorb empty fields, groups, and consent audit records from Student ID <strong>#{mergeSecondaryId}</strong>.
          </p>
          <div className="flex justify-end gap-2">
            <Button variant="secondary" onClick={() => setMergeOpen(false)}>Cancel</Button>
            <Button loading={mergeMutation.isPending} onClick={() => mergeMutation.mutate()}>
              Confirm Merge
            </Button>
          </div>
        </div>
      </Modal>

      <ConfirmDialog
        open={!!archiveTarget}
        onClose={() => setArchiveTarget(null)}
        onConfirm={() => archiveMutation.mutate(archiveTarget.id)}
        loading={archiveMutation.isPending}
        title="Archive Student"
        message={`Archive "${archiveTarget?.full_name}"? They will be excluded from future campaigns while historical call records remain intact.`}
        confirmText="Archive Student"
      />
    </div>
  );
}
