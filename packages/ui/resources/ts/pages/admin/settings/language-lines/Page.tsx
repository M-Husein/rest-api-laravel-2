import { useState } from "react";
import { Button, Col, Input, Modal, Row, Select, Tag } from "antd";
import { CanAccess, type HttpError } from "@refinedev/core";
import { useForm } from "@refinedev/react-hook-form";
import { useNotification } from "@refinedev/core";
import { zodResolver } from "@hookform/resolvers/zod";
import { z } from "zod";
import { useTable } from "@/utils/core";
import { useSearchParams } from "react-router";
import { Table } from '@/components/table/Table';
import { Header } from '@/components/table/Header';
import { Unauthorized } from '@/components/Unauthorized';
import { Form } from '@/components/forms/Form';
import { Field } from '@/components/forms/Field';
import dayjs from 'dayjs';

type LanguageLineRow = {
  id: number;
  group: string;
  key: string;
  text: Record<string, string> | null;
  is_system?: boolean;
  updated_at?: string;
};

type FormValues = {
  text: Record<string, string>;
};

const RESOURCE = 'admin/language-lines';

const schema = z.object({
  text: z.record(z.string(), z.string().max(5000, 'Max 5000 characters')),
});

type LineFormProps = {
  row: LanguageLineRow;
  onDone: () => void;
  onCancel: () => void;
};

const LineForm = ({ row, onDone, onCancel }: LineFormProps) => {
  const { open: openNotif } = useNotification();

  // Inputs follow the row's existing locales exactly: the API requires the
  // submitted locale set to match (no locales added or removed).
  const locales = Object.keys(row.text ?? {});
  const fileBacked = row.group === 'common' || row.group === 'system';

  const initial: FormValues = {
    text: Object.fromEntries(
      locales.map((code) => [code, String(row.text?.[code] ?? '')])
    ),
  };

  const {
    control,
    handleSubmit,
    formState: { errors },
    refineCore: { onFinish, formLoading },
  } = useForm<any, HttpError>({
    resolver: zodResolver(schema) as any,
    defaultValues: initial,
    refineCoreProps: {
      resource: RESOURCE,
      action: 'edit',
      id: row.id,
      redirect: false,
      successNotification: false,
      errorNotification: (err: any) => ({
        type: 'error',
        message: err?.message || 'Failed to save translation.',
      }),
      onMutationSuccess: (res: any) => {
        openNotif?.({
          type: 'success',
          message: res?.message || 'Translation updated.',
        });
        onDone();
      },
    },
  });

  const doSubmit = (values: any) => {
    const text: Record<string, string> = {};
    for (const [locale, value] of Object.entries((values.text ?? {}) as Record<string, unknown>)) {
      text[locale] = String(value ?? '');
    }
    return onFinish({ text });
  };

  return (
    <Form
      disabled={formLoading}
      onSubmit={handleSubmit(doSubmit)}
      fieldsetProps={{ className: 'space-y-4' }}
    >
      <Row gutter={12}>
        <Col span={12}>
          <div className="mb-1">Group</div>
          <Tag>{row.group}</Tag>
        </Col>
        <Col span={12}>
          <div className="mb-1">Key</div>
          <b>{row.key}</b>
        </Col>
      </Row>

      {!fileBacked && (
        <div className="text-sm text-gray-500">
          Group [{row.group}] is stored in the database only — no source file is touched.
        </div>
      )}

      <Row gutter={12}>
        {locales.map((code) => (
          <Col span={12} key={code}>
            <Field
              label={`Text [${code}]`}
              name={`text.${code}`}
              control={control}
              error={errors}
              render={({ field }) => (
                <Input
                  {...field}
                  placeholder={`Translation in ${code}`}
                  status={(errors as any).text?.[code] ? 'error' : ''}
                  spellCheck={false}
                />
              )}
            />
          </Col>
        ))}
      </Row>

      <Row justify="end" gutter={8}>
        <Col>
          <Button onClick={onCancel}>
            Cancel
          </Button>
        </Col>
        <Col>
          <Button
            type="primary"
            htmlType="submit"
            loading={formLoading}
          >
            Save
          </Button>
        </Col>
      </Row>
    </Form>
  );
};

export default function Page() {
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<LanguageLineRow | null>(null);
  const [searchParams, setSearchParams] = useSearchParams();
  const q = searchParams.get("q") ?? "";

  const {
    tableProps,
    tableQuery,
  } = useTable<LanguageLineRow>({
    syncWithLocation: true,
    resource: RESOURCE,
    meta: { q },
  });

  const reload = () => {
    tableQuery.refetch();
  };

  const openEdit = (row: LanguageLineRow) => {
    setEditing(row);
    setModalOpen(true);
  };

  const columns = [
    {
      title: 'Group',
      dataIndex: 'group',
      key: 'group',
      render: (v: string) => <Tag>{v}</Tag>,
    },
    {
      title: 'Key',
      dataIndex: 'key',
      key: 'key',
    },
    {
      title: 'Locales',
      key: 'locales',
      render: (_x: any, row: LanguageLineRow) => (
        <div className="inline-flex gap-1">
          {Object.keys(row.text ?? {}).map((code) => (
            <Tag key={code}>{code}</Tag>
          ))}
        </div>
      ),
    },
    {
      title: 'Preview (en)',
      key: 'preview',
      // ellipsis: true,
      render: (_x: any, row: LanguageLineRow) => {
        const v = row.text?.en ?? Object.values(row.text ?? {})[0] ?? '';
        return <div className="text-gray-500">{String(v).slice(0, 60)}</div>;
      },
    },
    {
      title: 'Updated at',
      dataIndex: 'updated_at',
      key: 'updated_at',
      render: (v: string) => v && dayjs(v).format('DD MMM YYYY, HH:mm'),
    },
    {
      title: '',
      key: 'x',
      render: (_x: any, row: LanguageLineRow) => (
        <CanAccess resource="language-lines" action="edit">
          <Button
            size="small"
            onClick={() => openEdit(row)}
          >
            Edit
          </Button>
        </CanAccess>
      ),
    },
  ];

  return (
    <CanAccess resource="language-lines" action="list" fallback={<Unauthorized />}>
      <Table
        {...tableProps}
        rowKey="id"
        columns={columns as any}
        title={() => (
          <Header
            title="Language Lines"
            content={null}
            defaultValue={q}
            onSearch={(val: any) => {
              setSearchParams((prev) => {
                const newParams = new URLSearchParams(prev);
                const keyword = val.trim();
                if (keyword) {
                  newParams.set("q", keyword);
                } else {
                  newParams.delete("q");
                }

                newParams.set("currentPage", "1");

                return newParams;
              }, { replace: true });
            }}
          />
        )}
      />

      <Modal
        style={{ top: 9 }}
        width={640}
        title={editing ? `Edit [${editing.group}] ${editing.key}` : 'Edit translation'}
        open={modalOpen}
        onCancel={() => setModalOpen(false)}
        footer={null}
        destroyOnHidden
      >
        {modalOpen && editing && (
          <LineForm
            key={editing.id}
            row={editing}
            onDone={() => {
              setModalOpen(false);
              reload();
            }}
            onCancel={() => setModalOpen(false)}
          />
        )}
      </Modal>
    </CanAccess>
  );
}
