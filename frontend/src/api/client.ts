/**
 * Назначение: Общий Axios-клиент для Laravel API, запрос CSRF-cookie и TypeScript-типы/функции чтения каталога и главы. Вызывается страницами и AuthProvider.
 * Компонент/модуль работает в браузере; сетевые запросы и побочные эффекты отмечены рядом с соответствующим кодом.
 */
import axios, { type AxiosError, type InternalAxiosRequestConfig } from 'axios';

/** Общая конфигурация Axios; upload-вызовы явно переопределяют timeout и задают прогресс. */
// Все API-запросы используют один экземпляр Axios, чтобы настройки credentials, XSRF и interceptor не расходились.
export const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL ?? '/api',
  headers: { Accept: 'application/json' },
  timeout: 30_000,
  withCredentials: true,
  withXSRFToken: true,
});

/** Запрашивает у Laravel Sanctum CSRF-cookie перед операциями, меняющими состояние сессии или данные. */
export async function csrf() {
  await axios.get('/sanctum/csrf-cookie', { withCredentials: true, withXSRFToken: true });
}

type RetryableRequestConfig = InternalAxiosRequestConfig & {
  _mangaCsrfRetry?: boolean;
};

/** Не считаем неудачный вход/первичную проверку сессии поводом показывать уведомление об истечении сессии. */
function isSessionBootstrapRequest(url: string): boolean {
  const path = url.split('?')[0];
  return ['/auth/login', '/auth/register', '/auth/me'].some((suffix) => path.endsWith(suffix));
}

/**
 * Если Laravel вернул 419, обновляем XSRF-cookie и повторяем запрос ровно один раз.
 * Ответ 401 от защищённого API отправляет событие в AuthProvider/AppShell для сброса локального состояния сессии.
 */
api.interceptors.response.use(
  (response) => response,
  async (error: AxiosError) => {
    const config = error.config as RetryableRequestConfig | undefined;
    const status = error.response?.status;
    const requestUrl = config?.url ?? '';

    if (status === 419 && config && !config._mangaCsrfRetry) {
      config._mangaCsrfRetry = true;
      try {
        await csrf();
      } catch {
        // Возвращаем исходный 419, если обновить cookie не удалось; бесконечного цикла повторов нет.
        return Promise.reject(error);
      }
      // Ошибку повторного запроса не маскируем исходным 419: она проходит обычную обработку интерсептора.
      return api.request(config);
    }

    if (status === 401 && config && !isSessionBootstrapRequest(requestUrl) && typeof window !== 'undefined') {
      window.dispatchEvent(new Event('mangalib:session-expired'));
    }

    return Promise.reject(error);
  },
);

/** Тип стандартного ответа Laravel paginator: данные страницы и ссылки/счётчики навигации. */
export type Paginated<T> = {
  current_page: number;
  data: T[];
  first_page_url: string | null;
  from: number | null;
  last_page: number;
  last_page_url: string | null;
  links: Array<{ url: string | null; label: string; page: number | null; active: boolean }>;
  next_page_url: string | null;
  path: string;
  per_page: number;
  prev_page_url: string | null;
  to: number | null;
  total: number;
};
/** Допустимые значения типа произведения, которые сервер хранит в content_type. */
export type MangaContentType = 'manga' | 'manhwa' | 'manhua' | 'comic' | 'webtoon' | 'novel';
/** Допустимые возрастные метки из поля age_rating. */
export type MangaAgeRating = 'all' | '12+' | '16+' | '18+';
/** Поля тайтла, которые публичный API возвращает в каталоге. */
export type MangaTitle = {
  id: number; slug: string; name: string; description: string | null; cover_url: string | null;
  original_name: string | null; alternative_names: string[]; author: string | null; artist: string | null;
  release_year: number | null; content_type: MangaContentType; age_rating: MangaAgeRating; is_colored: boolean;
  status: 'ongoing' | 'completed' | 'hiatus' | 'cancelled'; genres: string[];
  latest_chapter: string | null; view_count?: number; updated_at: string;
};
/** Краткая информация о главе, используемая в карточке и списках глав. */
export type Chapter = { id: number; number: string; name: string | null; published_at: string | null; pages_count?: number };
/** Расширенный ответ карточки тайтла со списком опубликованных глав. */
export type TitleDetails = Omit<MangaTitle, 'latest_chapter' | 'updated_at'> & { latest_chapter: string | null; updated_at: string; chapters: Chapter[] };
/** Элемент справочника жанров. */
export type Genre = { id: number; name: string; slug: string; titles_count?: number };
/** Загружает публичный справочник жанров; возвращает массив без внешней обёртки data. */
export async function getGenres() {
  const response = await api.get<{ data: Genre[] }>('/genres'); return response.data.data;
}
/** Загружает страницу каталога с фильтрами; Laravel возвращает paginator. */
export async function getTitles(params: Record<string, string | number | undefined> = {}) {
  const response = await api.get<Paginated<MangaTitle>>('/titles', { params }); return response.data;
}
/** Загружает подробности тайтла по URL-slug. */
export async function getTitle(slug: string) {
  const response = await api.get<{ data: TitleDetails }>(`/titles/${encodeURIComponent(slug)}`); return response.data.data;
}
/** Форма ответа API читалки: сама глава, тайтл, страницы и соседние главы. */
export type ReaderData = {
  chapter: { id: number; number: string; name: string | null }; title: { id: number; slug: string; name: string };
  pages: { id: number; number: number; url: string }[];
  previous_chapter_id: number | null; next_chapter_id: number | null; resume_page_number?: number;
};
/** Загружает содержимое главы по её числовому id или строковому route-параметру. */
export async function getReader(chapterId: string | number) {
  const response = await api.get<{ data: ReaderData }>(`/chapters/${chapterId}`); return response.data.data;
}
