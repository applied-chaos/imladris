import type { Feature } from "../../app/features";
import { useQueue } from "./api";
import { ReviewQueuePage } from "./ReviewQueuePage";

function ProposedCount(props: { code: string }) {
  const { data } = useQueue(props.code);
  const n = data?.counts.all ?? 0;
  if (n === 0) return null;
  return (
    <span className="count" role="img" aria-label={`${n} proposed`}>
      {n}
    </span>
  );
}

export const feature: Feature = {
  incidentRoutes: [{ path: "review", element: <ReviewQueuePage /> }],
  incidentNav: [{ label: "Review queue", path: "review", order: 600, badge: ProposedCount }],
};
