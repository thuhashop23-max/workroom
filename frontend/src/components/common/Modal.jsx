import React, { useEffect } from 'react';
import { X } from 'lucide-react';

export const Modal = ({ isOpen, onClose, title, children, maxWidth = 'max-w-lg' }) => {
    useEffect(() => {
        const handleEsc = (e) => {
            if (e.key === 'Escape') onClose?.();
        };
        if (isOpen) {
            document.addEventListener('keydown', handleEsc);
            document.body.style.overflow = 'hidden';
        }
        return () => {
            document.removeEventListener('keydown', handleEsc);
            document.body.style.overflow = 'unset';
        };
    }, [isOpen, onClose]);

    if (!isOpen) return null;

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-[#0C0E14]/60 backdrop-blur-sm">
            <div className={`w-full ${maxWidth} bg-white dark:bg-[#10131C] border border-[#E2E5EC] dark:border-[#262B3B] rounded-2xl shadow-2xl overflow-hidden animate-in fade-in zoom-in-95 duration-200`}>
                <div className="flex items-center justify-between px-6 py-4 border-b border-[#E2E5EC] dark:border-[#262B3B]">
                    <h3 className="text-base font-semibold text-[#0C0E14] dark:text-[#F4F5F7]">{title}</h3>
                    <button
                        type="button"
                        onClick={onClose}
                        className="p-1.5 rounded-lg text-[#647084] dark:text-[#8B93A9] hover:text-[#0C0E14] dark:hover:text-white hover:bg-[#F4F5F7] dark:hover:bg-[#171B26] transition-colors cursor-pointer"
                    >
                        <X className="w-5 h-5" />
                    </button>
                </div>
                <div className="p-6 max-h-[80vh] overflow-y-auto text-[#0C0E14] dark:text-[#F4F5F7]">{children}</div>
            </div>
        </div>
    );
};
