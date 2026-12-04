import type { Feature } from "../../app/features";
import { ReferenceDataPage } from "./ReferenceDataPage";

export const feature: Feature = {
  routes: [{ path: "/reference-data", element: <ReferenceDataPage /> }],
  globalNav: [{ label: "Reference Data", to: "/reference-data", order: 100 }],
};
