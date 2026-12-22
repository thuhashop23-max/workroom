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
    <div className="min-h-screen flex items-center justify-center bg-gradient-to-br from-[#FFF1F4] via-[#F4F5F7] to-[#FFE0E7]/40 dark:from-[#050609] dark:via-[#0C0E14] dark:to-[#4C0414]/25 p-4">
      <div className="w-full max-w-md">
        <div className="text-center mb-8">
          <div className="w-14 h-14 mx-auto rounded-2xl brand-gradient flex items-center justify-center text-white shadow-brand mb-4">
            <Radio className="w-7 h-7" />
          </div>
          <h1 className="text-2xl font-bold text-[#0C0E14] dark:text-white tracking-tight">
            Thuhashop <span className="text-[#E81140]">Workroom</span>
          </h1>
          <p className="text-sm text-[#4A5464] dark:text-[#8B93A9] mt-1">
            Unified Inbox, Moderator Tracking & Voice CRM Console
          </p>
        </div>

        <div className="bg-white dark:bg-[#10131C] border border-[#D2D6E0] dark:border-[#262B3B] rounded-2xl shadow-xl p-7">
          <h2 className="text-lg font-semibold text-[#0C0E14] dark:text-white mb-1">Team Sign In</h2>
          <p className="text-xs text-[#4A5464] dark:text-[#8B93A9] mb-6">
            Internal access only. Contact a Super Admin if you need credentials.
          </p>

          {serverError && (
            <div role="alert" className="mb-4 rounded-xl bg-[#FFF1F4] dark:bg-[#E81140]/15 border border-[#FFC5D3] dark:border-[#E81140]/30 px-3.5 py-2.5 text-xs text-[#C70D36] dark:text-[#FF5D88]">
              {serverError}
            </div>
          )}

          <form onSubmit={handleSubmit(onSubmit)} className="space-y-4" noValidate>
            <Input
              label="Email Address"
              type="email"
              autoComplete="email"
              placeholder="name@thuhashop.com"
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
              <span className="text-[#4A5464] dark:text-[#8B93A9] flex items-center gap-1">
                <Lock className="w-3.5 h-3.5" /> Protected by Sanctum RBAC
              </span>
              <Link to="/forgot-password" className="text-[#E81140] hover:text-[#C70D36] font-medium">
                Forgot password?
              </Link>
            </div>

            <Button type="submit" size="lg" loading={isSubmitting} className="w-full mt-2 shadow-brand-sm">
              Sign In <ArrowRight className="w-4 h-4" />
            </Button>
          </form>
        </div>

        <p className="text-center text-xs text-[#4A5464] dark:text-[#8B93A9] mt-6">
          © {new Date().getFullYear()} Thuhashop • Powered by EdGenie Workroom
        </p>
      </div>
    </div>
  );
}
