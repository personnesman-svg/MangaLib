/**
 * Универсальное окно управления главами и страницами для админки и кабинета автора.
 * basePath выбирает namespace API и cache keys; сервер всё равно проверяет роль и владение.
 * Компонент покрывает создание глав, пакетную загрузку, публикацию (admin), reorder,
 * замену/удаление страниц и preview. Нумерацию и файловую консистентность обеспечивает backend.
 * Native FileList сохраняется в исходном порядке; отображаемый preview показывает именно этот порядок.
 */
import { useRef, useState } from 'react';
import { App, Alert, Button, Empty, Modal, Popconfirm, Progress, Space, Spin, Tag, Typography, Upload } from 'antd';
import type { UploadProps } from 'antd';
import {
  DeleteOutlined, UploadOutlined, EyeOutlined, EyeInvisibleOutlined,
  ArrowUpOutlined, ArrowDownOutlined, PictureOutlined,
} from '@ant-design/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import axios from 'axios';
import { api, csrf, type MangaTitle } from '../api/client';

export type AdminChapter = {
  id: number;
  number: string;
  name: string | null;
  is_published: boolean;
  published_at: string | null;
  pages_count: number;
};

type ChapterManagerTitle = Pick<MangaTitle, 'id' | 'slug' | 'name'>;
type ChapterPageItem = { id: number; page_number: number; image_path: string; url: string };
type OrderedFile = File & { uid: string };

/** Преобразует ответ Laravel или обычное исключение в сообщение для Alert и уведомлений. */
function requestError(error: unknown, fallback: string): string {
  if (axios.isAxiosError(error)) {
    const errors = error.response?.data?.errors as Record<string, string[]> | undefined;
    return errors ? Object.values(errors).flat().join(' ') : error.response?.data?.message ?? fallback;
  }
  return fallback;
}

export function ChapterManager({
  title,
  onClose,
  onAddChapter,
  basePath = 'admin',
  authorSubmitted = false,
}: {
  title: ChapterManagerTitle | null;
  onClose: () => void;
  onAddChapter: (title: ChapterManagerTitle) => void;
  basePath?: 'admin' | 'author';
  authorSubmitted?: boolean;
}) {
  const { message } = App.useApp();
  const client = useQueryClient();
  const routeBase = '/' + basePath;
  const [uploadTarget, setUploadTarget] = useState<AdminChapter | null>(null);
  const [pages, setPages] = useState<OrderedFile[]>([]);
  const pageFileIds = useRef(new Set<string>());
  const ignoredPageFileIds = useRef(new Set<string>());
  const [errorText, setErrorText] = useState('');
  const [uploadPercent, setUploadPercent] = useState(0);
  const [pageTarget, setPageTarget] = useState<AdminChapter | null>(null);
  const [previewOpen, setPreviewOpen] = useState(false);

  const query = useQuery({
    queryKey: [basePath + '-chapters', title?.id],
    enabled: !!title,
    queryFn: async () => (await api.get<{ data: AdminChapter[] }>(routeBase + '/titles/' + title!.id + '/chapters')).data.data,
  });

  const pageQuery = useQuery({
    queryKey: ['chapter-pages', basePath, pageTarget?.id],
    enabled: !!pageTarget,
    queryFn: async () => (await api.get<{ data: ChapterPageItem[] }>(routeBase + '/chapters/' + pageTarget!.id + '/pages')).data.data,
  });

  // После любой операции обновляем взаимосвязанные списки, каталог, детали тайтла и открытый список страниц.
  const refresh = async () => {
    await Promise.all([
      client.invalidateQueries({ queryKey: [basePath + '-chapters', title?.id] }),
      client.invalidateQueries({ queryKey: [basePath + '-titles'] }),
      client.invalidateQueries({ queryKey: ['admin-titles'] }),
      client.invalidateQueries({ queryKey: ['author-titles'] }),
      client.invalidateQueries({ queryKey: ['titles'] }),
      client.invalidateQueries({ queryKey: ['chapter-pages', basePath] }),
    ]);
    if (title?.slug) await client.invalidateQueries({ queryKey: ['title', title.slug] });
  };

  // Сбрасываем и сами файлы, и UID-наборы: следующий native FileList должен считаться новой выборкой.
  const clearSelectedPages = () => {
    setPages([]);
    pageFileIds.current.clear();
    ignoredPageFileIds.current.clear();
    setUploadPercent(0);
  };

  const toggle = useMutation({
    mutationFn: async (chapter: AdminChapter) => api.put('/admin/chapters/' + chapter.id, { is_published: !chapter.is_published }),
    onSuccess: async () => {
      message.success('Публикация главы обновлена.');
      await refresh();
    },
    onError: (error: unknown) => message.error(requestError(error, 'Не удалось обновить главу.')),
  });

  const remove = useMutation({
    mutationFn: (chapterId: number) => api.delete(routeBase + '/chapters/' + chapterId),
    onSuccess: async () => {
      message.success('Глава удалена.');
      await refresh();
    },
    onError: (error: unknown) => message.error(requestError(error, 'Не удалось удалить главу.')),
  });

  const uploadMutation = useMutation({
    mutationFn: async () => {
      if (!uploadTarget) return;
      const body = new FormData();
      pages.forEach((file) => body.append('pages[]', file));
      setUploadPercent(0);
      await csrf();
      await api.post(routeBase + '/chapters/' + uploadTarget.id + '/pages', body, {
        timeout: 15 * 60 * 1000,
        onUploadProgress: (event) => {
          if (event.total) setUploadPercent(Math.round((event.loaded / event.total) * 100));
        },
      });
    },
    onSuccess: async () => {
      message.success('Страницы загружены и пронумерованы в выбранном порядке.');
      setUploadTarget(null);
      clearSelectedPages();
      setErrorText('');
      await refresh();
    },
    onError: (error: unknown) => setErrorText(requestError(error, 'Не удалось загрузить изображения.')),
  });

  // Ant Design вызывает beforeUpload для каждого файла, но fileList содержит весь batch; обработка по первому uid добавляет batch только один раз.
  const uploadProps: UploadProps = {
    multiple: true,
    beforeUpload: (file, fileList) => {
      if (ignoredPageFileIds.current.has(file.uid)) return Upload.LIST_IGNORE;

      // fileList содержит всю выбранную пользователем партию; добавляем её один раз и сохраняем исходный порядок.
      if (file.uid === fileList[0]?.uid) {
        const batch = fileList.filter((item) => !pageFileIds.current.has(item.uid));
        if (pages.length + batch.length > 30) {
          batch.forEach((item) => ignoredPageFileIds.current.add(item.uid));
          message.error('За одну загрузку можно выбрать не более 30 страниц. Загрузи их несколькими партиями.');
          return Upload.LIST_IGNORE;
        }
        batch.forEach((item) => pageFileIds.current.add(item.uid));
        setPages((current) => [...current, ...batch]);
      }
      return false;
    },
    onRemove: (file) => {
      pageFileIds.current.delete(file.uid);
      ignoredPageFileIds.current.delete(file.uid);
      setPages((current) => current.filter((item) => item.uid !== file.uid));
      return true;
    },
    accept: 'image/jpeg,image/png,image/webp,image/avif',
  };

  // Отправляем ID в визуальном порядке, а не просим сервер доверять client page_number: backend сверит полный набор и перенумерует его.
  const reorderMutation = useMutation({
    mutationFn: async (ordered: ChapterPageItem[]) => {
      if (!pageTarget) return;
      await csrf();
      await api.put(routeBase + '/chapters/' + pageTarget.id + '/pages/reorder', {
        order: ordered.map((page, index) => ({ id: page.id, page_number: index + 1 })),
      });
    },
    onSuccess: async () => {
      message.success(basePath === 'author'
        ? 'Порядок сохранён. Глава снята с публикации для повторной проверки.'
        : 'Порядок страниц сохранён.');
      await client.invalidateQueries({ queryKey: ['chapter-pages', basePath, pageTarget?.id] });
      await refresh();
    },
    onError: (error: unknown) => message.error(requestError(error, 'Не удалось изменить порядок страниц.')),
  });

  const deletePage = useMutation({
    mutationFn: async (pageId: number) => {
      if (!pageTarget) return;
      await csrf();
      await api.delete(routeBase + '/chapters/' + pageTarget.id + '/pages/' + pageId);
    },
    onSuccess: async () => {
      message.success(basePath === 'author'
        ? 'Страница удалена, глава отправлена на повторную проверку.'
        : 'Страница удалена.');
      await client.invalidateQueries({ queryKey: ['chapter-pages', basePath, pageTarget?.id] });
      await refresh();
    },
    onError: (error: unknown) => message.error(requestError(error, 'Не удалось удалить страницу.')),
  });

  const replacePage = useMutation({
    mutationFn: async ({ pageId, file }: { pageId: number; file: File }) => {
      if (!pageTarget) return;
      const body = new FormData();
      body.append('image', file);
      body.append('_method', 'PUT');
      await csrf();
      await api.post(routeBase + '/chapters/' + pageTarget.id + '/pages/' + pageId, body, {
        timeout: 15 * 60 * 1000,
        onUploadProgress: (event) => {
          if (event.total) setUploadPercent(Math.round((event.loaded / event.total) * 100));
        },
      });
    },
    onSuccess: async () => {
      message.success(basePath === 'author'
        ? 'Изображение заменено. Глава снята с публикации.'
        : 'Изображение страницы заменено.');
      setUploadPercent(0);
      await client.invalidateQueries({ queryKey: ['chapter-pages', basePath, pageTarget?.id] });
      await refresh();
    },
    onError: (error: unknown) => message.error(requestError(error, 'Не удалось заменить изображение.')),
  });

  // Формируем новый порядок на клиенте; backend повторно проверяет полноту и принадлежность набора ID.
  const movePage = (index: number, direction: -1 | 1) => {
    const current = pageQuery.data ?? [];
    const targetIndex = index + direction;

    if (targetIndex < 0 || targetIndex >= current.length || reorderMutation.isPending) {
      return;
    }

    const reordered = [...current];
    [reordered[index], reordered[targetIndex]] = [reordered[targetIndex], reordered[index]];
    reorderMutation.mutate(reordered);
  };

  return <>
    <Modal title={'Главы · ' + (title?.name ?? '')} open={!!title} onCancel={onClose} footer={null} width={850} destroyOnHidden>
      <div className="chapter-manager-actions">
        <Typography.Text type="secondary">Черновики не отображаются в публичном каталоге.</Typography.Text>
        {title && <Button type="primary" onClick={() => onAddChapter(title)}>Добавить главу</Button>}
      </div>
      {query.isLoading ? <Spin /> : query.isError ? <Alert type="error" showIcon message="Не удалось получить список глав." /> : query.data?.length ? <div className="admin-chapter-list">
        {query.data.map((chapter) => <div className="admin-chapter-row" key={chapter.id}>
          <div>
            <strong>Глава {chapter.number}{chapter.name ? ' — ' + chapter.name : ''}</strong>
            <div className="muted">{chapter.pages_count} страниц</div>
          </div>
          <Space wrap>
            <Tag color={chapter.is_published ? 'green' : basePath === 'author' || authorSubmitted ? 'orange' : 'default'}>
              {chapter.is_published ? 'Опубликована' : basePath === 'author' ? 'Черновик / на проверку' : authorSubmitted ? 'На проверке автора' : 'Черновик'}
            </Tag>
            <Button icon={<PictureOutlined />} onClick={() => setPageTarget(chapter)}>Управление страницами</Button>
            <Button icon={<UploadOutlined />} onClick={() => { setUploadTarget(chapter); clearSelectedPages(); setErrorText(''); }}>Добавить страницы</Button>
            {basePath === 'admin' && <Button icon={chapter.is_published ? <EyeInvisibleOutlined /> : <EyeOutlined />} disabled={!chapter.is_published && chapter.pages_count === 0} loading={toggle.isPending} onClick={() => toggle.mutate(chapter)}>{chapter.is_published ? 'Снять' : 'Опубликовать'}</Button>}
            {(basePath === 'admin' || !chapter.is_published) && <Popconfirm title="Удалить главу и все её страницы?" okText="Удалить" cancelText="Отмена" onConfirm={() => remove.mutate(chapter.id)}><Button danger icon={<DeleteOutlined />} loading={remove.isPending} /></Popconfirm>}
          </Space>
        </div>)}
      </div> : <Empty description="Глав пока нет. Создай первую главу и загрузи страницы." />}
    </Modal>

    <Modal title={'Добавить страницы · глава ' + (uploadTarget?.number ?? '')} open={!!uploadTarget} onCancel={() => setUploadTarget(null)} onOk={() => uploadMutation.mutate()} okText="Загрузить" cancelText="Отмена" confirmLoading={uploadMutation.isPending} destroyOnHidden>
      {errorText && <Alert type="error" showIcon message={errorText} className="modal-alert" />}
      <Typography.Paragraph type="secondary">Порядок выбора сохраняется. Перед отправкой проверь нумерованный список — сервер присвоит страницы именно в этом порядке.</Typography.Paragraph>
      <Upload {...uploadProps} listType="text"><Button icon={<UploadOutlined />}>Выбрать изображения</Button></Upload>
      {pages.length > 0 && <div className="ordered-page-preview">
        <Typography.Text strong>Порядок отправки ({pages.length})</Typography.Text>
        <ol>{pages.map((file, index) => <li key={file.uid}>{index + 1}. {file.name}</li>)}</ol>
      </div>}
      {uploadMutation.isPending && <Progress percent={uploadPercent} status={uploadPercent === 100 ? 'active' : 'normal'} />}
      <Typography.Text type="secondary">Не более 30 изображений за одну загрузку; JPG, PNG, WebP, AVIF — до 15 МБ каждое.</Typography.Text>
    </Modal>

    <Modal title={'Управление страницами · глава ' + (pageTarget?.number ?? '')} open={!!pageTarget} onCancel={() => { setPageTarget(null); setPreviewOpen(false); }} footer={null} width={900} destroyOnHidden>
      {basePath === 'author' && pageTarget?.is_published && <Alert type="warning" showIcon className="modal-alert" message="Любое изменение страниц автоматически снимет главу с публикации до повторной проверки администратором." />}
      {pageQuery.isLoading ? <Spin /> : pageQuery.isError ? <Alert type="error" showIcon message="Не удалось загрузить страницы главы." /> : pageQuery.data?.length ? <>
        <div className="chapter-manager-actions">
          <Typography.Text type="secondary">{pageQuery.data.length} страниц · номера поддерживаются непрерывными от 1 до N</Typography.Text>
          <Button icon={<EyeOutlined />} onClick={() => setPreviewOpen(true)}>Предпросмотр</Button>
        </div>
        <div className="chapter-page-grid">
          {pageQuery.data.map((page, index) => <div className="chapter-page-card" key={page.id}>
            <img src={page.url} alt={'Страница ' + page.page_number} loading="lazy" />
            <strong>Страница {index + 1}</strong>
            <Space wrap>
              <Button size="small" icon={<ArrowUpOutlined />} disabled={index === 0 || reorderMutation.isPending} onClick={() => movePage(index, -1)} />
              <Button size="small" icon={<ArrowDownOutlined />} disabled={index === pageQuery.data!.length - 1 || reorderMutation.isPending} onClick={() => movePage(index, 1)} />
              <Upload showUploadList={false} beforeUpload={(file) => { replacePage.mutate({ pageId: page.id, file }); return false; }} accept="image/jpeg,image/png,image/webp,image/avif">
                <Button size="small" loading={replacePage.isPending}>Заменить</Button>
              </Upload>
              <Popconfirm title="Удалить эту страницу?" okText="Удалить" cancelText="Отмена" onConfirm={() => deletePage.mutate(page.id)}>
                <Button size="small" danger icon={<DeleteOutlined />} loading={deletePage.isPending} />
              </Popconfirm>
            </Space>
          </div>)}
        </div>
        {replacePage.isPending && <Progress percent={uploadPercent} />}
      </> : <Empty description="В главе пока нет страниц." />}
    </Modal>

    <Modal title={'Предпросмотр · глава ' + (pageTarget?.number ?? '')} open={previewOpen} onCancel={() => setPreviewOpen(false)} footer={null} width={850} destroyOnHidden>
      <div className="chapter-page-preview">
        {(pageQuery.data ?? []).map((page) => <img key={page.id} src={page.url} alt={'Страница ' + page.page_number} />)}
      </div>
    </Modal>
  </>;
}
