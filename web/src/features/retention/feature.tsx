import type { Feature } from "../../app/features";
import { RetentionPage } from "./RetentionPage";

export const feature: Feature = {
  routes: [{ path: "/admin/retention", element: <RetentionPage /> }],
};
