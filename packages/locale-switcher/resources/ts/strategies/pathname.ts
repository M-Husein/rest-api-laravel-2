import type { LocaleStrategy } from '../contract';
import { changeUrlLang, getCurrentLang, localizePath, persistUserLocale, stashPublicLang } from '../url';

export const pathnameStrategy: LocaleStrategy = {
  name: 'pathname',
  getCurrent: () => getCurrentLang(),
  apply: async (lang) => {
    // Remember the choice for the admin zone, which is user-driven and has
    // no URL prefix. Guests skip the server call; the redirect never waits
    // on a failed save.
    stashPublicLang(lang);
    await persistUserLocale(lang);
    changeUrlLang(lang);
  },
  getRouterBasename: () => {
    const lang = getCurrentLang();
    return lang ? `/${lang}` : '';
  },
  localizeHref: (to, lang) => localizePath(to, lang) as typeof to,
  clear: () => {},
};
