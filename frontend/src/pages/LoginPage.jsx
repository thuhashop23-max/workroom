import React, { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { Radio, Lock, ArrowRight, MessageSquare, Award, PhoneCall, ShieldCheck } from 'lucide-react';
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
      toast.success('Welcome back to Thuhashop Workroom.');
      navigate('/');
    } catch (err) {
      setServerError(extractErrorMessage(err, 'Invalid credentials.'));
    }
  };

  return (
    <div className="min-h-screen grid lg:grid-cols-12 bg-[#F6F7F9] dark:bg-[#0B0D13]">
      {/* Left Brand Showcase */}
      <div className="hidden lg:flex lg:col-span-6 xl:col-span-7 relative overflow-hidden bg-[#0C0E14] text-white p-12 xl:p-16 flex-col justify-between">
        <div className="absolute inset-0 brand-dot-grid opacity-55" />
        <div
          className="absolute -top-32 -right-32 w-[520px] h-[520px] rounded-full blur-3xl opacity-25 pointer-events-none"
          style={{ background: 'radial-gradient(circle, #E81140 0%, transparent 70%)' }}
        />
        <div
          className="absolute -bottom-40 -left-24 w-[420px] h-[420px] rounded-full blur-3xl opacity-15 pointer-events-none"
          style={{ background: 'radial-gradient(circle, #C70D36 0%, transparent 70%)' }}
        />

        <div className="relative flex items-center gap-3">
          <div className="w-10 h-10 rounded-xl brand-gradient flex items-center justify-center shadow-brand">
            <Radio className="w-5 h-5 text-white" />
          </div>
          <div>
            <p className="text-base font-bold tracking-[-0.02em]">
              Thuhashop <span className="text-[#FF5D88]">Workroom</span>
            </p>
            <p className="text-[11px] text-[#8B93A9]">Powered by EdGenie</p>
          </div>
        </div>

        <div className="relative max-w-xl my-auto py-12">
          <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-medium bg-white/10 border border-white/15 text-[#FFC5D3] mb-6">
            <ShieldCheck className="w-3.5 h-3.5" /> Unified Team Command Center
          </span>
          <h1 className="text-4xl xl:text-5xl font-bold leading-[1.15] tracking-[-0.03em]">
            One Inbox. Every Call. <span className="text-[#FF5D88]">Total Clarity.</span>
          </h1>
          <p className="text-sm xl:text-[15px] text-[#98A1B5] mt-5 leading-relaxed max-w-lg">
            Manage Facebook, Instagram & WhatsApp messages, track moderator reply speeds in real time, and launch AI voice & WebRTC calls from a single refined workspace.
          </p>

          <div className="grid sm:grid-cols-3 gap-4 mt-10">
            {[
              { icon: MessageSquare, title: 'Unified Inbox', desc: 'All social channels in one thread' },
              { icon: Award, title: 'Reply Analytics', desc: 'Per-moderator speed & volume' },
              { icon: PhoneCall, title: 'AI & IP Calling', desc: 'ePBX Studio + browser WebRTC' },
            ].map((item) => {
              const Icon = item.icon;
              return (
                <div
                  key={item.title}
                  className="rounded-2xl bg-white/[0.04] border border-white/[0.09] p-4 backdrop-blur-sm"
                >
                  <div className="w-8 h-8 rounded-lg bg-[#E81140]/20 text-[#FF5D88] flex items-center justify-center mb-3">
                    <Icon className="w-4 h-4" />
                  </div>
                  <p className="text-xs font-semibold text-white">{item.title}</p>
                  <p className="text-[11px] text-[#8B93A9] mt-0.5 leading-snug">{item.desc}</p>
                </div>
              );
            })}
          </div>
        </div>

        <p className="relative text-xs text-[#647084]">
          © {new Date().getFullYear()} Thuhashop • Internal operations console
        </p>
      </div>

      {/* Right Sign-in Form */}
      <div className="lg:col-span-6 xl:col-span-5 flex items-center justify-center p-6 sm:p-10">
        <div className="w-full max-w-[400px]">
          <div className="lg:hidden text-center mb-8">
            <div className="w-12 h-12 mx-auto rounded-2xl brand-gradient flex items-center justify-center text-white shadow-brand mb-3">
              <Radio className="w-6 h-6" />
            </div>
            <h1 className="text-xl font-bold text-[#0C0E14] dark:text-white tracking-[-0.02em]">
              Thuhashop <span className="text-[#E81140]">Workroom</span>
            </h1>
          </div>

          <div className="bg-white dark:bg-[#11141D] border border-[#E7E9EF] dark:border-[#1E2330] rounded-2xl elevated-card p-7 sm:p-8">
            <h2 className="text-xl font-bold tracking-[-0.02em] text-[#0C0E14] dark:text-white">Welcome back</h2>
            <p className="text-xs text-[#5A6475] dark:text-[#8B93A9] mt-1 mb-6">
              Sign in with your team account to open Workroom.
            </p>

            {serverError && (
              <div
                role="alert"
                className="mb-4 rounded-xl bg-[#FFF1F4] dark:bg-[#E81140]/12 border border-[#FFC5D3] dark:border-[#E81140]/30 px-3.5 py-2.5 text-xs text-[#C70D36] dark:text-[#FF5D88]"
              >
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
                <span className="text-[#647084] dark:text-[#8B93A9] flex items-center gap-1">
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
        </div>
      </div>
    </div>
  );
}
