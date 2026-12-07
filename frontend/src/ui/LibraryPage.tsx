/**
 * Назначение: Личная библиотека вошедшего пользователя: закладки и история чтения.
 * Сервер скрывает снятые с публикации материалы, поэтому клиент отображает только доступные для чтения записи.
 */
import { Alert, Empty, Pagination, Skeleton, Typography } from 'antd';
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { Link } from 'react-router-dom';
import { api, type Paginated } from '../api/client';

/** Контракт ответа /library: сохранённые тайтлы и последние записи прогресса чтения. */
type LibraryBookmark = {
  id: number;
  slug: string;
  name: string;
  cover_url: string | null;
  status: string;
  latest_chapter: string | null;
};

type LibraryResponse = {
  bookmarks: Paginated<LibraryBookmark>;
  history: {
    title: { id: number; slug: string; name: string; cover_url: string | null };
    chapter: { id: number; number: string } | null;
    page_number: number;
    last_read_at: string | null;
  }[];
};

/** Загружает библиотеку текущей сессии и показывает ссылки на закладки и продолжение чтения. */
export function LibraryPage() {
  const [page, setPage] = useState(1);
  // Один ответ содержит текущую страницу закладок и последние записи истории; ключ cache разделяет приватную библиотеку и публичный каталог.
  // После смены сессии этот запрос инвалидируется отдельно, а видимость снятых с публикации записей решает backend.
  const { data, isLoading, isError } = useQuery({
    queryKey: ['library', page],
    queryFn: async () => (await api.get<LibraryResponse>('/library', { params: { page } })).data,
  });

  if (isLoading) {
    return <Skeleton active />;
  }

  if (isError || !data) {
    return (
      <Alert
        type="error"
        showIcon
        message="Не удалось загрузить библиотеку. Войди в аккаунт и повтори попытку."
      />
    );
  }

  return (
    <div className="page-stack">
      <section>
        <Typography.Title>Моя библиотека</Typography.Title>
        <Typography.Paragraph type="secondary">
          Закладки и история чтения хранятся в твоём аккаунте.
        </Typography.Paragraph>

        {data.bookmarks.data.length > 0 ? (
          <div className="manga-grid">
            {data.bookmarks.data.map((item) => (
              <Link className="manga-card" to={`/title/${item.slug}`} key={item.id}>
                <div className="cover-frame">
                  {item.cover_url ? (
                    <img src={item.cover_url} alt={item.name} loading="lazy" />
                  ) : (
                    <div className="cover-placeholder">Обложка не загружена</div>
                  )}
                </div>
                <div className="manga-card-copy">
                  <strong>{item.name}</strong>
                  <span>{item.latest_chapter ? `Глава ${item.latest_chapter}` : 'Глав пока нет'}</span>
                </div>
              </Link>
            ))}
          </div>
        ) : (
          <Empty description="Закладок пока нет." />
        )}
        {data.bookmarks.total > data.bookmarks.per_page && (
          <Pagination
            current={page}
            pageSize={data.bookmarks.per_page}
            total={data.bookmarks.total}
            showSizeChanger={false}
            onChange={setPage}
          />
        )}
      </section>

      <section>
        <Typography.Title level={2}>История чтения</Typography.Title>
        {data.history.length > 0 ? (
          data.history.map((item, index) => (
            <div className="chapter-row" key={`${item.title.id}-${index}`}>
              <span>
                <Link to={`/title/${item.title.slug}`}>{item.title.name}</Link>
                {item.chapter
                  ? ` · глава ${item.chapter.number}, страница ${item.page_number}`
                  : ''}
              </span>
              {item.chapter && (
                <Link to={`/read/${item.chapter.id}`}>Продолжить</Link>
              )}
            </div>
          ))
        ) : (
          <Empty description="История чтения пуста." />
        )}
      </section>
    </div>
  );
}
