import React from 'react';

export const Card = ({ children, className = '', title, subtitle, action, footer, ...restProps }) => {
    return (
        <div
            className={`bg-[#10131C] border border-[#262B3B] rounded-xl shadow-sm overflow-hidden ${className}`}
            {...restProps}
        >
            {(title || action) && (
                <div className="px-5 py-4 border-b border-[#262B3B] flex items-center justify-between">
                    <div>
                        {title && <h3 className="text-sm font-semibold text-[#F4F5F7]">{title}</h3>}
                        {subtitle && <p className="text-xs text-[#8B93A9] mt-0.5">{subtitle}</p>}
                    </div>
                    {action && <div>{action}</div>}
                </div>
            )}
            <div className="p-5">{children}</div>
            {footer && (
                <div className="px-5 py-3 border-t border-[#262B3B] bg-[#0C0E14]/50 text-xs text-[#8B93A9]">
                    {footer}
                </div>
            )}
        </div>
    );
};

