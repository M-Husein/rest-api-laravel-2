import { useState } from "react";
import { useDocumentTitle } from "@/hooks/useDocumentTitle";
import { useCan } from "@refinedev/core";
import { Breadcrumb, Card, Tabs, Grid } from 'antd';
import { Info } from '@/components/Info';
import { ClearCache } from "@/components/ClearCache";
import { UserLogged } from './parts/UserLogged';
import { Unauthorized } from '@/components/Unauthorized';

const Content = () => {
  const breakpoint = Grid.useBreakpoint();
  const isSmallDevice = !breakpoint.lg; // typeof breakpoint.lg === "undefined" ? false : !breakpoint.lg;
  const [tabActive, setTabActive] = useState("0");

  return (
    <>
      <Breadcrumb
        className="mb-2"
        items={[
          { title: "Settings" },
          { title: "App" }
        ]}
      />

      <Card
        title="Settings App"
        className="shadow"
        styles={{ body: { padding: 0 } }}
      >
        <Tabs
          tabPlacement={isSmallDevice ? "top" : "start"}
          tabBarStyle={
            isSmallDevice ? {
              paddingLeft: 16,
              marginBottom: 0
            } : {
              padding: '1rem 0',
              minWidth: 200
            }
          }
          className="tab-full"
          activeKey={tabActive}
          onChange={setTabActive}
          items={[
            {
              key: "0",
              label: <><b className="mr-4">ℹ️</b>Information</>,
              className: "h-full",
              children: (
                <Info className="h-full">
                  <h2>Information</h2>
                </Info>
              )
            },
            {
              key: "1",
              label: <><b className="mr-4">👥</b>User logged</>,
              children: (
                <div className="py-4 md_pr-4">
                  <UserLogged />
                </div>
              )
            },
            {
              key: "2",
              label: <><b className="mr-4">🛠️</b>Maintenance</>,
              className: "!p-0",
              children: (
                <div className="p-4">
                  <ClearCache />

                  <h3 className="mt-4">DB (Dev)</h3>
                  <ol>
                    <li>Backup</li>
                    <li>Export / Download</li>
                  </ol>
                </div>
              ),
            },
          ]}
        />
      </Card>
    </>
  );
}

export default function Page() {
  const TITLE_PAGE = "Settings App";

  useDocumentTitle(TITLE_PAGE);

  const { data: accessControl } = useCan({
    resource: "app",
    action: "list",
  });

  if(!accessControl){
    return null;
  }

  return accessControl.can ? <Content /> : <Unauthorized />;
}
