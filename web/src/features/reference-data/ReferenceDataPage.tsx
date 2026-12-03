import { type FormEvent, useState } from "react";
import { Link } from "react-router";
import { plural, utcMinutes } from "../../app/format";
import type { Schemas } from "../../app/http";
import { Icon } from "../../app/icon";
import { useSession } from "../../app/session";
import { Frame, Loading, Work } from "../../app/shell";
import {
  type ReferenceDetail,
  type ReferenceOut,
  type ReferencePatch,
  type RefKind,
  useAddUses,
  useCreateReference,
  useEditReference,
  useProposals,
  useProposeCreate,
  useProposeEdit,
  useReferenceItem,
  useReferenceList,
  useReviewProposal,
} from "./api";
import "./reference-data.css";

const SINGULAR: Record<RefKind, { kind: RefKind; plural: string; singular: string }> = {
  threat_actor: { kind: "threat_actor", plural: "Threat Actors", singular: "Threat Actor" },
  intrusion_set: { kind: "intrusion_set", plural: "Intrusion Sets", singular: "Intrusion Set" },
  attack_pattern: { kind: "attack_pattern", plural: "Attack Patterns", singular: "Attack Pattern" },
  vulnerability: { kind: "vulnerability", plural: "Vulnerabilities", singular: "Vulnerability" },
};
const KINDS = (["threat_actor", "intrusion_set", "attack_pattern", "vulnerability"] as const).map(
  (k) => SINGULAR[k],
);

const list = (v: unknown): string[] => (Array.isArray(v) ? v.map(String) : []);
function externalReferences(v: unknown): Schemas["ExternalReference"][] {
  if (!Array.isArray(v)) return [];
  return v.filter(
    (r): r is Schemas["ExternalReference"] =>
      typeof r === "object" && r !== null && "source" in r && typeof r.source === "string",
  );
}
const text = (v: unknown): string => (typeof v === "string" ? v : "");
const NONE = <span className="muted">none recorded</span>;
const stamp = { fontSize: "var(--t-xs)" };

function Cells({ kind, item }: { kind: RefKind; item: ReferenceOut }) {
  const a = item.attributes;
  const updated = (
    <td className="mono num nw" style={stamp}>
      {utcMinutes(item.updated_at)}
    </td>
  );
  switch (kind) {
    case "intrusion_set":
    case "threat_actor":
      return (
        <>
          <td className="muted">{list(a.aliases).join(", ") || "none recorded"}</td>
          <td>{text(a.motivation) || <span className="muted">unknown</span>}</td>
          <td className="num">{item.attack_patterns}</td>
          <td className={item.incidents ? "num" : "num muted"}>{item.incidents || "none"}</td>
          {updated}
        </>
      );
    case "attack_pattern":
      return (
        <>
          <td className="code">{item.external_id}</td>
          <td>{list(a.tactics).join(", ") || NONE}</td>
          <td className="muted">{list(a.platforms).join(", ") || "none recorded"}</td>
          <td className="num">{item.incidents || "none"}</td>
          {updated}
        </>
      );
    case "vulnerability":
      return (
        <>
          <td>{item.description || <span className="muted">no description</span>}</td>
          <td className="num">
            {typeof a.cvss_score === "number" ? a.cvss_score.toFixed(1) : "n/a"}
          </td>
          <td className="num">{item.incidents || "none"}</td>
          {updated}
        </>
      );
  }
}

const HEADS: Record<RefKind, { label: string; num?: boolean }[]> = {
  threat_actor: [
    { label: "Code" },
    { label: "Name" },
    { label: "Aliases" },
    { label: "Motivation" },
    { label: "Attack Patterns", num: true },
    { label: "Incidents", num: true },
    { label: "Updated", num: true },
  ],
  intrusion_set: [
    { label: "Code" },
    { label: "Name" },
    { label: "Aliases" },
    { label: "Motivation" },
    { label: "Attack Patterns", num: true },
    { label: "Incidents", num: true },
    { label: "Updated", num: true },
  ],
  attack_pattern: [
    { label: "Code" },
    { label: "Name" },
    { label: "ATT&CK id" },
    { label: "Tactics" },
    { label: "Platforms" },
    { label: "Incidents", num: true },
    { label: "Updated", num: true },
  ],
  vulnerability: [
    { label: "Code" },
    { label: "Name" },
    { label: "Description" },
    { label: "CVSS", num: true },
    { label: "Incidents", num: true },
    { label: "Updated", num: true },
  ],
};

function AddForm({
  kind,
  singular,
  propose,
  onDone,
}: {
  kind: RefKind;
  singular: string;
  propose: boolean;
  onDone: () => void;
}) {
  const create = useCreateReference();
  const proposeCreate = useProposeCreate();
  const [proposed, setProposed] = useState<string | null>(null);
  const [name, setName] = useState("");
  const [externalId, setExternalId] = useState("");
  const [description, setDescription] = useState("");
  const [motivation, setMotivation] = useState("");
  const [aliases, setAliases] = useState("");
  const [problem, setProblem] = useState<string | null>(null);
  const actor = kind === "intrusion_set" || kind === "threat_actor";
  const needsId = kind === "attack_pattern" || kind === "vulnerability";

  async function submit(e: FormEvent) {
    e.preventDefault();
    setProblem(null);
    const attributes: Record<string, unknown> = {};
    if (actor && motivation.trim()) attributes.motivation = motivation.trim();
    const split = aliases
      .split(",")
      .map((s) => s.trim())
      .filter(Boolean);
    if (actor && split.length) attributes.aliases = split;
    try {
      const body = {
        kind,
        name: name.trim() || externalId.trim(),
        ...(needsId ? { external_id: externalId.trim() } : {}),
        description,
        attributes,
      };
      if (propose) {
        const made = await proposeCreate.mutateAsync(body);
        setProposed(made.name);
        return;
      }
      await create.mutateAsync(body);
      onDone();
    } catch (err) {
      setProblem(err instanceof Error ? err.message : "Could not save");
    }
  }

  return (
    <form className="form" aria-label={`Add ${singular}`} onSubmit={submit}>
      {needsId && (
        <div className="field">
          <label htmlFor="rd-ext">{kind === "vulnerability" ? "CVE id" : "ATT&CK id"}</label>
          <input
            className="input mono"
            id="rd-ext"
            value={externalId}
            onChange={(e) => setExternalId(e.target.value)}
          />
        </div>
      )}
      {kind !== "vulnerability" && (
        <div className="field">
          <label htmlFor="rd-name">Name</label>
          <input
            className="input"
            id="rd-name"
            value={name}
            onChange={(e) => setName(e.target.value)}
          />
        </div>
      )}
      {actor && (
        <>
          <div className="field">
            <label htmlFor="rd-alias">Aliases</label>
            <input
              className="input"
              id="rd-alias"
              placeholder="Comma separated"
              value={aliases}
              onChange={(e) => setAliases(e.target.value)}
            />
          </div>
          <div className="field">
            <label htmlFor="rd-mot">Motivation</label>
            <input
              className="input"
              id="rd-mot"
              value={motivation}
              onChange={(e) => setMotivation(e.target.value)}
            />
          </div>
        </>
      )}
      <div className="field">
        <label htmlFor="rd-desc">Description</label>
        <textarea
          className="textarea"
          id="rd-desc"
          value={description}
          onChange={(e) => setDescription(e.target.value)}
        />
      </div>
      {problem && (
        <div className="inline-warn" role="alert">
          <Icon name="i-warn" />
          <span>{problem}</span>
        </div>
      )}
      {proposed && (
        <p className="hint" role="status">
          <span className="review review--proposed">proposed</span> Proposed: {proposed}. A Lead or
          Admin will review it.
        </p>
      )}
      <div className="actions">
        <button
          className="btn btn--primary"
          type="submit"
          disabled={create.isPending || proposeCreate.isPending || proposed !== null}
        >
          {propose ? "Propose" : "Create"} {singular}
        </button>
        <button className="btn" type="button" onClick={onDone}>
          {proposed ? "Close" : "Cancel"}
        </button>
      </div>
    </form>
  );
}

function ProposalsSection({ editor }: { editor: boolean }) {
  const { data = [] } = useProposals(true);
  const review = useReviewProposal();
  const [rejecting, setRejecting] = useState<string | null>(null);
  const [reason, setReason] = useState("");
  const [problem, setProblem] = useState<string | null>(null);
  if (data.length === 0) return null;

  async function reject(id: string) {
    if (!reason.trim()) {
      setProblem("Give a reason for rejecting.");
      return;
    }
    setProblem(null);
    try {
      await review.mutateAsync({ id, reject: reason.trim() });
      setRejecting(null);
      setReason("");
    } catch (err) {
      setProblem(err instanceof Error ? err.message : "Could not reject");
    }
  }

  return (
    <section className="section" aria-labelledby="pc-h">
      <div className="section-head">
        <h2 id="pc-h">Proposed changes</h2>
        <span className="muted" style={{ marginLeft: "auto" }}>
          {data.filter((p) => p.state === "proposed").length} awaiting review
        </span>
      </div>
      <table className="table">
        <thead>
          <tr>
            <th scope="col">Change</th>
            <th scope="col">Item</th>
            <th scope="col">Proposed by</th>
            <th scope="col">State</th>
            <th scope="col">
              <span className="sr">Review</span>
            </th>
          </tr>
        </thead>
        <tbody>
          {data.map((p) => (
            <tr key={p.id} className={p.state === "proposed" ? "is-proposed" : undefined}>
              <td>{p.action === "create" ? "Add" : "Edit"}</td>
              <td>
                {p.reference && <span className="code">{p.reference} </span>}
                {p.name} <span className="muted">{p.kind.replace("_", " ")}</span>
              </td>
              <td>{p.proposed_by}</td>
              <td>
                <span className={p.state === "proposed" ? "review review--proposed" : "review"}>
                  {p.state}
                </span>
                {p.reviewed_by && <span className="muted"> by {p.reviewed_by}</span>}
                {p.reason && <span className="muted"> · {p.reason}</span>}
              </td>
              <td>
                {editor && p.state === "proposed" && (
                  <>
                    <button
                      className="btn btn--sm"
                      type="button"
                      onClick={() => review.mutate({ id: p.id })}
                    >
                      Accept
                    </button>{" "}
                    {rejecting === p.id ? (
                      <>
                        <input
                          className="input"
                          aria-label="Reason for rejecting"
                          value={reason}
                          onChange={(e) => setReason(e.target.value)}
                        />{" "}
                        <button className="btn btn--sm" type="button" onClick={() => reject(p.id)}>
                          Reject
                        </button>
                      </>
                    ) : (
                      <button
                        className="btn btn--sm"
                        type="button"
                        onClick={() => setRejecting(p.id)}
                      >
                        Reject
                      </button>
                    )}
                  </>
                )}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
      {problem && (
        <div className="inline-warn" role="alert">
          <Icon name="i-warn" />
          <span>{problem}</span>
        </div>
      )}
    </section>
  );
}

function AddPattern({ code }: { code: string }) {
  const add = useAddUses(code);
  const [target, setTarget] = useState("");
  const [problem, setProblem] = useState<string | null>(null);
  async function submit(e: FormEvent) {
    e.preventDefault();
    setProblem(null);
    try {
      await add.mutateAsync(target.trim());
      setTarget("");
    } catch (err) {
      setProblem(err instanceof Error ? err.message : "Could not save");
    }
  }
  return (
    <form className="form form--aside" aria-label="Add Attack Pattern" onSubmit={submit}>
      <div className="field">
        <label htmlFor="rd-uses">Attack Pattern id</label>
        <input
          className="input mono"
          id="rd-uses"
          placeholder="T1110.003"
          value={target}
          onChange={(e) => setTarget(e.target.value)}
        />
      </div>
      {problem && (
        <div className="inline-warn" role="alert">
          <Icon name="i-warn" />
          <span>{problem}</span>
        </div>
      )}
      <div>
        <button className="btn btn--sm" type="submit" disabled={!target.trim() || add.isPending}>
          <Icon name="i-plus" />
          Add Attack Pattern
        </button>
      </div>
    </form>
  );
}

function EditItem({
  item,
  singular,
  propose,
  onDone,
}: {
  item: ReferenceDetail;
  singular: string;
  propose: boolean;
  onDone: () => void;
}) {
  const edit = useEditReference(item.code);
  const proposeEdit = useProposeEdit(item.code);
  const actor = item.kind === "intrusion_set" || item.kind === "threat_actor";
  const named = item.kind !== "vulnerability";
  const was = {
    name: item.name,
    description: item.description,
    aliases: list(item.attributes.aliases).join(", "),
    motivation: text(item.attributes.motivation),
  };
  const [name, setName] = useState(was.name);
  const [description, setDescription] = useState(was.description);
  const [aliases, setAliases] = useState(was.aliases);
  const [motivation, setMotivation] = useState(was.motivation);
  const [problem, setProblem] = useState<string | null>(null);
  const [proposed, setProposed] = useState(false);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setProblem(null);
    const attributes: ReferencePatch["attributes"] = {};
    if (actor && aliases !== was.aliases) {
      attributes.aliases = aliases
        .split(",")
        .map((s) => s.trim())
        .filter(Boolean);
    }
    if (actor && motivation !== was.motivation) attributes.motivation = motivation.trim();
    const patch: ReferencePatch = {
      ...(named && name.trim() !== was.name ? { name: name.trim() } : {}),
      ...(description !== was.description ? { description } : {}),
      ...(Object.keys(attributes).length > 0 ? { attributes } : {}),
    };
    try {
      if (propose) {
        await proposeEdit.mutateAsync(patch);
        setProposed(true);
        return;
      }
      await edit.mutateAsync(patch);
      onDone();
    } catch (err) {
      setProblem(err instanceof Error ? err.message : "Could not save");
    }
  }

  return (
    <form className="form form--aside" aria-label={`Edit ${singular}`} onSubmit={submit}>
      {named && (
        <div className="field">
          <label htmlFor="rd-e-name">Name</label>
          <input
            className="input"
            id="rd-e-name"
            value={name}
            onChange={(e) => setName(e.target.value)}
          />
        </div>
      )}
      {actor && (
        <>
          <div className="field">
            <label htmlFor="rd-e-alias">Aliases</label>
            <input
              className="input"
              id="rd-e-alias"
              placeholder="Comma separated"
              value={aliases}
              onChange={(e) => setAliases(e.target.value)}
            />
          </div>
          <div className="field">
            <label htmlFor="rd-e-mot">Motivation</label>
            <input
              className="input"
              id="rd-e-mot"
              value={motivation}
              onChange={(e) => setMotivation(e.target.value)}
            />
          </div>
        </>
      )}
      <div className="field">
        <label htmlFor="rd-e-desc">Description</label>
        <textarea
          className="textarea"
          id="rd-e-desc"
          value={description}
          onChange={(e) => setDescription(e.target.value)}
        />
      </div>
      {problem && (
        <div className="inline-warn" role="alert">
          <Icon name="i-warn" />
          <span>{problem}</span>
        </div>
      )}
      {proposed && (
        <p className="hint" role="status">
          <span className="review review--proposed">proposed</span> A Lead or Admin will review it.
        </p>
      )}
      <div className="actions">
        <button
          className="btn btn--primary btn--sm"
          type="submit"
          disabled={edit.isPending || proposeEdit.isPending || proposed}
        >
          {propose ? "Propose changes" : "Save changes"}
        </button>
        <button className="btn btn--sm" type="button" onClick={onDone}>
          {proposed ? "Close" : "Cancel"}
        </button>
      </div>
    </form>
  );
}

function Detail({
  item,
  editor,
  proposer,
}: {
  item: ReferenceDetail;
  editor: boolean;
  proposer: boolean;
}) {
  const a = item.attributes;
  const actor = item.kind === "intrusion_set" || item.kind === "threat_actor";
  const refs = externalReferences(a.external_references);
  const [editing, setEditing] = useState(false);
  const singular = SINGULAR[item.kind].singular;
  return (
    <>
      <div className="section-head">
        <h2 id="det-h">{item.name}</h2>
        <span className="code muted" style={{ marginLeft: "auto" }}>
          {item.code}
        </span>
      </div>
      {(editor || proposer) &&
        (editing ? (
          <EditItem
            item={item}
            singular={singular}
            propose={!editor}
            onDone={() => setEditing(false)}
          />
        ) : (
          <div>
            <button className="btn btn--sm" type="button" onClick={() => setEditing(true)}>
              {editor ? `Edit ${singular}` : "Propose edit"}
            </button>
          </div>
        ))}
      {actor && (
        <p className="model-note">
          In an Incident, the Threat Actor is recorded as an Observation <code>attributed-to</code>{" "}
          a known Intrusion Set here, with Citations. This page holds the shared facts that hold in
          every Incident.
        </p>
      )}
      <div className="detail-sec">
        <h3>Description</h3>
        <p style={{ fontSize: "var(--t-sm)" }}>{item.description || "No description."}</p>
        <dl className="legend" style={{ gridTemplateColumns: "auto 1fr" }}>
          {list(a.aliases).length > 0 && (
            <>
              <dt>Aliases</dt>
              <dd>{list(a.aliases).join(", ")}</dd>
            </>
          )}
          {text(a.motivation) && (
            <>
              <dt>Motivation</dt>
              <dd>{text(a.motivation)}</dd>
            </>
          )}
        </dl>
      </div>
      {actor && (
        <div className="detail-sec">
          <h3>Known Attack Patterns</h3>
          {item.uses.length === 0 ? (
            <p className="muted">None recorded.</p>
          ) : (
            <ul className="tlist">
              {item.uses.map((u) => (
                <li key={u.code}>
                  <span className="code">{u.external_id}</span>
                  <span>{u.name}</span>
                </li>
              ))}
            </ul>
          )}
          <AddPattern code={item.code} />
        </div>
      )}
      {item.kind === "attack_pattern" && item.used_by.length > 0 && (
        <div className="detail-sec">
          <h3>Used by</h3>
          <ul className="tlist">
            {item.used_by.map((u) => (
              <li key={u.code}>
                <span className="code">{u.code}</span>
                <span>{u.name}</span>
              </li>
            ))}
          </ul>
        </div>
      )}
      <div className="detail-sec">
        <h3>Linked in your Incidents</h3>
        {item.linked_in.map((l) => (
          <div
            key={l.link}
            className={`callout${l.review_state === "proposed" ? " callout--proposed" : ""}`}
            style={{ flexDirection: "column" }}
          >
            <div
              style={{
                display: "flex",
                gap: "calc(var(--u) * 3)",
                alignItems: "center",
                flexWrap: "wrap",
              }}
            >
              <span className="code">{l.incident}</span>
              <span>
                via <span className="code">{l.source}</span> {l.source_name}
              </span>
            </div>
            <div
              style={{
                display: "flex",
                gap: "calc(var(--u) * 3)",
                alignItems: "center",
                flexWrap: "wrap",
              }}
            >
              <span className="code">{l.link}</span>
              <code>{l.type}</code>
              <span
                className={
                  l.review_state === "accepted" ? "review" : `review review--${l.review_state}`
                }
              >
                {l.review_state}
              </span>
            </div>
            <div
              className="muted"
              style={{
                ...stamp,
                display: "flex",
                gap: "calc(var(--u) * 3)",
                alignItems: "center",
                flexWrap: "wrap",
              }}
            >
              {l.created_by}
              {l.confidence_label && (
                <span className="confidence" data-level={l.confidence_label}>
                  <i aria-hidden="true">
                    <b />
                  </i>
                  {l.confidence_label}
                </span>
              )}{" "}
              Confidence
            </div>
          </div>
        ))}
        {item.linked_in.length === 0 && <p className="muted">None of your Incidents link to it.</p>}
        {item.hidden_incidents > 0 && (
          <div className="scope-note muted" style={stamp}>
            <Icon name="i-lock" />
            <span>
              {item.hidden_incidents} more {item.hidden_incidents === 1 ? "Incident" : "Incidents"}{" "}
              you can't open {item.hidden_incidents === 1 ? "links" : "link"} this{" "}
              {SINGULAR[item.kind].singular}. Counts only; no titles are shown.
            </span>
          </div>
        )}
      </div>
      {refs.length > 0 && (
        <div className="detail-sec">
          <h3>External references</h3>
          <ul className="refs">
            {refs.map((r) => (
              <li key={`${r.source}${r.external_id}${r.url}`}>
                <span className="code">{r.external_id || r.source}</span>
                <span>{r.description || r.url || r.source}</span>
              </li>
            ))}
          </ul>
        </div>
      )}
      <div className="detail-sec">
        <h3>History</h3>
        <ul className="refs">
          {item.history.map((h) => (
            <li key={`${h.at}${h.text}`}>
              <span className="mono muted">{utcMinutes(h.at)}</span>
              <span>
                {h.by} {h.text}
              </span>
            </li>
          ))}
        </ul>
      </div>
    </>
  );
}

export function ReferenceDataPage() {
  const [kind, setKind] = useState<RefKind>("intrusion_set");
  const [query, setQuery] = useState("");
  const [selected, setSelected] = useState<string | null>(null);
  const [adding, setAdding] = useState(false);
  const { data, isPending, error } = useReferenceList(kind, query.trim());
  const { data: detail } = useReferenceItem(selected);
  const meta = SINGULAR[kind];
  const counts = data?.counts;
  const sync = data?.last_sync;
  const editor = data?.can_edit ?? false;
  const proposer = data?.can_propose ?? false;
  const { me } = useSession();
  const role = me.is_admin ? "Admin" : editor ? "Lead" : proposer ? "Analyst" : undefined;

  return (
    <Frame
      railLabel="Navigation"
      {...(role ? { role } : {})}
      rail={
        <nav className="nav">
          <Link to="/">Incidents</Link>
        </nav>
      }
      crumbs={
        <>
          <span>Reference Data</span>
          <span aria-hidden="true">/</span>
          <span aria-current="page">{meta.plural}</span>
        </>
      }
      search={
        <div className="search">
          <input
            className="input"
            type="search"
            placeholder="Search Reference Data"
            aria-label="Search Reference Data"
            value={query}
            onChange={(e) => setQuery(e.target.value)}
          />
        </div>
      }
    >
      <Work
        aside={
          selected && detail ? (
            <aside className="aside" aria-labelledby="det-h">
              <Detail key={detail.code} item={detail} editor={editor} proposer={proposer} />
            </aside>
          ) : undefined
        }
        status={
          <>
            <b>Reference Data</b>
            <span>not scoped to an Incident</span>
            {sync && <span>Last synced from {sync.source}, no live feed</span>}
            <span className="end">{plural(data?.total ?? 0, meta.singular)}</span>
          </>
        }
      >
        <div className="head">
          <div className="head-text">
            <h1>{meta.plural}</h1>
          </div>
          {(editor || proposer) && (
            <div className="head-actions">
              <button className="btn btn--primary" type="button" onClick={() => setAdding(true)}>
                <Icon name="i-plus" />
                {proposer ? "Propose" : "Add"} {meta.singular}
              </button>
            </div>
          )}
        </div>

        <div className="callout">
          <Icon name="i-link" />
          <div>
            <strong>Shared across all Incidents, not scoped to one.</strong>{" "}
            <span className="muted">
              Leads and Admins add and edit Reference Data. Analysts propose changes; a Lead or
              Admin reviews them.
            </span>{" "}
            <span className="muted">
              {editor
                ? "You are a Lead, so your edits apply directly."
                : proposer
                  ? "Your changes are proposals until a Lead or Admin accepts them."
                  : "You can read Reference Data."}
            </span>
          </div>
        </div>

        {adding && (
          <AddForm
            kind={kind}
            singular={meta.singular}
            propose={proposer}
            onDone={() => setAdding(false)}
          />
        )}

        <section className="section" aria-labelledby="rd-tab">
          <nav className="tabs" aria-label="Reference Data sections">
            {KINDS.map((k) => (
              <a
                key={k.kind}
                href={`#${k.kind}`}
                id={k.kind === kind ? "rd-tab" : undefined}
                aria-current={k.kind === kind ? "page" : undefined}
                onClick={(e) => {
                  e.preventDefault();
                  setKind(k.kind);
                  setSelected(null);
                  setAdding(false);
                }}
              >
                {k.plural}
                <span className="n">
                  {counts ? (counts[k.kind] ?? 0).toLocaleString("en-GB") : ""}
                </span>
              </a>
            ))}
          </nav>
          {error && (
            <div className="callout callout--refutes" role="alert">
              <Icon name="i-warn" />
              <div>Could not load Reference Data: {error.message}</div>
            </div>
          )}
          {isPending && <Loading what="Reference Data" />}
          {data && data.items.length === 0 && (
            <div className="empty">
              <h3>No {meta.plural} yet</h3>
              <p>Add one, or load an offline bundle with the CLI.</p>
            </div>
          )}
          {data && data.items.length > 0 && (
            <table className="table">
              <thead>
                <tr>
                  {HEADS[kind].map((h) => (
                    <th key={h.label} scope="col" className={h.num ? "num" : undefined}>
                      {h.label}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {data.items.map((item) => (
                  <tr key={item.code} aria-selected={item.code === selected}>
                    <td className="code">{item.code}</td>
                    <td className="nw">
                      <a
                        href={`#${item.code}`}
                        onClick={(e) => {
                          e.preventDefault();
                          setSelected(item.code);
                        }}
                      >
                        {item.name}
                      </a>
                    </td>
                    <Cells kind={kind} item={item} />
                  </tr>
                ))}
              </tbody>
            </table>
          )}
          <p className="muted" style={stamp}>
            Incidents counts only Incidents you can open. Attack Patterns counts Attack Patterns the
            item <code>uses</code>. Attack Patterns load from MITRE's ATT&amp;CK STIX bundle
            (offline).
          </p>
          {sync && (
            <div className="scope-note muted" style={stamp}>
              <Icon name="i-clock" />
              <span>
                Last synced from offline bundle {sync.source} {sync.at.slice(0, 10)}. This
                deployment is air-gapped; there is no live feed.
              </span>
            </div>
          )}
        </section>
        {(editor || proposer) && <ProposalsSection editor={editor} />}
      </Work>
    </Frame>
  );
}
