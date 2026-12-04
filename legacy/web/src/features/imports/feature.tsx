import type { Feature } from "../../app/features";
import type { RouteHandle } from "../incidents/IncidentLayout";
import { ImportDetailPage } from "./ImportDetailPage";
import { ImportListPage } from "./ImportListPage";

export const feature: Feature = {
  incidentRoutes: [
    { path: "imports", element: <ImportListPage /> },
    {
      path: "imports/:importCode",
      element: <ImportDetailPage />,
      handle: { crumb: (params) => params.importCode ?? "" } satisfies RouteHandle,
    },
  ],
  incidentNav: [{ label: "Imports", path: "imports", order: 700 }],
};
