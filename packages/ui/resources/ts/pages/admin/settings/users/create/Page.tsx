import { useCan } from "@refinedev/core";
import { useDocumentTitle } from "@/hooks/useDocumentTitle";
import { Link, useNavigate } from "react-router";
import { Button, Card } from "antd";
import { ArrowLeftOutlined } from "@ant-design/icons";
import { Unauthorized } from "@/components/Unauthorized";
import { UserForm } from "../parts/Forms";

const Content = () => {
  const navigate = useNavigate();

  const handleDone = (res: any, values: any) => {
    // API contract: { data: user, message? }
    const record = res?.data ?? {};
    if (record.id == null) {
      navigate("..");
      return;
    }

    // Move to the update page without an extra GET: forward the submitted
    // values merged with the create response as prefill via router state.
    const { password: _password, password_confirmation: _confirm, ...safeValues } =
      values ?? {};
    navigate(`../${record.id}`, {
      replace: true,
      state: { prefill: { ...safeValues, ...record } },
    });
  };

  return (
    <Card
      title="Create User"
      className="shadow mx-auto"
      style={{ maxWidth: 640 }}
      extra={
        <Link to=".." relative="path">
          <Button icon={<ArrowLeftOutlined />} size="small">
            Back
          </Button>
        </Link>
      }
    >
      <UserForm mode="create" onDone={handleDone} />
    </Card>
  );
};

export default function Page() {
  useDocumentTitle("Create User");

  const { data: accessControl } = useCan({
    resource: "users",
    action: "create",
  });

  if (!accessControl) {
    return null;
  }

  return accessControl.can ? <Content /> : <Unauthorized />;
}
