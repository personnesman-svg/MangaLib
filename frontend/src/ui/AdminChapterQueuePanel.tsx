/**
 * Таблица общей очереди глав авторов, ожидающих проверки администратором.
 * Поиск и пагинация выполняются API; выбор главы делегируется AdminPage,
 * которая открывает общий ChapterManager для просмотра и публикации.
 */
import { useState } from 'react';
import { Alert, Button, Input, Table, Typography } from 'antd';
import type { ColumnsType } from 'antd/es/table';
import { useQuery } from '@tanstack/react-query';
import { api, type Paginated } from '../api/client';

/** Минимальные данные тайтла, необходимые для открытия окна проверки главы. */
export type PendingChapterTitle = {
  id: number;
  slug: string;
  name: string;
  owner_user_id: number | null;
};

/** Глава автора, которая уже содержит страницы, но ещё не опубликована. */
type PendingChapter = {
  id: number;
  number: string;
  name: string | null;
  created_at: string | null;
  updated_at: string | null;
  pages_count: number;
  title: PendingChapterTitle;
  owner: { id: number; name: string; email: string } | null;
};

/**
 * Общая очередь модерации глав авторов с серверным поиском и пагинацией.
 * Открытие строки делегируется AdminPage, которая показывает существующий ChapterManager.
 */
export function AdminChapterQueuePanel({ onOpen }: { onOpen: (title: PendingChapterTitle) => void }) {
  const [searchInput, setSearchInput] = useState('');
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);

  const query = useQuery({
    queryKey: ['admin-chapter-moderation', page, search],
    queryFn: async () => (await api.get<Paginated<PendingChapter>>('/admin/moderation/chapters', {
      params: { page, search: search || undefined },
    })).data,
  });

  const columns: ColumnsType<PendingChapter> = [
    { title: 'Тайтл', dataIndex: ['title', 'name'], key: 'title' },
    {
      title: 'Глава',
      key: 'chapter',
      render: (_value: unknown, item) => <div><strong>{item.number}</strong>{item.name ? <div>{item.name}</div> : null}</div>,
    },
    {
      title: 'Автор',
      key: 'owner',
      render: (_value: unknown, item) => item.owner
        ? <div><strong>{item.owner.name}</strong><div className="muted">{item.owner.email}</div></div>
        : 'Автор удалён',
    },
    { title: 'Страницы', dataIndex: 'pages_count', key: 'pages_count' },
    {
      title: 'Отправлено',
      dataIndex: 'created_at',
      key: 'created_at',
      render: (value: string | null) => value ? new Date(value).toLocaleDateString() : '—',
    },
    {
      title: 'Действия',
      key: 'actions',
      render: (_value: unknown, item) => <Button type="primary" onClick={() => onOpen(item.title)}>Проверить</Button>,
    },
  ];

  return <section className="admin-chapter-queue">
    <div className="section-heading">
      <div>
        <Typography.Title level={4}>Главы на модерацию</Typography.Title>
        <Typography.Text type="secondary">Неопубликованные главы авторов с загруженными страницами</Typography.Text>
      </div>
      <Input.Search
        aria-label="Поиск глав на модерацию"
        placeholder="Тайтл, глава или автор"
        allowClear
        enterButton="Найти"
        value={searchInput}
        onChange={(event) => setSearchInput(event.target.value)}
        onSearch={(value) => { setSearch(value.trim()); setPage(1); }}
      />
    </div>
    {query.isError && <Alert
      type="error"
      showIcon
      message="Не удалось загрузить очередь модерации"
      description={query.error instanceof Error ? query.error.message : 'Ошибка запроса.'}
    />}
    <Table
      rowKey="id"
      columns={columns}
      dataSource={query.data?.data ?? []}
      loading={query.isLoading}
      scroll={{ x: 760 }}
      pagination={{
        current: query.data?.current_page ?? page,
        pageSize: query.data?.per_page ?? 30,
        total: query.data?.total ?? 0,
        showSizeChanger: false,
        onChange: setPage,
      }}
      locale={{ emptyText: search ? 'По запросу ничего не найдено.' : 'Нет глав, ожидающих проверки.' }}
    />
  </section>;
}
