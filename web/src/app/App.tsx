import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { useState } from "react";
import { createBrowserRouter, type RouteObject, RouterProvider } from "react-router";
import { IncidentLayout } from "../features/incidents/IncidentLayout";
import { features } from "./features";

export function buildRoutes(): RouteObject[] {
  return [
    ...features.flatMap((f) => f.routes ?? []),
    {
      path: "/incidents/:code",
      element: <IncidentLayout />,
      children: features.flatMap((f) => f.incidentRoutes ?? []),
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
