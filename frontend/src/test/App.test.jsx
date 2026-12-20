import React from 'react';
import { describe, expect, it, vi, beforeEach } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { ThemeProvider } from '../contexts/ThemeContext';
import { ToastProvider } from '../contexts/ToastContext';
import { AuthProvider } from '../contexts/AuthContext';
import { AppRoutes } from '../App';
import api from '../services/api';

vi.mock('../services/api', async (importOriginal) => {
  const actual = await importOriginal();
  return {
    ...actual,
    ensureCsrfCookie: vi.fn().mockResolvedValue(undefined),
    default: {
      get: vi.fn(),
      post: vi.fn(),
      put: vi.fn(),
      delete: vi.fn(),
      interceptors: { request: { use: vi.fn() }, response: { use: vi.fn() } },
    },
  };
});

function renderAt(route = '/login') {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={queryClient}>
      <ThemeProvider>
        <ToastProvider>
          <AuthProvider>
            <MemoryRouter initialEntries={[route]}>
              <AppRoutes />
            </MemoryRouter>
          </AuthProvider>
        </ToastProvider>
      </ThemeProvider>
    </QueryClientProvider>
  );
}

describe('NexCall AI Frontend Suite', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    localStorage.clear();
  });

  it('validates login form and handles successful administrator sign-in', async () => {
    const user = userEvent.setup();
    api.post.mockResolvedValueOnce({
      data: {
        success: true,
        data: {
          token: 'test-token',
          epbx_mode: 'mock',
          user: {
            id: 1,
            name: 'Super Admin',
            email: 'admin@novonex.local',
            primary_role: { name: 'super_admin', display_name: 'Super Admin' },
            roles: [{ name: 'super_admin', display_name: 'Super Admin' }],
            permissions: ['dashboard.view', 'integrations.manage'],
          },
        },
      },
    });
    api.get.mockResolvedValue({
      data: {
        data: {
          mode: 'mock',
          is_simulated: true,
          summary: { total_students: 12, eligible_students: 10, active_campaigns: 1, total_calls_attempted: 8, confirmed_interest: 4, cancelled: 2, answer_rate: 75, confirmation_rate: 40, wallet_balance: 2500, wallet_currency: 'BDT' },
          charts: { daily_call_activity: [], confirmed_vs_cancelled: [], campaign_comparison: [], outcome_distribution: [], funnel: [] },
          health: { queue_connection: 'database', pending_jobs: 0, failed_jobs: 0, integration_mode: 'mock' },
          recent_campaigns: [],
          recent_calls: [],
          todays_follow_ups: [],
        },
      },
    });

    renderAt('/login');

    // Validation error on empty submit
    await user.click(screen.getByRole('button', { name: /Sign In/i }));
    expect(await screen.findByText(/Enter a valid email address/i)).toBeInTheDocument();

    await user.type(screen.getByPlaceholderText('admin@novonex.tech'), 'admin@novonex.local');
    await user.type(screen.getByPlaceholderText('••••••••••••'), 'NexCall@Dev2026!');
    await user.click(screen.getByRole('button', { name: /Sign In/i }));

    await waitFor(() => {
      expect(screen.getByText(/Executive Dashboard/i)).toBeInTheDocument();
    });
    expect(screen.getByText(/Mock Mode Active/i)).toBeInTheDocument();
  });

  it('enforces role-based sidebar navigation (Follow-up Agent cannot see ePBX Integration or Team)', async () => {
    localStorage.setItem('nexcall_token', 'agent-token');
    api.get.mockImplementation((url) => {
      if (url === '/auth/me') {
        return Promise.resolve({
          data: {
            data: {
              epbx_mode: 'mock',
              user: {
                id: 3,
                name: 'Follow-up Agent',
                email: 'agent@novonex.local',
                primary_role: { name: 'follow_up_agent', display_name: 'Follow-up Agent' },
                roles: [{ name: 'follow_up_agent', display_name: 'Follow-up Agent' }],
                permissions: ['dashboard.view', 'students.view', 'followups.view', 'followups.manage'],
              },
            },
          },
        });
      }
      return Promise.resolve({
        data: {
          data: {
            mode: 'mock',
            is_simulated: true,
            summary: { total_students: 5, eligible_students: 4 },
            charts: { daily_call_activity: [], confirmed_vs_cancelled: [], campaign_comparison: [], outcome_distribution: [], funnel: [] },
            health: {},
            recent_campaigns: [],
            recent_calls: [],
            todays_follow_ups: [],
          },
        },
      });
    });

    renderAt('/');

    await waitFor(() => {
      expect(screen.getByText(/Interested Students/i)).toBeInTheDocument();
    });
    expect(screen.queryByText(/ePBX Integration/i)).not.toBeInTheDocument();
    expect(screen.queryByText(/Team Members/i)).not.toBeInTheDocument();
    expect(screen.queryByText(/Create Campaign/i)).not.toBeInTheDocument();
  });

  it('renders Students table, Import Wizard, and 6-step Campaign Creation Wizard', async () => {
    localStorage.setItem('nexcall_token', 'admin-token');
    api.get.mockImplementation((url) => {
      if (url === '/auth/me') {
        return Promise.resolve({
          data: {
            data: {
              epbx_mode: 'mock',
              user: {
                id: 1,
                name: 'Admin',
                email: 'admin@novonex.local',
                primary_role: { name: 'super_admin', display_name: 'Super Admin' },
                roles: [{ name: 'super_admin' }],
                permissions: ['students.view', 'students.manage', 'students.import', 'campaigns.manage', 'groups.view', 'templates.view'],
              },
            },
          },
        });
      }
      if (url === '/students') {
        return Promise.resolve({
          data: {
            data: [
              { id: 10, full_name: 'Arif Rahman', mobile_number: '01711100101', university: 'UIU', department: 'CSE', consent_status: 'verified', is_marketing_eligible: true, groups: [] },
            ],
            meta: { current_page: 1, last_page: 1, total: 1 },
          },
        });
      }
      return Promise.resolve({ data: { data: [] } });
    });
    api.post.mockResolvedValue({ data: { data: { eligible_count: 1, excluded_count: 0 } } });

    const { unmount } = renderAt('/students');
    await waitFor(() => {
      expect(screen.getByText('Arif Rahman')).toBeInTheDocument();
    });
    expect(screen.getByText('01711100101')).toBeInTheDocument();
    unmount();

    const { unmount: unmountImport } = renderAt('/import-students');
    await waitFor(() => {
      expect(screen.getByText(/Upload CSV or XLSX Spreadsheet/i)).toBeInTheDocument();
    });
    unmountImport();

    renderAt('/campaigns/create');
    await waitFor(() => {
      expect(screen.getByText(/Step 1: Campaign Details/i)).toBeInTheDocument();
    });
    expect(screen.getByText(/6\. Review & Launch/i)).toBeInTheDocument();
  });
});
