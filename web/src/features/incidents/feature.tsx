import { Navigate } from "react-router";
import type { Feature } from "../../app/features";
import { IncidentListPage } from "./IncidentListPage";
import { MembersPage } from "./MembersPage";

export const feature: Feature = {
  routes: [{ path: "/", element: <IncidentListPage /> }],
  incidentRoutes: [
    { index: true, element: <Navigate to="members" replace /> },
    { path: "members", element: <MembersPage /> },
  ],
  incidentNav: [{ label: "Members", path: "members", order: 900 }],
};
