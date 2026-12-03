import { type FormEvent, useEffect, useId, useRef, useState } from "react";
import { Link, useParams } from "react-router";
import { plural, utcMinutes } from "../../app/format";
import { Icon } from "../../app/icon";
import { Loading, Work } from "../../app/shell";
import { useEvidence, useEvidenceList } from "../evidence/api";
import { shortHash } from "../evidence/format";
import { useCurrentIncident } from "../incidents/IncidentLayout";
import {
  type FindingCitationOut,
  type FindingDetail,
  useAttackLinks,
  useAttackPatternSearch,
  useCite,
  useEditFinding,
  useEventChoices,
  useFinding,
  useFindings,
  useLinkAttackPattern,
  useRejectFinding,
  useRelationships,
  useReliance,
  useUncite,
  useUnlinkAttackPattern,
} from "./api";
import { CONFIDENCE_CHOICES, CONFIDENCE_VALUE, type ConfidenceChoice, choiceOf } from "./format";
import { AuthorMark, ConfidenceBadge, ReviewMark, StanceMark, SupportMark } from "./marks";
import { SupportChain } from "./SupportChain";
import { citesNoEvidence, findNode } from "./support-tree";
import "../evidence/evidence.css";
import "./findings.css";

type Tab = "citations" | "cited-by" | "history";

function Callouts(props: {
  detail: FindingDetail;
  base: string;
  onCite: () => void;
  canEdit: boolean;
}) {
  const { detail } = props;
  const { support } = detail;
  const refuters = support.refuted_by.map((r) => r.code);
  const chains = support.problems;
  return (
    <>
      {refuters.length > 0 && (
        <div className="callout callout--refutes">
          <Icon name="cocked" style={{ color: "var(--refutes)" }} />
          <div>
            {support.refuted ? (
              <>
                <strong>
                  {refuters.join(", ")} {refuters.length === 1 ? "refutes" : "refute"} this Finding.
                </strong>{" "}
                <span className="muted">
                  The refuting Citations outweigh the supporting ones. Add a Citation that answers{" "}
                  {refuters.length === 1 ? "it" : "them"}.
                </span>
              </>
            ) : (
              <>
                <strong>
                  {plural(refuters.length, "Citation")}{" "}
                  {refuters.length === 1 ? "refutes" : "refute"} this Finding.
                </strong>{" "}
                <span className="muted">
                  {refuters.join(", ")}. Supported still holds because every supporting chain ends
                  in Evidence; resolve or answer the refutation before the Report.
                </span>
              </>
            )}
          </div>
        </div>
      )}
      {!support.supported && (
        <div className="callout callout--warn">
          <Icon name="dr" style={{ color: "var(--warn)" }} />
          <div className="section">
            <div>
              <strong>
                Unsupported: {chains.length === 1 ? "1 chain does" : `${chains.length} chains do`}{" "}
                not end in Evidence.
              </strong>{" "}
              <span className="muted">
                A Finding is Supported only when every chain ends in Evidence, with no cycle and no
                rejected link. The Report cannot include {detail.code} until they are fixed.
              </span>
            </div>
            <ol className="chain">
              {chains.map((p) => {
                const last = p.path[p.path.length - 1] ?? detail.code;
                const arrow = p.path.join(" → ");
                return (
                  <li key={`${p.kind}-${arrow}`}>
                    <span className="path">
                      {p.kind === "cycle" ? (
                        <>
                          <span className="gap">Cycle</span>: {arrow}
                        </>
                      ) : p.kind === "no_evidence" ? (
                        <>
                          {arrow} → <span className="gap">no Evidence</span>
                        </>
                      ) : (
                        <>
                          {arrow} <span className="gap">({p.kind})</span>
                        </>
                      )}
                    </span>
                    <span className="why">{p.detail}</span>
                    {p.kind === "proposed" && last.startsWith("RL-") && props.canEdit && (
                      <Link
                        className="btn btn--sm"
                        to={`${props.base.replace(/\/findings$/, "")}/review?claim=${last}`}
                      >
                        Review {last}
                      </Link>
                    )}
                    {p.kind === "no_evidence" &&
                      props.canEdit &&
                      (last === detail.code ? (
                        <button className="btn btn--sm" type="button" onClick={props.onCite}>
                          Cite Evidence on {last}
                        </button>
                      ) : (
                        last.startsWith("FD-") && (
                          <Link className="btn btn--sm" to={`${props.base}/${last}`}>
                            Cite Evidence on {last}
                          </Link>
                        )
                      ))}
                  </li>
                );
              })}
            </ol>
          </div>
        </div>
      )}
    </>
  );
}

function CitationRows(props: {
  detail: FindingDetail;
  code: string;
  selected: string;
  onSelect: (code: string) => void;
  canEdit: boolean;
}) {
  const { detail } = props;
  const evidenceBase = `/incidents/${props.code}/evidence`;
  const uncite = useUncite(props.code, detail.code);
  const rows = detail.citations;
  return (
    <>
      <table className="table cit" aria-label="Citations">
        <thead>
          <tr>
            <th scope="col">Code</th>
            <th scope="col">Stance</th>
            <th scope="col">Target and locator</th>
            <th scope="col">Review State</th>
            <th scope="col">Author</th>
            <th scope="col" className="num">
              sha256
            </th>
          </tr>
        </thead>
        <tbody>
          {rows.map((c: FindingCitationOut) => (
            <tr
              key={c.id}
              aria-selected={c.target === props.selected}
              className={c.review_state === "proposed" ? "is-proposed" : undefined}
            >
              <td className="code">
                <button type="button" className="linkbtn" onClick={() => props.onSelect(c.target)}>
                  {c.target}
                </button>
              </td>
              <td>
                <StanceMark stance={c.stance} />
              </td>
              <td>
                {c.restricted ? (
                  <span className="muted">Restricted Evidence</span>
                ) : c.kind === "evidence" ? (
                  <Link to={`${evidenceBase}/${c.target}`}>{c.label}</Link>
                ) : c.kind === "finding" ? (
                  <Link to={`/incidents/${props.code}/findings/${c.target}`}>{c.label}</Link>
                ) : c.kind === "event" ? (
                  <>
                    Event <code>{c.label}</code>
                  </>
                ) : (
                  <>
                    Relationship <code>{c.label}</code>
                  </>
                )}
                {c.locator && (
                  <>
                    {" "}
                    <span className="muted">{c.locator}</span>
                  </>
                )}
                {c.kind === "evidence" && !c.restricted && c.excerpt && (
                  <span className="excerpt" title={c.excerpt}>
                    {c.excerpt}
                  </span>
                )}
                {c.kind !== "evidence" && (
                  <span className="excerpt" title={c.note}>
                    {c.note}
                  </span>
                )}
                {props.canEdit && (
                  <button
                    className="btn btn--sm"
                    type="button"
                    aria-label={`Withdraw ${c.target}`}
                    disabled={uncite.isPending}
                    onClick={() => uncite.mutate(c.id)}
                  >
                    Withdraw
                  </button>
                )}
              </td>
              <td>
                <ReviewMark state={c.review_state} />
              </td>
              <td>
                <AuthorMark name={c.author} kind={c.author_kind} />
              </td>
              <td className="hash num">
                {c.kind === "evidence" && c.sha256 ? (
                  shortHash(c.sha256)
                ) : c.review_state === "proposed" ? (
                  <Link
                    className="btn btn--sm"
                    to={`/incidents/${props.code}/review?claim=${c.target}`}
                  >
                    Review
                  </Link>
                ) : citesNoEvidence(detail.support.tree, c.target) ? (
                  <span className="nohash">
                    <Icon name="dr" />
                    cites no Evidence
                  </span>
                ) : (
                  <span className="muted">via Evidence</span>
                )}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
      {rows.length === 0 && <p className="muted">{detail.code} cites nothing yet.</p>}
      {uncite.error && (
        <p className="error" role="alert">
          {uncite.error.message}
        </p>
      )}
    </>
  );
}

function AttackPatterns(props: { code: string; finding: string; canEdit: boolean }) {
  const { data: links = [] } = useAttackLinks(props.code, props.finding);
  const link = useLinkAttackPattern(props.code, props.finding);
  const unlink = useUnlinkAttackPattern(props.code, props.finding);
  const [q, setQ] = useState("");
  const { data: found } = useAttackPatternSearch(q);
  const linked = new Set(links.map((l) => l.reference.code));
  const choices = (found?.items ?? []).filter((i) => !linked.has(i.code));

  return (
    <section className="section" aria-labelledby="ap-h">
      <div className="section-head">
        <h2 id="ap-h">Attack Patterns</h2>
        <span className="muted mono">{links.length}</span>
      </div>
      {links.length === 0 ? (
        <p className="muted">
          No Attack Pattern related. A <code>uses</code> Relationship says this Finding shows it.
        </p>
      ) : (
        <table className="table" aria-label="Attack Patterns">
          <thead>
            <tr>
              <th scope="col">ATT&CK id</th>
              <th scope="col">Name</th>
              <th scope="col">Review State</th>
              <th scope="col">
                <span className="sr">Actions</span>
              </th>
            </tr>
          </thead>
          <tbody>
            {links.map((l) => (
              <tr key={l.code}>
                <td className="code">{l.reference.external_id ?? l.reference.code}</td>
                <td>{l.reference.name}</td>
                <td>
                  <span
                    className={
                      l.review_state === "accepted" ? "review" : `review review--${l.review_state}`
                    }
                  >
                    {l.review_state}
                  </span>
                </td>
                <td>
                  {props.canEdit && (
                    <button
                      className="btn btn--sm"
                      type="button"
                      aria-label={`Remove ${l.reference.name}`}
                      disabled={unlink.isPending}
                      onClick={() => unlink.mutate(l.code)}
                    >
                      Remove
                    </button>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      {props.canEdit && (
        <div className="field">
          <label htmlFor="ap-q">Relate an Attack Pattern</label>
          <input
            className="input"
            id="ap-q"
            type="search"
            placeholder="Name or ATT&CK id, for example T1110.003"
            value={q}
            onChange={(e) => setQ(e.target.value)}
          />
          {choices.length > 0 && (
            <ul className="refs">
              {choices.map((i) => (
                <li key={i.code}>
                  <span className="code">{i.external_id}</span>
                  <span>{i.name}</span>
                  <button
                    className="btn btn--sm"
                    type="button"
                    disabled={link.isPending}
                    onClick={async () => {
                      await link.mutateAsync(i.code);
                      setQ("");
                    }}
                  >
                    Link {i.external_id}
                  </button>
                </li>
              ))}
            </ul>
          )}
          {link.error && (
            <span className="error" role="alert">
              {link.error.message}
            </span>
          )}
        </div>
      )}
    </section>
  );
}

function CitedByTab(props: { detail: FindingDetail; code: string }) {
  if (props.detail.cited_by.length === 0)
    return <p className="muted">No Finding cites {props.detail.code}.</p>;
  return (
    <table className="table" aria-label="Cited by">
      <thead>
        <tr>
          <th scope="col">Code</th>
          <th scope="col">Statement</th>
          <th scope="col">Stance</th>
        </tr>
      </thead>
      <tbody>
        {props.detail.cited_by.map((c) => (
          <tr key={c.code}>
            <td className="code">
              <Link to={`/incidents/${props.code}/findings/${c.code}`}>{c.code}</Link>
            </td>
            <td>{c.statement}</td>
            <td>
              <StanceMark stance={c.stance} />
            </td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}

function HistoryTab(props: { detail: FindingDetail }) {
  return (
    <table className="table" aria-label="History">
      <thead>
        <tr>
          <th scope="col" className="num">
            When (UTC)
          </th>
          <th scope="col">Author</th>
          <th scope="col">Change</th>
        </tr>
      </thead>
      <tbody>
        {props.detail.history.map((e) => (
          <tr key={`${e.occurred_at}-${e.entity}-${e.action}`}>
            <td className="num">{utcMinutes(e.occurred_at)}</td>
            <td>{e.author}</td>
            <td>
              {e.entity} {e.action}
            </td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}

function RejectPanel(props: {
  detail: FindingDetail;
  code: string;
  canEdit: boolean;
  reasonRef: React.RefObject<HTMLTextAreaElement | null>;
}) {
  const uid = useId();
  const { code } = props.detail;
  const { data } = useReliance(props.code, code, true);
  const reject = useRejectFinding(props.code, code);
  const [reason, setReason] = useState("");
  const reliant = data?.relied_on_by ?? [];

  function submit(e: FormEvent) {
    e.preventDefault();
    reject.mutate(reason.trim(), { onSuccess: () => setReason("") });
  }

  return (
    <section className="section" aria-labelledby="rej-h">
      <div className="section-head">
        <h2 id="rej-h">If you reject {code}</h2>
      </div>
      <div className="panel">
        <form className="panel-body section" onSubmit={submit}>
          <p>
            Rejecting a Finding flags every Finding that relies on it for review. Nothing is
            deleted; {code} stays in History as rejected.
          </p>
          {reliant.length > 0 && (
            <ul className="rejects">
              {reliant.map((f) => (
                <li key={f.code}>
                  <Link className="code" to={`/incidents/${props.code}/findings/${f.code}`}>
                    {f.code}
                  </Link>
                  <span>{f.statement}</span>
                </li>
              ))}
            </ul>
          )}
          <p className="muted">
            {data
              ? `${plural(reliant.length, "Finding")} ${reliant.length === 1 ? "relies" : "rely"} on ${code}.`
              : "Checking what relies on it."}
          </p>
          {props.canEdit && (
            <>
              <div className="field">
                <label htmlFor={`${uid}-r`}>Reason (required to reject)</label>
                <textarea
                  className="textarea"
                  id={`${uid}-r`}
                  ref={props.reasonRef}
                  value={reason}
                  onChange={(e) => setReason(e.target.value)}
                />
              </div>
              {reject.error && (
                <p className="error" role="alert">
                  {reject.error.message}
                </p>
              )}
              <div>
                <button
                  className="btn btn--danger"
                  type="submit"
                  disabled={!reason.trim() || reject.isPending}
                >
                  Confirm rejection
                </button>
              </div>
            </>
          )}
        </form>
      </div>
    </section>
  );
}

function CitePanel(props: { detail: FindingDetail; code: string; onDone: () => void }) {
  const uid = useId();
  const { data: evidence = [] } = useEvidenceList(props.code);
  const { data: relationships = [] } = useRelationships(props.code);
  const { data: events = [] } = useEventChoices(props.code);
  const { data: findings } = useFindings(props.code, "all");
  const cite = useCite(props.code, props.detail.code);
  const [target, setTarget] = useState("");
  const [stance, setStance] = useState<"supports" | "refutes">("supports");
  const [locator, setLocator] = useState("");
  const [excerpt, setExcerpt] = useState("");

  function submit(e: FormEvent) {
    e.preventDefault();
    cite.mutate({ target, stance, locator, excerpt }, { onSuccess: props.onDone });
  }

  return (
    <form className="cit-form section" onSubmit={submit} aria-label="Add Citation">
      <div className="field wide">
        <label htmlFor={`${uid}-t`}>Cite</label>
        <select
          className="select"
          id={`${uid}-t`}
          value={target}
          required
          onChange={(e) => setTarget(e.target.value)}
        >
          <option value="">Choose Evidence, a Relationship, an Event or a Finding</option>
          <optgroup label="Evidence">
            {evidence.map((e) => (
              <option key={e.code} value={e.code}>
                {e.view === "full" ? `${e.code} ${e.title}` : e.code}
              </option>
            ))}
          </optgroup>
          <optgroup label="Relationships">
            {relationships.map((r) => (
              <option key={r.code} value={r.code}>
                {`${r.code} ${r.source.code} ${r.type} ${r.target.code}`}
              </option>
            ))}
          </optgroup>
          <optgroup label="Events">
            {events.map((e) => (
              <option key={e.code} value={e.code}>
                {`${e.code} ${e.description}`}
              </option>
            ))}
          </optgroup>
          <optgroup label="Findings">
            {(findings?.items ?? [])
              .filter((f) => f.code !== props.detail.code)
              .map((f) => (
                <option key={f.code} value={f.code}>
                  {`${f.code} ${f.statement}`}
                </option>
              ))}
          </optgroup>
        </select>
      </div>
      <div className="field">
        <span className="label">Stance</span>
        <div className="radios" role="radiogroup" aria-label="Stance">
          {(["supports", "refutes"] as const).map((s) => (
            <label key={s}>
              <input
                type="radio"
                name={`${uid}-stance`}
                checked={stance === s}
                onChange={() => setStance(s)}
              />
              {s}
            </label>
          ))}
        </div>
      </div>
      <div className="field">
        <label htmlFor={`${uid}-l`}>Locator</label>
        <input
          className="input"
          id={`${uid}-l`}
          value={locator}
          maxLength={500}
          placeholder="Line range, offset or record id"
          onChange={(e) => setLocator(e.target.value)}
        />
      </div>
      <div className="field wide">
        <label htmlFor={`${uid}-x`}>Excerpt</label>
        <textarea
          className="input"
          id={`${uid}-x`}
          value={excerpt}
          maxLength={5000}
          rows={2}
          onChange={(e) => setExcerpt(e.target.value)}
        />
      </div>
      {cite.error && (
        <p className="error wide" role="alert">
          {cite.error.message}
        </p>
      )}
      <div className="actions">
        <button className="btn btn--primary" type="submit" disabled={cite.isPending}>
          Save Citation
        </button>
        <button className="btn" type="button" onClick={props.onDone}>
          Cancel
        </button>
      </div>
    </form>
  );
}

function EditPanel(props: { detail: FindingDetail; code: string; onDone: () => void }) {
  const uid = useId();
  const { detail } = props;
  const edit = useEditFinding(props.code, detail.code);
  const initial = choiceOf(detail.confidence_label);
  const [statement, setStatement] = useState(detail.statement);
  const [narrative, setNarrative] = useState(detail.narrative);
  const [confidence, setConfidence] = useState<ConfidenceChoice>(initial);

  function submit(e: FormEvent) {
    e.preventDefault();
    edit.mutate(
      {
        statement,
        narrative,
        ...(confidence !== initial && { confidence: CONFIDENCE_VALUE[confidence] }),
      },
      { onSuccess: props.onDone },
    );
  }

  return (
    <form className="cit-form section" onSubmit={submit} aria-label="Edit statement">
      <div className="field wide">
        <label htmlFor={`${uid}-s`}>Statement</label>
        <input
          className="input"
          id={`${uid}-s`}
          value={statement}
          required
          maxLength={300}
          onChange={(e) => setStatement(e.target.value)}
        />
      </div>
      <div className="field wide">
        <label htmlFor={`${uid}-n`}>Narrative</label>
        <textarea
          className="input"
          id={`${uid}-n`}
          value={narrative}
          rows={4}
          onChange={(e) => setNarrative(e.target.value)}
        />
      </div>
      <div className="field wide">
        <span className="label">Confidence</span>
        <div className="radios" role="radiogroup" aria-label="Confidence">
          {CONFIDENCE_CHOICES.map((c) => (
            <label key={c}>
              <input
                type="radio"
                name={`${uid}-conf`}
                checked={confidence === c}
                onChange={() => setConfidence(c)}
              />
              {c}
            </label>
          ))}
        </div>
      </div>
      {edit.error && (
        <p className="error wide" role="alert">
          {edit.error.message}
        </p>
      )}
      <div className="actions">
        <button className="btn btn--primary" type="submit" disabled={edit.isPending}>
          Save
        </button>
        <button className="btn" type="button" onClick={props.onDone}>
          Cancel
        </button>
      </div>
    </form>
  );
}

function SelectedPanel(props: { detail: FindingDetail; code: string; selected: string }) {
  const { detail, selected } = props;
  const node = findNode(detail.support.tree, selected);
  const refutation = detail.support.refuted_by.find((r) => r.code === selected);
  const kind = node?.kind ?? refutation?.kind ?? "evidence";
  const label = node?.label ?? refutation?.label ?? "";
  const cited = detail.citations.find((c) => c.target === selected);
  const { data: evidence } = useEvidence(props.code, selected, kind === "evidence");
  const evidenceBase = `/incidents/${props.code}/evidence/${selected}`;
  return (
    <div className="panel">
      <div className="panel-head">
        <span className="code">{selected}</span>
        <span className="muted">selected</span>
      </div>
      <div className="panel-body section">
        {kind === "evidence" ? (
          <>
            {cited?.excerpt && (
              <p className="mono" style={{ fontSize: "var(--t-xs)" }}>
                {cited.excerpt}
              </p>
            )}
            {!cited?.excerpt && label && <p>{label}</p>}
            {evidence?.view === "full" && (
              <dl className="legend" style={{ gridTemplateColumns: "auto 1fr" }}>
                <dt>Collected</dt>
                <dd className="mono">
                  {utcMinutes(evidence.collected_at)} · {evidence.collected_by}
                </dd>
                <dt>Source</dt>
                <dd>{evidence.source_system || "not recorded"}</dd>
                <dt>Custody</dt>
                <dd>
                  {plural(evidence.custody_entries, "entry", "entries")} ·{" "}
                  <Link to={evidenceBase}>view Chain of Custody</Link>
                </dd>
              </dl>
            )}
            {evidence?.view === "restricted" && (
              <p className="muted">Restricted Evidence: details are limited to named members.</p>
            )}
          </>
        ) : (
          <>
            <p>{label}</p>
            {kind === "finding" && (
              <Link to={`/incidents/${props.code}/findings/${selected}`}>Open {selected}</Link>
            )}
          </>
        )}
      </div>
    </div>
  );
}

export function FindingPage() {
  const incident = useCurrentIncident();
  const { findingCode = "" } = useParams();
  const base = `/incidents/${incident.code}/findings`;
  const { data: detail, error } = useFinding(incident.code, findingCode);
  const [tab, setTab] = useState<Tab>("citations");
  const [mode, setMode] = useState<"cite" | "edit" | null>(null);
  const { data: outcome } = useReliance(incident.code, findingCode, true);
  const reasonRef = useRef<HTMLTextAreaElement>(null);
  const [picked, setPicked] = useState<string | null>(null);
  const canEdit = incident.your_role !== "viewer";

  useEffect(() => {
    const open = () => {
      if (location.hash === "#how-support")
        (document.getElementById("how-support") as HTMLDetailsElement | null)?.setAttribute(
          "open",
          "",
        );
    };
    addEventListener("hashchange", open);
    return () => removeEventListener("hashchange", open);
  }, []);

  if (error)
    return (
      <Work status={<b>{incident.code}</b>}>
        <div className="empty" role="alert">
          <h3>Could not load {findingCode}</h3>
          <p>{error.message}</p>
        </div>
      </Work>
    );
  if (!detail)
    return (
      <Work status={<b>{incident.code}</b>}>
        <Loading what="Finding" />
      </Work>
    );

  const selected = picked ?? detail.citations[0]?.target ?? detail.code;
  const tabs: { id: Tab; label: string; n: number }[] = [
    { id: "citations", label: "Citations", n: detail.citations.length },
    { id: "cited-by", label: "Cited by", n: detail.cited_by.length },
    { id: "history", label: "History", n: detail.history.length },
  ];

  return (
    <Work
      status={
        <>
          <b>{selected}</b>
          <span>{detail.statement}</span>
          <span className="end">{detail.state}</span>
        </>
      }
      aside={
        <SupportChain detail={detail} selected={selected} onSelect={setPicked}>
          <SelectedPanel detail={detail} code={incident.code} selected={selected} />
        </SupportChain>
      }
    >
      <div className="head">
        <div className="head-text">
          <h1>
            <span className="code">{detail.code}</span> {detail.statement}
          </h1>
        </div>
        {canEdit && (
          <div className="head-actions">
            <button
              className="btn"
              type="button"
              onClick={() => setMode(mode === "edit" ? null : "edit")}
            >
              Edit statement
            </button>
            <button
              className="btn btn--danger"
              type="button"
              onClick={() => reasonRef.current?.focus()}
            >
              Reject Finding
            </button>
            <button
              className="btn btn--primary"
              type="button"
              onClick={() => setMode(mode === "cite" ? null : "cite")}
            >
              <Icon name="i-plus" />
              Add Citation
            </button>
          </div>
        )}
      </div>

      <dl className="facts">
        <div>
          <dt>Support</dt>
          <dd>
            <SupportMark state={detail.state} />
          </dd>
        </div>
        <div>
          <dt>Confidence</dt>
          <dd>
            <ConfidenceBadge level={detail.confidence_label} />
          </dd>
        </div>
        <div>
          <dt>Review State</dt>
          <dd>
            <ReviewMark state={detail.review_state} />
            {outcome?.reviewed_by && (
              <span className="muted">
                {" "}
                by {outcome.reviewed_by}
                {outcome.reason ? `: ${outcome.reason}` : ""}
              </span>
            )}
          </dd>
        </div>
        <div>
          <dt>Author</dt>
          <dd>
            <AuthorMark name={detail.created_by} kind={detail.author_kind} />
          </dd>
        </div>
        <div className="end">
          <dt>Updated</dt>
          <dd className="mono">{utcMinutes(detail.updated_at)}</dd>
        </div>
      </dl>

      {detail.narrative && <p>{detail.narrative}</p>}

      {mode === "edit" && (
        <EditPanel detail={detail} code={incident.code} onDone={() => setMode(null)} />
      )}
      {mode === "cite" && (
        <CitePanel detail={detail} code={incident.code} onDone={() => setMode(null)} />
      )}

      <Callouts detail={detail} base={base} canEdit={canEdit} onCite={() => setMode("cite")} />

      <section className="section" aria-labelledby="cit">
        <nav className="tabs" aria-label="Finding sections">
          {tabs.map((t) => (
            <a
              key={t.id}
              id={t.id === "citations" ? "cit" : undefined}
              href={`#${t.id}`}
              aria-current={tab === t.id ? "page" : undefined}
              onClick={(e) => {
                e.preventDefault();
                setTab(t.id);
              }}
            >
              {t.label}
              <span className="n">{t.n}</span>
            </a>
          ))}
        </nav>
        {tab === "citations" && (
          <CitationRows
            detail={detail}
            code={incident.code}
            selected={selected}
            onSelect={setPicked}
            canEdit={canEdit}
          />
        )}
        {tab === "cited-by" && <CitedByTab detail={detail} code={incident.code} />}
        {tab === "history" && <HistoryTab detail={detail} />}
      </section>

      <AttackPatterns code={incident.code} finding={detail.code} canEdit={canEdit} />
      <RejectPanel detail={detail} code={incident.code} canEdit={canEdit} reasonRef={reasonRef} />
    </Work>
  );
}
