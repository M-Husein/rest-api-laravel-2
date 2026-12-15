import { lazy, Suspense } from "react";
import { Authenticated, CanAccess } from "@refinedev/core";
import { Outlet } from "react-router";
import { View as ErrorComponent } from '@/components/views/errors/View';
import { ErrorBoundary } from "@/components/ErrorBoundary";
import { SplashScreen } from '@/components/SplashScreen';
import { CrossZoneRedirect } from '@/components/CrossZoneRedirect';
import { lazyComponent } from '@/utils/components';

const LayoutAdmin = lazy(() => import('@/components/layout/admin/default'));

const lazyApp = (component: any) => (
  <ErrorBoundary>
    <Suspense fallback={<SplashScreen />}>
      {component}
    </Suspense>
  </ErrorBoundary>
);

const LayoutAdminApp = () => (
  <Authenticated
    key="auth-admin"
    fallback={<CrossZoneRedirect to="/login" />}
  >
    <CanAccess resource="app" action="list" fallback={<ErrorComponent code={403} />}>
      {lazyApp(
        <LayoutAdmin>
          <Outlet />
        </LayoutAdmin>
      )}
    </CanAccess>
  </Authenticated>
);

export const adminRoutes: any[] = [
  {
    path: "/",
    element: <LayoutAdminApp />,
    children: [
      {
        index: true,
        element: lazyComponent(lazy(() => import('@/pages/admin/home/Page')))
      },
      {
        path: "devs",
        element: lazyComponent(lazy(() => import('@/pages/admin/devs/Page')))
      },
      {
        path: "settings",
        children: [
          {
            path: "app",
            element: lazyComponent(lazy(() => import('@/pages/admin/settings/app/Page')))
          },
          {
            path: "users",
            children: [
              {
                index: true,
                element: lazyComponent(lazy(() => import('@/pages/admin/settings/users/Page')))
              },
              {
                path: "create",
                element: lazyComponent(lazy(() => import('@/pages/admin/settings/users/create/Page')))
              },
              {
                path: ":id",
                element: lazyComponent(lazy(() => import('@/pages/admin/settings/users/edit/Page')))
              },
            ],
          },
          {
            path: "languages",
            children: [
              {
                index: true,
                element: lazyComponent(lazy(() => import('@/pages/admin/settings/languages/Page')))
              },
            ],
          },
          {
            path: "page-translations",
            children: [
              {
                index: true,
                element: lazyComponent(lazy(() => import('@/pages/admin/settings/page-translations/Page')))
              },
            ],
          },
          {
            path: "language-lines",
            children: [
              {
                index: true,
                element: lazyComponent(lazy(() => import('@/pages/admin/settings/language-lines/Page')))
              },
            ],
          },
          {
            path: "contacts",
            children: [
              {
                index: true,
                element: lazyComponent(lazy(() => import('@/pages/admin/settings/contacts/Page')))
              },
            ],
          },
        ],
      },
    ]
  },
  { path: "403", Component: <ErrorComponent code={403} /> },
  { path: "*", Component: ErrorComponent },
];
