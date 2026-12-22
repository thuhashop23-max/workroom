import React from 'react';
import { clsx } from 'clsx';
import { X, ChevronLeft, ChevronRight, Inbox } from 'lucide-react';
import { formatLabel } from '../../utilities/formatters';

export function Button({
  children,
  variant = 'primary',
  size = 'md',
  className,
  disabled,
  loading,
  type = 'button',
  ...props
}) {
  const variants = {
    primary: 'bg-[#E81140] hover:bg-[#C70D36] text-white shadow-sm shadow-[#E81140]/20',
    secondary:
      'bg-white dark:bg-[#171B26] border border-[#D2D6E0] dark:border-[#262B3B] text-[#0C0E14] dark:text-[#F4F5F7] hover:bg-[#F4F5F7] dark:hover:bg-[#262B3B]',
    danger: 'bg-[#A30B2D] hover:bg-[#850D29] text-white shadow-sm',
    success: 'bg-[#16A34A] hover:bg-green-700 text-white shadow-sm',
    warning: 'bg-[#D97706] hover:bg-amber-700 text-white shadow-sm',
    ghost: 'text-[#4A5464] dark:text-[#8B93A9] hover:bg-[#E9EBF0] dark:hover:bg-[#171B26] hover:text-[#0C0E14] dark:hover:text-white',
  };

  const sizes = {
    xs: 'px-2.5 py-1 text-xs rounded-lg',
    sm: 'px-3 py-1.5 text-xs font-medium rounded-lg',
    md: 'px-4 py-2 text-sm font-medium rounded-xl',
    lg: 'px-5 py-2.5 text-sm font-semibold rounded-xl',
  };

  return (
    <button
      type={type}
      disabled={disabled || loading}
      className={clsx(
        'inline-flex items-center justify-center gap-2 transition-colors disabled:opacity-50 disabled:cursor-not-allowed',
        variants[variant],
        sizes[size],
        className
      )}
      {...props}
    >
      {loading && (
        <span className="w-4 h-4 border-2 border-current border-t-transparent rounded-full animate-spin" />
      )}
      {children}
    </button>
  );
}

export function Card({ children, className }) {
  return (
    <div
      className={clsx(
        'bg-white dark:bg-[#11141D] border border-[#E7E9EF] dark:border-[#1E2330] rounded-2xl elevated-card transition-colors',
        className
      )}
    >
      {children}
    </div>
  );
}

export function PageHeader({ title, subtitle, actions }) {
  return (
    <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
      <div>
        <h1 className="text-[22px] sm:text-2xl font-bold tracking-[-0.025em] text-[#0C0E14] dark:text-white">{title}</h1>
        {subtitle && <p className="text-[13px] text-[#5A6475] dark:text-[#8B93A9] mt-1">{subtitle}</p>}
      </div>
      {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
    </div>
  );
}

export function StatusBadge({ value, className }) {
  const key = String(value || '').toLowerCase();
  let tone = 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300';

  if (['confirmed', 'verified', 'completed', 'enrolled', 'ok', 'processed', 'active', 'eligible', 'mock_ready'].includes(key)) {
    tone = 'bg-green-50 text-[#16A34A] border border-green-200 dark:bg-green-950/50 dark:text-green-400 dark:border-green-900';
  } else if (['cancelled', 'failed', 'revoked', 'rejected', 'error', 'stopped', 'not_interested', 'suppressed'].includes(key)) {
    tone = 'bg-red-50 text-[#DC2626] border border-red-200 dark:bg-red-950/50 dark:text-red-400 dark:border-red-900';
  } else if (['paused', 'pending', 'busy', 'no_answer', 'no_response', 'retry_scheduled', 'follow_up_required', 'requires_review', 'reconciliation_required', 'stale', 'warning', 'duplicate'].includes(key)) {
    tone = 'bg-amber-50 text-[#D97706] border border-amber-200 dark:bg-amber-950/50 dark:text-amber-400 dark:border-amber-900';
  } else if (['running', 'scheduled', 'calling', 'queued', 'submitted', 'new_lead', 'assigned', 'contacted', 'interested', 'broadcast_completed', 'live'].includes(key)) {
    tone = 'bg-[#FFF1F4] text-[#E81140] border border-[#FFC5D3] dark:bg-[#E81140]/15 dark:text-[#FF5D88] dark:border-[#E81140]/30';
  } else if (key === 'mock') {
    tone = 'bg-purple-50 text-purple-700 border border-purple-200 dark:bg-purple-950/50 dark:text-purple-300 dark:border-purple-900';
  }

  return (
    <span className={clsx('inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium whitespace-nowrap', tone, className)}>
      {formatLabel(value)}
    </span>
  );
}

export const Input = React.forwardRef(function Input({ label, error, hint, className, ...props }, ref) {
  return (
    <div className="space-y-1">
      {label && (
        <label className="block text-xs font-semibold uppercase tracking-wide text-[#64748B] dark:text-slate-400">
          {label}
        </label>
      )}
      <input
        ref={ref}
        className={clsx(
          'w-full rounded-xl border bg-white dark:bg-slate-950 px-3.5 py-2 text-sm text-[#0F172A] dark:text-slate-100 placeholder-slate-400 transition-colors',
          error ? 'border-[#E81140]' : 'border-[#D2D6E0] dark:border-[#262B3B] focus:border-[#E81140]',
          className
        )}
        {...props}
      />
      {hint && !error && <p className="text-xs text-[#64748B] dark:text-slate-400">{hint}</p>}
      {error && <p className="text-xs text-[#DC2626]">{error}</p>}
    </div>
  );
});

export const Select = React.forwardRef(function Select({ label, error, children, className, ...props }, ref) {
  return (
    <div className="space-y-1">
      {label && (
        <label className="block text-xs font-semibold uppercase tracking-wide text-[#64748B] dark:text-slate-400">
          {label}
        </label>
      )}
      <select
        ref={ref}
        className={clsx(
          'w-full rounded-xl border bg-white dark:bg-slate-950 px-3 py-2 text-sm text-[#0F172A] dark:text-slate-100 transition-colors',
          error ? 'border-[#E81140]' : 'border-[#D2D6E0] dark:border-[#262B3B] focus:border-[#E81140]',
          className
        )}
        {...props}
      >
        {children}
      </select>
      {error && <p className="text-xs text-[#DC2626]">{error}</p>}
    </div>
  );
});

export const Textarea = React.forwardRef(function Textarea({ label, error, hint, className, ...props }, ref) {
  return (
    <div className="space-y-1">
      {label && (
        <label className="block text-xs font-semibold uppercase tracking-wide text-[#64748B] dark:text-slate-400">
          {label}
        </label>
      )}
      <textarea
        ref={ref}
        className={clsx(
          'w-full rounded-xl border bg-white dark:bg-slate-950 px-3.5 py-2.5 text-sm text-[#0F172A] dark:text-slate-100 placeholder-slate-400 transition-colors',
          error ? 'border-[#E81140]' : 'border-[#D2D6E0] dark:border-[#262B3B] focus:border-[#E81140]',
          className
        )}
        {...props}
      />
      {hint && !error && <p className="text-xs text-[#64748B] dark:text-slate-400">{hint}</p>}
      {error && <p className="text-xs text-[#DC2626]">{error}</p>}
    </div>
  );
});

export function Modal({ open, onClose, title, subtitle, children, size = 'md' }) {
  if (!open) return null;
  const widths = { sm: 'max-w-md', md: 'max-w-xl', lg: 'max-w-3xl', xl: 'max-w-5xl' };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4 overflow-y-auto">
      <div
        role="dialog"
        aria-modal="true"
        className={clsx(
          'w-full bg-white dark:bg-slate-900 border border-[#E2E8F0] dark:border-slate-800 rounded-2xl shadow-2xl my-8',
          widths[size]
        )}
      >
        <div className="flex items-start justify-between px-6 py-4 border-b border-[#E2E8F0] dark:border-slate-800">
          <div>
            <h2 className="text-lg font-semibold text-[#0F172A] dark:text-white">{title}</h2>
            {subtitle && <p className="text-xs text-[#64748B] dark:text-slate-400 mt-0.5">{subtitle}</p>}
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Close modal"
            className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800"
          >
            <X className="w-5 h-5" />
          </button>
        </div>
        <div className="px-6 py-5 max-h-[80vh] overflow-y-auto">{children}</div>
      </div>
    </div>
  );
}

export function ConfirmDialog({ open, onClose, onConfirm, title, message, confirmText = 'Confirm', variant = 'danger', loading }) {
  return (
    <Modal open={open} onClose={onClose} title={title} size="sm">
      <p className="text-sm text-[#64748B] dark:text-slate-300 leading-relaxed mb-6">{message}</p>
      <div className="flex justify-end gap-2">
        <Button variant="secondary" onClick={onClose} disabled={loading}>
          Cancel
        </Button>
        <Button variant={variant} onClick={onConfirm} loading={loading}>
          {confirmText}
        </Button>
      </div>
    </Modal>
  );
}

export function Skeleton({ className }) {
  return <div className={clsx('animate-pulse rounded-xl bg-slate-200 dark:bg-slate-800', className)} />;
}

export function EmptyState({ title, description, action, icon: Icon = Inbox }) {
  return (
    <div className="flex flex-col items-center justify-center py-14 px-6 text-center">
      <div className="w-12 h-12 rounded-2xl bg-[#FFF1F4] dark:bg-[#E81140]/15 flex items-center justify-center text-[#E81140] mb-3">
        <Icon className="w-6 h-6" />
      </div>
      <h3 className="text-base font-semibold text-[#0F172A] dark:text-white">{title}</h3>
      {description && <p className="text-sm text-[#64748B] dark:text-slate-400 max-w-md mt-1">{description}</p>}
      {action && <div className="mt-4">{action}</div>}
    </div>
  );
}

export function Pagination({ meta, onPageChange }) {
  if (!meta || meta.last_page <= 1) return null;

  return (
    <div className="flex items-center justify-between px-4 py-3 border-t border-[#E2E8F0] dark:border-slate-800 text-xs text-[#64748B] dark:text-slate-400">
      <span>
        Page <strong className="text-[#0F172A] dark:text-white">{meta.current_page}</strong> of{' '}
        <strong className="text-[#0F172A] dark:text-white">{meta.last_page}</strong> ({meta.total} total)
      </span>
      <div className="flex items-center gap-1.5">
        <Button
          variant="secondary"
          size="xs"
          disabled={meta.current_page <= 1}
          onClick={() => onPageChange(meta.current_page - 1)}
        >
          <ChevronLeft className="w-3.5 h-3.5" /> Prev
        </Button>
        <Button
          variant="secondary"
          size="xs"
          disabled={meta.current_page >= meta.last_page}
          onClick={() => onPageChange(meta.current_page + 1)}
        >
          Next <ChevronRight className="w-3.5 h-3.5" />
        </Button>
      </div>
    </div>
  );
}
