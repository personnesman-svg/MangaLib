/**
 * Назначение: Точка входа React SPA: подключает стили, Ant Design тему, React Query, провайдер авторизации и маршрутизатор.
 * Компонент/модуль работает в браузере; сетевые запросы и побочные эффекты отмечены рядом с соответствующим кодом.
 */
import React from 'react';
import ReactDOM from 'react-dom/client';
import { App as AntdApp, ConfigProvider, theme } from 'antd';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { RouterProvider } from 'react-router-dom';
import { AuthProvider } from './auth/AuthProvider';
import { router } from './router';
import 'antd/dist/reset.css';
import './styles.css';

// Один QueryClient на всё SPA: страницы используют общий кэш, а invalidation после mutation обновляет связанные списки. staleTime снижает число повторных GET при навигации.
const queryClient = new QueryClient({ defaultOptions: { queries: { retry: 1, staleTime: 15_000, refetchOnWindowFocus: false } } });
// React монтируется в div#root из index.html. StrictMode в режиме разработки помогает замечать небезопасные побочные эффекты.
ReactDOM.createRoot(document.getElementById('root')!).render(
  <React.StrictMode>
    <ConfigProvider theme={{ algorithm: theme.darkAlgorithm, token: {
      colorPrimary: '#b49aff', colorBgBase: '#101014', colorBgContainer: '#19191f',
      borderRadius: 12, fontFamily: 'Inter, ui-sans-serif, system-ui, sans-serif',
    } }}>
      <AntdApp><QueryClientProvider client={queryClient}><AuthProvider><RouterProvider router={router} /></AuthProvider></QueryClientProvider></AntdApp>
    </ConfigProvider>
  </React.StrictMode>,
);
