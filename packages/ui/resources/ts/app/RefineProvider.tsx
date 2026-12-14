import { useMemo } from 'react';
import { Refine } from '@refinedev/core';
import type { I18nProvider } from '@refinedev/core';
import type { AccessControlProvider } from '@refinedev/core';
import routerBindings, { DocumentTitleHandler } from '@refinedev/react-router';
import { Outlet } from 'react-router';
import { useTranslation } from 'react-i18next';
import { dataProvider } from '@/providers/dataProvider';
import { authProvider } from '@/providers/authProvider';
import { AppTheme } from '@/contexts/app/Context';
import { SplashScreen } from '@/components/SplashScreen';
import { useNotificationProvider } from '@/providers/notificationProvider';
import { RESOURCES } from '@/routes/resources';
import { featureApi, NotifyBridge } from '@/core/feature';
import { useAppLocale } from '@/core/locale';

const customTitleHandler = () => document.title || APP.name;

const handleRetry = (failureCount: number, error: any) => {
  if (error?.response) {
    const status = error?.response?.status ?? error?.statusCode;

    if (status === 401) return false;

    if (status >= 500 && status <= 599) {
      return failureCount <= 2;
    }

    return false;
  }

  return failureCount <= 2;
};

export const RefineProvider = (props: {
  accessControlProvider?: AccessControlProvider;
}) => {
  const { t, i18n } = useTranslation();

  const i18nProvider = useMemo<I18nProvider>(
    () => ({
      changeLocale: async (lang: string) => {
        await featureApi.changeLocale(lang);
      },
      getLocale: () => i18n.language,
      translate: (key, params) => t(key, params) as string,
    }),
    [t, i18n]
  );

  const { antdLocale, ready } = useAppLocale();

  if (!ready) {
    return <SplashScreen />;
  }

  return (
    <AppTheme locale={antdLocale}>
      <Refine
        dataProvider={dataProvider(APP.api)}
        i18nProvider={i18nProvider}
        notificationProvider={useNotificationProvider}
        routerProvider={routerBindings}
        authProvider={authProvider}
        accessControlProvider={props.accessControlProvider}
        resources={RESOURCES}
        options={{
          disableTelemetry: true,
          syncWithLocation: false,
          redirect: {
            afterCreate: false,
            afterEdit: false,
          },
          reactQuery: {
            clientConfig: {
              defaultOptions: {
                queries: {
                  staleTime: 3e4,
                  retry: handleRetry,
                  retryDelay: (attemptIndex) => Math.min(1e3 * 2 ** attemptIndex, 3e4),
                },
              },
            },
          },
        }}
      >
        {/*
          NotifyBridge must stay INSIDE <Refine> (needs Refine's notification context
          for `useNotification()`) and INSIDE <AppTheme>/<AntdApp> (needs antd's
          notification context via `useNotificationProvider`). It registers the real
          error opener on `featureApi` once, so plain modules like locale strategies
          can call `featureApi.notifyError(msg)` instead of deprecated antd statics.
        */}
        <NotifyBridge>
          <Outlet />

          <DocumentTitleHandler handler={customTitleHandler} />
        </NotifyBridge>
      </Refine>
    </AppTheme>
  );
};
