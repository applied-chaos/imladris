import { useEffect, useRef, useState } from "react";
import { Link, useSearchParams } from "react-router";
import { plural, utcMinutes } from "../../app/format";
import { Icon, type IconName } from "../../app/icon";
import { Loading, Work } from "../../app/shell";
import { ConfidenceBadge } from "../findings/marks";
import { SupportTree } from "../findings/SupportChain";
import { useCurrentIncident } from "../incidents/IncidentLayout";
import { type ClaimKind, type ClaimOut, useClaim, useQueue, useReviewActions } from "./api";
import "./review.css";

type Support = NonNullable<ClaimOut["support"]>;

const KIND_LABEL: Record<ClaimKind, string> = {
  finding: "Finding",
  relationship: "Relationship",
  verdict: "Verdict",
  event: "Event",
  reference_link: "Reference link",
  observation: "Observation",
  clock_skew: "Clock Skew",
};
const KIND_ORDER: readonly ClaimKind[] = [
  "finding",
  "relationship",
  "verdict",
  "event",
  "reference_link",
  "observation",
  "clock_skew",
];
const SUPPORT: Record<Support, { icon: IconName; label: string }> = {
  supported: { icon: "fix", label: "Supported" },
  unsupported: { icon: "dr", label: "Unsupported" },
  refuted: { icon: "cocked", label: "Refuted" },
};
function age(iso: string): string {
  const hours = Math.max(0, Math.floor((Date.now() - new Date(iso).getTime()) / 3600_000));
  return hours < 24 ? `${hours}h` : `${Math.floor(hours / 24)}d`;
}

const kindLabel = (kind: ClaimKind) => KIND_LABEL[kind];
const short = (name: string) => name.replace(/^agent:/, "");

function Author(props: { claim: Pick<ClaimOut, "author" | "author_kind">; full?: boolean }) {
  const { author, author_kind } = props.claim;
  if (author_kind !== "agent") return <>{author}</>;
  return (
    <span className="mark">
      <Icon name="i-agent" />
      {props.full ? author : short(author)}
    </span>
  );
}

function SupportMark(props: { claim: ClaimOut }) {
  const support = props.claim.support;
  if (support === null) return <span className="muted">n/a</span>;
  const { icon, label } = SUPPORT[support];
  return (
    <span className={`mark mark--${support}`}>
      <Icon name={icon} />
      {props.claim.counted_links} {label}
    </span>
  );
}

function Detail(props: {
  code: string;
  claim: string;
  canReview: boolean;
  reasonRef: React.RefObject<HTMLTextAreaElement | null>;
  onReject: () => void;
  onAccept: () => void;
  reason: string;
  setReason: (v: string) => void;
  error: string | null;
}) {
  const { data: c, isPending } = useClaim(props.code, props.claim);
  if (isPending || !c) return <Loading what="claim" />;
  const { support_detail: sd } = c;
  const reliance = c.relied_on_by;
  return (
    <>
      <div className="section-head">
        <h2 id="sel-h">
          <span className="code">{c.code}</span> {kindLabel(c.kind)}
        </h2>
        <span className={`review review--${c.review_state}`} style={{ marginLeft: "auto" }}>
          {c.review_state}
        </span>
      </div>
      <p style={{ color: "var(--text-strong)" }}>{c.claim}</p>
      <dl className="legend" style={{ gridTemplateColumns: "auto 1fr" }}>
        <dt>Author</dt>
        <dd>
          <Author claim={c} full />
          {c.author_issuer && <span className="muted"> token issued by {c.author_issuer}</span>}
        </dd>
        <dt>Confidence</dt>
        <dd>
          {c.confidence_label ? (
            <ConfidenceBadge level={c.confidence_label} />
          ) : (
            <span className="muted">n/a</span>
          )}
        </dd>
        {c.support !== null && (
          <>
            <dt>Support</dt>
            <dd>
              <span className={`mark mark--${c.support}`}>
                <Icon name={SUPPORT[c.support].icon} />
                {SUPPORT[c.support].label}
              </span>
            </dd>
          </>
        )}
        <dt>Proposed</dt>
        <dd className="mono">{utcMinutes(c.proposed_at)}</dd>
      </dl>

      {props.canReview && (
        <div className="panel">
          <div className="panel-body section">
            <div className="actions">
              <button className="btn btn--primary" type="button" onClick={props.onAccept}>
                <Icon name="i-check" />
                Accept{" "}
                <kbd className="kbd" style={{ color: "inherit", borderColor: "currentColor" }}>
                  A
                </kbd>
              </button>
              <button className="btn btn--danger" type="button" onClick={props.onReject}>
                <Icon name="i-x" />
                Reject{" "}
                <kbd className="kbd" style={{ color: "inherit", borderColor: "currentColor" }}>
                  R
                </kbd>
              </button>
            </div>
            <div className="field">
              <label htmlFor="reason">Reason (required to reject)</label>
              <textarea
                className="textarea"
                id="reason"
                ref={props.reasonRef}
                style={{ minHeight: 64 }}
                placeholder="Why is this claim wrong or not yet supported?"
                value={props.reason}
                onChange={(e) => props.setReason(e.target.value)}
              />
              <span className="hint">Recorded in History with your name.</span>
              {reliance.length > 0 && (
                <span className="hint reliance">
                  <Icon name="dr" />
                  Rejecting <span className="code">{c.code}</span> flags{" "}
                  {plural(reliance.length, "Finding")} that relies on it:{" "}
                  {reliance.map((f, i) => (
                    <span key={f.code}>
                      {i > 0 && ", "}
                      <Link className="code" to={`/incidents/${props.code}/findings/${f.code}`}>
                        {f.code}
                      </Link>
                    </span>
                  ))}
                </span>
              )}
              {props.error && (
                <span className="error" role="alert">
                  {props.error}
                </span>
              )}
            </div>
          </div>
        </div>
      )}

      {sd !== null && (
        <>
          <div className="section">
            <div className="section-head">
              <h3>Citations</h3>
              <span className="mono muted" style={{ marginLeft: "auto" }}>
                {c.citations.length}
              </span>
            </div>
            <table className="table" aria-label={`Citations of ${c.code}`}>
              <tbody>
                {c.citations.map((cite) => (
                  <tr key={`${cite.code}-${cite.stance}-${cite.locator}`}>
                    <td className="code">{cite.code}</td>
                    <td>
                      <span className={`mark mark--${cite.stance}`}>
                        <Icon name={cite.stance} />
                        {cite.stance}
                      </span>
                    </td>
                    <td>
                      {cite.label}
                      {cite.locator && <span className="muted"> {cite.locator}</span>}
                      {cite.excerpt && <span className="excerpt">{cite.excerpt}</span>}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          <div className="section">
            <div className="section-head">
              <h3>Support chain</h3>
            </div>
            <p className="rule">
              Supported: every supporting Citation traces back to Evidence. Proposed links don't
              count.
            </p>
            <SupportTree support={sd} label={`Support chain of ${c.code}`} />
          </div>
        </>
      )}
    </>
  );
}

export function ReviewQueuePage() {
  const incident = useCurrentIncident();
  const { code } = incident;
  const canReview = incident.your_role !== "viewer";
  const [kind, setKind] = useState("");
  const [agent, setAgent] = useState("");
  const [imported, setImported] = useState("");
  const { data, isPending, error } = useQueue(code, kind, agent, imported);
  const { data: all } = useQueue(code);
  const { accept, reject, acceptMany } = useReviewActions(code);
  const [search] = useSearchParams();
  const [picked, setPicked] = useState<string | null>(search.get("claim"));
  const [checked, setChecked] = useState<ReadonlySet<string>>(new Set());
  const [reason, setReason] = useState("");
  const [localError, setLocalError] = useState<string | null>(null);
  const reasonRef = useRef<HTMLTextAreaElement>(null);

  const items = data?.items ?? [];
  const current = items.find((c) => c.code === picked) ?? items[0];
  const selected = items.filter((c) => checked.has(c.code));
  const weak = selected.filter((c) => c.support !== null && c.support !== "supported");

  const move = (by: number) => {
    if (items.length === 0) return;
    const at = Math.max(
      0,
      items.findIndex((c) => c.code === current?.code),
    );
    const next = items[Math.min(items.length - 1, Math.max(0, at + by))];
    if (next) setPicked(next.code);
  };
  const toggle = (c: string) =>
    setChecked((prev) => {
      const next = new Set(prev);
      if (!next.delete(c)) next.add(c);
      return next;
    });
  const acceptCurrent = () => {
    if (!current) return;
    setLocalError(null);
    accept.mutate(current.code, { onSuccess: () => setReason("") });
  };
  const rejectCurrent = () => {
    if (!current) return;
    if (!reason.trim()) {
      setLocalError("Add a reason to reject.");
      reasonRef.current?.focus();
      return;
    }
    setLocalError(null);
    reject.mutate(
      { claim: current.code, reason: reason.trim() },
      { onSuccess: () => setReason("") },
    );
  };
  const acceptSelected = () => {
    if (weak.length > 0 || selected.length === 0) return;
    acceptMany.mutate(
      selected.map((c) => c.code),
      { onSuccess: () => setChecked(new Set()) },
    );
  };

  // Shortcuts apply to the page, never while typing in a field.
  const keys = useRef({ move, acceptCurrent, rejectCurrent, toggle, current, canReview });
  keys.current = { move, acceptCurrent, rejectCurrent, toggle, current, canReview };
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      const t = e.target as HTMLElement;
      if (["INPUT", "TEXTAREA", "SELECT"].includes(t.tagName) || e.metaKey || e.ctrlKey || e.altKey)
        return;
      const k = keys.current;
      switch (e.key.toLowerCase()) {
        case "j":
          k.move(1);
          break;
        case "k":
          k.move(-1);
          break;
        case "x":
          if (k.canReview && k.current) k.toggle(k.current.code);
          break;
        case "a":
          if (k.canReview) k.acceptCurrent();
          break;
        case "r":
          if (k.canReview) k.rejectCurrent();
          break;
      }
    };
    document.addEventListener("keydown", onKey);
    return () => document.removeEventListener("keydown", onKey);
  }, []);

  const counts: Record<string, number> = all?.counts ?? { all: 0 };
  const shownError =
    localError ?? (accept.error ?? reject.error ?? acceptMany.error)?.message ?? null;

  const aside = (
    <aside className="aside review-aside" aria-labelledby="sel-h">
      {current ? (
        <Detail
          code={code}
          claim={current.code}
          canReview={canReview}
          reasonRef={reasonRef}
          onAccept={acceptCurrent}
          onReject={rejectCurrent}
          reason={reason}
          setReason={setReason}
          error={shownError}
        />
      ) : (
        <h2 id="sel-h" className="sr">
          No claim selected
        </h2>
      )}
    </aside>
  );

  const status = (
    <>
      <b>{current?.code ?? code}</b>
      {current && (
        <>
          <span>
            {kindLabel(current.kind)} proposed by {current.author}
          </span>
          <span>
            {current.support === null
              ? "No Citations needed"
              : `${plural(current.counted_links, "Citation")} · ${SUPPORT[current.support].label}`}
          </span>
        </>
      )}
      {canReview && (
        <span className="end">
          {selected.length} of {items.length} selected
          {weak.length > 0 ? " · Accept disabled" : ""}
        </span>
      )}
    </>
  );

  return (
    <Work aside={aside} status={status} mainClassName="review-page">
      <div className="head">
        <div className="head-text">
          <h1>{plural(data?.counts.all ?? 0, "proposed claim")} to review</h1>
        </div>
      </div>

      <div className="filters" role="group" aria-label="Filters">
        <div className="field">
          <span className="label" id="kind-l">
            Claim kind
          </span>
          <div className="chips" role="group" aria-labelledby="kind-l">
            <button
              className="chip"
              type="button"
              aria-pressed={kind === ""}
              onClick={() => setKind("")}
            >
              All <span className="mono">{counts.all}</span>
            </button>
            {KIND_ORDER.filter((k) => (counts[k] ?? 0) > 0 || k === kind).map((k) => (
              <button
                key={k}
                className="chip"
                type="button"
                aria-pressed={k === kind}
                onClick={() => setKind(k)}
              >
                {kindLabel(k)} <span className="mono">{counts[k] ?? 0}</span>
              </button>
            ))}
          </div>
        </div>
        <div className="field">
          <label htmlFor="f-agent">Agent</label>
          <select
            className="select"
            id="f-agent"
            value={agent}
            onChange={(e) => setAgent(e.target.value)}
          >
            <option value="">All Agents</option>
            {(all?.agents ?? []).map((a) => (
              <option key={a.name} value={a.name}>
                {a.name} ({a.count})
              </option>
            ))}
          </select>
        </div>
        <div className="field">
          <label htmlFor="f-import">Import</label>
          <select
            className="select"
            id="f-import"
            value={imported}
            onChange={(e) => setImported(e.target.value)}
          >
            <option value="">All Imports</option>
            {(all?.imports ?? []).map((i) => (
              <option key={i.code} value={i.code}>
                {i.code} ({i.count})
              </option>
            ))}
            <option value="none">No Import ({all?.without_import ?? 0})</option>
          </select>
        </div>
      </div>

      {canReview && (
        <div className="bulk" role="group" aria-label="Bulk review">
          <span className="mono">{selected.length} selected</span>
          <button
            className="btn"
            type="button"
            aria-disabled={weak.length > 0 || selected.length === 0}
            aria-describedby={weak.length > 0 ? "bulk-why" : undefined}
            onClick={acceptSelected}
          >
            <Icon name="i-check" />
            Accept {selected.length} selected
          </button>
          {weak.length > 0 && (
            <span className="why" id="bulk-why">
              <Icon name="dr" />
              {weak.map((c) => c.code).join(", ")} {weak.length === 1 ? "is" : "are"} Unsupported.
              Add a Citation or deselect {weak.length === 1 ? "it" : "them"}.
            </span>
          )}
          <button
            className="btn btn--quiet"
            type="button"
            style={{ marginLeft: "auto" }}
            onClick={() => setChecked(new Set())}
          >
            Clear selection
          </button>
        </div>
      )}

      {error && (
        <div className="empty" role="alert">
          <h3>Could not load the review queue</h3>
          <p>{error.message}</p>
        </div>
      )}
      {isPending && <Loading what="proposed claims" />}
      {data && items.length === 0 && (
        <div className="empty">
          <h3>Nothing is waiting for review.</h3>
          <p>Claims proposed by Agents appear here until a human accepts or rejects them.</p>
        </div>
      )}
      {items.length > 0 && (
        <table className="table" aria-label="Proposed claims">
          <thead>
            <tr>
              {canReview && (
                <th scope="col">
                  <input
                    type="checkbox"
                    aria-label="Select all"
                    checked={selected.length === items.length}
                    onChange={(e) =>
                      setChecked(e.target.checked ? new Set(items.map((c) => c.code)) : new Set())
                    }
                  />
                </th>
              )}
              <th scope="col">Code</th>
              <th scope="col">Kind</th>
              <th scope="col">Claim</th>
              <th scope="col">Author</th>
              <th scope="col">Import</th>
              <th scope="col">Citations</th>
              <th scope="col">Confidence</th>
              <th scope="col" className="num" aria-sort="ascending">
                Age
              </th>
            </tr>
          </thead>
          <tbody>
            {items.map((c) => (
              <tr
                key={c.code}
                className="is-proposed"
                aria-selected={c.code === current?.code}
                onClick={() => setPicked(c.code)}
              >
                {canReview && (
                  <td>
                    <input
                      type="checkbox"
                      aria-label={`Select ${c.code}`}
                      checked={checked.has(c.code)}
                      onClick={(e) => e.stopPropagation()}
                      onChange={() => toggle(c.code)}
                    />
                  </td>
                )}
                <td className="code">{c.code}</td>
                <td>{kindLabel(c.kind)}</td>
                <td className="claim">{c.claim}</td>
                <td>
                  <Author claim={c} />
                </td>
                <td className={c.import_code ? "code" : "muted"}>
                  {c.import_code ? (
                    <Link to={`/incidents/${code}/imports/${c.import_code}`}>{c.import_code}</Link>
                  ) : (
                    "none"
                  )}
                </td>
                <td>
                  <SupportMark claim={c} />
                </td>
                <td>
                  {c.confidence_label ? (
                    <ConfidenceBadge level={c.confidence_label} />
                  ) : (
                    <span className="muted">n/a</span>
                  )}
                </td>
                <td className="num" title={utcMinutes(c.proposed_at)}>
                  {age(c.proposed_at)}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}

      <p className="hints" role="note" aria-label="Keyboard shortcuts">
        <span>
          <kbd className="kbd">J</kbd> next
        </span>
        <span>
          <kbd className="kbd">K</kbd> previous
        </span>
        {canReview && (
          <>
            <span>
              <kbd className="kbd">A</kbd> accept
            </span>
            <span>
              <kbd className="kbd">R</kbd> reject
            </span>
            <span>
              <kbd className="kbd">X</kbd> select row
            </span>
          </>
        )}
      </p>
    </Work>
  );
}
