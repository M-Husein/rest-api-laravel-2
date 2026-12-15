import { useState } from 'react';
import type { TableColumnsType } from 'antd';
import { useCustomMutation, useDelete, useInvalidate, useOne, type HttpError } from "@refinedev/core";
import { useTable, getDefaultSortOrder } from "@/utils/core";
import { useSearchParams, Link } from "react-router";
import { Button, Modal, Popconfirm, Tag } from 'antd';
import dayjs from 'dayjs';
import { Table } from '@/components/table/Table';
import { Header } from '@/components/table/Header';
import { sorting } from '@/components/table/utils';
import { ButtonReload } from '@/components/ButtonReload';

type LoggedUser = {
  id: number;
  name: string;
  email: string;
  last_login_at: string | null;
  last_ip: string | null;
  login_count: number;
  active_tokens_count: number;
  active_sessions_count: number;
  is_online: boolean;
};

export const UserLogged = () => {
  const invalidate = useInvalidate();
  const { mutate: mutateDelete } = useDelete();
  const { mutate: mutateRevoke, mutation: mutationRevoke } = useCustomMutation();
  const [searchParams, setSearchParams] = useSearchParams();
  const q = searchParams.get("q") ?? "";
  const [detailUser, setDetailUser] = useState<LoggedUser | null>(null);

  const {
    tableProps,
    sorters,
    tableQuery: {
      isLoading,
      isRefetching,
      refetch
    },
  } = useTable<LoggedUser, HttpError>({
    syncWithLocation: true,
    resource: "logged-users",
    meta: { q },
  });

  const { result: detailResult, query: detailQuery } = useOne<any, HttpError>({
    queryOptions: { enabled: !!detailUser?.id },
    resource: "logged-users",
    id: detailUser?.id,
  });

  const detail = (detailResult as any)?.data;
  const loadingDetail = detailQuery.isLoading || detailQuery.isFetching || detailQuery.isRefetching;
  const processing = mutationRevoke.isPending;

  const refreshAll = () => {
    refetch();
    if (detailUser) detailQuery.refetch();
    invalidate({ resource: 'logged-users', invalidates: ['list', 'detail'] });
  };

  /** Kickout total: revoke ALL tokens + delete ALL sessions of a user. */
  const revokeAll = (row: LoggedUser) => {
    mutateRevoke(
      {
        url: 'logged-users/revoke',
        method: 'post',
        values: { user_id: row.id },
        successNotification: (res: any) => ({
          type: 'success',
          message: res?.message || `${row.name} has been logged out from all devices.`,
        }),
        errorNotification: (err: any) => ({
          type: 'error',
          message: err?.message || 'Failed to revoke user.',
        }),
      },
      {
        onSuccess: () => {
          refreshAll();
          setDetailUser(null);
        },
      }
    );
  };

  /** Revoke 1 mobile/API token (kick 1 device). */
  const revokeToken = (userId: number, tokenId: number) => {
    mutateDelete(
      {
        resource: `logged-users/${userId}/tokens`,
        id: tokenId,
        successNotification: () => ({
          type: 'success',
          message: 'Device token revoked.',
        }),
        errorNotification: (err: any) => ({
          type: 'error',
          message: err?.message || 'Failed to revoke token.',
        }),
      },
      { onSuccess: refreshAll }
    );
  };

  /** Kick 1 SPA/web session. */
  const kickSession = (userId: number, sessionId: string) => {
    mutateDelete(
      {
        resource: `logged-users/${userId}/sessions`,
        id: sessionId,
        successNotification: () => ({
          type: 'success',
          message: 'Web session kicked.',
        }),
        errorNotification: (err: any) => ({
          type: 'error',
          message: err?.message || 'Failed to kick session.',
        }),
      },
      { onSuccess: refreshAll }
    );
  };

  const parseColumn = (title: string, key: string, width: number, sort: number) => ({
    title,
    key,
    dataIndex: key,
    width,
    sorter: {
      compare: sorting(key),
      multiple: sort
    },
    sortOrder: getDefaultSortOrder(key, sorters),
    filteredValue: null,
  });

  const columns: TableColumnsType<LoggedUser> = [
    {
      ...parseColumn('ID', 'id', 75, 1),
      render: (val: any) => <Link to={"/settings/users/" + val}>{val}</Link>,
    },
    {
      ...parseColumn('Name', 'name', 200, 2),
      render: (val: any, row: any) => <Link to={"/settings/users/" + row.id}>{val}</Link>,
    },
    {
      title: 'Email',
      dataIndex: 'email',
      key: 'email',
      width: 200,
      filteredValue: null,
      render: (val: any) => val && <a href={"mailto:" + val}>{val}</a>,
    },
    {
      title: 'Last login',
      dataIndex: 'last_login_at',
      key: 'last_login_at',
      width: 160,
      filteredValue: null,
      render: (val: any) => val && dayjs(val).format('DD MMM YYYY, HH:mm'),
    },
    {
      title: 'Last IP',
      dataIndex: 'last_ip',
      key: 'last_ip',
      width: 130,
      filteredValue: null,
    },
    {
      title: 'Tokens',
      dataIndex: 'active_tokens_count',
      key: 'active_tokens_count',
      width: 80,
      align: 'center',
      filteredValue: null,
    },
    {
      title: 'Sessions',
      dataIndex: 'active_sessions_count',
      key: 'active_sessions_count',
      width: 90,
      align: 'center',
      filteredValue: null,
    },
    {
      title: 'Status',
      dataIndex: 'is_online',
      key: 'is_online',
      width: 90,
      align: 'center',
      filteredValue: null,
      render: (val: any) => val
        ? <Tag color="green">Online</Tag>
        : <Tag>Offline</Tag>,
    },
    {
      title: '',
      dataIndex: 'x',
      key: 'x',
      width: 90,
      align: 'center',
      filteredValue: null,
      render: (_val: any, row: LoggedUser) => (
        <>
          <Button
            title="Show detail"
            size="small"
            icon={<b>👁️</b>}
            onClick={() => setDetailUser(row)}
          />
          {' '}
          <Popconfirm
            title="Kick out this user from all devices?"
            description="All SPA sessions and mobile tokens will be revoked. Login history is kept for audit."
            okText="Kick out"
            okButtonProps={{ danger: true }}
            onConfirm={() => revokeAll(row)}
          >
            <Button
              danger
              title="Kick out from all devices"
              size="small"
              icon={<b>❌</b>}
              disabled={processing || (!row.active_tokens_count && !row.active_sessions_count)}
            />
          </Popconfirm>
        </>
      ),
    },
  ];

  const renderTitle = () => (
    <Header
      title="User logged"
      content={
        <ButtonReload
          loading={!isLoading && isRefetching}
          onClick={() => refetch()}
        />
      }
      defaultValue={q}
      onSearch={(val: any) => {
        setSearchParams((prev) => {
          const next = new URLSearchParams(prev);
          const keyword = val.trim();
          if (keyword) {
            next.set("q", keyword);
          } else {
            next.delete("q");
          }
          next.set("currentPage", "1");
          return next;
        }, { replace: true });
      }}
    />
  );

  return (
    <>
      <Table
        {...tableProps}
        loading={tableProps.loading}
        className="antTable max-md_antTable-xs"
        scroll={{ x: 'max-content' }}
        columns={columns}
        title={renderTitle}
      />

      <Modal
        style={{ top: 9 }}
        keyboard={false}
        mask={{
          closable: false
        }}
        title={
          <>
            Detail: {detailUser?.name && <Link to={"/settings/users/" + detailUser.id}>{detailUser?.name}</Link>}
          </>
        }
        width={{
          xs: '100%',
          md: '65%',
        }}
        footer={(_, { CancelBtn }) => (
          <>
            <CancelBtn />
            {detailUser && (
              <Popconfirm
                title="Kick out this user from all devices?"
                description="All SPA sessions and mobile tokens will be revoked. Login history is kept for audit."
                okText="Kick out all"
                okButtonProps={{ danger: true, loading: processing }}
                onConfirm={() => revokeAll(detailUser)}
              >
                <Button danger type="primary" loading={processing}>
                  Kick out all
                </Button>
              </Popconfirm>
            )}
          </>
        )}
        open={!!detailUser}
        onCancel={() => setDetailUser(null)}
      >
        {detailUser && (
          <>
            <h4>Mobile / API tokens ({detail?.tokens?.length ?? 0})</h4>
            <Table
              size="small"
              rowKey="id"
              pagination={false}
              loading={loadingDetail}
              dataSource={detail?.tokens ?? []}
              scroll={{ x: 600 }}
              columns={[
                { title: 'Device', dataIndex: 'name', key: 'name', width: 180 },
                {
                  title: 'Last used',
                  dataIndex: 'last_used_at',
                  key: 'last_used_at',
                  width: 160,
                  render: (val: any) => val && dayjs(val).format('DD MMM YYYY, HH:mm'),
                },
                {
                  title: 'Expires',
                  dataIndex: 'expires_at',
                  key: 'expires_at',
                  width: 160,
                  render: (val: any) => val ? dayjs(val).format('DD MMM YYYY, HH:mm') : 'Never',
                },
                {
                  title: '',
                  dataIndex: 'x',
                  key: 'x',
                  align: 'center',
                  width: 60,
                  render: (_v: any, row: any) => (
                    <Popconfirm
                      title="Revoke this device token?"
                      description={`Token "${row.name}" will stop working immediately.`}
                      okText="Revoke"
                      okButtonProps={{ danger: true }}
                      onConfirm={() => detailUser && revokeToken(detailUser.id, row.id)}
                    >
                      <Button
                        danger
                        size="small"
                        icon={<b>❌</b>}
                        title="Revoke this token"
                      />
                    </Popconfirm>
                  ),
                },
              ]}
            />

            <h4 className="mt-4">Web sessions ({detail?.sessions?.length ?? 0})</h4>
            <Table
              size="small"
              rowKey="id"
              pagination={false}
              loading={loadingDetail}
              dataSource={detail?.sessions ?? []}
              scroll={{ x: 700 }}
              columns={[
                { title: 'IP', dataIndex: 'ip_address', key: 'ip_address', width: 130 },
                { title: 'User agent', dataIndex: 'user_agent', key: 'user_agent', width: 260 },
                { title: 'Last active', dataIndex: 'last_active', key: 'last_active', width: 130 },
                {
                  title: '',
                  dataIndex: 'x',
                  key: 'x',
                  align: 'center',
                  width: 60,
                  render: (_v: any, row: any) => (
                    <Popconfirm
                      title="Kick this web session?"
                      description="This browser will be logged out immediately."
                      okText="Kick"
                      okButtonProps={{ danger: true }}
                      onConfirm={() => detailUser && kickSession(detailUser.id, row.id)}
                    >
                      <Button
                        danger
                        size="small"
                        icon={<b>❌</b>}
                        title="Kick this session"
                        disabled={row.is_current}
                      />
                    </Popconfirm>
                  ),
                },
              ]}
            />

            <h4 className="mt-4">Login history — audit only, kept ({detail?.history?.length ?? 0} recent)</h4>
            <Table
              size="small"
              rowKey="id"
              pagination={false}
              loading={loadingDetail}
              dataSource={detail?.history ?? []}
              scroll={{ x: 600 }}
              columns={[
                { title: 'ID', dataIndex: 'id', key: 'id', width: 70 },
                { title: 'IP', dataIndex: 'ip_address', key: 'ip_address', width: 130 },
                {
                  title: 'At',
                  dataIndex: 'created_at',
                  key: 'created_at',
                  width: 170,
                  render: (val: any) => val && dayjs(val).format('DD MMM YYYY, HH:mm:ss'),
                },
              ]}
            />
          </>
        )}
      </Modal>
    </>
  );
}
