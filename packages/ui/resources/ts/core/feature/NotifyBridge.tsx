import { useEffect } from 'react';
import type { PropsWithChildren } from 'react';
import { useNotification } from '@refinedev/core';
import { featureApi } from './registry';

/**
 * NotifyBridge — the React half of the `featureApi.notifyError` bridge.
 *
 * Why this exists:
 * - Locale strategies (`packages/locale-switcher/.../strategies/*.ts`) are plain
 *   modules invoked via `featureApi.changeLocale()` -> `strategy.apply()`. They run
 *   outside React render, so they cannot call hooks (`useNotification()`,
 *   `App.useApp()`), and antd v6 static `message.error()` no longer consumes the
 *   `AntdApp` context (warnings + theme/locale/z-index drift).
 * - This component IS inside React (mounted under `<AppTheme>` -> `<AntdApp>` and
 *   inside `<Refine>`, so both contexts exist). It captures Refine's `open()`
 *   — which is already wired to `App.useApp().notification` via
 *   `useNotificationProvider` (bottomLeft placement, custom z-index) — and
 *   registers it once on `featureApi`. Non-React code then just calls
 *   `featureApi.notifyError(msg)`.
 *
 * Placement constraint: must stay INSIDE `<Refine>` (needs Refine's notification
 * context) and INSIDE `<AntdApp>` (needs antd's notification context). See
 * `RefineProvider.tsx` for the mount point.
 */
export const NotifyBridge = ({ children }: PropsWithChildren) => {
  const { open } = useNotification();

  useEffect(() => {
    featureApi.registerNotifyError((msg: string) =>
      open?.({ type: 'error', message: msg }),
    );
  }, [open]);

  return <>{children}</>;
};
