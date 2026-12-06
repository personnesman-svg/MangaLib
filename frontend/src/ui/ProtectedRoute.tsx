/**
 * Назначение: Клиентская проверка доступа к приватной странице по состоянию AuthProvider.
 * Это UX-ограничение; каждое защищённое API-действие отдельно проверяет права на сервере.
 */
import { Alert, Button, Result, Skeleton } from 'antd';
import type { ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { useAuth } from '../auth/AuthProvider';

/** Показывает приватный экран только после проверки сессии; admin=true требует роль администратора. */
export function ProtectedRoute({
  children,
  admin = false,
}: {
  children: ReactNode;
  admin?: boolean;
}) {
  // Пока /auth/me не завершился, не редиректим гостя преждевременно: cookie-сессия ещё может восстановиться.
  const { user, loading } = useAuth();

  if (loading) {
    return <Skeleton active />;
  }

  if (!user) {
    return (
      <Result
        status="403"
        title="Нужен вход в аккаунт"
        subTitle="Войди, чтобы открыть этот раздел."
        extra={
          <Link to="/login">
            <Button type="primary">Войти</Button>
          </Link>
        }
      />
    );
  }

  if (admin && user.role !== 'admin') {
    return (
      <Alert
        type="error"
        showIcon
        message="Недостаточно прав"
        description="Этот раздел доступен только администраторам."
      />
    );
  }

  return <>{children}</>;
}
