import { type FormEvent, useState } from "react";
import { Link } from "react-router";
import { plural, utcMinutes } from "../../app/format";
import { Icon } from "../../app/icon";
import { RoleSelect } from "../../app/RoleSelect";
import { ROLE_LABEL, ROLES, type Role } from "../../app/roles";
import { useSession } from "../../app/session";
import { Loading, Work } from "../../app/shell";
import {
  type MemberOut,
  type TokenIssued,
  type TokenOut,
  useAgentTokenActions,
  useAgentTokens,
  useAudit,
  useMembers,
  useMembership,
} from "./api";
import { useCurrentIncident } from "./IncidentLayout";
import { MemberPicker } from "./MemberPicker";

const ADD_ROLE_OPTIONS: readonly Role[] = ["analyst", "viewer", "lead"];
const LAST_LEAD = "Last Lead. Make another member Lead first.";

function AddMemberForm(props: { code: string }) {
  const { add } = useMembership(props.code);
  const [username, setUsername] = useState("");
  const [role, setRole] = useState<Role>("analyst");

  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (!username.trim()) return;
    add.mutate({ username: username.trim(), role }, { onSuccess: () => setUsername("") });
  };

  return (
    <>
      <div className="section-head">
        <h2 id="add-h">Add member</h2>
      </div>
      <form className="section" aria-labelledby="add-h" onSubmit={submit}>
        <div className="field">
          <label htmlFor="a-member">Member</label>
          <MemberPicker
            id="a-member"
            placeholder="Search Members by name"
            value={username}
            onChange={setUsername}
          />
          <span className="hint">Admins have no Incident access until added here.</span>
          {add.error && (
            <span className="error" role="alert">
              {add.error.message}
            </span>
          )}
        </div>
        <div className="field">
          <label htmlFor="a-role">Role</label>
          <RoleSelect id="a-role" value={role} options={ADD_ROLE_OPTIONS} onChange={setRole} />
        </div>
        <div>
          <button className="btn btn--primary" type="submit" disabled={add.isPending}>
            <Icon name="i-plus" />
            Add member
          </button>
        </div>
      </form>
    </>
  );
}

const DAY = 86_400_000;
const NEAR_EXPIRY_DAYS = 3;
const DATE_HINT = "Use a date like 2027-03-03 00:00 UTC.";

function parseExpiry(text: string): string | null {
  const m = /^(\d{4}-\d{2}-\d{2})(?:[ T](\d{2}:\d{2}))?(?::\d{2}(?:\.\d+)?)?\s*(?:UTC|Z)?$/i.exec(
    text.trim(),
  );
  if (!m) return null;
  const iso = `${m[1]}T${m[2] ?? "00:00"}:00.000Z`;
  return Number.isNaN(Date.parse(iso)) ? null : iso;
}

function defaultExpiry(): string {
  return `${new Date(Date.now() + 90 * DAY).toISOString().slice(0, 10)} 00:00 UTC`;
}

function IssueTokenForm(props: { code: string }) {
  const { issue } = useAgentTokenActions(props.code);
  const [agent, setAgent] = useState("");
  const [expires, setExpires] = useState(defaultExpiry);
  const [problem, setProblem] = useState<string | null>(null);
  const [issued, setIssued] = useState<TokenIssued | null>(null);

  const submit = (event: FormEvent) => {
    event.preventDefault();
    const expires_at = parseExpiry(expires);
    if (!expires_at) {
      setProblem(DATE_HINT);
      return;
    }
    setProblem(null);
    issue.mutate(
      { agent: agent.trim(), expires_at },
      {
        onSuccess: (token) => {
          setIssued(token);
          setAgent("");
        },
      },
    );
  };

  const error = problem ?? issue.error?.message;
  return (
    <>
      <div className="section-head">
        <h2 id="tok-h">Issue Agent token</h2>
      </div>
      <form className="section" aria-labelledby="tok-h" onSubmit={submit}>
        <div className="field">
          <label htmlFor="t-agent">Agent</label>
          <input
            className="input"
            id="t-agent"
            type="text"
            placeholder="agent:triage-bot"
            value={agent}
            onChange={(e) => setAgent(e.target.value)}
          />
        </div>
        <div className="field">
          <label htmlFor="t-exp">Expires (UTC)</label>
          <input
            className="input mono"
            id="t-exp"
            type="text"
            value={expires}
            onChange={(e) => setExpires(e.target.value)}
          />
          <span className="hint">Required. Maximum 90 days. Revoke any time.</span>
          {error && (
            <span className="error" role="alert">
              {error}
            </span>
          )}
        </div>
        <div>
          <button className="btn" type="submit" disabled={issue.isPending || !agent.trim()}>
            <Icon name="i-plus" />
            Issue token
          </button>
        </div>
      </form>
      {issued && (
        <div className="callout" role="status">
          <Icon name="i-lock" />
          <div>
            <strong>Token for {issued.agent}</strong>
            <p>
              <code className="mono">{issued.token}</code>
            </p>
            <span className="muted">Copy it now. It cannot be shown again.</span>{" "}
            <button
              className="btn btn--sm"
              type="button"
              onClick={() => navigator.clipboard?.writeText(issued.token)}
            >
              Copy
            </button>
          </div>
        </div>
      )}
    </>
  );
}

function ExpiryCell(props: { token: TokenOut }) {
  const { token } = props;
  const left = new Date(token.expires_at).getTime() - Date.now();
  const days = Math.floor(left / DAY);
  const warn = token.expired || left < NEAR_EXPIRY_DAYS * DAY;
  return (
    <td className="num">
      {warn ? (
        <>
          <span className="mark" style={{ whiteSpace: "normal" }}>
            <Icon name="i-warn" style={{ color: "var(--warn)" }} />
            {utcMinutes(token.expires_at)}
          </span>
          <span className="why">
            {token.expired
              ? "Expired"
              : days < 1
                ? "Expires in under a day"
                : `Expires in ${plural(days, "day")}`}
          </span>
        </>
      ) : (
        utcMinutes(token.expires_at)
      )}
    </td>
  );
}

function AgentsSection(props: { code: string; isLead: boolean; tokens: TokenOut[] }) {
  const { revoke } = useAgentTokenActions(props.code);
  const near = props.tokens.filter(
    (t) => !t.expired && new Date(t.expires_at).getTime() - Date.now() < NEAR_EXPIRY_DAYS * DAY,
  ).length;
  return (
    <section className="section" aria-labelledby="ag-h">
      <div className="section-head">
        <h2 id="ag-h">Agents</h2>
        <span className="muted">
          {plural(props.tokens.length, "token")}
          {near > 0 ? `, ${near} near expiry` : ""}. Tokens expire and can be revoked. Agent claims
          start <span className="review review--proposed">proposed</span> and Agents cannot review.
        </span>
      </div>
      {revoke.error && (
        <span className="error" role="alert">
          {revoke.error.message}
        </span>
      )}
      {props.tokens.length === 0 ? (
        <p className="muted">No Agent has a token for this Incident.</p>
      ) : (
        <table className="table">
          <thead>
            <tr>
              <th scope="col">Agent</th>
              <th scope="col">Token issuer</th>
              <th scope="col">Scopes</th>
              <th scope="col" className="num">
                Last used
              </th>
              <th scope="col" className="num">
                Expires
              </th>
              {props.isLead && (
                <th scope="col">
                  <span className="sr">Actions</span>
                </th>
              )}
            </tr>
          </thead>
          <tbody>
            {props.tokens.map((t) => (
              <tr key={t.id}>
                <td>
                  <span className="mark">
                    <Icon name="i-agent" />
                    {t.agent}
                  </span>
                </td>
                <td>
                  {t.issued_by} <span className="muted">{t.issued_at.slice(0, 10)}</span>
                </td>
                <td>
                  {t.scopes.map((s) => (
                    <span className="scope" key={s}>
                      {s}
                    </span>
                  ))}
                </td>
                <td className="num">{t.last_used_at ? utcMinutes(t.last_used_at) : "never"}</td>
                <ExpiryCell token={t} />
                {props.isLead && (
                  <td className="num">
                    <button
                      className="btn btn--sm btn--danger"
                      type="button"
                      aria-label="Revoke token"
                      disabled={revoke.isPending}
                      onClick={() => revoke.mutate(t.id)}
                    >
                      Revoke
                    </button>
                  </td>
                )}
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </section>
  );
}

function MemberRow(props: { member: MemberOut; isLead: boolean; lastLead: boolean; code: string }) {
  const { member, isLead, lastLead, code } = props;
  const { me } = useSession();
  const { changeRole, remove } = useMembership(code);
  const locked = lastLead && member.role === "lead";
  const whyId = `why-${member.username}`;
  const opened = member.added_by === member.username;

  return (
    <tr>
      <td>
        {member.username}
        {member.username === me.username && <span className="muted"> (you)</span>}
        {member.display_name !== member.username && (
          <span className="muted"> {member.display_name}</span>
        )}
      </td>
      <td>
        {isLead ? (
          <RoleSelect
            className="select select--sm"
            aria-label={`Role of ${member.username}`}
            disabled={locked || changeRole.isPending}
            aria-describedby={locked ? whyId : undefined}
            value={member.role}
            options={ROLES}
            onChange={(r) => changeRole.mutate({ username: member.username, role: r })}
          />
        ) : (
          ROLE_LABEL[member.role]
        )}
      </td>
      <td>
        {member.added_by}
        {opened && <span className="muted"> (opened Incident)</span>}
      </td>
      <td className="num">{utcMinutes(member.added_at)}</td>
      <td>
        {member.restricted_evidence.length === 0 ? (
          <span className="muted">none</span>
        ) : (
          <span className="mark mark--restricted">
            <Icon name="i-lock" />
            <span className="code">{member.restricted_evidence.join(", ")}</span> named
          </span>
        )}
      </td>
      {isLead && (
        <td className="num">
          {locked ? (
            <div className="row-actions">
              <button className="btn btn--sm" type="button" disabled aria-describedby={whyId}>
                Remove
              </button>
              <span className="why" id={whyId}>
                {LAST_LEAD}
              </span>
            </div>
          ) : (
            <button
              className="btn btn--sm btn--danger"
              type="button"
              disabled={remove.isPending}
              onClick={() => remove.mutate(member.username)}
            >
              Remove
            </button>
          )}
          {(changeRole.error ?? remove.error) && (
            <span className="why" role="alert">
              {(changeRole.error ?? remove.error)?.message}
            </span>
          )}
        </td>
      )}
    </tr>
  );
}

export function MembersPage() {
  const incident = useCurrentIncident();
  const { data: members = [], isPending } = useMembers(incident.code);
  const { data: audit = [] } = useAudit(incident.code);
  const { data: tokens = [] } = useAgentTokens(incident.code);
  const agents = new Set(tokens.map((t) => t.agent)).size;
  const isLead = incident.your_role === "lead";
  const leads = members.filter((m) => m.role === "lead");
  const lastLead = leads.length === 1;
  const latest = audit[0];

  const aside = (
    <aside className="aside" aria-label="Membership">
      {isLead && <AddMemberForm code={incident.code} />}
      {isLead && <IssueTokenForm code={incident.code} />}
      <div className="panel">
        <div className="panel-head">
          <h3>Roles</h3>
        </div>
        <dl className="legend panel-body" style={{ gridTemplateColumns: "auto 1fr" }}>
          <dt>Viewer</dt>
          <dd>Reads, changes nothing</dd>
          <dt>Analyst</dt>
          <dd>Adds and changes records, reviews proposed claims</dd>
          <dt>Lead</dt>
          <dd>Also manages membership, Incident Status and the Report</dd>
        </dl>
      </div>
      <p className="muted" style={{ fontSize: "var(--t-xs)" }}>
        Every membership change is recorded with its Author.
      </p>
    </aside>
  );

  const status = (
    <>
      <b>{incident.code}</b>
      <span>
        {plural(members.length, "member")} · {plural(agents, "Agent")}
      </span>
      <span>{plural(leads.length, "Lead")}</span>
      {latest && (
        <span className="end">
          last change {utcMinutes(latest.occurred_at)} by {latest.author}
        </span>
      )}
    </>
  );

  return (
    <Work aside={aside} status={status}>
      <div className="head">
        <div className="head-text">
          <h1>Members and Agents</h1>
        </div>
        <div className="head-actions">
          <Link className="btn" to={`/incidents/${incident.code}/status`}>
            Incident Status
          </Link>
        </div>
      </div>

      {isLead && lastLead && leads[0] && (
        <div className="callout callout--warn">
          <Icon name="i-warn" style={{ color: "var(--warn)" }} />
          <div>
            <strong>Only one Lead.</strong>{" "}
            <span className="muted">
              {leads[0].username} cannot be removed or demoted until another member is made Lead.
            </span>
          </div>
        </div>
      )}

      <section className="section" aria-labelledby="mem-h">
        <div className="section-head">
          <h2 id="mem-h">Members</h2>
          <span className="muted">{plural(members.length, "Member")}</span>
        </div>
        {isPending ? (
          <Loading what="members" />
        ) : (
          <table className="table members-table">
            <thead>
              <tr>
                <th scope="col">Member</th>
                <th scope="col">Role</th>
                <th scope="col">Added by</th>
                <th scope="col" className="num">
                  Added at
                </th>
                <th scope="col">Restricted Evidence access</th>
                {isLead && (
                  <th scope="col">
                    <span className="sr">Actions</span>
                  </th>
                )}
              </tr>
            </thead>
            <tbody>
              {members.map((m) => (
                <MemberRow
                  key={m.username}
                  member={m}
                  isLead={isLead}
                  lastLead={lastLead}
                  code={incident.code}
                />
              ))}
            </tbody>
          </table>
        )}
        <p className="muted" style={{ fontSize: "var(--t-sm)" }}>
          Restricted Evidence is visible only to the members named on it. Change the names from the
          Evidence item, not here.
        </p>
      </section>

      <AgentsSection code={incident.code} isLead={isLead} tokens={tokens} />
    </Work>
  );
}
