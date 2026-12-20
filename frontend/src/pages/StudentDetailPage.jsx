import React from 'react';
import { Link, useParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { ArrowLeft, ShieldCheck, PhoneCall, Megaphone, ClipboardList } from 'lucide-react';
import api from '../services/api';
import { formatDateTime } from '../utilities/formatters';
import { Button, Card, PageHeader, Skeleton, StatusBadge } from '../components/ui/Primitives';

export default function StudentDetailPage() {
  const { id } = useParams();

  const { data, isLoading } = useQuery({
    queryKey: ['student-detail', id],
    queryFn: async () => (await api.get(`/students/${id}`)).data.data,
  });

  if (isLoading) {
    return (
      <div className="space-y-4">
        <Skeleton className="h-12 w-64" />
        <Skeleton className="h-64" />
      </div>
    );
  }

  const student = data?.student;
  if (!student) {
    return <Card className="p-8 text-center text-sm text-[#64748B]">Student not found.</Card>;
  }

  return (
    <div className="space-y-6">
      <PageHeader
        title={student.full_name}
        subtitle={`${student.mobile_number} • ${student.university || 'No institution'} ${student.department ? `(${student.department})` : ''}`}
        actions={
          <Link to="/students">
            <Button variant="secondary" size="sm">
              <ArrowLeft className="w-4 h-4" /> Back to Students
            </Button>
          </Link>
        }
      />

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <Card className="p-5 space-y-3">
          <div className="flex items-center justify-between">
            <h2 className="text-sm font-semibold">Student Information</h2>
            <StatusBadge value={student.is_suppressed ? 'suppressed' : student.is_marketing_eligible ? 'eligible' : student.consent_status} />
          </div>
          <dl className="space-y-2 text-xs">
            {[
              ['Mobile Number', student.mobile_number],
              ['Alt Mobile', student.alt_mobile_number || '—'],
              ['Email', student.email || '—'],
              ['University', student.university || '—'],
              ['Department', student.department || '—'],
              ['Batch', student.batch || '—'],
              ['Student Code', student.student_code || '—'],
              ['Interested Course', student.interested_course || '—'],
              ['District', student.district || '—'],
              ['Lead Source', student.lead_source || '—'],
              ['Consent Source', student.consent_source || '—'],
              ['Consented At', formatDateTime(student.consented_at)],
            ].map(([k, v]) => (
              <div key={k} className="flex justify-between gap-2 py-1 border-b border-slate-100 dark:border-slate-800/70">
                <dt className="text-[#64748B]">{k}</dt>
                <dd className="font-medium text-right">{v}</dd>
              </div>
            ))}
          </dl>

          <div className="pt-2">
            <p className="text-xs font-semibold text-[#64748B] mb-1.5">Groups</p>
            <div className="flex flex-wrap gap-1.5">
              {(student.groups || []).length === 0 ? (
                <span className="text-xs text-[#64748B]">No groups assigned</span>
              ) : (
                student.groups.map((g) => (
                  <span key={g.id} className="px-2.5 py-0.5 rounded-full text-xs bg-indigo-50 dark:bg-indigo-950/50 text-[#6366F1] font-medium">
                    {g.name}
                  </span>
                ))
              )}
            </div>
          </div>
        </Card>

        <div className="lg:col-span-2 space-y-6">
          <Card className="p-5">
            <h2 className="text-sm font-semibold mb-3 flex items-center gap-2">
              <Megaphone className="w-4 h-4 text-[#6366F1]" /> Campaign Participation ({data.campaign_history.length})
            </h2>
            {data.campaign_history.length === 0 ? (
              <p className="text-xs text-[#64748B]">Not included in any campaigns yet.</p>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-xs text-left">
                  <thead className="text-[#64748B] border-b border-[#E2E8F0] dark:border-slate-800">
                    <tr>
                      <th className="py-2">Campaign</th>
                      <th className="py-2">Outcome</th>
                      <th className="py-2">Digit</th>
                      <th className="py-2">Attempts</th>
                      <th className="py-2">Responded</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#E2E8F0] dark:divide-slate-800">
                    {data.campaign_history.map((c) => (
                      <tr key={c.id}>
                        <td className="py-2.5 font-medium">
                          <Link to={`/campaigns/${c.campaign_id}`} className="hover:text-[#6366F1]">
                            {c.campaign_name}
                          </Link>
                        </td>
                        <td className="py-2.5"><StatusBadge value={c.final_outcome || c.status} /></td>
                        <td className="py-2.5 font-mono">{c.dtmf_digit || '—'}</td>
                        <td className="py-2.5">{c.attempts_count}</td>
                        <td className="py-2.5 text-[#64748B]">{formatDateTime(c.responded_at)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </Card>

          <Card className="p-5">
            <h2 className="text-sm font-semibold mb-3 flex items-center gap-2">
              <PhoneCall className="w-4 h-4 text-[#6366F1]" /> Call Attempt History ({data.call_attempts.length})
            </h2>
            {data.call_attempts.length === 0 ? (
              <p className="text-xs text-[#64748B]">No outbound call attempts recorded.</p>
            ) : (
              <div className="space-y-2">
                {data.call_attempts.map((a) => (
                  <div key={a.id} className="flex items-center justify-between p-2.5 rounded-xl border border-[#E2E8F0] dark:border-slate-800 text-xs">
                    <div>
                      <p className="font-medium">{a.campaign_name || 'Test Call'} — Attempt #{a.attempt_number}</p>
                      <p className="text-[11px] text-[#64748B]">{formatDateTime(a.started_at)} • {a.duration_seconds ? `${a.duration_seconds}s` : '0s'}</p>
                    </div>
                    <StatusBadge value={a.normalized_outcome || a.status} />
                  </div>
                ))}
              </div>
            )}
          </Card>

          <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
            <Card className="p-5">
              <h2 className="text-sm font-semibold mb-3 flex items-center gap-2">
                <ShieldCheck className="w-4 h-4 text-[#16A34A]" /> Consent Audit Log
              </h2>
              <div className="space-y-2.5 text-xs">
                {(student.consents || []).map((c) => (
                  <div key={c.id} className="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/60">
                    <div className="flex justify-between items-center mb-1">
                      <StatusBadge value={c.status} />
                      <span className="text-[11px] text-[#64748B]">{formatDateTime(c.recorded_at)}</span>
                    </div>
                    <p className="font-medium">{c.source}</p>
                    {c.notes && <p className="text-[11px] text-[#64748B] mt-0.5">{c.notes}</p>}
                  </div>
                ))}
              </div>
            </Card>

            <Card className="p-5">
              <h2 className="text-sm font-semibold mb-3 flex items-center gap-2">
                <ClipboardList className="w-4 h-4 text-[#6366F1]" /> Staff Notes & Follow-ups
              </h2>
              {data.staff_notes.length === 0 ? (
                <p className="text-xs text-[#64748B]">No follow-up notes recorded yet.</p>
              ) : (
                <div className="space-y-2.5 text-xs">
                  {data.staff_notes.map((n) => (
                    <div key={n.id} className="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/60">
                      <p>{n.note}</p>
                      <p className="text-[11px] text-[#64748B] mt-1">
                        {n.author_name} • {formatDateTime(n.created_at)}
                      </p>
                    </div>
                  ))}
                </div>
              )}
            </Card>
          </div>
        </div>
      </div>
    </div>
  );
}
