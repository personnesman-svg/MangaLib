/**
 * Читалка главы: переключает scroll/page mode, загружает защищённые страницы и сохраняет прогресс пользователя.
 * Scroll mode определяет активную страницу через IntersectionObserver; запись на сервер debounce-ится,
 * чтобы не отправлять POST на каждый пиксель прокрутки. GET читалки остаётся read-only.
 */
import { useEffect, useRef, useState } from 'react';
import { Alert, Button, Empty, Select, Skeleton, Space, Typography } from 'antd';
import { ArrowLeftOutlined, ArrowRightOutlined, SettingOutlined } from '@ant-design/icons';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, csrf, getReader } from '../api/client';
import { useAuth } from '../auth/AuthProvider';
import axios from 'axios';

/** Читалка главы: загружает страницы, управляет режимом просмотра и отправляет прогресс после небольшой паузы. */
export function ReaderPage() {
  const { chapterId = '' } = useParams();
  const navigate = useNavigate();
  const { user } = useAuth();
  const client = useQueryClient();
  const [width, setWidth] = useState('900');
  const [mode, setMode] = useState<'scroll' | 'page'>('scroll');
  const previousMode = useRef<'scroll' | 'page'>('scroll');
  const [pageNumber, setPageNumber] = useState(1);
  const [readerReady, setReaderReady] = useState(false);
  const [readyChapterId, setReadyChapterId] = useState<string | null>(null);
  const sentProgress = useRef(0);
  const { data, isLoading, isError, error } = useQuery({ queryKey: ['reader', chapterId], queryFn: () => getReader(chapterId) });
  const ageConfirmationRequired = axios.isAxiosError(error) && error.response?.data?.code === 'age_confirmation_required';
  const confirmAge = useMutation({
    mutationFn: async () => { await csrf(); return api.post('/age-confirmation', { confirmed: true }); },
    onSuccess: async () => { await client.invalidateQueries({ queryKey: ['reader', chapterId] }); },
  });
  // При смене главы сбрасываем готовность и выбираем сохранённую страницу; requestAnimationFrame ждёт обновления DOM.
  useEffect(() => {
    setReaderReady(false);
    setReadyChapterId(null);
    const resume = data?.resume_page_number ?? 1;
    setPageNumber(resume);
    // Принудительно отправляем POST и при первой загрузке: GET выше больше не записывает прогресс чтения.
    sentProgress.current = 0;
    if (!data) return;
    const readyFrame = window.requestAnimationFrame(() => {
      setReadyChapterId(chapterId);
      setReaderReady(true);
    });
    return () => window.cancelAnimationFrame(readyFrame);
  }, [chapterId, data?.resume_page_number]);
  // При открытии главы восстанавливаем сохранённую позицию; при возврате из режима одной страницы сохраняем текущую.
  useEffect(() => {
    if (!data) return;
    const returningToScroll = mode === 'scroll' && previousMode.current === 'page';
    previousMode.current = mode;
    if (mode !== 'scroll') return;

    const targetPage = returningToScroll ? pageNumber : (data.resume_page_number ?? 1);
    if (targetPage <= 1) return;

    const frame = window.requestAnimationFrame(() => {
      document.querySelector(`[data-reader-page="${targetPage}"]`)?.scrollIntoView({ block: 'start' });
    });
    return () => window.cancelAnimationFrame(frame);
  }, [data, mode]);
  // Наблюдаем страницы в scroll mode; при нескольких видимых выбираем верхнюю, чтобы прогресс соответствовал началу viewport.
  useEffect(() => {
    if (!data || mode !== 'scroll' || typeof IntersectionObserver === 'undefined') return;
    const elements = document.querySelectorAll<HTMLElement>('[data-reader-page]');
    const observer = new IntersectionObserver((entries) => {
      const visible = entries.filter((entry) => entry.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);
      if (visible[0]) setPageNumber(Number(visible[0].target.getAttribute('data-reader-page') || 1));
    }, { threshold: [0.25, 0.5, 0.75] });
    elements.forEach((element) => observer.observe(element));
    return () => observer.disconnect();
  }, [data, mode]);
  // Не сохраняем прогресс до первого layout и подтверждения загрузки именно текущей главы; ref убирает повторы одного page_number.
  // Короткий debounce объединяет частые изменения активной страницы при прокрутке/навигации.
  useEffect(() => {
    if (!data || !user || !readerReady || readyChapterId !== chapterId || pageNumber === sentProgress.current) return;
    const timeout = window.setTimeout(() => {
      sentProgress.current = pageNumber;
      void (async () => {
        try {
          await csrf();
          await api.post('/reader/progress', { chapter_id: Number(chapterId), page_number: pageNumber });
        } catch {
          sentProgress.current = 0;
        }
      })();
    }, 700);
    return () => window.clearTimeout(timeout);
  }, [data, user, readerReady, readyChapterId, pageNumber, chapterId]);
  if (isLoading) return <Skeleton active paragraph={{ rows: 8 }} />;
  if (ageConfirmationRequired) return <div className="page-stack">
    <Link to="/"><Button icon={<ArrowLeftOutlined />}>К каталогу</Button></Link>
    <Alert
      type="warning"
      showIcon
      message="Глава предназначена только для совершеннолетних"
      description="Чтобы открыть страницу главы, подтверди, что тебе исполнилось 18 лет. Подтверждение действует в этой сессии в течение двух часов."
      action={<Button type="primary" loading={confirmAge.isPending} onClick={() => confirmAge.mutate()}>Мне исполнилось 18 лет</Button>}
    />
  </div>;
  if (isError || !data) return <Alert type="error" showIcon message="Не удалось открыть главу" description="Возможно, глава не опубликована или ещё не содержит страниц." />;
  if (!data.pages.length) return <Empty description="В этой главе пока нет страниц." />;
  // Переходит к соседней главе только если сервер вернул её id.
  const go = (id: number | null) => { if (id) navigate(`/read/${id}`); };
  return <div className="reader-page page-stack">
    <div className="reader-topbar">
      <Space wrap><Link to={`/title/${data.title.slug}`}><Button icon={<ArrowLeftOutlined />}>К тайтлу</Button></Link><div><Typography.Text type="secondary">{data.title.name}</Typography.Text><Typography.Title level={4} className="reader-heading">Глава {data.chapter.number}{data.chapter.name ? ` · ${data.chapter.name}` : ''}</Typography.Title></div></Space>
      <Space wrap><SettingOutlined /><Select value={mode} onChange={setMode} options={[{ value: 'scroll', label: 'Прокрутка' }, { value: 'page', label: 'По страницам' }]} /><Select value={width} onChange={setWidth} options={[{ value: '600', label: 'Узко' }, { value: '900', label: 'Обычно' }, { value: '1200', label: 'Широко' }, { value: '100%', label: 'На всю ширину' }]} /></Space>
    </div>
    {mode === 'scroll' ? <div className="reader-images" style={{ maxWidth: width === '100%' ? '100%' : `${width}px` }}>{data.pages.map((page) => <img key={page.id} data-reader-page={page.number} src={page.url} alt={`Страница ${page.number}`} loading={page.number < 3 ? 'eager' : 'lazy'} />)}</div> : <div className="reader-single"><img src={data.pages[pageNumber - 1]?.url} alt={`Страница ${pageNumber}`} style={{ maxWidth: width === '100%' ? '100%' : `${width}px` }} /><div className="reader-nav"><Button disabled={pageNumber <= 1} onClick={() => setPageNumber((n) => n - 1)} icon={<ArrowLeftOutlined />}>Назад</Button><Typography.Text>{pageNumber} / {data.pages.length}</Typography.Text><Button disabled={pageNumber >= data.pages.length} onClick={() => setPageNumber((n) => n + 1)}>Далее <ArrowRightOutlined /></Button></div></div>}
    <div className="reader-bottom-nav"><Button disabled={!data.previous_chapter_id} onClick={() => go(data.previous_chapter_id)} icon={<ArrowLeftOutlined />}>Предыдущая глава</Button><Button disabled={!data.next_chapter_id} type="primary" onClick={() => go(data.next_chapter_id)}>Следующая глава <ArrowRightOutlined /></Button></div>
  </div>;
}
