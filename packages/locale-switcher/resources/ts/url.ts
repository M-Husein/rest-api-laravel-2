import type { To } from 'react-router';
import { featureApi } from '@programmeria/ui/feature';
import { dataProvider } from '@/providers/dataProvider';

export const localeRegex = new RegExp(`^\\/(${Object.keys(APP.locales).join('|')})(?=\\/|$)`);

const NON_LOCALIZED_PATHS = [
  '/app',
  '/api',
  '/auth',
  '/email',
  '/reset-password',
  '/up',
  '/verification',
  '/403',
];

export const isSupportedLocale = (lang: unknown): lang is string =>
  typeof lang === 'string' && Object.prototype.hasOwnProperty.call(APP.locales, lang);

export const isAdminPath = (pathname: string) =>
  pathname === '/app' || pathname.startsWith('/app/');

export const getStoredUserLocale = (): string | undefined => {
  const user = featureApi.getUser() ?? window.__APP__?.user;
  const lang = user?.lang;

  return isSupportedLocale(lang) ? lang : undefined;
};

/**
 * Last public-zone language, shared across zones on this browser.
 *
 * The public zone is URL-driven and never persisted by itself, while the
 * admin zone reads `user.lang` from the database. This stash bridges the two:
 * the pathname strategy writes it on every switch, and the user strategy
 * falls back to it when the account has no stored preference yet.
 */
const PUBLIC_LANG_KEY = 'app.publicLang';

const hasStorage = (): boolean => {
  try {
    return typeof localStorage !== 'undefined';
  } catch {
    return false;
  }
};

export const getStashedPublicLang = (): string | undefined => {
  if(!hasStorage()) return undefined;
  try {
    const lang = localStorage.getItem(PUBLIC_LANG_KEY);
    return isSupportedLocale(lang) ? lang : undefined;
  } catch {
    return undefined;
  }
};

export const stashPublicLang = (lang: string): void => {
  if(!hasStorage() || !isSupportedLocale(lang)) return;
  try {
    localStorage.setItem(PUBLIC_LANG_KEY, lang);
  } catch {
    // Ignore (e.g. private mode quota errors) — the URL is still the source of truth.
  }
};

export const clearStashedPublicLang = (): void => {
  if(!hasStorage()) return;
  try {
    localStorage.removeItem(PUBLIC_LANG_KEY);
  } catch {
    // Ignore.
  }
};

/**
 * Persist an authenticated user's language to the server so other zones
 * (and other devices) pick it up via `user.lang`.
 *
 * Never throws — callers must not block navigation on a failed save.
 *
 * @returns true when the preference was saved, false otherwise.
 */
export const persistUserLocale = async (lang: string): Promise<boolean> => {
  if(!isSupportedLocale(lang)) return false;
  if(!featureApi.getUser()) return false;

  try {
    await dataProvider(APP.api).custom?.({
      url: 'me/language',
      method: 'put',
      payload: { lang },
    });
    return true;
  } catch {
    return false;
  }
};

/**
 * Admin-zone locale: stored user preference first, then the last
 * public-zone choice on this browser (for accounts without a stored
 * preference yet), otherwise empty (= default language downstream).
 */
export const getAdminLocale = (): string | undefined =>
  getStoredUserLocale() ?? getStashedPublicLang();

export const getCurrentLang = (withAdmin: boolean = false) => {
  const currentPath = window.location.pathname;

  if (!isAdminPath(currentPath)) {
    return currentPath.match(localeRegex)?.[1] || '';
  }

  if (withAdmin) return '';

  return getAdminLocale() ?? '';
};

export const localizePathname = (pathname: string, lang: string) => {
  const stripped = pathname.replace(localeRegex, '') || '/';

  if (NON_LOCALIZED_PATHS.some((path) => stripped === path || stripped.startsWith(`${path}/`))) {
    return stripped;
  }

  if (lang === APP.defaultLang) {
    return stripped;
  }

  return stripped === '/' ? `/${lang}` : `/${lang}${stripped}`;
};

export const changeUrlLang = (lang: string, currentPath: string = window.location.pathname) => {
  const url = new URL(currentPath, window.location.origin);
  const pathname = localizePathname(url.pathname, lang);
  const search = url.search || window.location.search;
  const hash = url.hash || window.location.hash;

  window.location.replace(pathname + search + hash);
};

export const localizePath = <T extends To>(to: T, lang: string): T => {
  if (typeof to === 'string') {
    if (!to || to.startsWith('#') || /^[a-z][a-z0-9+.-]*:/i.test(to) || to.startsWith('//')) {
      return to;
    }

    const url = new URL(
      to.startsWith('?') ? window.location.pathname + to : to,
      window.location.origin
    );

    if (url.origin !== window.location.origin) {
      return to;
    }

    url.pathname = localizePathname(url.pathname, lang);

    return `${url.pathname}${url.search}${url.hash}` as T;
  }

  if (to && typeof to === 'object') {
    const pathname = typeof to.pathname === 'string'
      ? to.pathname
      : window.location.pathname;

    return { ...to, pathname: localizePathname(pathname, lang) };
  }

  return to;
};
