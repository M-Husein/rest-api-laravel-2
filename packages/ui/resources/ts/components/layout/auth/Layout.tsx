import { Fragment } from 'react';
import { Card, Col } from "antd";
import { Link } from 'react-router';
import { useDocumentTitle } from "@/hooks/useDocumentTitle";
import { featureApi } from '@/core/feature';

export const Layout = ({
  title,
  form,
}: {
  title?: string;
  form?: React.ReactNode;
}) => {
  useDocumentTitle(title);

  return (
    <div className="flex min-h-fullscreen p-4 bg-gray-200 bg-theme">
      {/* Locale switcher (only when the locale-switcher feature is installed) */}
      <div className="fixed top-4 right-4">
        {featureApi.getNavItems().map((item, i) =>
          item.render ? (
            <Fragment key={item.key ?? i}>{item.render()}</Fragment>
          ) : null
        )}
      </div>

      <Col md={6} xs={24} className="m-auto">
        <p className="text-center">
          <Link 
            to="/" 
            className="inline-block focus-visible_ring"
          >
            <img 
              height={45}
              alt={APP.name} 
              src="/logo-36x36.png"
            />
          </Link>
        </p>

        <Card className="shadow">
          {form}
        </Card>
      </Col>
    </div>
  );
}
