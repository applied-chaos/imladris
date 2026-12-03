import type { Feature } from "../../app/features";
import type { RouteHandle } from "../incidents/IncidentLayout";
import { ObservationDetailPage } from "./ObservationDetailPage";
import { ObservationFormPage } from "./ObservationFormPage";
import { ObservationListPage } from "./ObservationListPage";

export const feature: Feature = {
  incidentRoutes: [
    { path: "observations", element: <ObservationListPage /> },
    {
      path: "observations/new",
      element: <ObservationFormPage />,
      handle: { crumb: "New Observation" } satisfies RouteHandle,
    },
    {
      path: "observations/:obsCode",
      element: <ObservationDetailPage />,
      handle: { crumb: (params) => params.obsCode ?? "" } satisfies RouteHandle,
    },
  ],
  incidentNav: [{ label: "Observations", path: "observations", order: 200 }],
};
