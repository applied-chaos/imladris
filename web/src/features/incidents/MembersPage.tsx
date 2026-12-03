import { type FormEvent, useState } from "react";
import { plural, utcMinutes } from "../../app/format";
import { Icon } from "../../app/icon";
import { ROLE_LABEL, ROLES, type Role } from "../../app/roles";
import { useSession } from "../../app/session";
import { Loading, Work } from "../../app/shell";
import { type MemberOut, useAudit, useMembers, useMembership } from "./api";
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
          <select
            className="select"
            id="a-role"
            value={role}
            onChange={(e) => setRole(e.target.value as Role)}
          >
            {ADD_ROLE_OPTIONS.map((r) => (
              <option key={r} value={r}>
                {ROLE_LABEL[r]}
              </option>
            ))}
          </select>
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
          <select
            className="select select--sm"
            aria-label={`Role of ${member.username}`}
            disabled={locked || changeRole.isPending}
            aria-describedby={locked ? whyId : undefined}
            value={member.role}
            onChange={(e) =>
              changeRole.mutate({ username: member.username, role: e.target.value as Role })
            }
          >
            {ROLES.map((r) => (
              <option key={r} value={r}>
                {ROLE_LABEL[r]}
              </option>
            ))}
          </select>
        ) : (
          ROLE_LABEL[member.role]
        )}
      </td>
      <td>
        {member.added_by}
        {opened && <span className="muted"> (opened Incident)</span>}
      </td>
      <td className="num">{utcMinutes(member.added_at)}</td>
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
  const isLead = incident.your_role === "lead";
  const leads = members.filter((m) => m.role === "lead");
  const lastLead = leads.length === 1;
  const latest = audit[0];

  const aside = (
    <aside className="aside" aria-label="Membership">
      {isLead && <AddMemberForm code={incident.code} />}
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
      <span>{plural(members.length, "member")}</span>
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
          <h1>Members</h1>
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
      </section>
    </Work>
  );
}
