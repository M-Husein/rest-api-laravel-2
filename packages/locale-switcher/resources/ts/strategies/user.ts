import type { LocaleStrategy } from '../contract';
import { featureApi } from '@programmeria/ui/feature';
import { privateApi } from '@/providers/dataProvider';
import { clearStashedPublicLang, getAdminLocale, stashPublicLang } from '../url';

const currentUserLocale = () => getAdminLocale();

const saveToServer = (locale: string) =>
  privateApi.put('me/language', { json: { lang: locale } }).json();

export const userStrategy: LocaleStrategy = {
  name: 'user',
  getCurrent: () => currentUserLocale(),
  apply: async (locale, ctx) => {
    const previous = currentUserLocale() ?? null;

    featureApi.updateUser({ lang: locale });
    stashPublicLang(locale);
    document.documentElement.lang = locale;

    try {
      await ctx.i18n.changeLanguage(locale);
      await ctx.loadLocale(locale);
      await saveToServer(locale);
    } catch {
      featureApi.updateUser({ lang: previous });

      const fixLang = previous || APP.defaultLang;
      document.documentElement.lang = fixLang;
      /**
       * Failure notice via the `featureApi.notifyError` bridge (NOT antd `message.error`).
       *
       * Why: this strategy is a plain module run through `featureApi.changeLocale()` —
       * outside React render — so hooks (`useNotification()`, `App.useApp()`) cannot be
       * called here, and antd v6 static `message.error()` no longer consumes the
       * `AntdApp` context (console warnings + theme/locale/z-index drift). The real
       * opener is registered once by `NotifyBridge` (mounted inside `<Refine>` +
       * `<AntdApp>` in `RefineProvider.tsx`) and wired to the Refine notification
       * provider; until then it is a safe no-op. Rollback above still runs first,
       * so the UI locale is already restored when this toast appears.
       */
      featureApi.notifyError(featureApi.translate('error.unspecific'));
      await ctx.i18n.changeLanguage(fixLang);
      await ctx.loadLocale(fixLang);
    }
  },
  getRouterBasename: () => '',
  localizeHref: (to) => to,
  clear: () => clearStashedPublicLang(),
};
