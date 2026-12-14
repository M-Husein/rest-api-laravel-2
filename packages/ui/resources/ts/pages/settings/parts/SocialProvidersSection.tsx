import { useRef, useState } from "react";
import { useGetIdentity, useInvalidate, useList, useNotification } from "@refinedev/core";
import { Alert, Button, Input, Modal, Tag, type InputRef } from "antd";
import { DisconnectOutlined, LinkOutlined } from "@ant-design/icons";
import { socialsProvider } from "@/providers/socialsProvider";
import { useSocialAuth } from "@/hooks/useSocialAuth";
import { privateApi, readJson } from "@/providers/dataProvider";

type LinkedProvider = {
  provider: string;
  avatar: string | null;
  name: string | null;
  created_at: string;
};

const linkErrorMessage = (code?: string) => {
  switch(code){
    case 'SOCIAL_ACCOUNT_ALREADY_LINKED':
      return 'This social account is already linked to another user.';
    case 'PROVIDER_ALREADY_LINKED':
      return 'This provider is already linked to your account.';
    case 'link_session_mismatch':
      return 'Your session changed during the popup. Please try again.';
    case 'PASSWORD_NOT_SET':
      return 'Please set a password first (Password tab) before managing connected accounts.';
    default:
      return 'Failed to link provider. Please try again.';
  }
};

export const SocialProvidersSection = () => {
  const API = "auth/providers";
  const invalidate = useInvalidate();
  const { open: openNotif } = useNotification();
  const { data: identity } = useGetIdentity<any>();
  const hasPassword = identity?.hasPassword ?? false;

  const [unlinking, setUnlinking] = useState<string | null>('');

  // Link (connect) password modal state
  const linkInputRef = useRef<InputRef>(null);
  const [linkProvider, setLinkProvider] = useState<string | null>(null);
  const [linkPassword, setLinkPassword] = useState('');
  const [linkError, setLinkError] = useState<string | null>(null);
  const [linkLoading, setLinkLoading] = useState(false);

  // Unlink password modal state
  const unlinkInputRef = useRef<InputRef>(null);
  const [unlinkProvider, setUnlinkProvider] = useState<string | null>(null);
  const [unlinkPassword, setUnlinkPassword] = useState('');
  const [unlinkError, setUnlinkError] = useState<string | null>(null);
  const [unlinkLoading, setUnlinkLoading] = useState(false);

  const { popupOpen, handleLink } = useSocialAuth({
    onSuccess: () => {
      invalidate({ resource: API, invalidates: ['list'] });
      openNotif?.({ type: 'success', message: 'Provider linked successfully.' });
    },
    onError: (message) => {
      openNotif?.({ type: 'error', message: linkErrorMessage(message) });
      invalidate({ resource: API, invalidates: ['list'] });
    }
  });

  const { result: linkedData, query } = useList({
    resource: API,
    pagination: { mode: "off" }
  });

  // const linkedProviders = (linkedData?.data as any)?.data ?? [];
  const linkedProviders = (linkedData?.data as any) ?? [];
  const linkedMap = new Map(linkedProviders.map((p: LinkedProvider) => [p.provider, p]));

  const closeLinkModal = () => {
    if(linkLoading) return;
    setLinkProvider(null);
    setLinkPassword('');
    setLinkError(null);
  };

  const openLinkModal = (provider: string) => {
    setLinkProvider(provider);
    setLinkPassword('');
    setLinkError(null);
  };

  const submitLinkPassword = async () => {
    if(!linkProvider) return;
    if(!linkPassword){
      setLinkError('Please enter your current password.');
      return;
    }

    setLinkLoading(true);
    setLinkError(null);

    try{
      const payload: Record<string, any> = { current_password: linkPassword };
      const uaData = (navigator as any).userAgentData;
      if(uaData){
        payload.uad = uaData.toJSON();
      }

      const response: any = await privateApi
        .post(`auth/${linkProvider}/link-redirect`, { json: payload })
        .json();

      if(!response?.data){
        throw new Error('empty_redirect');
      }

      const provider = linkProvider;
      const url = response.data as string;
      closeLinkModal();
      await handleLink(provider, url);
    }catch(err: any){
      const code = err?.data?.error?.code as string | undefined;
      const message = err?.data?.error?.message as string | undefined;
      if(code === 'INVALID_CURRENT_PASSWORD'){
        setLinkError(message || 'Current password is incorrect.');
      }else if(code === 'PASSWORD_NOT_SET'){
        setLinkError(message || 'Please set a password first (Password tab).');
      }else if(code === 'PROVIDER_ALREADY_LINKED'){
        setLinkError(message || 'This provider is already linked.');
      }else{
        setLinkError(message || 'Failed to verify password. Please try again.');
      }
    }finally{
      setLinkLoading(false);
    }
  };

  const closeUnlinkModal = () => {
    if(unlinkLoading) return;
    setUnlinkProvider(null);
    setUnlinkPassword('');
    setUnlinkError(null);
  };

  const openUnlinkModal = (provider: string) => {
    setUnlinkProvider(provider);
    setUnlinkPassword('');
    setUnlinkError(null);
  };

  const submitUnlink = async () => {
    if(!unlinkProvider) return;
    if(!unlinkPassword){
      setUnlinkError('Please enter your current password.');
      return;
    }

    setUnlinkLoading(true);
    setUnlinkError(null);
    setUnlinking(unlinkProvider);

    try{
      await readJson(
        privateApi.delete(`auth/providers/${unlinkProvider}`, {
          json: { current_password: unlinkPassword }
        })
      );

      const name = unlinkProvider;
      closeUnlinkModal();
      openNotif?.({ type: 'success', message: `${name} unlinked successfully.` });
      invalidate({ invalidates: ['all'] });
    }catch(err: any){
      const code = err?.data?.error?.code as string | undefined;
      const message = err?.data?.error?.message as string | undefined;
      if(code === 'INVALID_CURRENT_PASSWORD'){
        setUnlinkError(message || 'Current password is incorrect.');
      }else if(code === 'PASSWORD_NOT_SET'){
        setUnlinkError(message || 'Please set a password first (Password tab).');
      }else if(code === 'CANNOT_REMOVE_LAST_LOGIN_METHOD'){
        setUnlinkError(message || 'Cannot remove your last login method.');
      }else{
        openNotif?.({ type: 'error', message: message || 'Failed to unlink provider.' });
        closeUnlinkModal();
      }
    }finally{
      setUnlinkLoading(false);
      setUnlinking('');
    }
  };

  if(query.isLoading || query.isFetching){
    return (
      <div className="text-center">
        <b className="spin-border m-4" role="status" />
      </div>
    );
  }

  return (
    <div className="space-y-3">
      {!hasPassword && (
        <Alert
          showIcon
          type="warning"
          className="mb-1"
          title="Password required"
          description="Set a password in the Password tab first. You need your current password to connect or disconnect a Google account."
        />
      )}

      {socialsProvider.map((item: any) => {
        const linked = linkedMap.get(item.name) as LinkedProvider | undefined;
        const isUnlinking = unlinking === item.name;
        return (
          <div
            key={item.name}
            className="flex items-center justify-between p-3 rounded border shadow"
          >
            <div className="flex items-center gap-3">
              {item.icon}
              <div>
                <div className="font-medium text-sm capitalize">{item.name}</div>
                {linked && (
                  <div className="text-xs">
                    Connected as {linked.name ?? 'Unknown'}
                  </div>
                )}
              </div>
            </div>

            <div className="flex items-center gap-2">
              {linked ? (
                <>
                  <Tag color="success" className="m-0">Connected</Tag>
                  <Button
                    danger
                    icon={<DisconnectOutlined />}
                    disabled={isUnlinking || !!popupOpen || linkLoading}
                    loading={isUnlinking}
                    onClick={() => openUnlinkModal(item.name)}
                  >
                    Unlink
                  </Button>
                </>
              ) : (
                <Button
                  ghost
                  type="primary"
                  icon={<LinkOutlined />}
                  disabled={!!popupOpen || linkLoading}
                  loading={popupOpen === item.name} // !!popupOpen && openingProvider === item.name
                  onClick={() => openLinkModal(item.name)}
                >
                  Connect
                </Button>
              )}
            </div>
          </div>
        );
      })}

      <Modal
        keyboard={false}
        mask={{
          closable: false
        }}
        open={!!linkProvider}
        title={`Connect ${linkProvider ?? ''}`}
        okText="Verify & Continue"
        // cancelText="Cancel"
        onCancel={closeLinkModal}
        onOk={submitLinkPassword}
        confirmLoading={linkLoading}
        okButtonProps={{ disabled: !linkPassword || linkLoading }}
        afterOpenChange={(open) => {
          if(open) linkInputRef.current?.focus({ preventScroll: true });
        }}
      >
        <p className="text-sm mb-3">
          For your security, enter your current password to connect a Google account.
          A Google popup will open after verification.
        </p>
        <label className="text-sm font-medium" htmlFor="link-current-password">
          Current password
        </label>
        <Input.Password
          ref={linkInputRef}
          id="link-current-password"
          className="mt-1"
          placeholder="Enter your current password"
          autoComplete="current-password"
          value={linkPassword}
          disabled={linkLoading}
          status={linkError ? "error" : ""}
          onChange={(e) => {
            setLinkPassword(e.target.value);
            if(linkError) setLinkError(null);
          }}
          onPressEnter={submitLinkPassword}
        />
        {linkError && (
          <div className="text-sm mt-1" style={{ color: '#ff4d4f' }}>{linkError}</div>
        )}
      </Modal>

      <Modal
        keyboard={false}
        mask={{
          closable: false
        }}
        open={!!unlinkProvider}
        title={`Unlink ${unlinkProvider ?? ''}`}
        okText="Unlink"
        okType="danger"
        // cancelText="Cancel"
        onCancel={closeUnlinkModal}
        onOk={submitUnlink}
        confirmLoading={unlinkLoading}
        okButtonProps={{ danger: true, disabled: !unlinkPassword || unlinkLoading }}
        afterOpenChange={(open) => {
          if(open) unlinkInputRef.current?.focus({ preventScroll: true });
        }}
      >
        <p className="text-sm mb-3">
          Remove {unlinkProvider} login from your account? Enter your current
          password to confirm.
        </p>
        <label className="text-sm font-medium" htmlFor="unlink-current-password">
          Current password
        </label>
        <Input.Password
          ref={unlinkInputRef}
          id="unlink-current-password"
          className="mt-1"
          placeholder="Enter your current password"
          autoComplete="current-password"
          value={unlinkPassword}
          disabled={unlinkLoading}
          status={unlinkError ? "error" : ""}
          onChange={(e) => {
            setUnlinkPassword(e.target.value);
            if(unlinkError) setUnlinkError(null);
          }}
          onPressEnter={submitUnlink}
        />
        {unlinkError && (
          <div className="text-sm mt-1" style={{ color: '#ff4d4f' }}>{unlinkError}</div>
        )}
      </Modal>
    </div>
  );
};
