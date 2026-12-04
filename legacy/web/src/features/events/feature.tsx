import type { Feature } from "../../app/features";
import type { RouteHandle } from "../incidents/IncidentLayout";
import { TimelineExportPage } from "./TimelineExportPage";
import { TimelinePage } from "./TimelinePage";

export const feature: Feature = {
  incidentRoutes: [
    { path: "timeline", element: <TimelinePage /> },
    {
      path: "timeline/export",
      element: <TimelineExportPage />,
      handle: { crumb: "Export" } satisfies RouteHandle,
    },
  ],
  incidentNav: [{ label: "Timeline", path: "timeline", order: 500 }],
};
