import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { Schemas } from "../../app/http";
import { useSession } from "../../app/session";

export type GraphOut = Schemas["GraphOut"];
export type GraphNode = Schemas["GraphNode"];
export type GraphEdge = Schemas["GraphEdge"];
export type GraphCitation = Schemas["GraphCitation"];

export interface GraphQuery {
  root: string;
  depth: 1 | 2 | 3;
  expand: string[];
  type: string | null;
  since: string | null;
  until: string | null;
  reviewState: "accepted" | "include_proposed";
}

export function useGraph(incident: string, q: GraphQuery) {
  const { http } = useSession();
  const params = new URLSearchParams({ root: q.root, depth: String(q.depth) });
  for (const code of q.expand) params.append("expand", code);
  if (q.type) params.set("type", q.type);
  if (q.since) params.set("since", q.since);
  if (q.until) params.set("until", q.until);
  if (q.reviewState === "accepted") params.set("review_state", "accepted");
  return useQuery({
    queryKey: ["incidents", incident, "graph", params.toString()],
    queryFn: () => http<GraphOut>("GET", `/incidents/${incident}/graph?${params}`),
    placeholderData: keepPreviousData,
  });
}

export function useAddRelationshipCitation(incident: string, relationship: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (body: Schemas["CitationIn"]) =>
      http("POST", `/incidents/${incident}/relationships/${relationship}/citations`, body),
    onSuccess: () => client.invalidateQueries({ queryKey: ["incidents", incident, "graph"] }),
  });
}
