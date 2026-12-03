import { useQueryClient } from "@tanstack/react-query";
import { type FormEvent, Fragment, useState } from "react";
import { Link, useParams } from "react-router";
import { plural, shortHash, utcMinutes } from "../../app/format";
import { ApiError } from "../../app/http";
import { Icon, type IconName } from "../../app/icon";
import { useSession } from "../../app/session";
import { Loading, Work } from "../../app/shell";
import { useMembers } from "../incidents/api";
import { useCurrentIncident } from "../incidents/IncidentLayout";
import {
  type CustodyEntryOut,
  type EvidenceOut,
  evidenceKeys,
  type RestrictedEvidenceOut,
  useCitedBy,
  useCiteFromEvidence,
  useCustody,
  useDownload,
  useEvidence,
  usePreview,
  useRestrict,
} from "./api";
import { formatSize, typeLabel } from "./format";
import "./evidence.css";

const WINDOW = 200;

const ACTION_ICON: Record<CustodyEntryOut["action"], IconName> = {
  collected: "i-plus",
  accessed: "i-file",
  transferred: "i-link",
  exported: "i-link",
  verified: "i-check",
  redaction_created: "i-eye-off",
  restriction_changed: "i-lock",
};

function hiddenRows(entries: CustodyEntryOut[], total: number) {
  const seen = new Set(entries.map((e) => e.number));
  const gaps: { from: number; to: number }[] = [];
  for (let n = 1; n <= total; n++) {
    if (seen.has(n)) continue;
    const last = gaps.at(-1);
    if (last && last.to === n - 1) last.to = n;
    else gaps.push({ from: n, to: n });
  }
  return gaps;
}

function CodeLinks(props: { base: string; codes: string[] }) {
  return props.codes.map((code, i) => (
    <Fragment key={code}>
      {i > 0 && ", "}
      <Link className="code" to={`${props.base}/${code}`}>
        {code}
      </Link>
    </Fragment>
  ));
}

function ContentPreview(props: { code: string; item: EvidenceOut }) {
  const { code, item } = props;
  const [start, setStart] = useState(1);
  const { data, error } = usePreview(code, item.code, start, WINDOW, item.storage === "stored");

  if (item.storage === "external") {
    return (
      <p className="muted">
        The content is held outside imladris at {item.external_location}. Only its hash is recorded
        here.
      </p>
    );
  }
  if (error) {
    return (
      <p className="muted" role="status">
        {error.message}
      </p>
    );
  }
  if (!data) return <Loading what="content preview" />;

  const last = data.start + data.lines.length - 1;
  const numbered = data.lines.map((text, i) => ({ number: data.start + i, text }));
  const label = `${data.filename ?? item.code}, lines ${data.start}–${last} of ${data.total_lines.toLocaleString("en-GB")}`;
  return (
    <>
      <div className="section-head">
        <h2 id="prev-h">Content preview</h2>
        <span className="muted" style={{ fontSize: "var(--t-sm)" }}>
          {label}
        </span>
      </div>
      <div
        className="preview"
        // biome-ignore lint/a11y/noNoninteractiveTabindex: a scrollable region must be keyboard reachable
        tabIndex={0}
        role="region"
        aria-label={`${data.filename ?? item.code} lines ${data.start} to ${last}`}
      >
        <table>
          <caption className="sr">
            Lines {data.start} to {last}
          </caption>
          <tbody>
            {numbered.map((row) => (
              <tr key={row.number}>
                <td className="ln">{row.number}</td>
                <td className="src">{row.text}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {data.total_lines > WINDOW && (
        <div className="actions">
          <button
            className="btn btn--sm"
            type="button"
            disabled={start === 1}
            onClick={() => setStart(Math.max(1, start - WINDOW))}
          >
            Previous {WINDOW} lines
          </button>
          <button
            className="btn btn--sm"
            type="button"
            disabled={last >= data.total_lines}
            onClick={() => setStart(start + WINDOW)}
          >
            Next {WINDOW} lines
          </button>
        </div>
      )}
    </>
  );
}

function claimPath(code: string, claim: string): string | null {
  if (claim.startsWith("FD-")) return `/incidents/${code}/findings/${claim}`;
  if (/^(RL|VD)-/.test(claim)) return null;
  return `/incidents/${code}/observations/${claim}`;
}

function CitedBy(props: { code: string; evidence: string; canCite: boolean }) {
  const { data: rows = [], error } = useCitedBy(props.code, props.evidence, true);
  const cite = useCiteFromEvidence(props.code, props.evidence);
  const client = useQueryClient();
  const [open, setOpen] = useState(false);
  const [claim, setClaim] = useState("");
  const [stance, setStance] = useState<"supports" | "refutes">("supports");
  const [locator, setLocator] = useState("");

  async function submit(e: FormEvent) {
    e.preventDefault();
    await cite.mutateAsync({ claim: claim.trim().toUpperCase(), stance, locator, excerpt: "" });
    await client.invalidateQueries({ queryKey: evidenceKeys.citedBy(props.code, props.evidence) });
    await client.invalidateQueries({ queryKey: evidenceKeys.one(props.code, props.evidence) });
    setOpen(false);
    setClaim("");
    setLocator("");
  }

  return (
    <section className="section" aria-labelledby="cb-h">
      <div className="section-head">
        <h2 id="cb-h">Cited by</h2>
        <span className="muted mono">{rows.length}</span>
        {props.canCite && !open && (
          <button
            className="btn btn--sm"
            type="button"
            style={{ marginLeft: "auto" }}
            onClick={() => setOpen(true)}
          >
            <Icon name="i-plus" />
            Cite
          </button>
        )}
      </div>
      {open && (
        <form className="form" aria-label="Cite this Evidence" onSubmit={submit}>
          <div className="field">
            <label htmlFor="cite-claim">Claim code</label>
            <input
              className="input mono"
              id="cite-claim"
              placeholder="FD-007, RL-033, VD-002, EX-001"
              value={claim}
              onChange={(e) => setClaim(e.target.value)}
              required
            />
          </div>
          <div className="field">
            <span className="label" id="cite-stance">
              Stance
            </span>
            <div className="seg" role="radiogroup" aria-labelledby="cite-stance">
              {(["supports", "refutes"] as const).map((s) => (
                <label key={s}>
                  <input
                    type="radio"
                    name="cite-stance"
                    checked={stance === s}
                    onChange={() => setStance(s)}
                  />
                  <span>
                    <Icon name={s} />
                    {s}
                  </span>
                </label>
              ))}
            </div>
          </div>
          <div className="field">
            <label htmlFor="cite-locator">Locator</label>
            <input
              className="input mono"
              id="cite-locator"
              value={locator}
              onChange={(e) => setLocator(e.target.value)}
            />
          </div>
          {cite.error && (
            <span className="error" role="alert">
              {cite.error.message}
            </span>
          )}
          <div className="actions">
            <button className="btn btn--primary" type="submit" disabled={cite.isPending}>
              Add Citation
            </button>
            <button className="btn" type="button" onClick={() => setOpen(false)}>
              Cancel
            </button>
          </div>
        </form>
      )}
      {error && (
        <span className="error" role="alert">
          {error.message}
        </span>
      )}
      {rows.length === 0 && !error ? (
        <p className="muted">Nothing cites this Evidence yet.</p>
      ) : (
        rows.length > 0 && (
          <table className="table">
            <thead>
              <tr>
                <th scope="col">Code</th>
                <th scope="col">Claim</th>
                <th scope="col">Stance</th>
                <th scope="col">Locator</th>
                <th scope="col">Review State</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((r) => {
                const to = claimPath(props.code, r.claim);
                return (
                  <tr key={r.citation_id}>
                    <td className="code">{to ? <Link to={to}>{r.claim}</Link> : r.claim}</td>
                    <td>{r.summary}</td>
                    <td>
                      <span className={`mark mark--${r.stance}`}>
                        <Icon name={r.stance} />
                        {r.stance}
                      </span>
                    </td>
                    <td className="mono" style={{ whiteSpace: "nowrap" }}>
                      {r.locator}
                    </td>
                    <td>
                      <span
                        className={
                          r.review_state === "accepted"
                            ? "review"
                            : `review review--${r.review_state}`
                        }
                      >
                        {r.review_state}
                      </span>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        )
      )}
    </section>
  );
}

function Custody(props: { entries: CustodyEntryOut[]; total: number; restricted: boolean }) {
  const gaps = props.restricted ? hiddenRows(props.entries, props.total) : [];
  const rows = [
    ...props.entries.map((e) => ({ at: e.number, entry: e, gap: null })),
    ...gaps.map((g) => ({ at: g.from, entry: null, gap: g })),
  ].sort((a, b) => a.at - b.at);
  return (
    <section className="section" aria-labelledby="coc-h">
      <div className="section-head">
        <h2 id="coc-h">Chain of Custody</h2>
        <span className="muted" style={{ fontSize: "var(--t-sm)" }}>
          {props.restricted
            ? "Append-only. Entries by or about named members are hidden."
            : "Append-only. Entries cannot be edited or removed."}
        </span>
      </div>
      <table className="table" aria-labelledby="coc-h">
        <thead>
          <tr>
            <th scope="col" className="num">
              No.
            </th>
            <th scope="col" className="num">
              When
            </th>
            <th scope="col">Action</th>
            <th scope="col">By</th>
            <th scope="col">Detail</th>
          </tr>
        </thead>
        <tbody>
          {rows.map(({ entry: e, gap }) =>
            gap ? (
              <tr key={`gap-${gap.from}`}>
                <td className="num muted">
                  {gap.from === gap.to ? gap.from : `${gap.from} to ${gap.to}`}
                </td>
                <td className="num muted">hidden</td>
                <td colSpan={3} className="muted">
                  <span className="mark">
                    <Icon name="i-lock" />
                    {gap.to - gap.from + 1} {gap.to === gap.from ? "entry" : "entries"} visible to
                    named members only
                  </span>
                </td>
              </tr>
            ) : e ? (
              <tr key={e.number}>
                <td className="num muted">{e.number}</td>
                <td className="num">{utcMinutes(e.occurred_at)}</td>
                <td>
                  <span className="mark">
                    <Icon name={ACTION_ICON[e.action]} />
                    {e.action.replace("_", " ")}
                  </span>
                </td>
                <td>{e.by}</td>
                <td>
                  {e.detail}
                  {e.hash_verified && (
                    <span className="mark mark--supports" style={{ marginLeft: "var(--u)" }}>
                      <Icon name="i-check" />
                      {e.action === "collected" ? "hash verified on upload" : "hash verified"}
                    </span>
                  )}
                </td>
              </tr>
            ) : null,
          )}
        </tbody>
      </table>
    </section>
  );
}

function Metadata(props: { item: EvidenceOut; base: string; verifiedAt: string | null }) {
  const { item, base, verifiedAt } = props;
  const supersession = [
    item.supersedes && (
      <span key="of">
        supersedes <CodeLinks base={base} codes={[item.supersedes]} />
      </span>
    ),
    item.superseded_by.length > 0 && (
      <span key="by">
        superseded by <CodeLinks base={base} codes={item.superseded_by} />
      </span>
    ),
  ].filter(Boolean);
  return (
    <aside className="aside" aria-labelledby="meta-h">
      <div className="section-head">
        <h2 id="meta-h">Metadata</h2>
        <span className="code muted" style={{ marginLeft: "auto" }}>
          {item.code}
        </span>
      </div>
      <dl className="meta">
        <dt>sha256</dt>
        <dd className="hash mono">{item.sha256}</dd>
        <dt>Size</dt>
        <dd className="mono">
          {item.size_bytes.toLocaleString("en-GB")} bytes ({formatSize(item.size_bytes)})
        </dd>
        <dt>Type</dt>
        <dd>{typeLabel(item.type)}</dd>
        <dt>Filename</dt>
        <dd className="mono">{item.filename ?? "none"}</dd>
        {item.external_location && (
          <>
            <dt>Held at</dt>
            <dd className="mono">{item.external_location}</dd>
          </>
        )}
        <dt>Source</dt>
        <dd>{item.source_system || "Not recorded"}</dd>
        <dt>Method</dt>
        <dd>{item.collection_method || "Not recorded"}</dd>
        <dt>Collected at</dt>
        <dd className="mono">{utcMinutes(item.collected_at)}</dd>
        <dt>Collected by</dt>
        <dd>{item.collected_by}</dd>
        <dt>Saved by</dt>
        <dd>{item.saved_by} (Author)</dd>
        {(item.redacted_from || item.redacted_copies.length > 0) && (
          <>
            <dt>Redaction</dt>
            <dd>
              {item.redacted_from && (
                <>
                  redacted from <CodeLinks base={base} codes={[item.redacted_from]} />
                </>
              )}
              {item.redacted_from && item.redacted_copies.length > 0 && "; "}
              {item.redacted_copies.length > 0 && (
                <>
                  redacted copy <CodeLinks base={base} codes={item.redacted_copies} />
                </>
              )}
            </dd>
          </>
        )}
        <dt>Supersession</dt>
        {supersession.length > 0 ? (
          <dd>
            {supersession.map((part, i) => (
              <Fragment key={i === 0 ? "first" : "second"}>
                {i > 0 && "; "}
                {part}
              </Fragment>
            ))}
          </dd>
        ) : (
          <dd className="muted">Not superseded, supersedes nothing</dd>
        )}
      </dl>
      {verifiedAt && (
        <div className="callout">
          <Icon name="i-check" style={{ color: "var(--supports)" }} />
          <div>
            <strong>Hash verified.</strong>{" "}
            <span className="muted">
              The sha256 computed by the uploader matched the server on {verifiedAt}.
            </span>
          </div>
        </div>
      )}
    </aside>
  );
}

function AccessControl(props: { code: string; evidence: string; named: string[] }) {
  const { data: members = [] } = useMembers(props.code);
  const restrict = useRestrict(props.code, props.evidence);
  const { me } = useSession();
  const [named, setNamed] = useState(props.named.length > 0 ? props.named : [me.username]);
  const restricted = props.named.length > 0;
  const toggle = (username: string) =>
    setNamed((now) =>
      now.includes(username) ? now.filter((u) => u !== username) : [...now, username],
    );
  return (
    <section className="section" aria-labelledby="acc-h">
      <div className="section-head">
        <h2 id="acc-h">Access</h2>
        <span className="muted" style={{ fontSize: "var(--t-sm)" }}>
          Lead only. Other members still see the code and hash.
        </span>
      </div>
      <div className="picker">
        <fieldset className="chips" style={{ border: 0, padding: 0, margin: 0 }}>
          <legend className="label">Named members</legend>
          {members.map((m) => (
            <label key={m.username} className="check">
              <input
                type="checkbox"
                checked={named.includes(m.username)}
                onChange={() => toggle(m.username)}
              />
              {m.username}
            </label>
          ))}
        </fieldset>
        <div className="actions">
          <button
            className="btn"
            type="button"
            disabled={named.length === 0 || restrict.isPending}
            onClick={() => restrict.mutate(named)}
          >
            <Icon name="i-lock" />
            Restrict to named members
          </button>
          {restricted && (
            <button
              className="btn"
              type="button"
              disabled={restrict.isPending}
              onClick={() => restrict.mutate(null)}
            >
              Lift restriction
            </button>
          )}
        </div>
        {restrict.error && (
          <span className="error" role="alert">
            {restrict.error.message}
          </span>
        )}
      </div>
    </section>
  );
}

function RestrictedDetail(props: {
  item: RestrictedEvidenceOut;
  custody: CustodyEntryOut[];
  code: string;
  lead: boolean;
}) {
  const { item, custody, code } = props;
  const base = `/incidents/${code}/evidence`;
  const status = (
    <>
      <b>{item.code}</b>
      <span>sha256 {shortHash(item.sha256)}</span>
      <span>
        collected {utcMinutes(item.collected_at)} by {item.collected_by}
      </span>
      <span className="end">Restricted · content hidden</span>
    </>
  );
  return (
    <Work
      status={status}
      aside={
        <aside className="aside" aria-labelledby="meta-h">
          <div className="section-head">
            <h2 id="meta-h">Metadata</h2>
            <span className="code muted" style={{ marginLeft: "auto" }}>
              {item.code}
            </span>
          </div>
          <dl className="meta">
            <dt>sha256</dt>
            <dd className="hash">{item.sha256}</dd>
            <dt>Size</dt>
            <dd className="mono">
              {item.size_bytes.toLocaleString("en-GB")} bytes ({formatSize(item.size_bytes)})
            </dd>
            <dt>Collected at</dt>
            <dd className="mono">{utcMinutes(item.collected_at)}</dd>
            <dt>Collected by</dt>
            <dd>{item.collected_by}</dd>
            <dt>Cited by</dt>
            <dd className="mono">{plural(item.cited_by, "record")}</dd>
            <dt>Who can grant access</dt>
            <dd>Ask a Lead: {item.leads.join(", ")}</dd>
          </dl>
          <div className="callout callout--warn">
            <Icon name="i-lock" style={{ color: "var(--warn)" }} />
            <div>
              <strong>Hash is public to members.</strong>{" "}
              <span className="muted">
                You can compare it against an external copy without opening the content.
              </span>
            </div>
          </div>
        </aside>
      }
    >
      <div className="head">
        <div className="head-text">
          <h1>
            <span className="code">{item.code}</span> Restricted Evidence
          </h1>
        </div>
        <div className="head-actions">
          <button
            className="btn"
            type="button"
            disabled
            aria-disabled="true"
            title="Only named members can download Restricted Evidence"
          >
            <Icon name="i-lock" />
            Download
          </button>
        </div>
      </div>

      <dl className="facts">
        <div>
          <dt>Access</dt>
          <dd>
            <span className="mark mark--restricted">
              <Icon name="i-lock" />
              Restricted
            </span>
          </dd>
        </div>
        <div>
          <dt>Size</dt>
          <dd className="mono">{formatSize(item.size_bytes)}</dd>
        </div>
        <div>
          <dt>Cited by</dt>
          <dd className="mono">{item.cited_by}</dd>
        </div>
        <div>
          <dt>Collected by</dt>
          <dd>{item.collected_by}</dd>
        </div>
        <div className="end">
          <dt>Collected</dt>
          <dd className="mono">{utcMinutes(item.collected_at)}</dd>
        </div>
      </dl>

      <section className="locked" aria-labelledby="lock-h">
        <Icon name="i-lock" />
        <h2 id="lock-h">Content hidden: you are not a named member</h2>
        <p className="muted">
          A Lead restricted this Evidence to named members of {code}. You are a member of the
          Incident, so you can see that it exists and verify its hash, but not what it is.
        </p>
        <ul>
          <li>Hidden from you: title, filename, type, description, source, content and preview.</li>
          <li>
            Hidden from you: which Findings and Relationships cite it. You see only the count.
          </li>
        </ul>
        <p className="visible">
          Visible to you: code, sha256, size, collected at and by, cited-by count, and the Chain of
          Custody entries listed below.
        </p>
        <div className="chips">
          <span className="mark">
            <Icon name="i-user" style={{ color: "var(--muted)" }} />
            To request access, ask a Lead:{" "}
            <strong className="mono" style={{ color: "var(--text-strong)" }}>
              {item.leads.join(", ")}
            </strong>
          </span>
        </div>
      </section>

      {item.redacted_copies.map((copy) => (
        <div className="copy" key={copy}>
          <Icon name="i-link" style={{ color: "var(--supports)" }} />
          <div className="text">
            <span>
              <span className="code">{copy}</span> is the redacted copy of this item (
              <code>redacted-from {item.code}</code>).
            </span>
            <span className="muted">Sensitive content removed. You can open it.</span>
          </div>
          <Link className="btn" to={`${base}/${copy}`}>
            Open {copy}
          </Link>
        </div>
      ))}

      {props.lead && <AccessControl code={code} evidence={item.code} named={item.named_members} />}

      <Custody entries={custody} total={item.custody_entries} restricted />
    </Work>
  );
}

export function EvidenceDetailPage() {
  const incident = useCurrentIncident();
  const ev = useParams().evidenceCode ?? "";
  const base = `/incidents/${incident.code}/evidence`;
  const { data: item, error } = useEvidence(incident.code, ev);
  const { data: custody = [] } = useCustody(incident.code, ev);
  const download = useDownload(incident.code, ev);
  const collected = custody.find((e) => e.action === "collected" && e.hash_verified);

  if (error || !item) {
    const missing = error instanceof ApiError && error.status === 404;
    return (
      <Work status={<b>{ev}</b>}>
        {error ? (
          <div className="empty" role={missing ? undefined : "alert"}>
            <h3>{missing ? "Evidence not found" : "Could not load this Evidence"}</h3>
            <p>{missing ? "It does not exist in this Incident." : error.message}</p>
          </div>
        ) : (
          <Loading what="Evidence" />
        )}
      </Work>
    );
  }

  if (item.view === "restricted") {
    return (
      <RestrictedDetail
        item={item}
        custody={custody}
        code={incident.code}
        lead={incident.your_role === "lead"}
      />
    );
  }

  const status = (
    <>
      <b>{item.code}</b>
      <span>sha256 {shortHash(item.sha256)}</span>
      <span>
        collected {utcMinutes(item.collected_at)} by {item.collected_by}
      </span>
      <span className="end">immutable{collected ? " · hash verified" : ""}</span>
    </>
  );

  return (
    <Work
      status={status}
      aside={
        <Metadata
          item={item}
          base={base}
          verifiedAt={collected ? utcMinutes(collected.occurred_at) : null}
        />
      }
    >
      <div className="head">
        <div className="head-text">
          <h1>
            <span className="code">{item.code}</span> {item.title}
          </h1>
        </div>
        <div className="head-actions">
          {item.storage === "stored" && (
            <button
              className="btn"
              type="button"
              disabled={download.isPending}
              onClick={() => download.mutate(item.filename ?? `${item.code}.bin`)}
            >
              <Icon name="i-file" />
              Download
            </button>
          )}
          {incident.your_role !== "viewer" && (
            <Link className="btn" to={`${base}/${item.code}/redact`}>
              <Icon name="i-eye-off" />
              Create Redaction
            </Link>
          )}
          {incident.your_role !== "viewer" && (
            <Link className="btn" to={`${base}/new?supersedes=${item.code}`}>
              <Icon name="i-undo" />
              Supersede
            </Link>
          )}
        </div>
      </div>
      {download.error && (
        <span className="error" role="alert">
          {download.error.message}
        </span>
      )}

      <dl className="facts">
        {item.restricted && (
          <div>
            <dt>Access</dt>
            <dd>
              <span className="mark mark--restricted">
                <Icon name="i-lock" />
                Restricted
              </span>
            </dd>
          </div>
        )}
        <div>
          <dt>Type</dt>
          <dd>{typeLabel(item.type)}</dd>
        </div>
        <div>
          <dt>Size</dt>
          <dd className="mono">{formatSize(item.size_bytes)}</dd>
        </div>
        <div>
          <dt>Custody entries</dt>
          <dd className="mono">{custody.length || item.custody_entries}</dd>
        </div>
        <div>
          <dt>Cited by</dt>
          <dd className="mono">{item.cited_by}</dd>
        </div>
        <div className="end">
          <dt>Collected</dt>
          <dd className="mono">{utcMinutes(item.collected_at)}</dd>
        </div>
      </dl>

      <div className="callout">
        <Icon name="i-lock" style={{ color: "var(--supports)" }} />
        <div>
          <strong>Immutable.</strong>{" "}
          <span className="muted">
            This Evidence cannot be edited. To correct it, Supersede it with a new item.
          </span>
        </div>
      </div>

      {item.restricted && <p className="muted">Named members: {item.named_members.join(", ")}</p>}

      <section className="section" aria-labelledby="prev-h">
        <ContentPreview code={incident.code} item={item} />
      </section>

      <CitedBy
        code={incident.code}
        evidence={item.code}
        canCite={incident.your_role !== "viewer"}
      />

      {incident.your_role === "lead" && (
        <AccessControl code={incident.code} evidence={item.code} named={item.named_members} />
      )}

      <Custody entries={custody} total={item.custody_entries} restricted={false} />
    </Work>
  );
}
