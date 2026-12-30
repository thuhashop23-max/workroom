import React from 'react';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { AuthProvider, useAuth } from './contexts/AuthContext';
import { ThemeProvider } from './contexts/ThemeContext';
import { ToastProvider } from './contexts/ToastContext';
import { SipPhoneProvider } from './contexts/SipPhoneContext';
import DashboardLayout from './layouts/DashboardLayout';
import LoginPage from './pages/LoginPage';
import ForgotPasswordPage from './pages/ForgotPasswordPage';
import ResultLookupPage from './pages/ResultLookupPage';
import DashboardPage from './pages/DashboardPage';
import StudentsPage from './pages/StudentsPage';
import StudentDetailPage from './pages/StudentDetailPage';
import StudentGroupsPage from './pages/StudentGroupsPage';
import ImportStudentsPage from './pages/ImportStudentsPage';
import SuppressionListPage from './pages/SuppressionListPage';
import VoiceTemplatesPage from './pages/VoiceTemplatesPage';
import CampaignsPage from './pages/CampaignsPage';
import CreateCampaignPage from './pages/CreateCampaignPage';
import CampaignDetailPage from './pages/CampaignDetailPage';
import CallHistoryPage from './pages/CallHistoryPage';
import FollowUpsPage from './pages/FollowUpsPage';
import AnalyticsReportsPage from './pages/AnalyticsReportsPage';
import EpbxIntegrationPage from './pages/EpbxIntegrationPage';
import WalletUsagePage from './pages/WalletUsagePage';
import TeamMembersPage from './pages/TeamMembersPage';
import ActivityLogsPage from './pages/ActivityLogsPage';
import SettingsPage from './pages/SettingsPage';
import { UnifiedInboxPage } from './pages/inbox/UnifiedInboxPage';
import { ModeratorPerformancePage } from './pages/team/ModeratorPerformancePage';
import { SocialConnectionsPage } from './pages/connections/SocialConnectionsPage';
import { SavedMessagesPage } from './pages/shortcuts/SavedMessagesPage';
import { CommentAutomationPage } from './pages/automation/CommentAutomationPage';
import { AiOrderConfirmationPage } from './pages/call-center/AiOrderConfirmationPage';
import { CallCenterConfigPage } from './pages/call-center/CallCenterConfigPage';
import { IpCallPage } from './pages/call-center/IpCallPage';
import { CallRecordingsPage } from './pages/call-center/CallRecordingsPage';
import { SocialPublisherPage } from './pages/publisher/SocialPublisherPage';
import { SocialMediaDestinationsPage } from './pages/connector/SocialMediaDestinationsPage';
import { AiContentStudioPage } from './pages/ai-studio/AiContentStudioPage';

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      retry: 1,
      refetchOnWindowFocus: false,
    },
  },
});

function ProtectedRoute({ children, permission }) {
  const { user, loading, hasPermission } = useAuth();
  if (loading) {
    return (
      <div className="min-h-screen flex items-center justify-center text-sm text-[#64748B]">
        Loading NexCall AI...
      </div>
    );
  }
  if (!user) return <Navigate to="/login" replace />;
  if (permission && !hasPermission(permission)) {
    return <Navigate to="/" replace />;
  }
  return children;
}

export function AppRoutes() {
  return (
    <Routes>
      <Route path="/result" element={<ResultLookupPage />} />
      <Route path="/medical-result" element={<Navigate to="/result" replace />} />
      <Route path="/login" element={<LoginPage />} />
      <Route path="/forgot-password" element={<ForgotPasswordPage />} />
      <Route
        path="/"
        element={
          <ProtectedRoute>
            <DashboardLayout />
          </ProtectedRoute>
        }
      >
        <Route index element={<DashboardPage />} />
        <Route path="students" element={<ProtectedRoute permission="students.view"><StudentsPage /></ProtectedRoute>} />
        <Route path="students/:id" element={<ProtectedRoute permission="students.view"><StudentDetailPage /></ProtectedRoute>} />
        <Route path="groups" element={<ProtectedRoute permission="groups.view"><StudentGroupsPage /></ProtectedRoute>} />
        <Route path="import-students" element={<ProtectedRoute permission="students.import"><ImportStudentsPage /></ProtectedRoute>} />
        <Route path="suppression" element={<ProtectedRoute permission="suppression.view"><SuppressionListPage /></ProtectedRoute>} />
        <Route path="campaigns" element={<ProtectedRoute permission="campaigns.view"><CampaignsPage /></ProtectedRoute>} />
        <Route path="campaigns/create" element={<ProtectedRoute permission="campaigns.manage"><CreateCampaignPage /></ProtectedRoute>} />
        <Route path="campaigns/:id" element={<ProtectedRoute permission="campaigns.view"><CampaignDetailPage /></ProtectedRoute>} />
        <Route path="voice-templates" element={<ProtectedRoute permission="templates.view"><VoiceTemplatesPage /></ProtectedRoute>} />
        <Route path="calls" element={<ProtectedRoute permission="calls.view"><CallHistoryPage /></ProtectedRoute>} />
        <Route path="interested-students" element={<ProtectedRoute permission="followups.view"><FollowUpsPage defaultTab="leads" /></ProtectedRoute>} />
        <Route path="follow-up-tasks" element={<ProtectedRoute permission="followups.view"><FollowUpsPage defaultTab="tasks" /></ProtectedRoute>} />
        <Route path="analytics" element={<ProtectedRoute permission="analytics.view"><AnalyticsReportsPage mode="analytics" /></ProtectedRoute>} />
        <Route path="reports" element={<ProtectedRoute permission="analytics.view"><AnalyticsReportsPage mode="reports" /></ProtectedRoute>} />
        <Route path="integrations/epbx" element={<ProtectedRoute permission="integrations.manage"><EpbxIntegrationPage /></ProtectedRoute>} />
        <Route path="wallet" element={<ProtectedRoute permission="wallet.view"><WalletUsagePage /></ProtectedRoute>} />
        <Route path="team" element={<ProtectedRoute permission="users.manage"><TeamMembersPage /></ProtectedRoute>} />
        <Route path="activity-logs" element={<ProtectedRoute permission="activity_logs.view"><ActivityLogsPage /></ProtectedRoute>} />
        <Route path="settings" element={<SettingsPage />} />
        <Route path="inbox" element={<ProtectedRoute permission="inbox.view"><UnifiedInboxPage /></ProtectedRoute>} />
        <Route path="moderator-performance" element={<ProtectedRoute permission="moderators.view"><ModeratorPerformancePage /></ProtectedRoute>} />
        <Route path="comments" element={<ProtectedRoute permission="comments.manage"><CommentAutomationPage /></ProtectedRoute>} />
        <Route path="saved-messages" element={<ProtectedRoute permission="saved_messages.manage"><SavedMessagesPage /></ProtectedRoute>} />
        <Route path="social-connections" element={<ProtectedRoute permission="channels.manage"><SocialConnectionsPage /></ProtectedRoute>} />
        <Route path="connector/destinations" element={<ProtectedRoute permission="channels.manage"><SocialMediaDestinationsPage /></ProtectedRoute>} />
        <Route path="publisher" element={<ProtectedRoute permission="channels.manage"><SocialPublisherPage /></ProtectedRoute>} />
        <Route path="ai-content-studio" element={<ProtectedRoute permission="channels.manage"><AiContentStudioPage /></ProtectedRoute>} />
        <Route path="ai-calling" element={<ProtectedRoute permission="calls.view"><AiOrderConfirmationPage /></ProtectedRoute>} />
        <Route path="ip-call" element={<ProtectedRoute permission="calls.view"><IpCallPage /></ProtectedRoute>} />
        <Route path="call-recordings" element={<ProtectedRoute permission="calls.view"><CallRecordingsPage /></ProtectedRoute>} />
        <Route path="call-center-config" element={<ProtectedRoute permission="integrations.manage"><CallCenterConfigPage /></ProtectedRoute>} />
      </Route>
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  );
}

export default function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <ThemeProvider>
        <ToastProvider>
          <AuthProvider>
            <SipPhoneProvider>
              <BrowserRouter>
                <AppRoutes />
              </BrowserRouter>
            </SipPhoneProvider>
          </AuthProvider>
        </ToastProvider>
      </ThemeProvider>
    </QueryClientProvider>
  );
}
