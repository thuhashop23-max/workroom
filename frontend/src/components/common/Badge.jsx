import React from 'react';

const variantClasses = {
    primary: 'bg-[#FFF1F4] dark:bg-[#E81140]/15 text-[#E81140] dark:text-[#FF5D88] border border-[#FFC5D3] dark:border-[#E81140]/30',
    success: 'bg-emerald-50 dark:bg-emerald-500/15 text-[#16A34A] dark:text-emerald-400 border border-emerald-200 dark:border-emerald-500/30',
    warning: 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-400 border border-amber-200 dark:border-amber-500/30',
    danger: 'bg-rose-50 dark:bg-rose-500/15 text-[#C70D36] dark:text-rose-400 border border-rose-200 dark:border-rose-500/30',
    info: 'bg-sky-50 dark:bg-cyan-500/15 text-sky-700 dark:text-cyan-400 border border-sky-200 dark:border-cyan-500/30',
    neutral: 'bg-[#F4F5F7] dark:bg-[#171B26] text-[#4A5464] dark:text-[#CBD5E1] border border-[#D2D6E0] dark:border-[#262B3B]',
    facebook: 'bg-blue-50 dark:bg-blue-600/15 text-blue-700 dark:text-blue-400 border border-blue-200 dark:border-blue-500/30',
    instagram: 'bg-pink-50 dark:bg-pink-600/15 text-pink-700 dark:text-pink-400 border border-pink-200 dark:border-pink-500/30',
    whatsapp: 'bg-emerald-50 dark:bg-emerald-600/15 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-500/30',
    cold: 'bg-[#F4F5F7] dark:bg-[#171B26] text-[#4A5464] dark:text-slate-300 border border-[#D2D6E0] dark:border-[#262B3B]',
    warm: 'bg-sky-50 dark:bg-sky-500/20 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-500/30',
    hot: 'bg-orange-50 dark:bg-orange-500/20 text-orange-700 dark:text-orange-400 border border-orange-200 dark:border-orange-500/30 animate-pulse',
    converted: 'bg-emerald-50 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30 font-semibold',
    lost: 'bg-rose-50 dark:bg-red-500/20 text-[#C70D36] dark:text-red-400 border border-rose-200 dark:border-red-500/30',
};

export const Badge = ({ children, variant = 'neutral', size = 'sm', className = '' }) => {
    const sizeClasses = size === 'xs' ? 'px-2 py-0.5 text-[10px]' : 'px-2.5 py-0.5 text-xs';
    const cls = variantClasses[variant] || variantClasses.neutral;

    return (
        <span className={`inline-flex items-center font-medium rounded-full ${sizeClasses} ${cls} ${className}`}>
            {children}
        </span>
    );
};
