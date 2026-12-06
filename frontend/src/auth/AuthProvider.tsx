/**
 * Назначение: React Context авторизации: хранит текущего пользователя, загружает сессию при старте и предоставляет методы входа, регистрации и выхода.
 * Компонент/модуль работает в браузере; сетевые запросы и побочные эффекты отмечены рядом с соответствующим кодом.
 */
import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { api, csrf } from '../api/client';

/** Безопасная клиентская модель текущего пользователя; пароль сюда никогда не передаётся. */
export type User = { id: number; name: string; email: string; role: 'user' | 'author' | 'admin' };
/** Контракт, который AuthProvider предоставляет всем дочерним компонентам. */
type AuthContextValue = {
  user: User | null; loading: boolean;
  login: (credentials: { email: string; password: string; remember?: boolean }) => Promise<void>;
  register: (data: { name: string; email: string; password: string; password_confirmation: string }) => Promise<void>;
  logout: () => Promise<void>;
  refresh: () => Promise<void>;
};
const AuthContext = createContext<AuthContextValue | null>(null);
/** Провайдер сессии: при монтировании вызывает refresh, а после входа/регистрации/выхода обновляет user. */
export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null);
  const [loading, setLoading] = useState(true);

  // Защищённый API может сообщить, что сессия истекла; очищаем пользователя и открываем приватные разделы для повторного входа.
  useEffect(() => {
    const handleSessionExpired = () => {
      setUser(null);
      setLoading(false);
    };
    window.addEventListener('mangalib:session-expired', handleSessionExpired);
    return () => window.removeEventListener('mangalib:session-expired', handleSessionExpired);
  }, []);

  // Запрашивает /auth/me; при любой ошибке сбрасывает локального пользователя, чтобы UI не считал его вошедшим.
  const refresh = useCallback(async () => {
    try {
      const { data } = await api.get<{ user: User }>('/auth/me');
      setUser(data.user);
    } catch {
      // Ошибка запроса означает, что клиент не может считать пользователя авторизованным.
      setUser(null);
    } finally {
      setLoading(false);
    }
  }, []);
  useEffect(() => { void refresh(); }, [refresh]);
  // Сначала получает CSRF-cookie, затем создаёт серверную cookie-сессию через POST /auth/login.
  const login = useCallback(async (credentials: { email: string; password: string; remember?: boolean }) => {
    await csrf();

    const { data } = await api.post<{ user: User }>('/auth/login', credentials);
    setUser(data.user);
  }, []);
  // Перед регистрацией получает CSRF-cookie; сервер создаёт пользователя и авторизует его в этой же сессии.
  const register = useCallback(async (values: { name: string; email: string; password: string; password_confirmation: string }) => {
    await csrf();

    const { data } = await api.post<{ user: User }>('/auth/register', values);
    setUser(data.user);
  }, []);
  // Выходит на сервере и только после успешного ответа очищает локальное состояние пользователя.
  const logout = useCallback(async () => {
    await csrf();
    await api.post('/auth/logout');
    setUser(null);
  }, []);
  const value = useMemo(() => ({ user, loading, login, register, logout, refresh }), [user, loading, login, register, logout, refresh]);
  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}
/** Удобный хук доступа к контексту; выбрасывает понятную ошибку, если провайдер не подключён выше по дереву. */
export function useAuth() {
  const context = useContext(AuthContext);
  if (!context) throw new Error('useAuth must be used inside AuthProvider');
  return context;
}
