/**
 * Назначение: Карточка тайтла: сведения о произведении, главы, закладки и комментарии/ответы.
 * Компонент/модуль работает в браузере; сетевые запросы и побочные эффекты отмечены рядом с соответствующим кодом.
 */
import { useEffect, useRef, useState } from 'react';
import { App, Alert, Button, Descriptions, Empty, Form, Input, Pagination, Popconfirm, Skeleton, Tag, Typography, Space } from 'antd';
import { ArrowLeftOutlined, HeartOutlined, EyeOutlined, SendOutlined, EditOutlined, DeleteOutlined } from '@ant-design/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useParams } from 'react-router-dom';
import { api, csrf, getTitle, type Paginated, type TitleDetails } from '../api/client';
import { useAuth } from '../auth/AuthProvider';
import axios from 'axios';

/** Комментарий с вложенными ответами, как он приходит из API тайтла. */
type CommentItem = { id: number; content: string; created_at: string; edited_at: string | null; user: { id: number; name: string }; replies?: CommentItem[] };
/** Экран тайтла: детали, список глав, закладки и форма комментариев/ответов. */
export function TitlePage() {
  const { message } = App.useApp();
  const { slug = '' } = useParams();
  const { user } = useAuth();
  const client = useQueryClient();
  const [commentError, setCommentError] = useState('');
  const [replyTo, setReplyTo] = useState<CommentItem | null>(null);
  const [editingId, setEditingId] = useState<number | null>(null);
  const [editContent, setEditContent] = useState('');
  const [commentsPage, setCommentsPage] = useState(1);
  const lastViewedTitle = useRef<number | null>(null);
  const [form] = Form.useForm();
  // Сейчас ошибки загрузки карточки показываются общим сообщением; отдельные состояния 404/сетевой ошибки можно добавить, если понадобится более точный UX.
  const { data, isLoading, isError, error } = useQuery({ queryKey: ['title', slug], queryFn: () => getTitle(slug) });
  const ageConfirmationRequired = axios.isAxiosError(error) && error.response?.data?.code === 'age_confirmation_required';
  const confirmAge = useMutation({
    mutationFn: async () => {
      await csrf();
      return api.post('/age-confirmation', { confirmed: true });
    },
    onSuccess: async () => {
      message.success('Возраст подтверждён для этой сессии.');
      await client.invalidateQueries({ queryKey: ['title', slug] });
    },
    onError: () => message.error('Не удалось подтвердить возраст. Повтори попытку.'),
  });
  // Запрашивает состояние одной закладки; история чтения и весь список библиотеки не загружаются.
  const bookmarkStatus = useQuery({
    queryKey: ['bookmark-status', data?.id],
    enabled: !!user && !!data?.id,
    queryFn: async () => (await api.get<{ bookmarked: boolean }>(`/library/bookmarks/${data!.id}/status`)).data,
  });
  const isBookmarked = !!user && !!bookmarkStatus.data?.bookmarked;
  // Загружает выбранную страницу комментариев вместе с серверной пагинацией и вложенными ответами.
  const comments = useQuery({
    queryKey: ['comments', data?.id, commentsPage],
    enabled: !!data?.id,
    queryFn: async () => (await api.get<{ data: Paginated<CommentItem> }>(`/titles/${data!.id}/comments`, { params: { page: commentsPage } })).data.data,
  });
  // Просмотр записывается отдельным POST; ref не даёт React StrictMode повторно отправить его при replay эффекта.
  useEffect(() => {
    if (!data || lastViewedTitle.current === data.id) return;
    lastViewedTitle.current = data.id;
    void (async () => {
      try {
        await csrf();
        const response = await api.post<{ view_count: number }>('/titles/' + data.id + '/view');
        client.setQueryData<TitleDetails>(['title', slug], (current) => current ? { ...current, view_count: response.data.view_count } : current);
      } catch {
        // Счётчик просмотров необязателен: ошибка или throttle не должны блокировать чтение тайтла.
        lastViewedTitle.current = null;
      }
    })();
  }, [data?.id, slug, client]);

  // Переключает закладку через POST/DELETE; после ответа сервера обновляет оба связанных cache key.
  const bookmark = useMutation({
    mutationFn: async () => {
      await csrf();
      return isBookmarked
        ? api.delete(`/library/bookmarks/${data?.id}`)
        : api.post(`/library/bookmarks/${data?.id}`);
    },
    onSuccess: async () => {
      message.success(isBookmarked ? 'Удалено из библиотеки.' : 'Добавлено в библиотеку.');
      await Promise.all([
        client.invalidateQueries({ queryKey: ['library'] }),
        client.invalidateQueries({ queryKey: ['bookmark-status', data?.id] }),
      ]);
    },
    onError: (requestError) => {
      const errorMessage = axios.isAxiosError(requestError)
        ? requestError.response?.data?.message ?? 'Не удалось добавить закладку.'
        : 'Не удалось добавить закладку.';
      message.error(errorMessage);
    },
  });

  // Отправляет новый комментарий или ответ и возвращает список к первой странице после сохранения.
  const postComment = useMutation({
    mutationFn: async (values: { content: string; parent_id?: number }) => {
      await csrf();
      return api.post(`/titles/${data?.id}/comments`, values);
    },
    onSuccess: async () => {
      form.resetFields();
      setReplyTo(null);
      setCommentError('');
      setCommentsPage(1);
      await client.invalidateQueries({ queryKey: ['comments', data?.id] });
      message.success('Комментарий добавлен.');
    },
    onError: (requestError) => {
      if (!axios.isAxiosError(requestError)) {
        setCommentError('Не удалось отправить комментарий.');
        return;
      }

      const validationErrors = Object.values(
        (requestError.response?.data?.errors ?? {}) as Record<string, string[]>,
      ).flat().join(' ');
      setCommentError(
        validationErrors
          || requestError.response?.data?.message
          || 'Не удалось отправить комментарий.',
      );
    },
  });
  // Редактирование разрешено только владельцу комментария; окончательную проверку выполняет backend.
  const updateComment = useMutation({
    mutationFn: async (input: { id: number; content: string }) => {
      await csrf();
      return api.put('/comments/' + input.id, { content: input.content });
    },
    onSuccess: async () => {
      setEditingId(null);
      setEditContent('');
      message.success('Комментарий обновлён.');
      await client.invalidateQueries({ queryKey: ['comments', data?.id] });
    },
    onError: (error) => setCommentError(axios.isAxiosError(error) ? error.response?.data?.message ?? 'Не удалось изменить комментарий.' : 'Не удалось изменить комментарий.'),
  });
  // При удалении последнего комментария на странице переключаем пагинацию назад, чтобы не оставить пустой экран.
  const deleteComment = useMutation({
    mutationFn: async (id: number) => {
      await csrf();
      return api.delete('/comments/' + id);
    },
    onSuccess: async () => {
      message.success('Комментарий удалён.');
      setEditingId(null);
      if ((comments.data?.data.length ?? 0) === 1 && commentsPage > 1) setCommentsPage((current) => current - 1);
      await client.invalidateQueries({ queryKey: ['comments', data?.id] });
    },
    onError: (error) => message.error(axios.isAxiosError(error) ? error.response?.data?.message ?? 'Не удалось удалить комментарий.' : 'Не удалось удалить комментарий.'),
  });
  if (isLoading) return <Skeleton active />;
  if (ageConfirmationRequired) return <div className="page-stack">
    <Link to="/"><Button icon={<ArrowLeftOutlined />}>К каталогу</Button></Link>
    <Alert
      type="warning"
      showIcon
      message="Материал предназначен только для совершеннолетних"
      description="В этом произведении есть контент с рейтингом 18+. Подтверди, что тебе исполнилось 18 лет. Подтверждение действует в этой сессии в течение двух часов."
      action={<Button type="primary" loading={confirmAge.isPending} onClick={() => confirmAge.mutate()}>Мне исполнилось 18 лет</Button>}
    />
  </div>;
  if (isError || !data) return <Alert type="error" message="Не удалось загрузить тайтл" showIcon />;
  return <div className="page-stack">
    <Link to="/"><Button icon={<ArrowLeftOutlined />}>К каталогу</Button></Link>
    <div className="title-layout">
      <div className="detail-cover">{data.cover_url ? <img src={data.cover_url} alt={data.name} /> : <Empty description="Обложка не загружена" />}</div>
      <div><Typography.Title>{data.name}</Typography.Title><Typography.Paragraph>{data.description || 'Описание пока не добавлено.'}</Typography.Paragraph>
        <Space wrap>{data.genres.map((genre) => <Tag key={genre}>{genre}</Tag>)}</Space>
        <Descriptions className="title-descriptions" column={1} items={[
          { key: 'type', label: 'Тип', children: ({ manga: 'Манга', manhwa: 'Манхва', manhua: 'Маньхуа', comic: 'Комикс', webtoon: 'Вебтун', novel: 'Новелла' } as Record<string, string>)[data.content_type] ?? data.content_type },
          { key: 'status', label: 'Статус', children: ({ ongoing: 'Выходит', completed: 'Завершена', hiatus: 'Пауза', cancelled: 'Отменена' } as Record<string, string>)[data.status] ?? data.status },
          { key: 'original', label: 'Оригинальное название', children: data.original_name || '—' },
          { key: 'author', label: 'Автор', children: data.author || '—' },
          { key: 'artist', label: 'Художник', children: data.artist || '—' },
          { key: 'year', label: 'Год', children: data.release_year || '—' },
          { key: 'rating', label: 'Возрастной рейтинг', children: data.age_rating || '—' },
          { key: 'color', label: 'Формат', children: data.is_colored ? 'Цветная' : 'Чёрно-белая' },
          { key: 'chapters', label: 'Глав', children: data.chapters.length },
          { key: 'views', label: 'Просмотры', children: <Space><EyeOutlined />{data.view_count ?? 0}</Space> },
        ]} />
        {user && <Button icon={<HeartOutlined />} onClick={() => bookmark.mutate()} loading={bookmark.isPending}>{isBookmarked ? 'Убрать из библиотеки' : 'В библиотеку'}</Button>}
      </div>
    </div>
    <section><Typography.Title level={2}>Главы</Typography.Title>
      {/* API возвращает display_number; UI не должен повторно преобразовывать DECIMAL самостоятельно. */}
      {data.chapters.length === 0 ? <Empty description="Главы ещё не добавлены." /> : data.chapters.map((chapter) => <div className="chapter-row" key={chapter.id}><span>Глава {chapter.number}{chapter.name ? ` — ${chapter.name}` : ''}<div className="muted">{chapter.pages_count ?? 0} страниц</div></span><Link to={`/read/${chapter.id}`}>Читать</Link></div>)}
    </section>
    <section className="comments-section"><Typography.Title level={2}>Комментарии</Typography.Title>
      {user ? <Form form={form} layout="vertical" onFinish={(values) => postComment.mutate({ ...values, ...(replyTo ? { parent_id: replyTo.id } : {}) })}>
        {replyTo && <Alert type="info" message={`Ответ для ${replyTo.user.name}`} action={<Button size="small" type="link" onClick={() => setReplyTo(null)}>Отменить</Button>} className="modal-alert" />}
        <Form.Item name="content" rules={[{ required: true, whitespace: true, max: 3000, message: 'Напиши комментарий до 3000 символов.' }]}><Input.TextArea rows={3} maxLength={3000} showCount placeholder="Поделись впечатлениями о тайтле…" /></Form.Item>
        {commentError && <Alert type="error" message={commentError} className="modal-alert" />}
        <Button type="primary" htmlType="submit" icon={<SendOutlined />} loading={postComment.isPending}>{replyTo ? 'Ответить' : 'Отправить'}</Button>
      </Form> : <Alert type="info" message="Войди в аккаунт, чтобы оставлять комментарии." />}
      {comments.isLoading ? <Skeleton active /> : comments.isError ? <Alert type="error" showIcon message="Не удалось загрузить комментарии." description={comments.error instanceof Error ? comments.error.message : 'Ошибка запроса.'} /> : comments.data?.data.length ? comments.data.data.map((comment) => <div className="comment-item" key={comment.id}>
        <strong>{comment.user.name}</strong>
        {editingId === comment.id
          ? <><Input.TextArea value={editContent} onChange={(event) => setEditContent(event.target.value)} rows={3} maxLength={3000} showCount /><Space><Button size="small" type="primary" loading={updateComment.isPending} disabled={!editContent.trim()} onClick={() => updateComment.mutate({ id: comment.id, content: editContent })}>Сохранить</Button><Button size="small" onClick={() => setEditingId(null)}>Отмена</Button></Space></>
          : <Typography.Paragraph>{comment.content}</Typography.Paragraph>}
        <Space wrap>
          <Typography.Text type="secondary">{new Date(comment.created_at).toLocaleString()}</Typography.Text>
          {comment.edited_at && <Tag>изменён</Tag>}
          {user && <Button size="small" type="link" onClick={() => setReplyTo(comment)}>Ответить</Button>}
          {user?.id === comment.user.id && editingId !== comment.id && <Button size="small" type="link" icon={<EditOutlined />} onClick={() => { setEditingId(comment.id); setEditContent(comment.content); }}>Изменить</Button>}
          {user?.id === comment.user.id && <Popconfirm title="Удалить комментарий и его ответы?" okText="Удалить" cancelText="Отмена" onConfirm={() => deleteComment.mutate(comment.id)}><Button size="small" type="link" danger icon={<DeleteOutlined />}>Удалить</Button></Popconfirm>}
        </Space>
        {comment.replies?.map((reply) => <div className="comment-reply" key={reply.id}>
          <strong>{reply.user.name}</strong>
          {editingId === reply.id
            ? <><Input.TextArea value={editContent} onChange={(event) => setEditContent(event.target.value)} rows={3} maxLength={3000} showCount /><Space><Button size="small" type="primary" loading={updateComment.isPending} disabled={!editContent.trim()} onClick={() => updateComment.mutate({ id: reply.id, content: editContent })}>Сохранить</Button><Button size="small" onClick={() => setEditingId(null)}>Отмена</Button></Space></>
            : <Typography.Paragraph>{reply.content}</Typography.Paragraph>}
          <Space wrap>
            <Typography.Text type="secondary">{new Date(reply.created_at).toLocaleString()}</Typography.Text>
            {reply.edited_at && <Tag>изменён</Tag>}
            {user?.id === reply.user.id && editingId !== reply.id && <Button size="small" type="link" icon={<EditOutlined />} onClick={() => { setEditingId(reply.id); setEditContent(reply.content); }}>Изменить</Button>}
            {user?.id === reply.user.id && <Popconfirm title="Удалить ответ?" okText="Удалить" cancelText="Отмена" onConfirm={() => deleteComment.mutate(reply.id)}><Button size="small" type="link" danger icon={<DeleteOutlined />}>Удалить</Button></Popconfirm>}
          </Space>
        </div>)}
      </div>) : <Empty description="Комментариев пока нет." />}
      {comments.data && comments.data.total > comments.data.per_page && <Pagination
        className="comments-pagination"
        current={comments.data.current_page}
        pageSize={comments.data.per_page}
        total={comments.data.total}
        showSizeChanger={false}
        onChange={setCommentsPage}
      />}
    </section>
  </div>;
}
