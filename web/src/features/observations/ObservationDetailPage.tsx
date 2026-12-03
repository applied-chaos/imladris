import type { UseQueryResult } from "@tanstack/react-query";
import { type FormEvent, useState } from "react";
import { Link, useParams } from "react-router";
import { plural, utcMinutes } from "../../app/format";
import { Icon } from "../../app/icon";
import { Loading, Work } from "../../app/shell";
import { ClockSkewSection } from "../events/ClockSkewSection";
import { useEvidenceList } from "../evidence/api";
import { useCurrentIncident } from "../incidents/IncidentLayout";
import {
  type EventOut,
  type ObservationDetail,
  type RelationshipOut,
  useCreateRelationship,
  useEditObservation,
  useMerges,
  useObservation,
  useObservationEvents,
  useObservationHistory,
  useObservations,
  useReferenceLinks,
  useRelationshipTypes,
  useUnmerge,
  useVerdicts,
} from "./api";
import { attributeRows, EXPOSURE_STATUSES, kindLabel, timeRange } from "./format";
import { type Fields, KindFields } from "./KindFields";
import { LocalGraph } from "./LocalGraph";
import { RelationshipFields, toRelationshipIn } from "./RelationshipFields";
import { AddVerdictAside, VerdictList } from "./VerdictPanel";
import "./observations.css";

type Tab = "relationships" | "events" | "citations" | "history";

function Confidence(props: { rel: RelationshipOut }) {
  const level = props.rel.confidence_label;
  if (!level) return <span className="muted">not stated</span>;
  return (
    <span className="confidence" data-level={level}>
      <i aria-hidden="true">
        <b />
      </i>
      {level}
    </span>
  );
}

function RelationshipRows(props: {
  title: string;
  rels: RelationshipOut[];
  side: "source" | "target";
  base: string;
}) {
  if (props.rels.length === 0) return null;
  return (
    <>
      <tr className="group">
        <th scope="rowgroup" colSpan={7}>
          {props.title}
          <span className="n">{props.rels.length}</span>
        </th>
      </tr>
      {props.rels.map((r) => {
        const other = r[props.side];
        return (
          <tr key={r.code} className={r.review_state === "proposed" ? "is-proposed" : undefined}>
            <td className="code">{r.code}</td>
            <td className="mono">{r.type}</td>
            <td>
              <Link className="code" to={`${props.base}/${other.code}`}>
                {other.code}
              </Link>{" "}
              {other.name}
              {r.author_kind === "agent" && (
                <span className="excerpt" style={{ whiteSpace: "nowrap" }}>
                  <Icon name="i-agent" style={{ width: 12, height: 12, verticalAlign: -2 }} />{" "}
                  {r.created_by}
                </span>
              )}
            </td>
            <td className="num">{timeRange(r.start_time, r.stop_time)}</td>
            <td>
              <Confidence rel={r} />
            </td>
            <td>
              <span
                className={r.review_state === "proposed" ? "review review--proposed" : "review"}
              >
                {r.review_state}
              </span>
            </td>
            <td className="num">{r.citations.length}</td>
          </tr>
        );
      })}
    </>
  );
}

function RelationshipsTab(props: { detail: ObservationDetail; base: string }) {
  const { detail, base } = props;
  if (detail.outgoing.length + detail.incoming.length === 0) {
    return (
      <div className="empty">
        <h3>No Relationships yet</h3>
        <p>
          Link this {kindLabel(detail.kind)} to other records, citing the Evidence for each link.
        </p>
      </div>
    );
  }
  const proposed = [...detail.outgoing, ...detail.incoming].filter(
    (r) => r.review_state === "proposed",
  );
  return (
    <>
      {proposed.length > 0 && (
        <div className="callout callout--proposed">
          <Icon name="proposed" style={{ color: "var(--proposed)" }} />
          <div>
            <strong>
              {plural(proposed.length, "Relationship")} {proposed.length === 1 ? "is" : "are"}{" "}
              proposed.
            </strong>{" "}
            <span className="muted">
              {proposed.map((r) => r.code).join(", ")} {proposed.length === 1 ? "does" : "do"} not
              count toward any Finding until accepted.{" "}
              <Link to={`${base.replace(/\/observations$/, "")}/review`}>
                {proposed.length === 1 ? `Review ${proposed[0]?.code}` : "Review queue"}
              </Link>
            </span>
          </div>
        </div>
      )}
      <table className="table">
        <caption className="sr">Relationships of {detail.code}</caption>
        <thead>
          <tr>
            <th scope="col">Code</th>
            <th scope="col">Type</th>
            <th scope="col">Other record</th>
            <th scope="col" className="num">
              Time range (UTC)
            </th>
            <th scope="col">Confidence</th>
            <th scope="col">Review State</th>
            <th scope="col" className="num">
              Citations
            </th>
          </tr>
        </thead>
        <tbody>
          <RelationshipRows
            title={`Outgoing from ${detail.code}`}
            rels={detail.outgoing}
            side="target"
            base={base}
          />
          <RelationshipRows
            title={`Incoming to ${detail.code}`}
            rels={detail.incoming}
            side="source"
            base={base}
          />
        </tbody>
      </table>
    </>
  );
}

function CitationsTab(props: { detail: ObservationDetail; evidenceBase: string }) {
  const rows = [
    ...props.detail.citations.map((c) => ({ rel: props.detail.code, c })),
    ...[...props.detail.outgoing, ...props.detail.incoming].flatMap((r) =>
      r.citations.map((c) => ({ rel: r.code, c })),
    ),
  ];
  if (rows.length === 0) {
    return (
      <div className="empty">
        <h3>No Citations yet</h3>
        <p>Relationships of this record do not cite any Evidence.</p>
      </div>
    );
  }
  return (
    <table className="table">
      <caption className="sr">Citations for the Relationships of {props.detail.code}</caption>
      <thead>
        <tr>
          <th scope="col">Claim</th>
          <th scope="col">Evidence</th>
          <th scope="col">Stance</th>
          <th scope="col">Locator</th>
          <th scope="col">Excerpt</th>
        </tr>
      </thead>
      <tbody>
        {rows.map(({ rel, c }) => (
          <tr key={c.id}>
            <td className="code">{rel}</td>
            <td>
              <Link className="code" to={`${props.evidenceBase}/${c.evidence}`}>
                {c.evidence}
              </Link>{" "}
              {c.evidence_title}
            </td>
            <td>
              <span className="mark">
                <Icon name={c.stance} />
                {c.stance}
              </span>
            </td>
            <td className="mono">{c.locator}</td>
            <td>{c.excerpt}</td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}

function MergesTable(props: { code: string; obs: string; canEdit: boolean }) {
  const { data = [] } = useMerges(props.code, props.obs);
  const unmerge = useUnmerge(props.code);
  if (data.length === 0) return null;
  return (
    <>
      <h3>Merges</h3>
      <table className="table">
        <caption className="sr">Merges of {props.obs}</caption>
        <thead>
          <tr>
            <th scope="col" className="num">
              When (UTC)
            </th>
            <th scope="col">Author</th>
            <th scope="col">Merge</th>
            <th scope="col">State</th>
          </tr>
        </thead>
        <tbody>
          {data.map((m) => (
            <tr key={m.id}>
              <td className="num">{utcMinutes(m.merged_at)}</td>
              <td>{m.merged_by}</td>
              <td>
                {m.absorbed} into {m.survivor}, recorded as{" "}
                <span className="code">{m.duplicate_of}</span>
              </td>
              <td>
                {m.reversed ? (
                  <span className="muted">reversed by {m.reversed_by}</span>
                ) : (
                  props.canEdit &&
                  m.survivor === props.obs && (
                    <button
                      className="btn btn--sm"
                      type="button"
                      aria-label={`Unmerge ${m.absorbed}`}
                      disabled={unmerge.isPending}
                      onClick={() => unmerge.mutate(m.id)}
                    >
                      <Icon name="i-undo" />
                      Unmerge
                    </button>
                  )
                )}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
      {unmerge.error && (
        <div className="inline-warn" role="alert">
          <Icon name="i-warn" />
          <span>{unmerge.error.message}</span>
        </div>
      )}
    </>
  );
}

function HistoryTab(props: {
  history: ReturnType<typeof useObservationHistory>;
  code: string;
  obs: string;
  canEdit: boolean;
}) {
  const { data, error, hasNextPage, fetchNextPage, isFetchingNextPage } = props.history;
  if (error)
    return (
      <p className="muted" role="alert">
        {error.message}
      </p>
    );
  if (!data) return <Loading what="history" />;
  return (
    <>
      <table className="table">
        <caption className="sr">History of {props.obs}</caption>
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
          {data.pages
            .flatMap((page) => page.entries)
            .map((e) => (
              <tr key={e.id}>
                <td className="num">{utcMinutes(e.occurred_at)}</td>
                <td>{e.author}</td>
                <td>
                  <strong>{e.subject}</strong> {e.action}
                  {e.changes.map((c) => (
                    <div key={c.field} className="muted">
                      {c.field}: {c.before || "none"} → {c.after || "none"}
                    </div>
                  ))}
                </td>
              </tr>
            ))}
        </tbody>
      </table>
      {hasNextPage && (
        <button
          className="btn btn--sm"
          type="button"
          disabled={isFetchingNextPage}
          onClick={() => fetchNextPage()}
        >
          Load more
        </button>
      )}
      <MergesTable code={props.code} obs={props.obs} canEdit={props.canEdit} />
    </>
  );
}

function EventsTab(props: { events: UseQueryResult<EventOut[]>; obs: string }) {
  const { data, error } = props.events;
  if (error)
    return (
      <p className="muted" role="alert">
        {error.message}
      </p>
    );
  if (!data) return <Loading what="Events" />;
  if (data.length === 0) return <p className="muted">No Event is linked to {props.obs}.</p>;
  return (
    <table className="table">
      <caption className="sr">Events of {props.obs}</caption>
      <thead>
        <tr>
          <th scope="col">Code</th>
          <th scope="col" className="num">
            Time (UTC)
          </th>
          <th scope="col">Description</th>
          <th scope="col">Review State</th>
          <th scope="col" className="num">
            Citations
          </th>
        </tr>
      </thead>
      <tbody>
        {data.map((e) => (
          <tr key={e.code} className={e.review_state === "proposed" ? "is-proposed" : undefined}>
            <td className="code">{e.code}</td>
            <td className="num">{utcMinutes(e.time)}</td>
            <td>{e.description}</td>
            <td>
              <span
                className={
                  e.review_state === "accepted" ? "review" : `review review--${e.review_state}`
                }
              >
                {e.review_state}
              </span>
            </td>
            <td className="num">{e.citation_count}</td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}

function EditPanel(props: { detail: ObservationDetail; code: string; onDone: () => void }) {
  const { detail } = props;
  const { data: all = [] } = useObservations(props.code);
  const edit = useEditObservation(props.code, detail.code);
  const initial: Fields = Object.fromEntries(
    Object.entries(detail.attributes).map(([k, v]) => [k, v === null ? "" : String(v)]),
  );
  const [fields, setFields] = useState<Fields>(initial);
  const set = (k: string, v: string) => setFields({ ...fields, [k]: v });

  function submit(e: FormEvent) {
    e.preventDefault();
    const changes = Object.fromEntries(
      Object.entries(fields)
        .filter(([k, v]) => v !== initial[k] && k !== "intrusion_set" && k !== "attr_conf")
        .map(([k, v]) => [
          k,
          k === "port" ? Number(v) : k === "threat_actor_types" ? v.split(",").filter(Boolean) : v,
        ]),
    );
    edit.mutate(changes, { onSuccess: props.onDone });
  }

  return (
    <form className="form" aria-label={`Edit ${detail.code}`} onSubmit={submit}>
      <fieldset className="fieldset">
        <legend>Edit {kindLabel(detail.kind)}</legend>
        {detail.kind === "exposure" ? (
          <div className="field">
            <label htmlFor="status">Status</label>
            <select
              className="select"
              id="status"
              value={fields.status ?? "suspected"}
              onChange={(e) => set("status", e.target.value)}
            >
              {EXPOSURE_STATUSES.map((s) => (
                <option key={s}>{s}</option>
              ))}
            </select>
          </div>
        ) : (
          <KindFields
            kind={detail.kind}
            fields={fields}
            set={set}
            hosts={all.filter((o) => o.kind === "host")}
          />
        )}
      </fieldset>
      {edit.error && (
        <div className="inline-warn" role="alert">
          <Icon name="i-warn" />
          <span>{edit.error.message}</span>
        </div>
      )}
      <div className="actions">
        <button className="btn btn--primary" type="submit" disabled={edit.isPending}>
          Save changes
        </button>
        <button className="btn" type="button" onClick={props.onDone}>
          Cancel
        </button>
      </div>
    </form>
  );
}

export function ObservationDetailPage() {
  const incident = useCurrentIncident();
  const { obsCode = "" } = useParams();
  const base = `/incidents/${incident.code}/observations`;
  const { data: detail, error } = useObservation(incident.code, obsCode);
  const events = useObservationEvents(incident.code, obsCode);
  const history = useObservationHistory(incident.code, obsCode);
  const { data: all = [] } = useObservations(incident.code);
  const { data: types = [] } = useRelationshipTypes(incident.code);
  const { data: evidence = [] } = useEvidenceList(incident.code);
  const addRelationship = useCreateRelationship(incident.code);
  const { data: verdicts = [] } = useVerdicts(incident.code, obsCode);
  const { data: attributions = [] } = useReferenceLinks(
    incident.code,
    obsCode,
    detail?.kind === "threat_actor",
  );
  const [addingVerdict, setAddingVerdict] = useState(false);
  const [tab, setTab] = useState<Tab>("relationships");
  const [adding, setAdding] = useState(false);
  const [editing, setEditing] = useState(false);
  const canEdit = incident.your_role !== "viewer";

  if (error) {
    return (
      <Work status={<b>{obsCode}</b>}>
        <div className="empty" role="alert">
          <h3>Could not load {obsCode}</h3>
          <p>{error.message}</p>
        </div>
      </Work>
    );
  }
  if (!detail) {
    return (
      <Work status={<b>{obsCode}</b>}>
        <Loading what="Observation" />
      </Work>
    );
  }

  const rows = attributeRows(detail.kind, detail.attributes);
  const citationCount =
    [...detail.outgoing, ...detail.incoming].reduce((n, r) => n + r.citations.length, 0) +
    detail.citations.length;
  const tabs: { id: Tab; label: string; n?: number | undefined }[] = [
    {
      id: "relationships",
      label: "Relationships",
      n: detail.outgoing.length + detail.incoming.length,
    },
    { id: "events", label: "Events", n: events.data?.length },
    { id: "citations", label: "Citations", n: citationCount },
    { id: "history", label: "History", n: history.data?.pages[0]?.total },
  ];

  const graphAside = (
    <aside className="aside" aria-labelledby="lg-h">
      <div className="section-head">
        <h2 id="lg-h">Local graph</h2>
        <span className="muted" style={{ marginLeft: "auto" }}>
          1 hop from {detail.code}
        </span>
      </div>
      <LocalGraph detail={detail} />
      <Link
        className="btn btn--sm"
        to={`/incidents/${incident.code}/observations/${detail.code}/graph`}
      >
        Explore graph
      </Link>
    </aside>
  );

  const aside = addingVerdict ? (
    <AddVerdictAside
      incidentCode={incident.code}
      obs={{ code: detail.code, name: detail.name }}
      evidence={evidence}
      existing={verdicts}
      onDone={() => setAddingVerdict(false)}
    />
  ) : (
    graphAside
  );

  return (
    <Work
      aside={aside}
      status={
        <>
          <b>{detail.code}</b>
          <span>
            {kindLabel(detail.kind)} · {detail.name}
          </span>
          <span className="end">updated {utcMinutes(detail.updated_at)}</span>
        </>
      }
    >
      <div className="head">
        <div className="head-text">
          <h1>
            <span className="code">{detail.code}</span> {detail.name}
            {detail.review_state !== "accepted" && (
              <>
                {" "}
                <span className={`review review--${detail.review_state}`}>
                  {detail.review_state}
                </span>
              </>
            )}
          </h1>
        </div>
        {canEdit && !detail.merged_into && (
          <div className="head-actions">
            <button className="btn" type="button" onClick={() => setEditing(!editing)}>
              Edit
            </button>
            <Link className="btn" to={`${base}/${detail.code}/merge`}>
              <Icon name="i-merge" />
              Merge
            </Link>
            <button
              className="btn btn--primary"
              type="button"
              onClick={() => {
                setAdding(!adding);
                setTab("relationships");
              }}
            >
              <Icon name="i-plus" />
              Add Relationship
            </button>
          </div>
        )}
      </div>

      {detail.merged_into && (
        <div className="callout" role="status" aria-label="Merged">
          <Icon name="i-merge" />
          <div>
            <strong>Merged.</strong>{" "}
            <span className="muted">
              {detail.code} is a tombstone: it keeps its code and points to the surviving{" "}
            </span>
            <Link className="code" to={`${base}/${detail.merged_into}`}>
              {detail.merged_into}
            </Link>
            .
          </div>
        </div>
      )}

      <dl className="facts">
        <div>
          <dt>Observation type</dt>
          <dd>{kindLabel(detail.kind)}</dd>
        </div>
        <div>
          <dt>Author</dt>
          <dd>{detail.created_by}</dd>
        </div>
        <div className="end">
          <dt>Updated</dt>
          <dd className="mono">{utcMinutes(detail.updated_at)}</dd>
        </div>
      </dl>

      {editing ? (
        <EditPanel detail={detail} code={incident.code} onDone={() => setEditing(false)} />
      ) : (
        <div className="cols">
          <section className="section" aria-labelledby="attr-h">
            <div className="section-head">
              <h2 id="attr-h">Attributes</h2>
            </div>
            <dl className="attrs">
              {rows.map(([k, v]) => (
                <div key={k} style={{ display: "contents" }}>
                  <dt>{k}</dt>
                  <dd>{v}</dd>
                </div>
              ))}
            </dl>
          </section>
          <section className="section" aria-labelledby="vd-h">
            <div className="section-head">
              <h2 id="vd-h">Verdict</h2>
            </div>
            <div className="panel">
              <div className="panel-body section">
                <VerdictList
                  verdicts={verdicts}
                  kindLabel={kindLabel(detail.kind)}
                  evidenceBase={`/incidents/${incident.code}/evidence`}
                />
                {canEdit && !detail.merged_into && (
                  <div>
                    <button className="btn" type="button" onClick={() => setAddingVerdict(true)}>
                      <Icon name="i-plus" />
                      Add Verdict
                    </button>
                  </div>
                )}
              </div>
            </div>
          </section>
          {detail.kind === "threat_actor" && (
            <section className="section" aria-labelledby="at-h">
              <div className="section-head">
                <h2 id="at-h">Attribution</h2>
              </div>
              <div className="panel">
                <div className="panel-body section">
                  {attributions.filter((l) => l.type === "attributed-to").length === 0 ? (
                    <p className="muted">Not attributed to an Intrusion Set.</p>
                  ) : (
                    <ul className="rel">
                      {attributions
                        .filter((l) => l.type === "attributed-to")
                        .map((l) => (
                          <li
                            key={l.code}
                            className={l.review_state === "proposed" ? "is-proposed" : undefined}
                          >
                            <div className="line">
                              <span className="code">{l.code}</span>
                              <code>attributed-to</code>
                              <span className="code">{l.reference.code}</span>
                              <span>{l.reference.name}</span>
                              <span
                                className={
                                  l.review_state === "proposed"
                                    ? "review review--proposed"
                                    : "review"
                                }
                              >
                                {l.review_state}
                              </span>
                              {l.confidence_label && (
                                <span className="confidence" data-level={l.confidence_label}>
                                  <i aria-hidden="true">
                                    <b />
                                  </i>
                                  {l.confidence_label}
                                </span>
                              )}
                            </div>
                            <span className="muted">{l.created_by}</span>
                          </li>
                        ))}
                    </ul>
                  )}
                </div>
              </div>
            </section>
          )}
          {detail.kind === "host" && (
            <ClockSkewSection incident={incident.code} host={detail.code} canEdit={canEdit} />
          )}
        </div>
      )}

      {adding && (
        <form className="form" aria-label="Add Relationship" onSubmit={(e) => e.preventDefault()}>
          <fieldset className="fieldset">
            <legend>Add Relationship</legend>
            <RelationshipFields
              recordKind={detail.kind}
              candidates={all.filter((o) => o.code !== detail.code)}
              types={types}
              evidence={evidence}
              onAdd={(d) =>
                addRelationship.mutate(toRelationshipIn(detail.code, d), {
                  onSuccess: () => setAdding(false),
                })
              }
            />
            {addRelationship.error && (
              <div className="inline-warn" role="alert">
                <Icon name="i-warn" />
                <span>{addRelationship.error.message}</span>
              </div>
            )}
          </fieldset>
        </form>
      )}

      <section className="section" aria-labelledby="rel">
        <nav className="tabs" aria-label="Observation sections">
          {tabs.map((t) => (
            <a
              key={t.id}
              href={`#${t.id}`}
              aria-current={tab === t.id ? "page" : undefined}
              onClick={(e) => {
                e.preventDefault();
                setTab(t.id);
              }}
            >
              {t.label}
              {t.n !== undefined && <span className="n">{t.n}</span>}
            </a>
          ))}
        </nav>
        {tab === "relationships" && <RelationshipsTab detail={detail} base={base} />}
        {tab === "citations" && (
          <CitationsTab detail={detail} evidenceBase={`/incidents/${incident.code}/evidence`} />
        )}
        {tab === "events" && <EventsTab events={events} obs={detail.code} />}
        {tab === "history" && (
          <HistoryTab history={history} code={incident.code} obs={detail.code} canEdit={canEdit} />
        )}
      </section>
    </Work>
  );
}
