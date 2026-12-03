import { type FormEvent, useState } from "react";
import { Link } from "react-router";
import { Icon } from "../../app/icon";
import { useSession } from "../../app/session";
import type { EvidenceView } from "../evidence/api";
import { useAddVerdict, type VerdictOut } from "./api";
import { CitationEditor, emptyCitation, toCitationIn } from "./CitationEditor";
import { CONFIDENCE_LABELS, CONFIDENCE_VALUE, type ConfidenceLabel } from "./format";
import type { CitationDraft } from "./RelationshipFields";

const VERDICTS = ["malicious", "suspicious", "benign", "unknown"] as const;

function Review(props: { state: VerdictOut["review_state"] }) {
  const cls = props.state === "proposed" ? "review review--proposed" : "review";
  return <span className={cls}>{props.state}</span>;
}

export function VerdictList(props: {
  verdicts: VerdictOut[];
  kindLabel: string;
  evidenceBase: string;
}) {
  if (props.verdicts.length === 0) {
    return <p className="muted">No Verdict on this {props.kindLabel} yet.</p>;
  }
  return (
    <ul className="rel">
      {props.verdicts.map((v) => (
        <li key={v.code} className={v.review_state === "proposed" ? "is-proposed" : undefined}>
          <div className="line">
            <span className="code">{v.code}</span>
            <span
              className={
                v.review_state === "proposed"
                  ? "mark mark--proposed"
                  : v.verdict === "malicious"
                    ? "mark mark--refuted"
                    : "mark"
              }
            >
              {v.verdict === "malicious" && <Icon name="i-warn" />}
              {v.verdict}
            </span>
            <Review state={v.review_state} />
            {v.confidence_label && (
              <span className="confidence" data-level={v.confidence_label}>
                <i aria-hidden="true">
                  <b />
                </i>
                {v.confidence_label}
              </span>
            )}
          </div>
          <span className="muted">
            {v.created_by_agent && <Icon name="i-agent" />} {v.created_by}
          </span>
          {v.citations.length > 0 && (
            <span className="muted">
              {v.citations.map((c) => (
                <span key={c.id} style={{ marginRight: "calc(var(--u) * 3)" }}>
                  <span className={`mark mark--${c.stance}`}>
                    <Icon name={c.stance} />
                  </span>{" "}
                  <Link className="code" to={`${props.evidenceBase}/${c.evidence}`}>
                    {c.evidence}
                  </Link>
                  {c.locator && <span className="mono"> {c.locator}</span>}
                </span>
              ))}
            </span>
          )}
        </li>
      ))}
    </ul>
  );
}

export function AddVerdictAside(props: {
  incidentCode: string;
  obs: { code: string; name: string };
  evidence: EvidenceView[];
  existing: VerdictOut[];
  onDone: () => void;
}) {
  const { me } = useSession();
  const add = useAddVerdict(props.incidentCode, props.obs.code);
  const [verdict, setVerdict] = useState<(typeof VERDICTS)[number]>("malicious");
  const [confidence, setConfidence] = useState<ConfidenceLabel | null>(null);
  const [cites, setCites] = useState<CitationDraft[]>([emptyCitation()]);
  const [problem, setProblem] = useState<string | null>(null);
  const supporting = cites.filter((c) => c.evidence && c.stance === "supports").length;
  const proposedByAgents = props.existing.filter(
    (v) => v.review_state === "proposed" && v.created_by_agent,
  );

  function submit(e: FormEvent) {
    e.preventDefault();
    setProblem(null);
    if (supporting === 0) return setProblem("Add at least one supporting Citation.");
    add.mutate(
      {
        verdict,
        confidence: confidence ? CONFIDENCE_VALUE[confidence] : null,
        citations: cites.filter((c) => c.evidence).map(toCitationIn),
      },
      {
        onSuccess: props.onDone,
        onError: (err) => setProblem(err.message),
      },
    );
  }

  return (
    <aside className="aside" aria-labelledby="vd-aside-h">
      <div className="section-head">
        <h2 id="vd-aside-h">Add Verdict</h2>
        <span className="code muted" style={{ marginLeft: "auto" }}>
          {props.obs.code}
        </span>
      </div>
      <p className="rule">
        <span className="code">{props.obs.code}</span> {props.obs.name} already exists. A Verdict is
        a claim with its own Citations.
      </p>
      {proposedByAgents.map((v) => (
        <p className="hint" key={v.code}>
          <Icon name="i-agent" /> {v.created_by} has a <Review state="proposed" /> {v.verdict}{" "}
          Verdict on {props.obs.code}.
        </p>
      ))}
      <form className="form form--aside" aria-label="Add Verdict" onSubmit={submit}>
        <div className="field">
          <span className="label" id="vv-l">
            Verdict
          </span>
          <div className="verd" role="radiogroup" aria-labelledby="vv-l">
            {VERDICTS.map((v) => (
              <label key={v}>
                <input
                  type="radio"
                  name="verdict"
                  checked={verdict === v}
                  onChange={() => setVerdict(v)}
                />
                <span>
                  {v === "malicious" && <Icon name="i-warn" />}
                  {v}
                </span>
              </label>
            ))}
          </div>
        </div>
        <div className="field">
          <span className="label" id="vc-l">
            Confidence
          </span>
          <div className="seg" role="radiogroup" aria-labelledby="vc-l">
            {CONFIDENCE_LABELS.map((l) => (
              <label key={l}>
                <input
                  type="radio"
                  name="vconf"
                  checked={confidence === l}
                  onChange={() => setConfidence(l)}
                />
                <span>{l}</span>
              </label>
            ))}
          </div>
        </div>
        <div className="field">
          <span className="label">Citations</span>
          <CitationEditor evidence={props.evidence} citations={cites} onChange={setCites} aside />
          <span className="hint">
            At least one supports Citation is required. {supporting} added.
          </span>
        </div>
        <dl className="legend" style={{ gridTemplateColumns: "auto 1fr" }}>
          <dt>Author</dt>
          <dd>
            {me.username} <span className="muted">you</span>
          </dd>
          <dt>Review State</dt>
          <dd>
            <Review state={me.kind === "agent" ? "proposed" : "accepted"} />{" "}
            <span className="muted">on save</span>
          </dd>
        </dl>
        <p className="hint">
          Verdicts from agents start <span className="review review--proposed">proposed</span> until
          a human accepts them.
        </p>
        {problem && (
          <div className="inline-warn" role="alert">
            <Icon name="i-warn" />
            <span>{problem}</span>
          </div>
        )}
        <div className="actions">
          <button className="btn" type="submit" disabled={add.isPending}>
            Add Verdict
          </button>
          <button className="btn" type="button" onClick={props.onDone}>
            Cancel
          </button>
        </div>
      </form>
    </aside>
  );
}
