import type { Feature } from "../../app/features";
import { IncidentStatusPage } from "./IncidentStatusPage";

export const feature: Feature = {
  incidentRoutes: [{ path: "status", element: <IncidentStatusPage /> }],
  incidentNav: [{ label: "Incident Status", path: "status", order: 1000 }],
};
