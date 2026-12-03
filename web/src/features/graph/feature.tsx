import type { Feature } from "../../app/features";
import type { RouteHandle } from "../incidents/IncidentLayout";
import { GraphPage } from "./GraphPage";

export const feature: Feature = {
  incidentRoutes: [
    {
      path: "observations/:obsCode/graph",
      element: <GraphPage />,
      handle: { crumb: "Graph" } satisfies RouteHandle,
    },
  ],
};
