import { useEffect } from "react";
import { useGetIdentity, type HttpError } from "@refinedev/core";
import { useForm } from "@refinedev/react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { z } from "zod";
import { Button, Input, Select, Spin } from "antd";
import dayjs from "dayjs";
import { Form } from "@/components/forms/Form";
import { Field } from "@/components/forms/Field";
import { isAdminRole, isUserSystem } from "@/utils/user";

export const USER_ROLES = ["Admin", "Member"] as const;

export type UserFormMode = "create" | "edit";

export type UserFormInitial = {
  name?: string | null;
  username?: string | null;
  email?: string | null;
  role?: string | null;
  email_verified_at?: string | null;
};

type UserFormProps = {
  mode: UserFormMode;
  /** Record id — required in edit mode (Refine `useForm` fetches it when no `initial` given). */
  id?: string | number;
  /**
   * Prefill values (e.g. forwarded via router state after create so the
   * edit page renders without an extra GET request). When present in edit
   * mode the detail query is skipped.
   */
  initial?: UserFormInitial | null;
  /** Called with (response, submitted values) after a successful mutation. */
  onDone?: (res: any, values: any) => void;
};

const passwordConfirmationKey = "password_confirmation";

const buildSchema = (mode: UserFormMode) =>
  z
    .object({
      name: z
        .string()
        .trim()
        .min(1, "Name is required")
        .max(150, "Max 150 characters"),
      email: z.email().max(255, "Max 255 characters"),
      username: z
        .string()
        .trim()
        .max(32, "Max 32 characters")
        .regex(
          /^[a-zA-Z0-9._]*$/,
          "Only letters, numbers, dots and underscores"
        )
        .optional()
        .or(z.literal("")),
      role: z.enum(USER_ROLES),
      email_verified_at: z.string().nullable().optional(),
      password: z.string().max(255, "Max 255 characters").optional().or(z.literal("")),
      [passwordConfirmationKey]: z
        .string()
        .max(255, "Max 255 characters")
        .optional()
        .or(z.literal("")),
    })
    .superRefine((val, ctx) => {
      if (mode === "create") {
        if (!val.password) {
          ctx.addIssue({
            code: "custom",
            message: "Password is required",
            path: ["password"],
          });
        } else if (val.password.length < 6) {
          ctx.addIssue({
            code: "custom",
            message: "Min 6 characters",
            path: ["password"],
          });
        }
        if (val.password !== val[passwordConfirmationKey]) {
          ctx.addIssue({
            code: "custom",
            message: "Passwords don't match",
            path: [passwordConfirmationKey],
          });
        }
        return;
      }

      // Edit mode: password is optional; validate only when filled.
      if (val.password) {
        if (val.password.length < 6) {
          ctx.addIssue({
            code: "custom",
            message: "Min 6 characters",
            path: ["password"],
          });
        }
        if (val.password !== val[passwordConfirmationKey]) {
          ctx.addIssue({
            code: "custom",
            message: "Passwords don't match",
            path: [passwordConfirmationKey],
          });
        }
      }
    });

const toFormValues = (source?: UserFormInitial | null) => ({
  name: source?.name ?? "",
  username: source?.username ?? "",
  email: source?.email ?? "",
  role: (source?.role as (typeof USER_ROLES)[number] | undefined) ?? undefined,
  email_verified_at: source?.email_verified_at ?? null,
  password: "",
  [passwordConfirmationKey]: "",
});

/**
 * Shared create/update user form.
 *
 * - `mode="create"` posts to `users` (password required).
 * - `mode="edit"` puts to `users/:id` (password optional; omit when empty).
 * - `role` is required (zod) and rendered as a `Select`. The value is sent
 *   along and persisted by the API (`UserController`).
 * - `email_verified_at` is displayed read-only. When it is `null`, users
 *   with the Admin role see a "Verify now" button that stamps the current
 *   time; anyone else always sees it read-only. Once set, the value is
 *   immutable (backend 403s any change).
 * - In edit mode the role `Select` is disabled when editing your own
 *   account, and when the edited user is an `Admin` unless the current
 *   user is the system account
 *   (`role === "Admin"` + `username === "SuperAdmin"`).
 *   Both disables are skipped when RBAC enforcement is off ("none" preset),
 *   mirroring the backend.
 */
export const UserForm = ({ mode, id, initial, onDone }: UserFormProps) => {
  const { data: currentUser } = useGetIdentity<any>();
  const isCurrentSystem = isUserSystem(currentUser);

  const {
    control,
    handleSubmit,
    reset,
    watch,
    setValue,
    formState: { errors },
    refineCore: { onFinish, formLoading, query },
  } = useForm<any, HttpError>({
    resolver: zodResolver(buildSchema(mode)) as any,
    defaultValues: toFormValues(initial),
    refineCoreProps: {
      resource: "users",
      action: mode === "edit" ? "edit" : "create",
      id,
      redirect: false,
      // Skip the detail GET when prefill values were forwarded
      // (e.g. create -> edit navigation via router state).
      queryOptions: { enabled: mode === "edit" && !initial && id != null },
      errorNotification: (err: any) => ({
        type: "error",
        message: err?.message || "Failed to save user.",
      }),
      onMutationSuccess: (res: any, values: any) => onDone?.(res, values),
    },
  });

  // Populate the form from the Refine edit query (deep-link / refresh case).
  const record = (query as any)?.data?.data;
  useEffect(() => {
    if (mode === "edit" && !initial && record) {
      reset(toFormValues(record));
    }
  }, [mode, initial, record, reset]);

  const watchedRole = watch("role");
  const targetRole = watchedRole ?? initial?.role ?? record?.role;

  // Nobody — not even SuperAdmin — may change their own role (backend 403s it,
  // except when RBAC enforcement is disabled via the "none" preset).
  const isEditingSelf =
    mode === "edit" &&
    currentUser?.id != null &&
    id != null &&
    String(currentUser.id) === String(id);

  // Role guards mirror the backend: skipped when RBAC is disabled ("none" preset).
  const rbacEnforced = APP.rbac !== "none";

  // Only users with the Admin role may set email verification; anyone else
  // always sees the field read-only (mirrors the backend 403).
  const canManageVerification = isAdminRole(currentUser);

  const roleDisabled =
    formLoading ||
    (rbacEnforced &&
      (isEditingSelf ||
        (mode === "edit" && targetRole === "Admin" && !isCurrentSystem)));

  const recordLoading =
    mode === "edit" && !initial && (query as any)?.isLoading;

  const doSubmit = (values: any) => {
    const payload: Record<string, any> = {
      name: values.name?.trim(),
      email: values.email?.trim()?.toLowerCase(),
      username: values.username?.trim() ? values.username.trim() : null,
      role: values.role,
      email_verified_at: values.email_verified_at ?? null,
    };

    // Backend treats password as optional on update — omit when empty
    // so an empty string never hits the `min:6` rule.
    if (values.password) {
      payload.password = values.password;
    }

    // `password_confirmation` is a frontend-only check; the API does not use it.
    return onFinish(payload);
  };

  const inputProps = {
    disabled: formLoading,
    spellCheck: false,
    autoCorrect: "off",
    autoCapitalize: "off",
    className: "mt-1",
  };

  if (recordLoading) {
    return (
      <div className="flex justify-center py-10">
        <Spin />
      </div>
    );
  }

  return (
    <Form
      disabled={formLoading}
      onSubmit={handleSubmit(doSubmit)}
      fieldsetProps={{ className: "space-y-4" }}
    >
      <Field
        label="Full Name"
        name="name"
        control={control}
        error={errors}
        render={({ field }) => (
          <Input
            {...field}
            {...inputProps}
            status={errors.name ? "error" : ""}
            autoComplete="name"
          />
        )}
      />

      <Field
        label="Username"
        name="username"
        control={control}
        error={errors}
        render={({ field }) => (
          <Input
            {...field}
            {...inputProps}
            status={errors.username ? "error" : ""}
            placeholder="e.g. johndoe (optional)"
            prefix={<div className="text-gray-500">@</div>}
          />
        )}
      />

      <Field
        label="Email"
        name="email"
        control={control}
        error={errors}
        render={({ field }) => (
          <Input
            {...field}
            {...inputProps}
            type="email"
            status={errors.email ? "error" : ""}
            inputMode="email"
            autoComplete="email"
          />
        )}
      />

      <Field
        label="Email Verified At"
        name="email_verified_at"
        control={control}
        error={errors}
        render={({ field }) => (
          <div className="flex gap-2">
            <Input
              value={
                field.value
                  ? dayjs(field.value).format("DD MMM YYYY, HH:mm")
                  : ""
              }
              readOnly
              disabled={formLoading}
              placeholder="Not verified"
              status={errors.email_verified_at ? "error" : ""}
              className="mt-1"
            />
            {!field.value && canManageVerification && (
              <Button
                disabled={formLoading}
                onClick={() =>
                  setValue("email_verified_at", new Date().toISOString(), {
                    shouldDirty: true,
                    shouldValidate: true,
                  })
                }
                className="mt-1 shrink-0"
              >
                Verify now
              </Button>
            )}
          </div>
        )}
        end={
          !watch("email_verified_at") && !canManageVerification ? (
            <div className="mt-1 text-xs text-gray-500">
              Only Admin can verify email.
            </div>
          ) : undefined
        }
      />

      <Field
        label="Role"
        name="role"
        control={control}
        error={errors}
        render={({ field }) => (
          <Select
            {...field}
            disabled={roleDisabled}
            status={errors.role ? "error" : ""}
            placeholder="Select role"
            className="w-full mt-1"
            options={USER_ROLES.map((role) => ({ value: role, label: role }))}
          />
        )}
        end={
          mode === "edit" &&
          rbacEnforced &&
          (isEditingSelf || (targetRole === "Admin" && !isCurrentSystem)) ? (
            <div className="mt-1 text-xs text-gray-500">
              {isEditingSelf
                ? "You cannot change your own role."
                : "Only SuperAdmin can change the role of an Admin user."}
            </div>
          ) : undefined
        }
      />

      <Field
        label={mode === "create" ? "Password" : "New Password (optional)"}
        name="password"
        control={control}
        error={errors}
        render={({ field }) => (
          <Input.Password
            {...field}
            {...inputProps}
            status={errors.password ? "error" : ""}
            autoComplete="new-password"
          />
        )}
      />

      <Field
        label="Confirm Password"
        name={passwordConfirmationKey}
        control={control}
        error={errors}
        render={({ field }) => (
          <Input.Password
            {...field}
            {...inputProps}
            status={errors[passwordConfirmationKey] ? "error" : ""}
            autoComplete="new-password"
          />
        )}
      />

      <Button
        htmlType="submit"
        type="primary"
        loading={formLoading}
        className="w-full"
      >
        {mode === "create" ? "Create User" : "Save Changes"}
      </Button>
    </Form>
  );
};
