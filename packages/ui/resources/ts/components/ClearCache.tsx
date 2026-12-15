import { useState } from "react";
import { useCan, useCreate } from "@refinedev/core";
import { Button, Checkbox, Modal } from 'antd';
import type { CheckboxProps } from 'antd';

const label = "Clear Cache";
const clearOptions = [
  'cache',
  'config',
  'route',
  'view',
  'event',
  'compiled',
];

export const ClearCache = () => {
  const [modalApi, modalContext] = Modal.useModal();
  const { mutate: mutateCreate, mutation } = useCreate();
  const { data: accessControl } = useCan({
    resource: "clear-cache",
    action: "clear",
  });
  const canClear = accessControl?.can ?? false;
  const isPending = mutation.isPending;
  const [open, setOpen] = useState<boolean>(false);
  const [checkedList, setCheckedList] = useState<string[]>([]);

  const closeAndUnchecked = () => {
    setOpen(false);
    if(checkedList.length) setCheckedList([]);
  }

  const onCheckAllChange: CheckboxProps['onChange'] = (e) => {
    setCheckedList(e.target.checked ? clearOptions : []);
  }

  const clearCache = () => {
    /** @DEV_OPTION : Check again user is admin or not */
    modalApi.confirm({
      centered: true,
      keyboard: false,
      mask: {
        closable: false
      },
      title: "Are you sure to clear cache App?",
      onOk: () => {
        mutateCreate({
          resource: "clear-cache",
          values: { types: checkedList },
        }, {
          onSuccess: closeAndUnchecked
        });
      },
    });
  }

  return (
    <>
      <Button
        danger
        icon={<b>🧹</b>}
        disabled={!canClear}
        title={canClear ? label : "You are not allowed to clear cache."}
        onClick={() => setOpen(!open)}
      >
        {label}
      </Button>

      <Modal
        centered
        title={label}
        open={open}
        keyboard={false}
        mask={{
          closable: false
        }}
        // closable={false}
        okButtonProps={{
          danger: true,
          type: "primary",
          disabled: !checkedList.length,
          loading: isPending
        }}
        cancelButtonProps={{
          disabled: isPending
        }}
        onOk={clearCache}
        onCancel={closeAndUnchecked}
      >
        <Checkbox
          className="mt-4"
          disabled={isPending}
          checked={clearOptions.length === checkedList.length}
          indeterminate={checkedList.length > 0 && checkedList.length < clearOptions.length}
          onChange={onCheckAllChange}
        >
          All
        </Checkbox>
        <hr className="my-2" />
        <Checkbox.Group
          className="inline-flex flex-col gap-y-1 capitalize"
          disabled={isPending}
          options={clearOptions}
          value={checkedList}
          onChange={setCheckedList}
        />
      </Modal>

      {modalContext}
    </>
  );
}
