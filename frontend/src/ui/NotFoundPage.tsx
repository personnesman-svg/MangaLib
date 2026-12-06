/**
 * Назначение: Страница 404 для неизвестного адреса или ошибки маршрута React Router.
 * Компонент/модуль работает в браузере; сетевые запросы и побочные эффекты отмечены рядом с соответствующим кодом.
 */
import { Button, Result } from 'antd';
import { useNavigate } from 'react-router-dom';

/** Универсальная 404-страница; кнопка возвращает пользователя на корневой маршрут. */
export function NotFoundPage() {
  const navigate = useNavigate();
  return <Result status="404" title="404" subTitle="Страница не найдена."
    extra={<Button type="primary" onClick={() => navigate('/')}>На главную</Button>} />;
}
