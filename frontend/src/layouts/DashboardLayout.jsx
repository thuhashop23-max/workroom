import React, { useState } from 'react';
import { NavLink, Outlet, useNavigate } from 'react-router-dom';
import {
  LayoutDashboard, Users, FolderKanban, Upload, ShieldBan,
  Megaphone, PlusCircle, FileAudio, PhoneCall,
  UserCheck, ClipboardList, BarChart3, FileSpreadsheet,
  Plug, Wallet, UserCog, ScrollText, Settings,
  MessageSquare, MessageCircle, Bookmark, Share2, Award,
  Bot, PhoneOutgoing, Disc3, SlidersHorizontal,
  ChevronLeft, ChevronRight, Sun, Moon, LogOut, Menu, X, Radio
} from 'lucide-react';
import { useAuth } from '../contexts/AuthContext';
import { useTheme } from '../contexts/ThemeContext';

const NAV_SECTIONS = [
  {
    title: 'Overview',
    items: [
      { to: '/', label: 'Dashboard', icon: LayoutDashboard, perm: 'dashboard.view', end: true },
    ],
  },
  {
    title: 'Omnichannel Inbox',
    items: [
      { to: '/inbox', label: 'Unified Inbox', icon: MessageSquare, perm: 'inbox.view' },
      { to: '/moderator-performance', label: 'Moderator Replies', icon: Award, perm: 'moderators.view' },
      { to: '/comments', label: 'Social Comments', icon: MessageCircle, perm: 'comments.manage' },
      { to: '/saved-messages', label: 'Saved Messages', icon: Bookmark, perm: 'saved_messages.manage' },
      { to: '/social-connections', label: 'Social Channels', icon: Share2, perm: 'channels.manage' },
    ],
  },
  {
    title: 'AI Calling',
    items: [
      { to: '/ai-calling', label: 'AI Calling Studio', icon: Bot, perm: 'calls.view' },
      { to: '/ip-call', label: 'IP Dialer', icon: PhoneOutgoing, perm: 'calls.view' },
      { to: '/call-recordings', label: 'Call Recordings', icon: Disc3, perm: 'calls.view' },
      { to: '/call-center-config', label: 'ePBX Call Config', icon: SlidersHorizontal, perm: 'integrations.manage' },
    ],
  },
  {
    title: 'Contacts',
    items: [
      { to: '/students', label: 'All Students', icon: Users, perm: 'students.view' },
      { to: '/groups', label: 'Student Groups', icon: FolderKanban, perm: 'groups.view' },
      { to: '/import-students', label: 'Import Students', icon: Upload, perm: 'students.import' },
      { to: '/suppression', label: 'Suppression List', icon: ShieldBan, perm: 'suppression.view' },
    ],
  },
  {
    title: 'Voice Marketing',
    items: [
      { to: '/campaigns', label: 'All Campaigns', icon: Megaphone, perm: 'campaigns.view', end: true },
      { to: '/campaigns/create', label: 'Create Campaign', icon: PlusCircle, perm: 'campaigns.manage' },
      { to: '/voice-templates', label: 'Voice Templates', icon: FileAudio, perm: 'templates.view' },
      { to: '/calls', label: 'Call History', icon: PhoneCall, perm: 'calls.view' },
    ],
  },
  {
    title: 'Follow-up',
    items: [
      { to: '/interested-students', label: 'Interested Students', icon: UserCheck, perm: 'followups.view' },
      { to: '/follow-up-tasks', label: 'Follow-up Tasks', icon: ClipboardList, perm: 'followups.view' },
    ],
  },
  {
    title: 'Insights',
    items: [
      { to: '/analytics', label: 'Analytics', icon: BarChart3, perm: 'analytics.view' },
      { to: '/reports', label: 'Reports', icon: FileSpreadsheet, perm: 'analytics.view' },
    ],
  },
  {
    title: 'Administration',
    items: [
      { to: '/integrations/epbx', label: 'ePBX Integration', icon: Plug, perm: 'integrations.manage' },
      { to: '/wallet', label: 'Wallet & Usage', icon: Wallet, perm: 'wallet.view' },
      { to: '/team', label: 'Team Members', icon: UserCog, perm: 'users.manage' },
      { to: '/activity-logs', label: 'Activity Logs', icon: ScrollText, perm: 'activity_logs.view' },
      { to: '/settings', label: 'Settings', icon: Settings, perm: 'dashboard.view' },
    ],
  },
];

export default function DashboardLayout() {
  const { user, epbxMode, logout, hasPermission } = useAuth();
  const { dark, toggleTheme } = useTheme();
  const navigate = useNavigate();
  const [collapsed, setCollapsed] = useState(false);
  const [mobileOpen, setMobileOpen] = useState(false);
  const [profileMenuOpen, setProfileMenuOpen] = useState(false);

  const visibleSections = NAV_SECTIONS.map((sec) => ({
    ...sec,
    items: sec.items.filter((item) => hasPermission(item.perm)),
  })).filter((sec) => sec.items.length > 0);

  const handleLogout = async () => {
    await logout();
    navigate('/login');
  };

  const renderNav = (onLinkClick) => (
    <nav className="flex-1 overflow-y-auto px-3 py-4 space-y-5" aria-label="Primary Sidebar Navigation">
      {visibleSections.map((section) => (
        <div key={section.title}>
          {!collapsed && (
            <p className="px-3 mb-1.5 text-[11px] font-semibold uppercase tracking-wider text-[#64748B] dark:text-slate-500">
              {section.title}
            </p>
          )}
          <div className="space-y-0.5">
            {section.items.map((item) => {
              const Icon = item.icon;
              return (
                <NavLink
                  key={item.to}
                  to={item.to}
                  end={item.end}
                  onClick={onLinkClick}
                  title={collapsed ? item.label : undefined}
                  className={({ isActive }) =>
                    `flex items-center gap-3 px-3 py-2 rounded-xl text-sm font-medium transition-all duration-150 ${
                      isActive
                        ? 'bg-[#E81140] text-white shadow-sm shadow-[#E81140]/30'
                        : 'text-[#4A5464] dark:text-[#8B93A9] hover:bg-[#FFF1F4] dark:hover:bg-[#171B26] hover:text-[#E81140] dark:hover:text-white'
                    }`
                  }
                >
                  <Icon className="w-4 h-4 shrink-0" />
                  {!collapsed && <span className="truncate">{item.label}</span>}
                </NavLink>
              );
            })}
          </div>
        </div>
      ))}
    </nav>
  );

  return (
    <div className="min-h-screen flex bg-[#F4F5F7] dark:bg-[#0C0E14] text-[#0C0E14] dark:text-[#F4F5F7]">
      {/* Desktop Sidebar */}
      <aside
        className={`hidden lg:flex flex-col bg-white dark:bg-[#10131C] border-r border-[#D2D6E0] dark:border-[#262B3B] transition-all duration-200 sticky top-0 h-screen ${
          collapsed ? 'w-[72px]' : 'w-64'
        }`}
      >
        <div className="h-16 flex items-center justify-between px-4 border-b border-[#D2D6E0] dark:border-[#262B3B]">
          <div className="flex items-center gap-2.5 overflow-hidden">
            <div className="w-9 h-9 rounded-xl brand-gradient flex items-center justify-center text-white font-bold shadow-brand-sm shrink-0">
              <Radio className="w-5 h-5" />
            </div>
            {!collapsed && (
              <div className="leading-tight truncate">
                <p className="font-bold text-sm tracking-tight text-[#0C0E14] dark:text-white">
                  Thuhashop <span className="text-[#E81140]">Workroom</span>
                </p>
                <p className="text-[11px] text-[#4A5464] dark:text-[#8B93A9]">Omnichannel & Voice CRM</p>
              </div>
            )}
          </div>
          <button
            type="button"
            onClick={() => setCollapsed((c) => !c)}
            aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
            className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800"
          >
            {collapsed ? <ChevronRight className="w-4 h-4" /> : <ChevronLeft className="w-4 h-4" />}
          </button>
        </div>
        {renderNav()}
      </aside>

      {/* Mobile Drawer */}
      {mobileOpen && (
        <div className="fixed inset-0 z-50 lg:hidden flex">
          <div className="fixed inset-0 bg-slate-900/50" onClick={() => setMobileOpen(false)} />
          <div className="relative w-72 max-w-[85vw] bg-white dark:bg-slate-900 h-full flex flex-col shadow-2xl">
            <div className="h-16 flex items-center justify-between px-4 border-b border-[#D2D6E0] dark:border-[#262B3B]">
              <div className="flex items-center gap-2.5">
                <div className="w-8 h-8 rounded-xl brand-gradient flex items-center justify-center text-white">
                  <Radio className="w-4 h-4" />
                </div>
                <span className="font-bold text-sm">Thuhashop <span className="text-[#E81140]">Workroom</span></span>
              </div>
              <button type="button" onClick={() => setMobileOpen(false)} aria-label="Close navigation">
                <X className="w-5 h-5" />
              </button>
            </div>
            {renderNav(() => setMobileOpen(false))}
          </div>
        </div>
      )}

      {/* Main Column */}
      <div className="flex-1 flex flex-col min-w-0">
        {/* Topbar */}
        <header className="h-16 sticky top-0 z-30 bg-white/90 dark:bg-[#10131C]/90 backdrop-blur border-b border-[#D2D6E0] dark:border-[#262B3B] px-4 lg:px-8 flex items-center justify-between gap-4">
          <div className="flex items-center gap-3">
            <button
              type="button"
              onClick={() => setMobileOpen(true)}
              aria-label="Open menu"
              className="lg:hidden p-2 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800"
            >
              <Menu className="w-5 h-5" />
            </button>

            <span
              className={`inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border ${
                epbxMode === 'live'
                  ? 'bg-emerald-50 text-[#16A34A] border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-400 dark:border-emerald-900'
                  : 'bg-[#FFF1F4] text-[#E81140] border-[#FFC5D3] dark:bg-[#E81140]/15 dark:text-[#FF5D88] dark:border-[#E81140]/30'
              }`}
            >
              <span className={`w-2 h-2 rounded-full ${epbxMode === 'live' ? 'bg-[#16A34A] animate-pulse' : 'bg-[#E81140]'}`} />
              {epbxMode === 'live' ? 'LIVE ePBX MODE' : 'MOCK MODE (Simulated)'}
            </span>
          </div>

          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={toggleTheme}
              aria-label="Toggle dark mode"
              className="p-2 rounded-xl text-[#64748B] dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800"
            >
              {dark ? <Sun className="w-4 h-4" /> : <Moon className="w-4 h-4" />}
            </button>

            <div className="relative">
              <button
                type="button"
                onClick={() => setProfileMenuOpen((o) => !o)}
                className="flex items-center gap-2.5 pl-2 pr-3 py-1.5 rounded-xl border border-[#E2E8F0] dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800"
              >
                <div className="w-7 h-7 rounded-lg brand-gradient text-white text-xs font-bold flex items-center justify-center">
                  {(user?.name || 'U').charAt(0).toUpperCase()}
                </div>
                <div className="hidden sm:block text-left leading-tight">
                  <p className="text-xs font-semibold text-[#0F172A] dark:text-white">{user?.name}</p>
                  <p className="text-[11px] text-[#64748B] dark:text-slate-400">
                    {user?.primary_role?.display_name || 'Staff'}
                  </p>
                </div>
              </button>

              {profileMenuOpen && (
                <>
                  <div className="fixed inset-0 z-10" onClick={() => setProfileMenuOpen(false)} />
                  <div className="absolute right-0 mt-2 w-56 z-20 rounded-xl bg-white dark:bg-slate-900 border border-[#E2E8F0] dark:border-slate-800 shadow-xl py-1.5">
                    <div className="px-3.5 py-2 border-b border-[#E2E8F0] dark:border-slate-800">
                      <p className="text-xs font-semibold truncate">{user?.name}</p>
                      <p className="text-[11px] text-[#64748B] truncate">{user?.email}</p>
                    </div>
                    <button
                      type="button"
                      onClick={() => {
                        setProfileMenuOpen(false);
                        navigate('/settings');
                      }}
                      className="w-full flex items-center gap-2 px-3.5 py-2 text-xs hover:bg-slate-50 dark:hover:bg-slate-800"
                    >
                      <Settings className="w-3.5 h-3.5" /> Account & Security
                    </button>
                    <button
                      type="button"
                      onClick={handleLogout}
                      className="w-full flex items-center gap-2 px-3.5 py-2 text-xs text-[#DC2626] hover:bg-red-50 dark:hover:bg-red-950/30"
                    >
                      <LogOut className="w-3.5 h-3.5" /> Sign Out
                    </button>
                  </div>
                </>
              )}
            </div>
          </div>
        </header>

        {/* Page Content */}
        <main className="flex-1 p-4 lg:p-8 max-w-[1440px] w-full mx-auto">
          <Outlet />
        </main>
      </div>
    </div>
  );
}
