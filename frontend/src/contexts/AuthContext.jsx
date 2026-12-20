import React, { createContext, useCallback, useContext, useEffect, useState } from 'react';
import api, { ensureCsrfCookie } from '../services/api';

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [epbxMode, setEpbxMode] = useState('mock');
  const [loading, setLoading] = useState(true);

  const fetchMe = useCallback(async () => {
    const token = localStorage.getItem('nexcall_token');
    if (!token) {
      setUser(null);
      setLoading(false);
      return;
    }

    try {
      const { data } = await api.get('/auth/me');
      setUser(data.data.user);
      setEpbxMode(data.data.epbx_mode || 'mock');
    } catch {
      localStorage.removeItem('nexcall_token');
      setUser(null);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    fetchMe();
    const onUnauth = () => setUser(null);
    window.addEventListener('nexcall:unauthorized', onUnauth);
    return () => window.removeEventListener('nexcall:unauthorized', onUnauth);
  }, [fetchMe]);

  const login = async (email, password) => {
    await ensureCsrfCookie();
    const { data } = await api.post('/auth/login', { email, password });
    localStorage.setItem('nexcall_token', data.data.token);
    setUser(data.data.user);
    setEpbxMode(data.data.epbx_mode || 'mock');
    return data.data.user;
  };

  const logout = async () => {
    try {
      await api.post('/auth/logout');
    } catch {
      // ignore network error during logout
    } finally {
      localStorage.removeItem('nexcall_token');
      setUser(null);
    }
  };

  const hasPermission = useCallback(
    (perm) => {
      if (!user) return false;
      if (user.primary_role?.name === 'super_admin') return true;
      return Array.isArray(user.permissions) && user.permissions.includes(perm);
    },
    [user]
  );

  const hasRole = useCallback(
    (roleName) => {
      if (!user) return false;
      return (user.roles || []).some((r) => r.name === roleName);
    },
    [user]
  );

  return (
    <AuthContext.Provider
      value={{
        user,
        epbxMode,
        setEpbxMode,
        loading,
        login,
        logout,
        refreshUser: fetchMe,
        hasPermission,
        hasRole,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used inside AuthProvider');
  return ctx;
}
