/**
 * Административная панель модерации комментариев: фильтры, серверная пагинация,
 * hide/show, редактирование и физическое удаление. Запросы используют только
 * /admin/comments API; после mutation инвалидируется админский и публичный cache.
 */
import { useState } from 'react';
import { App, Alert, Button, Input, InputNumber, Modal, Popconfirm, Select, Space, Table, Tag, Typography } from 'antd';
import type { ColumnsType } from 'antd/es/table';
import { DeleteOutlined, EditOutlined, EyeInvisibleOutlined, EyeOutlined } from '@ant-design/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import axios from 'axios';
import { api, csrf, type Paginated } from '../api/client';

/** Данные комментария в административной таблице, включая связанные учётную запись и тайтл. */
type AdminComment = {
  id: number;
  content: string;
  is_visible: boolean;
  created_at: string;
  edited_at: string | null;
  user: { id: number; name: string } | null;
  title: { id: number; name: string; slug: string } | null;
};

/** Преобразует ошибки валидации и HTTP-ответы Laravel в текст для уведомлений. */
function errorText(error: unknown): string {
  if (axios.isAxiosError(error)) {
    const errors = error.response?.data?.errors as Record<string, string[]> | undefined;
    return errors ? Object.values(errors).flat().join(' ') : error.response?.data?.message ?? 'Ошибка запроса.';
  }
  return 'Ошибка запроса.';
}

/** Панель модерации: фильтры, серверная пагинация и отдельные операции редактирования/удаления. */
export function AdminCommentsPanel() {
  const { message } = App.useApp();
  const client = useQueryClient();
  const [titleId, setTitleId] = useState<number | undefined>();
  const [userId, setUserId] = useState<number | undefined>();
  const [visibility, setVisibility] = useState<'' | '0' | '1'>('');
  const [page, setPage] = useState(1);
  const [editing, setEditing] = useState<AdminComment | null>(null);
  const [content, setContent] = useState('');

  // Фильтры входят в query key: смена параметров запрашивает соответствующую страницу с сервера.
  const query = useQuery({
    queryKey: ['admin-comments', titleId, userId, visibility, page],
    queryFn: async () => (await api.get<Paginated<AdminComment>>('/admin/comments', {
      params: {
        ...(titleId ? { title_id: titleId } : {}),
        ...(userId ? { user_id: userId } : {}),
        ...(visibility !== '' ? { is_visible: visibility } : {}),
        page,
      },
    })).data,
  });

  // Перед изменением получаем CSRF-cookie; после сохранения обновляем админский и публичный списки.
  const update = useMutation({
    mutationFn: async (input: { id: number; data: { is_visible?: boolean; content?: string } }) => {
      await csrf();
      return api.put('/admin/comments/' + input.id, input.data);
    },
    onSuccess: async () => {
      message.success('Комментарий обновлён.');
      setEditing(null);
      await client.invalidateQueries({ queryKey: ['admin-comments'] });
      await client.invalidateQueries({ queryKey: ['comments'] });
    },
    onError: (error: unknown) => message.error(errorText(error)),
  });

  // Удаление физическое: backend также удаляет ответы по каскадному внешнему ключу.
  const remove = useMutation({
    mutationFn: async (id: number) => {
      await csrf();
      return api.delete('/admin/comments/' + id);
    },
    onSuccess: async () => {
      message.success('Комментарий удалён.');
      await client.invalidateQueries({ queryKey: ['admin-comments'] });
      await client.invalidateQueries({ queryKey: ['comments'] });
    },
    onError: (error: unknown) => message.error(errorText(error)),
  });

  // Табличные колонки содержат только действия, разрешённые административному API.
  const columns: ColumnsType<AdminComment> = [
    { title: 'ID', dataIndex: 'id', key: 'id', width: 80 },
    { title: 'Автор', key: 'author', render: (_: unknown, item) => item.user?.name ?? 'Пользователь удалён' },
    { title: 'Тайтл', key: 'title', render: (_: unknown, item) => item.title?.name ?? 'Тайтл удалён' },
    {
      title: 'Комментарий',
      dataIndex: 'content',
      key: 'content',
      render: (value: string) => <Typography.Text>{value.length > 180 ? value.slice(0, 180) + '…' : value}</Typography.Text>,
    },
    { title: 'Видимость', dataIndex: 'is_visible', key: 'is_visible', render: (value: boolean) => <Tag color={value ? 'green' : 'default'}>{value ? 'Виден' : 'Скрыт'}</Tag> },
    { title: 'Дата', dataIndex: 'created_at', key: 'created_at', render: (value: string) => new Date(value).toLocaleString() },
    {
      title: 'Действия',
      key: 'actions',
      render: (_: unknown, item) => <Space wrap>
        <Button size="small" icon={item.is_visible ? <EyeInvisibleOutlined /> : <EyeOutlined />} onClick={() => update.mutate({ id: item.id, data: { is_visible: !item.is_visible } })}>
          {item.is_visible ? 'Скрыть' : 'Показать'}
        </Button>
        <Button size="small" icon={<EditOutlined />} onClick={() => { setEditing(item); setContent(item.content); }}>Изменить</Button>
        <Popconfirm title="Удалить комментарий и его ответы?" okText="Удалить" cancelText="Отмена" onConfirm={() => remove.mutate(item.id)}>
          <Button size="small" danger icon={<DeleteOutlined />} />
        </Popconfirm>
      </Space>,
    },
  ];

  return <section className="admin-comments-panel">
    <div className="section-heading">
      <div>
        <Typography.Title level={2}>Комментарии</Typography.Title>
        <Typography.Text type="secondary">Скрытие, восстановление, редактирование и удаление комментариев и ответов.</Typography.Text>
      </div>
    </div>
    <Space wrap className="admin-comment-filters">
      <InputNumber min={1} placeholder="ID тайтла" value={titleId} onChange={(value) => { setTitleId(value ?? undefined); setPage(1); }} />
      <InputNumber min={1} placeholder="ID пользователя" value={userId} onChange={(value) => { setUserId(value ?? undefined); setPage(1); }} />
      <Select value={visibility} onChange={(value) => { setVisibility(value); setPage(1); }} style={{ minWidth: 150 }} options={[
        { value: '', label: 'Любая видимость' },
        { value: '1', label: 'Только видимые' },
        { value: '0', label: 'Только скрытые' },
      ]} />
      <Button onClick={() => { setTitleId(undefined); setUserId(undefined); setVisibility(''); setPage(1); }}>Сбросить фильтры</Button>
    </Space>
    {query.isError && <Alert type="error" showIcon message="Не удалось загрузить комментарии." description={errorText(query.error)} />}
    <Table
      rowKey="id"
      loading={query.isLoading}
      columns={columns}
      dataSource={query.data?.data ?? []}
      scroll={{ x: 1000 }}
      pagination={{
        current: page,
        pageSize: query.data?.per_page ?? 40,
        total: query.data?.total ?? 0,
        onChange: (nextPage) => setPage(nextPage),
      }}
      locale={{ emptyText: 'Комментариев по этим фильтрам нет.' }}
    />
    <Modal
      title={'Редактировать комментарий #' + (editing?.id ?? '')}
      open={!!editing}
      onCancel={() => setEditing(null)}
      onOk={() => editing && update.mutate({ id: editing.id, data: { content } })}
      confirmLoading={update.isPending}
      okText="Сохранить"
      cancelText="Отмена"
      destroyOnHidden
    >
      <Input.TextArea value={content} onChange={(event) => setContent(event.target.value)} rows={5} maxLength={3000} showCount />
    </Modal>
  </section>;
}
