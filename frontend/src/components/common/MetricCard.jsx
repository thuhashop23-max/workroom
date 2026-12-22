import React from 'react';
import { TrendingUp, TrendingDown } from 'lucide-react';

export const MetricCard = ({ title, value, icon: Icon, trend, trendUp, color = 'crimson', subtitle }) => {
    const colorMap = {
        crimson: 'bg-[#FFF1F4] dark:bg-[#E81140]/15 text-[#E81140] dark:text-[#FF5D88] border-[#FFC5D3] dark:border-[#E81140]/25',
        indigo: 'bg-[#FFF1F4] dark:bg-[#E81140]/15 text-[#E81140] dark:text-[#FF5D88] border-[#FFC5D3] dark:border-[#E81140]/25',
        emerald: 'bg-emerald-50 dark:bg-emerald-500/15 text-[#16A34A] dark:text-emerald-400 border-emerald-200 dark:border-emerald-500/25',
        amber: 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-400 border-amber-200 dark:border-amber-500/25',
        rose: 'bg-rose-50 dark:bg-rose-500/15 text-[#C70D36] dark:text-rose-400 border-rose-200 dark:border-rose-500/25',
        cyan: 'bg-sky-50 dark:bg-cyan-500/15 text-sky-700 dark:text-cyan-400 border-sky-200 dark:border-cyan-500/25',
        blue: 'bg-blue-50 dark:bg-blue-500/15 text-blue-700 dark:text-blue-400 border-blue-200 dark:border-blue-500/25',
    };

    const iconClass = colorMap[color] || colorMap.crimson;

    return (
        <div className="bg-white dark:bg-[#10131C] border border-[#E2E5EC] dark:border-[#262B3B] rounded-2xl p-5 hover:border-[#FFC5D3] dark:hover:border-[#E81140]/40 transition-all duration-200 shadow-sm">
            <div className="flex items-start justify-between">
                <div>
                    <p className="text-xs font-medium text-[#647084] dark:text-[#8B93A9] uppercase tracking-wider">{title}</p>
                    <h4 className="text-2xl font-bold text-[#0C0E14] dark:text-white mt-2">{value}</h4>
                    {subtitle && <p className="text-xs text-[#647084] dark:text-[#8B93A9] mt-1">{subtitle}</p>}
                </div>
                {Icon && (
                    <div className={`p-2.5 rounded-xl border ${iconClass}`}>
                        <Icon className="w-5 h-5" />
                    </div>
                )}
            </div>
            {trend && (
                <div className="mt-4 flex items-center text-xs">
                    <span className={`inline-flex items-center font-medium ${trendUp ? 'text-[#16A34A] dark:text-emerald-400' : 'text-[#E81140] dark:text-rose-400'}`}>
                        {trendUp ? <TrendingUp className="w-3.5 h-3.5 mr-1" /> : <TrendingDown className="w-3.5 h-3.5 mr-1" />}
                        {trend}
                    </span>
                    <span className="text-[#8B93A9] ml-2">vs last period</span>
                </div>
            )}
        </div>
    );
};
