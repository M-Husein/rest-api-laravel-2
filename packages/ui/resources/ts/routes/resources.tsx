import { HomeOutlined, UserOutlined, SettingOutlined, ToolOutlined, TranslationOutlined } from '@ant-design/icons';
// import { LuFlag } from "react-icons/lu";
// import { GrCurrency } from "react-icons/gr";
import { PiPhone } from "react-icons/pi"; // PiMapPinAreaFill, PiCity, 

export const RESOURCES: any[] = [
  {
    name: "home",
    list: "/",
    meta: { label: "Home", icon: <HomeOutlined /> }
  },
  {
    name: "articles",
    list: "/articles",
    meta: { label: "Articles" } // , external: true
  },
  // {
  //   name: "currency",
  //   list: "/currencies",
  //   meta: { label: "Currencies", icon: <GrCurrency /> }
  // },
  // {
  //   name: "country",
  //   list: "/country",
  //   meta: { label: "Country", icon: <LuFlag /> }
  // },
  // {
  //   name: "province",
  //   list: "/province",
  //   meta: { label: "Province", icon: <PiMapPinAreaFill /> }
  // },
  // {
  //   name: "city",
  //   list: "/city",
  //   meta: { label: "City", icon: <PiCity /> }
  // },
  {
    name: "devs",
    list: "/devs",
    meta: { label: "Devs" }
  },
  {
    name: "settings",
    meta: { icon: <SettingOutlined /> },
  },
  {
    name: "app",
    list: "/settings/app",
    meta: { parent: "settings", label: "App", icon: <ToolOutlined /> },
  },
  {
    name: "users",
    list: "/settings/users",
    create: "/settings/users/create",
    edit: "/settings/users/:id",
    show: "/settings/users/:id",
    meta: { parent: "settings", label: "Users", icon: <UserOutlined /> },
  },
  {
    name: "languages",
    list: "/settings/languages",
    meta: { parent: "settings", label: "Languages", icon: <TranslationOutlined /> },
  },
  {
    name: "page-translations",
    list: "/settings/page-translations",
    meta: { parent: "settings", label: "Page Translations", icon: <TranslationOutlined /> },
  },
  {
    name: "language-lines",
    list: "/settings/language-lines",
    meta: { parent: "settings", label: "Language Lines", icon: <TranslationOutlined /> },
  },
  {
    name: "contacts",
    list: "/settings/contacts",
    meta: { parent: "settings", label: "Contacts", icon: <PiPhone /> },
  },
];
