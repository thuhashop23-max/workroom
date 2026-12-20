export function formatDateTime(iso) {
  if (!iso) return '—';
  try {
    return new Intl.DateTimeFormat('en-GB', {
      timeZone: 'Asia/Dhaka',
      year: 'numeric',
      month: 'short',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
    }).format(new Date(iso));
  } catch {
    return iso;
  }
}

export function formatCurrency(value, currency = 'BDT') {
  if (value === null || value === undefined || Number.isNaN(Number(value))) {
    return 'Unavailable';
  }
  return `${currency} ${Number(value).toLocaleString('en-US', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  })}`;
}

export function formatRate(value) {
  if (value === null || value === undefined) return 'Unavailable';
  return `${Number(value).toFixed(1)}%`;
}

export function formatLabel(slug) {
  if (!slug) return '—';
  return String(slug)
    .replace(/_/g, ' ')
    .replace(/\b\w/g, (c) => c.toUpperCase());
}

export const CAMPAIGN_TYPES = [
  { value: 'course_promotion', label: 'Course Promotion' },
  { value: 'admission_confirmation', label: 'Admission Confirmation' },
  { value: 'webinar_invitation', label: 'Webinar Invitation' },
  { value: 'event_registration', label: 'Event Registration' },
  { value: 'class_reminder', label: 'Class Reminder' },
  { value: 'feedback_collection', label: 'Feedback Collection' },
  { value: 'enrollment_interest', label: 'Enrollment Interest Verification' },
  { value: 'custom', label: 'Custom Campaign' },
];

export const FOLLOW_UP_STATUSES = [
  { value: 'new_lead', label: 'New Lead' },
  { value: 'assigned', label: 'Assigned' },
  { value: 'contacted', label: 'Contacted' },
  { value: 'interested', label: 'Interested' },
  { value: 'follow_up_required', label: 'Follow-up Required' },
  { value: 'enrolled', label: 'Enrolled' },
  { value: 'not_interested', label: 'Not Interested' },
  { value: 'closed', label: 'Closed' },
];

export const TEMPLATE_VARIABLES = [
  'student_name',
  'course_name',
  'university',
  'batch',
  'campaign_name',
  'organization_name',
  'event_date',
  'support_number',
];
