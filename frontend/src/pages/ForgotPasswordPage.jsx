import React, { useState } from 'react';
import { Link } from 'react-router-dom';
import { ArrowLeft, Mail, Radio } from 'lucide-react';
import api, { extractErrorMessage } from '../services/api';
import { Button, Input } from '../components/ui/Primitives';

export default function ForgotPasswordPage() {
  const [email, setEmail] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [result, setResult] = useState(null);
  const [error, setError] = useState('');

  const handleSubmit = async (e) => {
    e.preventDefault();
    setSubmitting(true);
    setError('');
    setResult(null);
    try {
      const { data } = await api.post('/auth/forgot-password', { email });
      setResult(data.message);
    } catch (err) {
      setError(extractErrorMessage(err));
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="min-h-screen flex items-center justify-center bg-[#F8FAFC] dark:bg-slate-950 p-4">
      <div className="w-full max-w-md bg-white dark:bg-slate-900 border border-[#E2E8F0] dark:border-slate-800 rounded-2xl shadow-xl p-7">
        <div className="flex items-center gap-2.5 mb-6">
          <div className="w-10 h-10 rounded-xl bg-[#E81140] text-white flex items-center justify-center">
            <Radio className="w-5 h-5" />
          </div>
          <div>
            <h1 className="font-bold text-lg">Reset Password</h1>
            <p className="text-xs text-[#64748B]">NexCall AI Administrator Recovery</p>
          </div>
        </div>

        {result && (
          <div className="mb-4 rounded-xl bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-900 p-3.5 text-xs text-indigo-800 dark:text-indigo-200">
            {result}
          </div>
        )}
        {error && (
          <div className="mb-4 rounded-xl bg-red-50 border border-red-200 p-3.5 text-xs text-[#DC2626]">{error}</div>
        )}

        <form onSubmit={handleSubmit} className="space-y-4">
          <Input
            label="Work Email"
            type="email"
            required
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            placeholder="admin@novonex.tech"
          />
          <Button type="submit" loading={submitting} className="w-full">
            <Mail className="w-4 h-4" /> Send Reset Request
          </Button>
        </form>

        <div className="mt-5 text-center">
          <Link to="/login" className="inline-flex items-center gap-1.5 text-xs text-[#E81140] hover:underline font-medium">
            <ArrowLeft className="w-3.5 h-3.5" /> Back to Sign In
          </Link>
        </div>
      </div>
    </div>
  );
}
