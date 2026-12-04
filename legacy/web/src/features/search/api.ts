import { useQuery } from "@tanstack/react-query";
import type { Schemas } from "../../app/http";
import { useSession } from "../../app/session";

export type SearchHit = Schemas["SearchHit"];

export function useIncidentSearch(code: string, q: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: ["incidents", code, "search", q],
    queryFn: () =>
      http<Schemas["SearchResults"]>("GET", `/incidents/${code}/search?q=${encodeURIComponent(q)}`),
    enabled: q.length > 0,
  });
}
