import { useState } from "react";
import { Button, Col, Input, InputNumber, Modal, Popconfirm, Row, Select, Tag } from "antd";
import { CanAccess, useDelete, type HttpError } from "@refinedev/core";
import { useForm } from "@refinedev/react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { z } from "zod";
import { PlusOutlined } from '@ant-design/icons';
import { useTable } from "@/utils/core";
import { Table } from '@/components/table/Table';
import { Header } from '@/components/table/Header';
import { Unauthorized } from '@/components/Unauthorized';
import { Form } from '@/components/forms/Form';
import { Field } from '@/components/forms/Field';
import dayjs from 'dayjs';

type ContactRow = {
  id: number;
  label: string;
  value: string;
  type: 'email' | 'phone' | 'link' | 'social' | null;
  icon: string | null;
  sort: number;
  created_at?: string;
  updated_at?: string;
};

type FormValues = {
  label: string;
  value: string;
  type?: 'email' | 'phone' | 'link' | 'social' | null;
  icon?: string | null;
  sort: number;
};

const RESOURCE = 'admin/contacts';

const TYPE_OPTIONS = [
  { value: 'email', label: 'email' },
  { value: 'phone', label: 'phone' },
  { value: 'link', label: 'link' },
  { value: 'social', label: 'social' },
] as const;

const isHttpUrl = (v: string): boolean => {
  if (!/^https?:\/\//i.test(v)) return false;
  try {
    const u = new URL(v);
    return u.protocol === 'http:' || u.protocol === 'https:';
  } catch {
    return false;
  }
};

const isPhone = (v: string): boolean => {
  if (!/^[+]?[0-9][0-9\s\-().]{5,30}$/.test(v)) return false;
  const digits = v.replace(/\D/g, '');
  return digits.length >= 7 && digits.length <= 15;
};

const isSocial = (v: string): boolean => {
  if (isHttpUrl(v)) return true;
  return /^@?[A-Za-z0-9._-]{2,50}$/.test(v);
};

const isIcon = (v: string): boolean => {
  if (v.includes('://')) return isHttpUrl(v);
  return /^[A-Za-z0-9_\-./]+$/.test(v);
};

const schema = z.object({
  label: z.string()
    .trim()
    .min(1, 'Label is required')
    .max(255, 'Max 255 characters'),
  value: z.string()
    .trim()
    .min(1, 'Value is required')
    .max(2000, 'Max 2000 characters'),
  type: z.enum(['email', 'phone', 'link', 'social']).nullish(),
  icon: z.string()
    .trim()
    .max(2048, 'Max 2048 characters')
    .nullish(),
  sort: z.coerce.number()
    .int('Must be an integer')
    .min(0, 'Min 0')
    .max(999999, 'Max 999999')
    .default(0),
}).superRefine((val, ctx) => {
  const type = val.type ?? null;
  const value = (val.value ?? '').trim();

  if (type && value) {
    let msg: string | null = null;
    if (type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
      msg = 'Must be a valid email address';
    } else if (type === 'phone' && !isPhone(value)) {
      msg = 'Must be a valid phone (7-15 digits)';
    } else if (type === 'link' && !isHttpUrl(value)) {
      msg = 'Must be a valid http(s) URL';
    } else if (type === 'social' && !isSocial(value)) {
      msg = 'Must be a valid http(s) URL or @handle';
    }
    if (msg) {
      ctx.addIssue({ code: 'custom', message: msg, path: ['value'] });
    }
  }

  const icon = (val.icon ?? '').trim();
  if (icon && !isIcon(icon)) {
    ctx.addIssue({
      code: 'custom',
      message: 'Must be a valid http(s) URL or a path without spaces',
      path: ['icon'],
    });
  }
});

type ContactFormProps = {
  mode: 'create' | 'edit';
  id?: number;
  initial: FormValues;
  onDone: () => void;
  onCancel: () => void;
};

const ContactForm = ({
  mode,
  id,
  initial,
  onDone,
  onCancel,
}: ContactFormProps) => {
  // const { open: openNotif } = useNotification();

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
      onMutationSuccess: (res: any) => {
        // openNotif?.({
        //   type: 'success',
        //   message: res?.message || (mode === 'edit' ? 'Contact updated.' : 'Contact created.'),
        // });
        onDone();
      },
    },
  });

  const doSubmit = (values: any) => {
    const type = values.type || null;
    const iconRaw = (values.icon ?? '').trim();
    return onFinish({
      label: values.label.trim(),
      value: values.value.trim(),
      type,
      icon: iconRaw === '' ? null : iconRaw,
      sort: Number(values.sort ?? 0),
    });
  };

  return (
    <Form
      disabled={formLoading}
      onSubmit={handleSubmit(doSubmit)}
      fieldsetProps={{ className: 'space-y-4' }}
    >
      <Field
        label="Label"
        name="label"
        control={control}
        error={errors}
        render={({ field }) => (
          <Input
            {...field}
            placeholder="e.g. Email, Instagram"
            status={errors.label ? 'error' : ''}
            spellCheck={false}
          />
        )}
      />

      <Row gutter={[12, 12]}>
        <Col md={10} xs={24}>
          <Field
            label="Type"
            name="type"
            control={control}
            error={errors}
            render={({ field }) => (
              <Select
                {...field}
                className="w-full"
                allowClear
                placeholder="Select type"
                status={errors.type ? 'error' : ''}
                options={TYPE_OPTIONS as any}
              />
            )}
          />
        </Col>
        <Col md={14} xs={24}>
          <Field
            label="Value"
            name="value"
            control={control}
            error={errors}
            render={({ field }) => (
              <Input
                {...field}
                placeholder="e.g. john@example.com / +62... / https://..."
                status={errors.value ? 'error' : ''}
                spellCheck={false}
              />
            )}
          />
        </Col>

        <Col md={16} xs={24}>
          <Field
            label="Icon (URL or path)"
            name="icon"
            control={control}
            error={errors}
            render={({ field }) => (
              <Input
                {...field}
                value={field.value ?? ''}
                placeholder="e.g. https://... /icons/mail.svg"
                status={errors.icon ? 'error' : ''}
                spellCheck={false}
              />
            )}
          />
        </Col>
        <Col md={8} xs={24}>
          <Field
            label="Sort"
            name="sort"
            control={control}
            error={errors}
            render={({ field }) => (
              <InputNumber
                {...field}
                min={0}
                max={999999}
                className="w-full"
                status={errors.sort ? 'error' : ''}
              />
            )}
          />
        </Col>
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
            {mode === 'edit' ? 'Save' : 'Create'}
          </Button>
        </Col>
      </Row>
    </Form>
  );
};

export default function Page() {
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<ContactRow | null>(null);
  const { mutate: deleteRow } = useDelete();

  const { tableProps, tableQuery } = useTable<ContactRow>({
    resource: RESOURCE,
    syncWithLocation: true,
  });

  const reload = () => {
    tableQuery.refetch();
  };

  const openAdd = () => {
    setEditing(null);
    setModalOpen(true);
  };

  const openEdit = (row: ContactRow) => {
    setEditing(row);
    setModalOpen(true);
  };

  const remove = (row: ContactRow) => {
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
      title: 'Label',
      dataIndex: 'label',
      key: 'label',
      sorter: true,
    },
    {
      title: 'Type',
      dataIndex: 'type',
      key: 'type',
      render: (v: string | null) => v ? <Tag>{v}</Tag> : <span className="text-gray-400">—</span>,
    },
    {
      title: 'Value',
      dataIndex: 'value',
      key: 'value',
      ellipsis: true,
    },
    {
      title: 'Icon',
      dataIndex: 'icon',
      key: 'icon',
      ellipsis: true,
      render: (v: string | null) => v || <span className="text-gray-400">—</span>,
    },
    {
      title: 'Sort',
      dataIndex: 'sort',
      key: 'sort',
      sorter: true,
      width: 80,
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
      render: (_x: any, row: ContactRow) => (
        <div className="inline-flex gap-1">
          <CanAccess resource="contacts" action="edit">
            <Button size="small" onClick={() => openEdit(row)}>Edit</Button>
          </CanAccess>
          <CanAccess resource="contacts" action="delete">
            <Popconfirm
              title={`Delete contact [${row.label}]?`}
              onConfirm={() => remove(row)}
            >
              <Button size="small" danger>Delete</Button>
            </Popconfirm>
          </CanAccess>
        </div>
      ),
    },
  ];

  return (
    <CanAccess resource="contacts" action="list" fallback={<Unauthorized />}>
      <Table
        {...tableProps}
        rowKey="id"
        columns={columns as any}
        title={() => (
          <Header
            title="Contacts"
            content={
              <CanAccess resource="contacts" action="create">
                <Button type="primary" icon={<PlusOutlined />} onClick={openAdd}>
                  Add contact
                </Button>
              </CanAccess>
            }
          />
        )}
      />

      <Modal
        style={{ top: 9 }}
        width={600}
        title={editing ? `Edit contact [${editing.label}]` : 'Add contact'}
        keyboard={false}
        mask={{
          closable: false
        }}
        open={modalOpen}
        onCancel={() => setModalOpen(false)}
        footer={null}
      >
        {modalOpen && (
          <ContactForm
            key={editing?.id ?? 'new'}
            mode={editing ? 'edit' : 'create'}
            id={editing?.id}
            initial={editing
              ? {
                  label: editing.label,
                  value: editing.value,
                  type: editing.type ?? null,
                  icon: editing.icon ?? '',
                  sort: editing.sort ?? 0,
                }
              : { label: '', value: '', type: null, icon: '', sort: 0 }
            }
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
