import { useCan } from "@refinedev/core";
import { useDocumentTitle } from "@/hooks/useDocumentTitle";
import { Link, useLocation, useParams } from "react-router";
import { Button, Card } from "antd";
import { ArrowLeftOutlined } from "@ant-design/icons";
import { Unauthorized } from "@/components/Unauthorized";
import { UserForm, type UserFormInitial } from "../parts/Forms";

const Content = ({ id, prefill }: { id: string; prefill?: UserFormInitial | null }) => (
  <Card
    title={`Edit User #${id}`}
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
    <UserForm key={id} mode="edit" id={id} initial={prefill} />
  </Card>
);

export default function Page() {
  const { id } = useParams<{ id: string }>();
  const location = useLocation();
  const prefill = (location.state as { prefill?: UserFormInitial } | null)?.prefill;

  useDocumentTitle(id ? `Edit User #${id}` : "Edit User");

  const { data: accessControl } = useCan({
    resource: "users",
    action: "edit",
    params: { id },
  });

  if (!accessControl) {
    return null;
  }

  if (!accessControl.can) {
    return <Unauthorized />;
  }

  if (id == null) {
    return <Unauthorized />;
  }

  return <Content id={id} prefill={prefill} />;
}
