import React, { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { Radio, Lock, Mail, ArrowRight } from 'lucide-react';
import { useAuth } from '../contexts/AuthContext';
import { useToast } from '../contexts/ToastContext';
import { extractErrorMessage } from '../services/api';
import { Button, Input } from '../components/ui/Primitives';

const loginSchema = z.object({
  email: z.string().email('Enter a valid email address'),
  password: z.string().min(6, 'Password is required'),
});

export default function LoginPage() {
  const { login } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();
  const [serverError, setServerError] = useState('');

  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm({
    resolver: zodResolver(loginSchema),
    defaultValues: { email: '', password: '' },
  });

  const onSubmit = async (values) => {
    setServerError('');
    try {
      await login(values.email, values.password);
      toast.success('Welcome back to NexCall AI.');
      navigate('/');
    } catch (err) {
      setServerError(extractErrorMessage(err, 'Invalid credentials.'));
    }
  };

  return (
    <div className="min-h-screen flex items-center justify-center bg-gradient-to-br from-[#F8FAFC] via-indigo-50/40 to-slate-100 dark:from-slate-950 dark:via-indigo-950/20 dark:to-slate-900 p-4">
      <div className="w-full max-w-md">
        <div className="text-center mb-8">
          <div className="w-14 h-14 mx-auto rounded-2xl bg-gradient-to-br from-[#6366F1] to-[#4338CA] flex items-center justify-center text-white shadow-lg mb-4">
            <Radio className="w-7 h-7" />
          </div>
          <h1 className="text-2xl font-bold text-[#0F172A] dark:text-white tracking-tight">NexCall AI</h1>
          <p className="text-sm text-[#64748B] dark:text-slate-400 mt-1">
            NovoNex AI Voice Marketing & Student Campaign Console
          </p>
        </div>

        <div className="bg-white dark:bg-slate-900 border border-[#E2E8F0] dark:border-slate-800 rounded-2xl shadow-xl p-7">
          <h2 className="text-lg font-semibold mb-1">Administrator Sign In</h2>
          <p className="text-xs text-[#64748B] dark:text-slate-400 mb-6">
            Internal access only. Contact a Super Admin if you need credentials.
          </p>

          {serverError && (
            <div role="alert" className="mb-4 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-900 px-3.5 py-2.5 text-xs text-[#DC2626] dark:text-red-400">
              {serverError}
            </div>
          )}

          <form onSubmit={handleSubmit(onSubmit)} className="space-y-4" noValidate>
            <Input
              label="Email Address"
              type="email"
              autoComplete="email"
              placeholder="admin@novonex.tech"
              error={errors.email?.message}
              {...register('email')}
            />

            <Input
              label="Password"
              type="password"
              autoComplete="current-password"
              placeholder="••••••••••••"
              error={errors.password?.message}
              {...register('password')}
            />

            <div className="flex items-center justify-between text-xs pt-1">
              <span className="text-[#64748B] flex items-center gap-1">
                <Lock className="w-3.5 h-3.5" /> Protected by Sanctum RBAC
              </span>
              <Link to="/forgot-password" className="text-[#6366F1] hover:text-[#4338CA] font-medium">
                Forgot password?
              </Link>
            </div>

            <Button type="submit" size="lg" loading={isSubmitting} className="w-full mt-2">
              Sign In <ArrowRight className="w-4 h-4" />
            </Button>
          </form>
        </div>

        <p className="text-center text-xs text-[#64748B] dark:text-slate-500 mt-6">
          © {new Date().getFullYear()} NovoNex EdTech • All outbound calls governed by consent & suppression safeguards
        </p>
      </div>
    </div>
  );
}
