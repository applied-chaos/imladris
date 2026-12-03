import type { Feature } from "../../app/features";
import type { RouteHandle } from "../incidents/IncidentLayout";
import { FindingFormPage } from "./FindingFormPage";
import { FindingListPage } from "./FindingListPage";
import { FindingPage } from "./FindingPage";

export const feature: Feature = {
  incidentRoutes: [
    { path: "findings", element: <FindingListPage /> },
    {
      path: "findings/new",
      element: <FindingFormPage />,
      handle: { crumb: "New Finding" } satisfies RouteHandle,
    },
    {
      path: "findings/:findingCode",
      element: <FindingPage />,
      handle: { crumb: (params) => params.findingCode ?? "" } satisfies RouteHandle,
    },
  ],
  incidentNav: [{ label: "Findings", path: "findings", order: 400 }],
};
