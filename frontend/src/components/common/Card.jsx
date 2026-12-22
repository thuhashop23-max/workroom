import React from 'react';

export const Card = ({ children, className = '', title, subtitle, action, footer, ...restProps }) => {
    return (
        <div
            className={`bg-white dark:bg-[#10131C] border border-[#E2E5EC] dark:border-[#262B3B] rounded-2xl shadow-sm overflow-hidden transition-colors ${className}`}
            {...restProps}
        >
            {(title || action) && (
                <div className="px-5 py-4 border-b border-[#E2E5EC] dark:border-[#262B3B] flex flex-wrap items-center justify-between gap-2 bg-white dark:bg-[#10131C]">
                    <div>
                        {title && <h3 className="text-sm font-semibold text-[#0C0E14] dark:text-[#F4F5F7]">{title}</h3>}
                        {subtitle && <p className="text-xs text-[#647084] dark:text-[#8B93A9] mt-0.5">{subtitle}</p>}
                    </div>
                    {action && <div>{action}</div>}
                </div>
            )}
            <div className="p-5">{children}</div>
            {footer && (
                <div className="px-5 py-3 border-t border-[#E2E5EC] dark:border-[#262B3B] bg-[#F8F9FB] dark:bg-[#0C0E14]/60 text-xs text-[#647084] dark:text-[#8B93A9]">
                    {footer}
                </div>
            )}
        </div>
    );
};
