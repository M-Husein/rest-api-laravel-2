import { useState } from "react";
import { Button, Col, Input, Modal, Popconfirm, Row, Select, Tag } from "antd";
import { CanAccess, useDelete, useList, useNotification, type HttpError } from "@refinedev/core";
import { useForm } from "@refinedev/react-hook-form";
import { useFieldArray } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { z } from "zod";
import { DeleteOutlined, PlusOutlined } from '@ant-design/icons';
import { useTable } from "@/utils/core";
import { Table } from '@/components/table/Table';
import { Header } from '@/components/table/Header';
import { Unauthorized } from '@/components/Unauthorized';
import { Form } from '@/components/forms/Form';
import { Field } from '@/components/forms/Field';
import dayjs from 'dayjs';

type PageTranslationRow = {
  id: number;
  name: string;
  lang: string;
  text: Record<string, any> | null;
  created_at?: string;
  updated_at?: string;
};

type LanguageOption = {
  code: string;
  is_active: boolean;
};

type TextEntry = {
  key: string;
  value: string;
};

type FormValues = {
  name: string;
  lang: string;
  textEntries: TextEntry[];
};

const RESOURCE = 'admin/page-translations';

const schema = z.object({
  name: z.string()
    .trim()
    .min(1, 'Name is required')
    .max(50, 'Max 50 characters')
    .regex(/^[a-z0-9-]+$/, 'Only a-z, 0-9 and dashes'),
  lang: z.string().min(1, 'Pick a language'),
  textEntries: z.array(z.object({
    key: z.string()
      .trim()
      .min(1, 'Key?')
      .max(100, 'Max 100 characters')
      .regex(/^\S+$/, 'No spaces'),
    value: z.string().max(5000, 'Max 5000 characters'),
  })).min(1, 'Add at least one key'),
}).superRefine((val, ctx) => {
  const seen = new Set<string>();
  val.textEntries.forEach((entry, index) => {
    const key = entry.key.trim();
    if (!key) return;
    if (seen.has(key)) {
      ctx.addIssue({
        code: 'custom',
        message: 'Duplicate key',
        path: ['textEntries', index, 'key'],
      });
    }
    seen.add(key);
  });
});

const entriesOf = (text: Record<string, any> | null | undefined): TextEntry[] =>
  Object.entries(text ?? {}).map(([key, value]) => ({
    key,
    value: typeof value === 'string' ? value : JSON.stringify(value ?? ''),
  }));

type PageTranslationFormProps = {
  mode: 'create' | 'edit';
  id?: number;
  initial: FormValues;
  languages: LanguageOption[];
  onDone: () => void;
  onCancel: () => void;
};

const PageTranslationForm = ({
  mode,
  id,
  initial,
  languages,
  onDone,
  onCancel,
}: PageTranslationFormProps) => {
  const { open: openNotif } = useNotification();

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
      action: mode === 'edit' ? 'edit' : 'create',
      id,
      redirect: false,
      // successNotification: false,
      // errorNotification: (err: any) => ({
      //   type: 'error',
      //   message: err?.message || 'Failed to save page.',
      // }),
      onMutationSuccess: (res: any) => {
        openNotif?.({
          type: 'success',
          message: res?.message || (mode === 'edit' ? 'Page updated.' : 'Page created.'),
        });
        onDone();
      },
    },
  });

  const { fields, append, remove: removeEntry } = useFieldArray({
    control,
    name: 'textEntries',
  });

  const doSubmit = (values: any) => {
    const text: Record<string, string> = {};
    for (const entry of (values.textEntries ?? []) as TextEntry[]) {
      text[entry.key.trim()] = entry.value ?? '';
    }
    return onFinish({
      name: values.name.trim(),
      lang: values.lang,
      text,
    });
  };

  return (
    <Form
      disabled={formLoading}
      onSubmit={handleSubmit(doSubmit)}
      fieldsetProps={{ className: 'space-y-4' }}
    >
      <Row gutter={12}>
        <Col span={14}>
          <Field
            label="Name" // (lowercase letters, numbers, dashes — becomes the i18n namespace)
            name="name"
            control={control}
            error={errors}
            render={({ field }) => (
              <Input
                {...field}
                placeholder="e.g. contact-us"
                status={errors.name ? 'error' : ''}
                spellCheck={false}
              />
            )}
          />
        </Col>
        <Col span={10}>
          <Field
            label="Language"
            name="lang"
            control={control}
            error={errors}
            render={({ field }) => (
              <Select
                {...field}
                className="w-full"
                placeholder="Select language"
                status={errors.lang ? 'error' : ''}
                options={languages.map((l) => ({ value: l.code, label: l.code }))}
              />
            )}
          />
        </Col>
      </Row>

      <div>
        <Row gutter={8}>
          <Col span={10}>Key</Col>
          <Col span={14}>Value</Col>
        </Row>

        {fields.map((item, index) => (
          <Row key={item.id} gutter={8} className="mt-1 mb-3">
            <Col span={10}>
              <Field
                // label={index ? void 0 : 'Key'}
                name={`textEntries.${index}.key`}
                control={control}
                error={errors}
                render={({ field }) => (
                  <Input
                    {...field}
                    placeholder="key, e.g. title"
                    status={(errors as any).textEntries?.[index]?.key ? 'error' : ''}
                    spellCheck={false}
                  />
                )}
              />
            </Col>
            <Col span={12}>
              <Field
                // label={index ? void 0 : 'Value'}
                name={`textEntries.${index}.value`}
                control={control}
                error={errors}
                render={({ field }) => (
                  <Input.TextArea
                    {...field}
                    // placeholder="value"
                    autoSize={{
                      minRows: 1,
                      maxRows: 7
                    }}
                    // allowClear
                    className="q-scroll"
                    status={(errors as any).textEntries?.[index]?.value ? 'error' : ''}
                  />
                )}
              />
            </Col>
            <Col span={2}>
              <Button
                danger
                block
                icon={<DeleteOutlined />}
                onClick={() => removeEntry(index)}
                aria-label="Remove entry"
                // style={index ? void 0 : { marginTop: 25 }}
              />
            </Col>
          </Row>
        ))}
      </div>

      <Button
        ghost
        type="primary"
        onClick={() => append({ key: '', value: '' })}
        block
        icon={<PlusOutlined />}
      >
        key
      </Button>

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
            {mode === 'edit' ? 'Save' : 'Create'}
          </Button>
        </Col>
      </Row>
    </Form>
  );
};

export default function Page() {
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<PageTranslationRow | null>(null);
  const { mutate: deleteRow } = useDelete();

  const { tableProps, tableQuery } = useTable<PageTranslationRow>({
    resource: RESOURCE,
    syncWithLocation: true,
  });

  const { result: languagesResult } = useList<LanguageOption>({
    resource: 'admin/languages',
    pagination: { mode: 'off' },
  });
  const languages: LanguageOption[] =
    ((languagesResult?.data as LanguageOption[] | undefined) ?? [])
      .filter((l) => l.is_active);

  const reload = () => {
    tableQuery.refetch();
  };

  const openAdd = () => {
    setEditing(null);
    setModalOpen(true);
  };

  const openEdit = (row: PageTranslationRow) => {
    setEditing(row);
    setModalOpen(true);
  };

  const remove = (row: PageTranslationRow) => {
    deleteRow(
      { resource: RESOURCE, id: row.id },
      {
        onSuccess: () => {
          reload();
        },
      }
    );
  };

  const columns = [
    {
      title: 'Name',
      dataIndex: 'name',
      key: 'name',
      render: (v: string) => <b>{v}</b>,
    },
    {
      title: 'Lang',
      dataIndex: 'lang',
      key: 'lang',
      render: (v: string) => <Tag>{v}</Tag>,
    },
    {
      title: 'Keys',
      key: 'keys',
      render: (_x: any, row: PageTranslationRow) => Object.keys(row.text ?? {}).length,
    },
    {
      title: 'Updated at',
      dataIndex: 'updated_at',
      key: 'updated_at',
      render: (v: string) => v && dayjs(v).format('DD MMM YYYY, HH:mm'),
    },
    {
      title: 'Actions',
      key: 'actions',
      render: (_x: any, row: PageTranslationRow) => (
        <span className="inline-flex gap-1">
          <CanAccess resource="page-translations" action="edit">
            <Button size="small" onClick={() => openEdit(row)}>Edit</Button>
          </CanAccess>
          <CanAccess resource="page-translations" action="delete">
            <Popconfirm
              title={`Delete page [${row.name}] (${row.lang})? This also removes its JSON file.`}
              onConfirm={() => remove(row)}
            >
              <Button size="small" danger>Delete</Button>
            </Popconfirm>
          </CanAccess>
        </span>
      ),
    },
  ];

  return (
    <CanAccess resource="page-translations" action="list" fallback={<Unauthorized />}>
      <Table
        {...tableProps}
        rowKey="id"
        columns={columns as any}
        title={() => (
          <Header
            title="Page Translations"
            content={
              <CanAccess resource="page-translations" action="create">
                <Button type="primary" icon={<PlusOutlined />} onClick={openAdd}>
                  Add page
                </Button>
              </CanAccess>
            }
          />
        )}
      />

      <Modal
        style={{ top: 9 }}
        width={755}
        title={editing ? `Edit page [${editing.name}] (${editing.lang})` : 'Add page'}
        keyboard={false}
        mask={{
          closable: false
        }}
        open={modalOpen}
        onCancel={() => setModalOpen(false)}
        footer={null}
        // destroyOnHidden
      >
        {modalOpen && (
          <PageTranslationForm
            key={editing?.id ?? 'new'}
            mode={editing ? 'edit' : 'create'}
            id={editing?.id}
            initial={editing
              ? { name: editing.name, lang: editing.lang, textEntries: entriesOf(editing.text) }
              : { name: '', lang: '', textEntries: [{ key: 'title', value: '' }] }
            }
            languages={languages}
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
