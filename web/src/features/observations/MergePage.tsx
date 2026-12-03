import { useQuery } from "@tanstack/react-query";
import { useId, useState } from "react";
import { Link, useParams, useSearchParams } from "react-router";
import { utcMinutes } from "../../app/format";
import { Icon } from "../../app/icon";
import { useSession } from "../../app/session";
import { Loading, Work } from "../../app/shell";
import { useEvidenceList } from "../evidence/api";
import { useCurrentIncident } from "../incidents/IncidentLayout";
import {
  type MergePreview,
  type ObservationDetail,
  useLinkedEvents,
  useMerge,
  useMergePreview,
  useObservation,
  useObservations,
} from "./api";
import "./merge.css";

type Resolution = "survivor" | "absorbed" | "both";
type Step = 1 | 2 | 3;

interface CitationDraft {
  id: string;
  evidence: string;
  locator: string;
  excerpt: string;
}

const FREE_TEXT = new Set(["os", "product", "version"]);

const blankDraft = (): CitationDraft => ({
  id: crypto.randomUUID(),
  evidence: "",
  locator: "",
  excerpt: "",
});

const label = (field: string) => {
  const text = field.replace(/_/g, " ");
  return text.charAt(0).toUpperCase() + text.slice(1);
};

const singular = (name: string, n: number) => (n === 1 ? name.replace(/s$/, "") : name);

function value(field: string, v: string | number | string[] | null) {
  if (v === null || v === "" || (Array.isArray(v) && v.length === 0))
    return <span className="muted">none</span>;
  if (Array.isArray(v)) return v.join(", ");
  return field.endsWith("_seen") ? utcMinutes(String(v)) : String(v);
}

function useVerdictCount(incident: string, observation: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: ["verdicts", incident, observation],
    queryFn: () =>
      http<{ code: string }[]>(
        "GET",
        `/incidents/${incident}/verdicts?observation=${encodeURIComponent(observation)}`,
      ),
  });
}

function VerdictCell(props: { verdicts: { code: string }[] | undefined }) {
  const n = props.verdicts?.length;
  if (n === undefined) return <span className="muted">…</span>;
  if (n === 0) return <span className="muted">none</span>;
  return <>{props.verdicts?.map((v) => v.code).join(", ")}</>;
}

function claims(detail: ObservationDetail) {
  return [...detail.outgoing, ...detail.incoming];
}

const citationCount = (detail: ObservationDetail) =>
  claims(detail).reduce((n, r) => n + r.citations.length, 0) + detail.citations.length;

function RelationshipList(props: { detail: ObservationDetail }) {
  const rels = claims(props.detail);
  if (rels.length === 0) return <span className="muted">none</span>;
  return (
    <>
      {rels.length}:{" "}
      {rels.map((r, i) => {
        const other = r.source.code === props.detail.code ? r.target : r.source;
        return (
          <span key={r.code}>
            {i > 0 && ", "}
            <span className="code">{r.code}</span> {r.type} {other.code}
          </span>
        );
      })}
    </>
  );
}

function Steps(props: { step: Step; merged: boolean }) {
  const items: { n: Step; name: string; doneSub: string; sub: string }[] = [
    {
      n: 1,
      name: "Compare",
      sub: "Fields and conflicts",
      doneSub: "Fields and conflicts resolved",
    },
    { n: 2, name: "Cite", sub: "Evidence for duplicate-of", doneSub: "Evidence for duplicate-of" },
    { n: 3, name: "Confirm", sub: "Review and Merge", doneSub: "Merged" },
  ];
  return (
    <nav aria-label="Merge steps">
      <ol className="stepper">
        {items.map((s) => {
          const done = props.merged || s.n < props.step;
          const current = !props.merged && s.n === props.step;
          return (
            <li
              key={s.n}
              data-state={done ? "done" : undefined}
              aria-current={current ? "step" : undefined}
            >
              <span className="step-name">
                {done ? (
                  <Icon name="i-check" />
                ) : current ? (
                  <span className="dot" aria-hidden="true" />
                ) : (
                  <span className="ring" aria-hidden="true" />
                )}
                {s.n} {s.name}
                {done && <span className="sr"> (done)</span>}
                {current && <span className="sr"> (current)</span>}
              </span>
              <span className="sub">{done ? s.doneSub : s.sub}</span>
            </li>
          );
        })}
      </ol>
    </nav>
  );
}

function SourceImport(props: { source: MergePreview["survivor"]["source_import"] }) {
  const src = props.source;
  if (!src) return <span className="muted">none</span>;
  return (
    <>
      {src.code} by{" "}
      {src.author_kind === "agent" ? (
        <span className="mark">
          <Icon name="i-agent" />
          {src.author}
        </span>
      ) : (
        src.author
      )}{" "}
      <span
        className={
          src.review_state === "accepted" ? "review" : `review review--${src.review_state}`
        }
      >
        {src.review_state}
      </span>
    </>
  );
}

function Compare(props: {
  incident: string;
  preview: MergePreview;
  survivor: ObservationDetail;
  absorbed: ObservationDetail;
  picks: Record<string, Resolution>;
  pick: (field: string, r: Resolution) => void;
}) {
  const { preview, survivor, absorbed, picks } = props;
  const s = preview.survivor.code;
  const a = preview.absorbed.code;
  const incident = useCurrentIncident();
  const survivorVerdicts = useVerdictCount(incident.code, s);
  const absorbedVerdicts = useVerdictCount(incident.code, a);
  const conflicts = preview.fields.filter((f) => f.state === "conflict");
  const options = (field: string): [Resolution, string][] => {
    const both: [Resolution, string][] = FREE_TEXT.has(field) ? [["both", "Keep both"]] : [];
    return [["survivor", `${s} value`], ["absorbed", `${a} value`], ...both];
  };
  const survivorEvents = useLinkedEvents(props.incident, s);
  const absorbedEvents = useLinkedEvents(props.incident, a);
  return (
    <section className="section" aria-labelledby="cmp-h">
      <div className="section-head">
        <h2 id="cmp-h">Compare</h2>
        <span className="muted">
          <span className="code">{s}</span> absorbs <span className="code">{a}</span>
        </span>
      </div>
      <table className="table cmp" aria-label={`Compare ${s} and ${a}`}>
        <thead>
          <tr>
            <th scope="col" style={{ width: 150 }}>
              <span className="sr">Field</span>
            </th>
            <th scope="col" className="survives">
              <span className="mark mark--supported">
                <Icon name="fix" />
                {s} survives
              </span>
            </th>
            <th scope="col">{a} absorbed</th>
          </tr>
        </thead>
        <tbody>
          {preview.fields.map((f) => (
            <tr key={f.field}>
              <th scope="row">{label(f.field)}</th>
              <td className="survives mono">{value(f.field, f.survivor)}</td>
              <td className="mono">
                {value(f.field, f.absorbed)}
                {f.state === "identical" && <span className="muted"> identical</span>}
              </td>
            </tr>
          ))}
          <tr>
            <th scope="row">Source Import</th>
            <td className="survives">
              <SourceImport source={preview.survivor.source_import} />
            </td>
            <td>
              <SourceImport source={preview.absorbed.source_import} />
            </td>
          </tr>
          <tr>
            <th scope="row">Relationships</th>
            <td className="survives">
              <RelationshipList detail={survivor} />
            </td>
            <td>
              <RelationshipList detail={absorbed} />
            </td>
          </tr>
          <tr>
            <th scope="row">Events</th>
            <td className="survives">{survivorEvents.data?.length ?? "…"}</td>
            <td>
              {absorbedEvents.data &&
                (absorbedEvents.data.length === 0 ? (
                  "None"
                ) : (
                  <>
                    {absorbedEvents.data.length} linked to {a} (
                    {absorbedEvents.data.map((c, i) => (
                      <span key={c}>
                        {i > 0 && ", "}
                        <span className="code">{c}</span>
                      </span>
                    ))}
                    )
                  </>
                ))}
            </td>
          </tr>
          <tr>
            <th scope="row">Citations</th>
            <td className="survives">{citationCount(survivor)}</td>
            <td>{citationCount(absorbed)}</td>
          </tr>
          <tr>
            <th scope="row">Verdicts</th>
            <td className="survives">
              <VerdictCell verdicts={survivorVerdicts.data} />
            </td>
            <td>
              <VerdictCell verdicts={absorbedVerdicts.data} />
            </td>
          </tr>
        </tbody>
      </table>

      {conflicts.length > 0 && (
        <>
          <h3>Conflicts</h3>
          <table className="table">
            <thead>
              <tr>
                <th scope="col">Field</th>
                <th scope="col">{s}</th>
                <th scope="col">{a}</th>
                <th scope="col">Keep</th>
              </tr>
            </thead>
            <tbody>
              {conflicts.map((f) => (
                <tr key={f.field}>
                  <td>{label(f.field)}</td>
                  <td className="mono">{value(f.field, f.survivor)}</td>
                  <td className="mono">{value(f.field, f.absorbed)}</td>
                  <td>
                    <div className="pick" role="radiogroup" aria-label={`Keep ${label(f.field)}`}>
                      {options(f.field).map(([r, text]) => (
                        <label key={r}>
                          <input
                            type="radio"
                            name={f.field}
                            checked={picks[f.field] === r}
                            onChange={() => props.pick(f.field, r)}
                          />
                          {text}
                        </label>
                      ))}
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </>
      )}
    </section>
  );
}

function CitationBlock(props: {
  draft: CitationDraft;
  set: (d: CitationDraft) => void;
  evidence: { code: string; title: string; sha256: string }[];
  onRemove?: () => void;
}) {
  const id = useId();
  const { draft } = props;
  const chosen = props.evidence.find((e) => e.code === draft.evidence);
  return (
    <>
      <div className="cite-grid">
        <div className="field">
          <label htmlFor={`${id}-ev`}>Evidence</label>
          <select
            className="select"
            id={`${id}-ev`}
            value={draft.evidence}
            onChange={(e) => props.set({ ...draft, evidence: e.target.value })}
          >
            <option value="">Choose Evidence</option>
            {props.evidence.map((e) => (
              <option key={e.code} value={e.code}>
                {e.code} {e.title}
              </option>
            ))}
          </select>
          {chosen && (
            <span className="hint">
              sha256{" "}
              <span className="hash">
                {chosen.sha256.slice(0, 6)}…{chosen.sha256.slice(-4)}
              </span>
            </span>
          )}
        </div>
        <div className="field">
          <label htmlFor={`${id}-loc`}>Locator</label>
          <input
            className="input mono"
            id={`${id}-loc`}
            type="text"
            value={draft.locator}
            onChange={(e) => props.set({ ...draft, locator: e.target.value })}
          />
          <span className="hint">Record id, line range or offset.</span>
        </div>
      </div>
      <div className="field">
        <label htmlFor={`${id}-ex`}>Excerpt</label>
        <input
          className="input mono"
          id={`${id}-ex`}
          type="text"
          value={draft.excerpt}
          onChange={(e) => props.set({ ...draft, excerpt: e.target.value })}
        />
      </div>
      {props.onRemove && (
        <button className="btn btn--quiet btn--sm" type="button" onClick={props.onRemove}>
          Remove this Citation
        </button>
      )}
    </>
  );
}

function MergeFlow(props: { absorbedCode: string; survivorCode: string }) {
  const { absorbedCode, survivorCode } = props;
  const incident = useCurrentIncident();
  const preview = useMergePreview(incident.code, absorbedCode, survivorCode);
  const survivor = useObservation(incident.code, survivorCode);
  const absorbed = useObservation(incident.code, absorbedCode);
  const { data: evidenceList = [] } = useEvidenceList(incident.code);
  const merge = useMerge(incident.code, absorbedCode);
  const [step, setStep] = useState<Step>(1);
  const [picks, setPicks] = useState<Record<string, Resolution>>({});
  const [drafts, setDrafts] = useState<CitationDraft[]>([blankDraft()]);

  const failure = preview.error ?? survivor.error ?? absorbed.error;
  if (failure) {
    return (
      <Work status={<b>{absorbedCode}</b>}>
        <div className="empty" role="alert">
          <h3>Cannot merge {absorbedCode}</h3>
          <p>{failure.message}</p>
        </div>
      </Work>
    );
  }
  if (!preview.data || !survivor.data || !absorbed.data) {
    return (
      <Work status={<b>{absorbedCode}</b>}>
        <Loading what="Merge comparison" />
      </Work>
    );
  }

  const { data: p } = preview;
  const resolved: Record<string, Resolution> = {};
  for (const f of p.fields) {
    if (f.state === "conflict") resolved[f.field] = picks[f.field] ?? "survivor";
  }
  const evidence = evidenceList.flatMap((e) =>
    e.view === "full" ? [{ code: e.code, title: e.title, sha256: e.sha256 }] : [],
  );
  const filled = drafts.filter((d) => d.evidence !== "");
  const merged = merge.data;
  const parts = p.moves
    .filter((m) => m.count > 0)
    .map((m) => `${m.count} ${singular(m.label, m.count)}`);
  const summary =
    parts.length > 1
      ? `${parts.slice(0, -1).join(", ")} and ${parts[parts.length - 1]}`
      : parts.join("");
  const phrase = summary || "Nothing else";
  const verb =
    p.moves.filter((m) => m.count > 0).length === 1 && p.moves[0]?.count === 1 ? "moves" : "move";

  function submit() {
    merge.mutate({
      into: survivorCode,
      resolutions: resolved,
      citations: filled.map((d) => ({
        evidence: d.evidence,
        locator: d.locator,
        excerpt: d.excerpt,
        stance: "supports" as const,
      })),
    });
  }

  const aside = (
    <aside className="aside" aria-labelledby="sum-h">
      <div className="section-head">
        <h2 id="sum-h">What moves</h2>
      </div>
      <p>
        <strong>
          {phrase} {verb} to {survivorCode}.
        </strong>{" "}
        {absorbedCode} becomes a tombstone: it keeps its code and points to the surviving{" "}
        {survivorCode}.
      </p>
      <ul className="moves">
        {p.moves.map((m) => (
          <li key={m.name}>
            <span>{m.label}</span>
            <span className="num">{m.count}</span>
          </li>
        ))}
        <li>
          <span>
            {absorbedCode} tombstone, points to <span className="code">{survivorCode}</span>
          </span>
          <span className="num">code kept</span>
        </li>
        <li>
          <span>New duplicate-of</span>
          <span className="num">
            {filled.length} Citation{filled.length === 1 ? "" : "s"}
          </span>
        </li>
      </ul>
      {p.moves.flatMap((m) => m.collisions).length > 0 && (
        <p className="hint">
          {p.moves
            .flatMap((m) => m.collisions)
            .map(
              (c) =>
                `${c.absorbed} already exists on ${survivorCode} as ${c.survivor} and merges into it`,
            )
            .join("; ")}
          .
        </p>
      )}
      {p.proposed.length > 0 && (
        <div className="callout callout--proposed">
          <Icon name="proposed" style={{ color: "var(--proposed)" }} />
          <div>
            <strong>Moved claims stay proposed.</strong>{" "}
            <span className="muted">
              {p.proposed.map((c) => c.code).join(", ")} came from{" "}
              {[...new Set(p.proposed.map((c) => c.author))].join(", ")} and keep their Review State
              until reviewed.
            </span>
          </div>
        </div>
      )}
      <div className="callout">
        <Icon name="i-undo" style={{ color: "var(--supports)" }} />
        <div>
          <strong>Merge is reversible and audited.</strong>{" "}
          <span className="muted">
            The Merge is recorded in the audit log. Unmerge from the History tab of {survivorCode}{" "}
            restores {absorbedCode} and everything that moved.
          </span>
        </div>
      </div>
      {merge.error && (
        <div className="inline-warn" role="alert">
          <Icon name="i-warn" />
          <span>{merge.error.message}</span>
        </div>
      )}
      {!merged && (
        <div style={{ display: "flex", gap: "calc(var(--u)*2)", flexWrap: "wrap" }}>
          {step === 1 ? (
            <button className="btn btn--primary" type="button" onClick={() => setStep(2)}>
              Continue to Cite
            </button>
          ) : (
            <>
              <button
                className="btn btn--primary"
                type="button"
                disabled={filled.length === 0 || merge.isPending}
                onClick={submit}
              >
                <Icon name="i-merge" />
                Merge into {survivorCode}
              </button>
              <button className="btn" type="button" onClick={() => setStep(1)}>
                Back to Compare
              </button>
            </>
          )}
        </div>
      )}
    </aside>
  );

  return (
    <Work
      aside={aside}
      status={
        <>
          <b>{absorbedCode}</b>
          <span>{p.absorbed.name}</span>
          <span className="end">
            {merged ? "merged" : `step ${step} of 3 · nothing recorded yet`}
          </span>
        </>
      }
    >
      <div className="head">
        <div className="head-text">
          <h1>
            {absorbedCode} is the same as {survivorCode}
          </h1>
        </div>
        <div className="head-actions">
          <Link className="btn" to={`/incidents/${incident.code}/observations/${absorbedCode}`}>
            {merged ? "Done" : "Cancel"}
          </Link>
        </div>
      </div>

      <Steps step={step} merged={merged !== undefined} />

      {merged ? (
        <section className="section" aria-labelledby="done-h">
          <div className="section-head">
            <h2 id="done-h">Merged</h2>
          </div>
          <p>
            {absorbedCode} is now a tombstone pointing to{" "}
            <Link className="code" to={`/incidents/${incident.code}/observations/${survivorCode}`}>
              {survivorCode}
            </Link>
            . Recorded <span className="code">{merged.duplicate_of.code}</span> duplicate-of with{" "}
            {merged.duplicate_of.citations.length} Citation
            {merged.duplicate_of.citations.length === 1 ? "" : "s"}.
          </p>
        </section>
      ) : (
        <>
          <Compare
            incident={incident.code}
            preview={p}
            survivor={survivor.data}
            absorbed={absorbed.data}
            picks={resolved}
            pick={(field, r) => setPicks({ ...picks, [field]: r })}
          />
          {step === 2 && (
            <section className="section" aria-labelledby="cite-h">
              <div className="section-head">
                <h2 id="cite-h">Cite the duplicate-of Relationship</h2>
              </div>
              <p className="muted">
                A Merge records{" "}
                <code>
                  {absorbedCode} duplicate-of {survivorCode}
                </code>
                . It needs at least one Citation so the claim traces to Evidence.
              </p>
              <div className="panel">
                <div className="panel-body section">
                  {drafts.map((d, i) => (
                    <div key={d.id} className="section">
                      <CitationBlock
                        draft={d}
                        evidence={evidence}
                        set={(next) => setDrafts(drafts.map((x, j) => (j === i ? next : x)))}
                        {...(i > 0
                          ? { onRemove: () => setDrafts(drafts.filter((_, j) => j !== i)) }
                          : {})}
                      />
                    </div>
                  ))}
                  <div style={{ display: "flex", gap: "calc(var(--u)*4)", alignItems: "center" }}>
                    <span className="mark mark--supports">
                      <Icon name="supports" />
                      supports
                    </span>
                    <span className="muted">
                      Stance is supports for a duplicate-of. Add more Citations if you have them.
                    </span>
                    <button
                      className="btn btn--quiet btn--sm"
                      type="button"
                      style={{ marginLeft: "auto" }}
                      onClick={() => setDrafts([...drafts, blankDraft()])}
                    >
                      <Icon name="i-plus" />
                      Add Citation
                    </button>
                  </div>
                </div>
              </div>
            </section>
          )}
        </>
      )}
    </Work>
  );
}

function Chooser(props: { absorbedCode: string }) {
  const incident = useCurrentIncident();
  const [, setParams] = useSearchParams();
  const { data: all } = useObservations(incident.code);
  const [chosen, setChosen] = useState("");
  if (!all) {
    return (
      <Work status={<b>{props.absorbedCode}</b>}>
        <Loading what="Observations" />
      </Work>
    );
  }
  const self = all.find((o) => o.code === props.absorbedCode);
  const candidates = all.filter((o) => self && o.kind === self.kind && o.code !== self.code);
  return (
    <Work status={<b>{props.absorbedCode}</b>}>
      <div className="head">
        <div className="head-text">
          <h1>Merge {props.absorbedCode}</h1>
        </div>
        <div className="head-actions">
          <Link
            className="btn"
            to={`/incidents/${incident.code}/observations/${props.absorbedCode}`}
          >
            Cancel
          </Link>
        </div>
      </div>
      <form
        className="form"
        onSubmit={(e) => {
          e.preventDefault();
          if (chosen) setParams({ into: chosen });
        }}
      >
        <div className="field">
          <label htmlFor="survivor">Observation that survives</label>
          <select
            className="select"
            id="survivor"
            value={chosen}
            onChange={(e) => setChosen(e.target.value)}
          >
            <option value="">Choose an Observation</option>
            {candidates.map((o) => (
              <option key={o.code} value={o.code}>
                {o.code} {o.name}
              </option>
            ))}
          </select>
          <span className="hint">Only Observations of the same type can be merged.</span>
        </div>
        <div className="actions">
          <button className="btn btn--primary" type="submit" disabled={!chosen}>
            Compare
          </button>
        </div>
      </form>
    </Work>
  );
}

export function MergePage() {
  const incident = useCurrentIncident();
  const { obsCode = "" } = useParams();
  const [params] = useSearchParams();
  const into = params.get("into");
  if (incident.your_role === "viewer") {
    return (
      <Work status={<b>{obsCode}</b>}>
        <div className="empty" role="alert">
          <h3>Viewers cannot merge Observations</h3>
          <p>Ask an Analyst or Lead to do this.</p>
        </div>
      </Work>
    );
  }
  return into ? (
    <MergeFlow key={into} absorbedCode={obsCode} survivorCode={into} />
  ) : (
    <Chooser absorbedCode={obsCode} />
  );
}
