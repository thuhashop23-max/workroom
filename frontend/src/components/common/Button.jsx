import React from 'react';

const variantClasses = {
    primary: 'bg-[#E81140] hover:bg-[#C70D36] text-white shadow-sm shadow-[#E81140]/20 focus:ring-[#E81140]',
    secondary: 'bg-[#171B26] hover:bg-[#262B3B] text-[#F4F5F7] border border-[#262B3B] focus:ring-[#4A5464]',
    danger: 'bg-[#A30B2D] hover:bg-[#850D29] text-white shadow-sm focus:ring-[#E81140]',
    success: 'bg-emerald-600 hover:bg-emerald-500 text-white shadow-sm focus:ring-emerald-500',
    ghost: 'hover:bg-[#171B26] text-[#8B93A9] hover:text-white',
    outline: 'border border-[#E81140]/40 text-[#FF5D88] hover:bg-[#E81140]/10 focus:ring-[#E81140]',
};

const sizeClasses = {
    xs: 'px-2 py-1 text-xs',
    sm: 'px-3 py-1.5 text-xs',
    md: 'px-4 py-2 text-sm',
    lg: 'px-5 py-2.5 text-base',
};

export const Button = ({
    children,
    type = 'button',
    variant = 'primary',
    size = 'md',
    disabled = false,
    loading = false,
    icon: Icon,
    className = '',
    onClick,
    ...props
}) => {
    return (
        <button
            type={type}
            disabled={disabled || loading}
            onClick={onClick}
            className={`inline-flex items-center justify-center font-medium rounded-lg transition-all duration-150 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-offset-[#0C0E14] disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer ${variantClasses[variant]} ${sizeClasses[size]} ${className}`}
            {...props}
        >
            {loading ? (
                <svg className="animate-spin -ml-1 mr-2 h-4 w-4 text-current" fill="none" viewBox="0 0 24 24">
                    <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4"></circle>
                    <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
            ) : Icon ? (
                <Icon className={`h-4 w-4 ${children ? 'mr-2' : ''}`} />
            ) : null}
            {children}
        </button>
    );
};

