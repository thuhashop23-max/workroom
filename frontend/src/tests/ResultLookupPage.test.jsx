import React from 'react';
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { ThemeProvider } from '../contexts/ThemeContext';
import ResultLookupPage, { normalizeRollInput } from '../pages/ResultLookupPage';

const MOCK_DATASET = {
  meta: {
    title: 'MBBS & BDS Admission Test Result 2026-2027',
    totals: {
      mbbsColleges: 40,
      mbbsSeats: 5217,
      bdsColleges: 9,
      bdsSeats: 540,
      tribalVerification: 58,
      grandTotal: 5815,
    },
  },
  colleges: [
    {
      code: '11',
      name: 'Dhaka Medical College, Dhaka',
      program: 'MBBS',
      seats: 224,
      rolls: ['1100410', '1101150'],
    },
    {
      code: '71',
      name: 'Dhaka Dental College, Dhaka',
      program: 'BDS',
      seats: 109,
      rolls: ['1100027'],
    },
  ],
  tribalVerification: {
    vivaDate: '24/12/2026',
    venueBn: 'মহাখালীস্থ স্বাস্থ্য অধিদপ্তরের পুরাতন ভবনের ৩য় তলার সম্মেলন কক্ষ',
    candidates: ['1106066:73'],
  },
};

function renderPage(initialEntry = '/result') {
  return render(
    <ThemeProvider>
      <MemoryRouter initialEntries={[initialEntry]}>
        <Routes>
          <Route path="/result" element={<ResultLookupPage />} />
        </Routes>
      </MemoryRouter>
    </ThemeProvider>
  );
}

describe('ResultLookupPage', () => {
  beforeEach(() => {
    global.fetch = vi.fn(() =>
      Promise.resolve({
        ok: true,
        json: () => Promise.resolve(MOCK_DATASET),
      })
    );
    window.HTMLElement.prototype.scrollIntoView = vi.fn();
  });

  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('normalizes Bangla digits and strips non-digits', () => {
    expect(normalizeRollInput('১১০০-৪১০')).toBe('1100410');
    expect(normalizeRollInput(' 1100027abc ')).toBe('1100027');
  });

  it('shows selected MBBS college when searching by Bangla or English roll', async () => {
    renderPage();
    await waitFor(() => expect(global.fetch).toHaveBeenCalled());

    const input = screen.getByLabelText('Admission Test Roll Number');
    fireEvent.change(input, { target: { value: '১১০০৪১০' } });
    fireEvent.submit(input.closest('form'));

    await waitFor(() => {
      expect(screen.getByText(/College Code: 11/)).toBeInTheDocument();
      expect(screen.getAllByText('Dhaka Medical College, Dhaka').length).toBeGreaterThan(0);
    });
  });

  it('auto-searches roll from URL query param for tribal verification and not-found rolls', async () => {
    renderPage('/result?roll=1106066');
    await waitFor(() => {
      expect(screen.getByText(/Code: 73/)).toBeInTheDocument();
    });

    const input = screen.getByLabelText('Admission Test Roll Number');
    fireEvent.change(input, { target: { value: '9999999' } });
    fireEvent.submit(input.closest('form'));

    await waitFor(() => {
      expect(screen.getByText('DGME RSC 9999999')).toBeInTheDocument();
    });
  });
});
