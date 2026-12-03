import type { Feature } from "../../app/features";
import type { RouteHandle } from "../incidents/IncidentLayout";
import { EvidenceDetailPage } from "./EvidenceDetailPage";
import { EvidenceListPage } from "./EvidenceListPage";
import { EvidenceRedactPage } from "./EvidenceRedactPage";
import { EvidenceUploadPage } from "./EvidenceUploadPage";

export const feature: Feature = {
  incidentRoutes: [
    { path: "evidence", element: <EvidenceListPage /> },
    {
      path: "evidence/new",
      element: <EvidenceUploadPage />,
      handle: { crumb: "Add Evidence" } satisfies RouteHandle,
    },
    {
      path: "evidence/:evidenceCode/redact",
      element: <EvidenceRedactPage />,
      handle: { crumb: "Create Redaction" } satisfies RouteHandle,
    },
    {
      path: "evidence/:evidenceCode",
      element: <EvidenceDetailPage />,
      handle: { crumb: (params) => params.evidenceCode ?? "" } satisfies RouteHandle,
    },
  ],
  incidentNav: [{ label: "Evidence", path: "evidence", order: 300 }],
};
