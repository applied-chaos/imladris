import type { Feature } from "../../app/features";
import { ReportPage } from "./ReportPage";

export const feature: Feature = {
  incidentRoutes: [{ path: "report", element: <ReportPage /> }],
  incidentNav: [{ label: "Report", path: "report", order: 800 }],
};
