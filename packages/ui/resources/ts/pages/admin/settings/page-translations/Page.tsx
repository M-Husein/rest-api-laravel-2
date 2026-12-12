import { useState } from "react";
import { Button, Form, Input, Modal, Popconfirm, Select, Tag } from "antd";
import { CanAccess, useCreate, useDelete, useList, useUpdate } from "@refinedev/core";
import { DeleteOutlined, PlusOutlined } from '@ant-design/icons';
import { useTable } from "@/utils/core";
import { Table } from '@/components/table/Table';
import { Header } from '@/components/table/Header';
import { Unauthorized } from '@/components/Unauthorized';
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

const RESOURCE = 'admin/page-translations';
const NAME_PATTERN = /^[a-z0-9-]+$/;

export default function Page() {
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<PageTranslationRow | null>(null);
  const [form] = Form.useForm();
  const { mutate: createRow, mutation: createMutation } = useCreate();
  const { mutate: updateRow, mutation: updateMutation } = useUpdate();
  const { mutate: deleteRow } = useDelete();
  const saving = createMutation.isPending || updateMutation.isPending;

  const { tableProps, tableQuery } = useTable<PageTranslationRow>({
    resource: RESOURCE,
    pagination: { mode: 'off' },
    syncWithLocation: false,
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

  const entriesOf = (text: Record<string, any> | null | undefined): TextEntry[] =>
    Object.entries(text ?? {}).map(([key, value]) => ({
      key,
      value: typeof value === 'string' ? value : JSON.stringify(value ?? ''),
    }));

  const openAdd = () => {
    setEditing(null);
    form.resetFields();
    form.setFieldsValue({ textEntries: [{ key: 'title', value: '' }] });
    setModalOpen(true);
  };

  const openEdit = (row: PageTranslationRow) => {
    setEditing(row);
    form.resetFields();
    form.setFieldsValue({
      name: row.name,
      lang: row.lang,
      textEntries: entriesOf(row.text),
    });
    setModalOpen(true);
  };

  const submit = async () => {
    try {
      const values = await form.validateFields();
      const text: Record<string, string> = {};
      for (const entry of (values.textEntries ?? []) as TextEntry[]) {
        const key = entry.key.trim();
        if (key) text[key] = entry.value ?? '';
      }
      const body = { name: values.name.trim(), lang: values.lang, text };
      if (editing) {
        updateRow(
          { resource: RESOURCE, id: editing.id, values: body },
          {
            onSuccess: () => {
              setModalOpen(false);
              reload();
            },
          }
        );
      } else {
        createRow(
          { resource: RESOURCE, values: body },
          {
            onSuccess: () => {
              setModalOpen(false);
              reload();
            },
          }
        );
      }
    } catch {
      // validation failed — form shows errors
    }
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
      render: (_: any, row: PageTranslationRow) => Object.keys(row.text ?? {}).length,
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
        width={640}
        title={editing ? `Edit page [${editing.name}] (${editing.lang})` : 'Add page'}
        open={modalOpen}
        onOk={submit}
        onCancel={() => setModalOpen(false)}
        confirmLoading={saving}
        destroyOnHidden
      >
        <Form form={form} layout="vertical" preserve={false}>
          <Form.Item
            label="Name (lowercase letters, numbers, dashes — becomes the i18n namespace)"
            name="name"
            rules={[
              { required: true, message: 'Name is required' },
              { max: 50, message: 'Max 50 characters' },
              { pattern: NAME_PATTERN, message: 'Only a-z, 0-9 and dashes' },
            ]}
          >
            <Input placeholder="e.g. contact-us" />
          </Form.Item>
          <Form.Item
            label="Language"
            name="lang"
            rules={[{ required: true, message: 'Pick a language' }]}
          >
            <Select
              placeholder="Select language"
              options={languages.map((l) => ({ value: l.code, label: l.code }))}
            />
          </Form.Item>
          <Form.List
            name="textEntries"
            rules={[
              {
                validator: async (_, entries: TextEntry[] | undefined) => {
                  if (!entries?.some((e) => e?.key?.trim())) {
                    return Promise.reject(new Error('Add at least one key'));
                  }
                },
              },
            ]}
          >
            {(fields, { add, remove: removeEntry }) => (
              <>
                {fields.map((field) => (
                  <div key={field.key} className="flex gap-2 items-start">
                    <Form.Item
                      {...field}
                      name={[field.name, 'key']}
                      rules={[
                        { required: true, message: 'Key?' },
                        { pattern: /^\S+$/, message: 'No spaces' },
                      ]}
                      className="flex-1"
                    >
                      <Input placeholder="key, e.g. title" />
                    </Form.Item>
                    <Form.Item
                      {...field}
                      name={[field.name, 'value']}
                      className="flex-1"
                    >
                      <Input placeholder="value" />
                    </Form.Item>
                    <Button
                      size="small"
                      danger
                      icon={<DeleteOutlined />}
                      onClick={() => removeEntry(field.name)}
                      aria-label="Remove entry"
                    />
                  </div>
                ))}
                <Form.Item>
                  <Button type="dashed" onClick={() => add({ key: '', value: '' })} block icon={<PlusOutlined />}>
                    Add key
                  </Button>
                </Form.Item>
              </>
            )}
          </Form.List>
        </Form>
      </Modal>
    </CanAccess>
  );
}
