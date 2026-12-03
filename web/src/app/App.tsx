import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { type ReactNode, useState } from "react";
import { createBrowserRouter, type RouteObject, RouterProvider } from "react-router";
import { IncidentLayout } from "../features/incidents/IncidentLayout";
import { featureEntries } from "./features";
import { FeatureScope } from "./shell";

function scoped(name: string, routes: RouteObject[] = []): RouteObject[] {
  const wrap = (element: ReactNode) =>
    element ? <FeatureScope name={name}>{element}</FeatureScope> : element;
  return routes.map((r): RouteObject => {
    if (r.index) return { ...r, element: wrap(r.element) };
    return { ...r, element: wrap(r.element), children: scoped(name, r.children) };
  });
}

export function buildRoutes(): RouteObject[] {
  return [
    ...featureEntries.flatMap((e) => scoped(e.name, e.feature.routes)),
    {
      path: "/incidents/:code",
      element: <IncidentLayout />,
      children: featureEntries.flatMap((e) => scoped(e.name, e.feature.incidentRoutes)),
    },
  ];
}

export function App() {
  const [router] = useState(() => createBrowserRouter(buildRoutes()));
  const [queryClient] = useState(() => new QueryClient());
  return (
    <QueryClientProvider client={queryClient}>
      <RouterProvider router={router} />
    </QueryClientProvider>
  );
}
