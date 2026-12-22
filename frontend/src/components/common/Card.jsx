import React from 'react';

export const Card = ({ children, className = '', title, subtitle, action, footer, ...restProps }) => {
    return (
        <div
            className={`bg-white dark:bg-[#11141D] border border-[#E7E9EF] dark:border-[#1E2330] rounded-2xl elevated-card overflow-hidden transition-colors ${className}`}
            {...restProps}
        >
            {(title || action) && (
                <div className="px-5 py-4 border-b border-[#E7E9EF] dark:border-[#1E2330] flex flex-wrap items-center justify-between gap-2 bg-white dark:bg-[#11141D]">
                    <div>
                        {title && <h3 className="text-[13.5px] font-semibold tracking-[-0.01em] text-[#0C0E14] dark:text-[#F4F5F7]">{title}</h3>}
                        {subtitle && <p className="text-xs text-[#5A6475] dark:text-[#8B93A9] mt-0.5">{subtitle}</p>}
                    </div>
                    {action && <div>{action}</div>}
                </div>
            )}
            <div className="p-5">{children}</div>
            {footer && (
                <div className="px-5 py-3 border-t border-[#E7E9EF] dark:border-[#1E2330] bg-[#F6F7F9] dark:bg-[#0B0D13]/60 text-xs text-[#5A6475] dark:text-[#8B93A9]">
                    {footer}
                </div>
            )}
        </div>
    );
};
