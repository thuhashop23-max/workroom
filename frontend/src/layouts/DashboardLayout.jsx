import React, { useState } from 'react';
import { NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom';
import {
  LayoutDashboard, Users, FolderKanban, Upload, ShieldBan,
  Megaphone, PlusCircle, FileAudio, PhoneCall,
  UserCheck, ClipboardList, BarChart3, FileSpreadsheet,
  Plug, PlugZap, Wallet, UserCog, ScrollText, Settings,
  MessageSquare, MessageCircle, Bookmark, Share2, Award,
  Bot, PhoneOutgoing, Disc3, SlidersHorizontal, Send, Sparkles,
  ChevronLeft, ChevronRight, ChevronDown, Sun, Moon, LogOut, Menu, X, Radio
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
    title: '',
    items: [
      {
        label: 'Connector',
        icon: PlugZap,
        perm: 'channels.manage',
        children: [
          { to: '/connector/destinations', label: 'Social Media Destination', icon: Share2, perm: 'channels.manage' },
        ],
      },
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
      { to: '/publisher', label: 'Social Publisher', icon: Send, perm: 'channels.manage' },
      { to: '/ai-content-studio', label: 'AI Content Studio', icon: Sparkles, perm: 'channels.manage' },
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
  const location = useLocation();
  const isInboxRoute = location.pathname.startsWith('/inbox');
  const [collapsed, setCollapsed] = useState(false);
  const [mobileOpen, setMobileOpen] = useState(false);
  const [profileMenuOpen, setProfileMenuOpen] = useState(false);
  const [openMenus, setOpenMenus] = useState({ Connector: true });

  const toggleMenu = (label) => {
    setOpenMenus((prev) => ({ ...prev, [label]: !prev[label] }));
  };

  const visibleSections = NAV_SECTIONS.map((sec) => ({
    ...sec,
    items: sec.items
      .map((item) => {
        if (item.children) {
          const visibleChildren = item.children.filter((c) => hasPermission(c.perm));
          if (visibleChildren.length === 0) return null;
          return { ...item, children: visibleChildren };
        }
        return hasPermission(item.perm) ? item : null;
      })
      .filter(Boolean),
  })).filter((sec) => sec.items.length > 0);

  const handleLogout = async () => {
    await logout();
    navigate('/login');
  };

  const renderNav = (onLinkClick) => (
    <nav className="flex-1 overflow-y-auto px-3 py-4 space-y-5" aria-label="Primary Sidebar Navigation">
      {visibleSections.map((section, idx) => (
        <div key={section.title || `sec-${idx}`}>
          {!collapsed && section.title && (
            <p className="px-3 mb-1.5 text-[10px] font-semibold uppercase tracking-[0.08em] text-[#8B93A9] dark:text-[#5F687D]">
              {section.title}
            </p>
          )}
          <div className="space-y-0.5">
            {section.items.map((item) => {
              const Icon = item.icon;
              if (item.children) {
                const isChildActive = item.children.some((c) => location.pathname.startsWith(c.to));
                const isOpen = openMenus[item.label] ?? true;

                if (collapsed) {
                  const firstChild = item.children[0];
                  return (
                    <NavLink
                      key={item.label}
                      to={firstChild.to}
                      onClick={onLinkClick}
                      title={`${item.label} — ${firstChild.label}`}
                      className={({ isActive }) =>
                        `relative group flex items-center gap-2.5 px-3 py-2 rounded-xl text-[13px] transition-all duration-150 ${
                          isActive
                            ? 'bg-[#FFF1F4] text-[#E81140] font-semibold dark:bg-[#E81140]/14 dark:text-[#FF5D88]'
                            : 'text-[#4A5464] dark:text-[#98A1B5] font-medium hover:bg-[#F4F5F7] dark:hover:bg-[#171B26] hover:text-[#0C0E14] dark:hover:text-white'
                        }`
                      }
                    >
                      <Icon className="w-[17px] h-[17px] shrink-0" />
                    </NavLink>
                  );
                }

                return (
                  <div key={item.label} className="space-y-0.5">
                    <button
                      type="button"
                      onClick={() => toggleMenu(item.label)}
                      className={`w-full flex items-center justify-between gap-2 px-3 py-2 rounded-xl text-[13px] transition-all duration-150 cursor-pointer ${
                        isChildActive
                          ? 'text-[#E81140] font-semibold dark:text-[#FF5D88] bg-[#FFF1F4]/60 dark:bg-[#E81140]/10'
                          : 'text-[#4A5464] dark:text-[#98A1B5] font-medium hover:bg-[#F4F5F7] dark:hover:bg-[#171B26] hover:text-[#0C0E14] dark:hover:text-white'
                      }`}
                    >
                      <span className="flex items-center gap-2.5 min-w-0">
                        <Icon className={`w-[17px] h-[17px] shrink-0 ${isChildActive ? 'text-[#E81140] dark:text-[#FF5D88]' : 'text-[#8B93A9]'}`} />
                        <span className="truncate">{item.label}</span>
                      </span>
                      <ChevronDown className={`w-3.5 h-3.5 shrink-0 transition-transform duration-150 ${isOpen ? 'rotate-0' : '-rotate-90'}`} />
                    </button>

                    {isOpen && (
                      <div className="pl-4 ml-2.5 border-l border-[#E7E9EF] dark:border-[#1E2330] space-y-0.5">
                        {item.children.map((sub) => {
                          const SubIcon = sub.icon;
                          return (
                            <NavLink
                              key={sub.to}
                              to={sub.to}
                              onClick={onLinkClick}
                              className={({ isActive }) =>
                                `relative group flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-[12.5px] transition-all duration-150 ${
                                  isActive
                                    ? 'bg-[#FFF1F4] text-[#E81140] font-semibold dark:bg-[#E81140]/14 dark:text-[#FF5D88]'
                                    : 'text-[#4A5464] dark:text-[#98A1B5] font-medium hover:bg-[#F4F5F7] dark:hover:bg-[#171B26] hover:text-[#0C0E14] dark:hover:text-white'
                                }`
                              }
                            >
                              {({ isActive }) => (
                                <>
                                  <SubIcon className={`w-3.5 h-3.5 shrink-0 ${isActive ? 'text-[#E81140] dark:text-[#FF5D88]' : 'text-[#8B93A9] group-hover:text-[#0C0E14] dark:group-hover:text-white'}`} />
                                  <span className="truncate">{sub.label}</span>
                                </>
                              )}
                            </NavLink>
                          );
                        })}
                      </div>
                    )}
                  </div>
                );
              }

              return (
                <NavLink
                  key={item.to}
                  to={item.to}
                  end={item.end}
                  onClick={onLinkClick}
                  title={collapsed ? item.label : undefined}
                  className={({ isActive }) =>
                    `relative group flex items-center gap-2.5 px-3 py-2 rounded-xl text-[13px] transition-all duration-150 ${
                      isActive
                        ? 'bg-[#FFF1F4] text-[#E81140] font-semibold dark:bg-[#E81140]/14 dark:text-[#FF5D88]'
                        : 'text-[#4A5464] dark:text-[#98A1B5] font-medium hover:bg-[#F4F5F7] dark:hover:bg-[#171B26] hover:text-[#0C0E14] dark:hover:text-white'
                    }`
                  }
                >
                  {({ isActive }) => (
                    <>
                      {isActive && !collapsed && (
                        <span className="absolute left-0 top-1/2 -translate-y-1/2 w-[3px] h-5 rounded-r-full bg-[#E81140]" />
                      )}
                      <Icon className={`w-[17px] h-[17px] shrink-0 transition-colors ${isActive ? 'text-[#E81140] dark:text-[#FF5D88]' : 'text-[#8B93A9] group-hover:text-[#0C0E14] dark:group-hover:text-white'}`} />
                      {!collapsed && <span className="truncate">{item.label}</span>}
                    </>
                  )}
                </NavLink>
              );
            })}
          </div>
        </div>
      ))}
    </nav>
  );

  return (
    <div className="min-h-screen flex bg-transparent text-[#0C0E14] dark:text-[#F4F5F7]">
      {/* Desktop Sidebar */}
      <aside
        className={`hidden lg:flex flex-col bg-white/95 dark:bg-[#11141D]/95 backdrop-blur-md border-r border-[#E7E9EF] dark:border-[#1E2330] transition-all duration-200 sticky top-0 h-screen ${
          collapsed ? 'w-[72px]' : 'w-[258px]'
        }`}
      >
        <div className="h-16 flex items-center justify-between px-4 border-b border-[#E7E9EF] dark:border-[#1E2330]">
          <div className="flex items-center gap-2.5 overflow-hidden">
            <div className="w-8 h-8 rounded-xl brand-gradient flex items-center justify-center text-white shadow-brand-sm shrink-0">
              <Radio className="w-4 h-4" />
            </div>
            {!collapsed && (
              <div className="leading-tight truncate">
                <p className="font-bold text-[13.5px] tracking-[-0.02em] text-[#0C0E14] dark:text-white">
                  Thuhashop <span className="text-[#E81140]">Workroom</span>
                </p>
                <p className="text-[10.5px] text-[#647084] dark:text-[#7D869C] font-medium">Omnichannel & Voice CRM</p>
              </div>
            )}
          </div>
          <button
            type="button"
            onClick={() => setCollapsed((c) => !c)}
            aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
            className="p-1.5 rounded-lg text-[#8B93A9] hover:text-[#0C0E14] dark:hover:text-white hover:bg-[#F4F5F7] dark:hover:bg-[#171B26] transition-colors"
          >
            {collapsed ? <ChevronRight className="w-4 h-4" /> : <ChevronLeft className="w-4 h-4" />}
          </button>
        </div>
        {renderNav()}
      </aside>

      {/* Mobile Drawer */}
      {mobileOpen && (
        <div className="fixed inset-0 z-50 lg:hidden flex">
          <div className="fixed inset-0 bg-[#0C0E14]/55 backdrop-blur-xs" onClick={() => setMobileOpen(false)} />
          <div className="relative w-72 max-w-[85vw] bg-white dark:bg-[#11141D] h-full flex flex-col shadow-2xl border-r border-[#E7E9EF] dark:border-[#1E2330]">
            <div className="h-16 flex items-center justify-between px-4 border-b border-[#E7E9EF] dark:border-[#1E2330]">
              <div className="flex items-center gap-2.5">
                <div className="w-8 h-8 rounded-xl brand-gradient flex items-center justify-center text-white shadow-brand-sm">
                  <Radio className="w-4 h-4" />
                </div>
                <span className="font-bold text-sm tracking-[-0.02em]">
                  Thuhashop <span className="text-[#E81140]">Workroom</span>
                </span>
              </div>
              <button
                type="button"
                onClick={() => setMobileOpen(false)}
                aria-label="Close navigation"
                className="p-1.5 rounded-lg hover:bg-[#F4F5F7] dark:hover:bg-[#171B26]"
              >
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
        <header className="h-16 sticky top-0 z-30 bg-white/80 dark:bg-[#0B0D13]/80 backdrop-blur-xl border-b border-[#E7E9EF] dark:border-[#1E2330] px-4 lg:px-8 flex items-center justify-between gap-4">
          <div className="flex items-center gap-3">
            <button
              type="button"
              onClick={() => setMobileOpen(true)}
              aria-label="Open menu"
              className="lg:hidden p-2 rounded-xl hover:bg-[#F4F5F7] dark:hover:bg-[#171B26]"
            >
              <Menu className="w-5 h-5" />
            </button>

            <span
              className={`inline-flex items-center gap-2 px-3 py-1 rounded-full text-[11px] font-semibold tracking-wide border ${
                epbxMode === 'live'
                  ? 'bg-emerald-50 text-[#16A34A] border-emerald-200/80 dark:bg-emerald-500/10 dark:text-emerald-400 dark:border-emerald-500/25'
                  : 'bg-[#FFF1F4] text-[#C70D36] border-[#FFC5D3]/80 dark:bg-[#E81140]/12 dark:text-[#FF5D88] dark:border-[#E81140]/25'
              }`}
            >
              <span className={`w-1.5 h-1.5 rounded-full ${epbxMode === 'live' ? 'bg-[#16A34A] animate-pulse' : 'bg-[#E81140]'}`} />
              {epbxMode === 'live' ? 'LIVE ePBX' : 'MOCK MODE'}
            </span>
          </div>

          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={toggleTheme}
              aria-label="Toggle dark mode"
              title={dark ? 'Switch to Light Mode' : 'Switch to Dark Mode'}
              className="w-9 h-9 rounded-xl flex items-center justify-center border border-[#E7E9EF] dark:border-[#1E2330] bg-white dark:bg-[#11141D] text-[#5A6475] dark:text-[#98A1B5] hover:text-[#0C0E14] dark:hover:text-white hover:border-[#D2D6E0] dark:hover:border-[#2E3548] transition-all"
            >
              {dark ? <Sun className="w-4 h-4" /> : <Moon className="w-4 h-4" />}
            </button>

            <div className="relative">
              <button
                type="button"
                onClick={() => setProfileMenuOpen((o) => !o)}
                className="flex items-center gap-2.5 pl-1.5 pr-3 py-1.5 rounded-xl border border-[#E7E9EF] dark:border-[#1E2330] bg-white dark:bg-[#11141D] hover:border-[#D2D6E0] dark:hover:border-[#2E3548] transition-all"
              >
                <div className="w-7 h-7 rounded-lg brand-gradient text-white text-xs font-bold flex items-center justify-center shadow-brand-sm">
                  {(user?.name || 'U').charAt(0).toUpperCase()}
                </div>
                <div className="hidden sm:block text-left leading-tight">
                  <p className="text-xs font-semibold text-[#0C0E14] dark:text-white">{user?.name}</p>
                  <p className="text-[10.5px] text-[#647084] dark:text-[#7D869C]">
                    {user?.primary_role?.display_name || 'Staff'}
                  </p>
                </div>
              </button>

              {profileMenuOpen && (
                <>
                  <div className="fixed inset-0 z-10" onClick={() => setProfileMenuOpen(false)} />
                  <div className="absolute right-0 mt-2 w-56 z-20 rounded-2xl bg-white dark:bg-[#11141D] border border-[#E7E9EF] dark:border-[#1E2330] elevated-card py-1.5">
                    <div className="px-3.5 py-2.5 border-b border-[#E7E9EF] dark:border-[#1E2330]">
                      <p className="text-xs font-semibold text-[#0C0E14] dark:text-white truncate">{user?.name}</p>
                      <p className="text-[11px] text-[#647084] dark:text-[#8B93A9] truncate">{user?.email}</p>
                    </div>
                    <button
                      type="button"
                      onClick={() => {
                        setProfileMenuOpen(false);
                        navigate('/settings');
                      }}
                      className="w-full flex items-center gap-2.5 px-3.5 py-2 text-xs font-medium text-[#374151] dark:text-[#CBD5E1] hover:bg-[#F4F5F7] dark:hover:bg-[#171B26] transition-colors"
                    >
                      <Settings className="w-3.5 h-3.5" /> Account & Security
                    </button>
                    <button
                      type="button"
                      onClick={handleLogout}
                      className="w-full flex items-center gap-2.5 px-3.5 py-2 text-xs font-medium text-[#E81140] hover:bg-[#FFF1F4] dark:hover:bg-[#E81140]/10 transition-colors"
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
        <main
          className={
            isInboxRoute
              ? 'flex-1 w-full h-[calc(100dvh-64px)] max-h-[calc(100dvh-64px)] p-0 md:p-3 overflow-hidden flex flex-col min-h-0'
              : 'flex-1 p-4 lg:p-8 max-w-[1440px] w-full mx-auto'
          }
        >
          <Outlet />
        </main>
      </div>
    </div>
  );
}
