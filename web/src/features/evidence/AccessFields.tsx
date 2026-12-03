import type { Schemas } from "../../app/http";
import { Icon } from "../../app/icon";
import { ROLE_LABEL } from "../../app/roles";

export type AccessChoice = { restricted: boolean; others: string[] };

export const OPEN: AccessChoice = { restricted: false, others: [] };

/** Usernames for `restricted_to`: you, then the others; empty when not restricted. */
export function restrictedTo(choice: AccessChoice, me: string): string[] {
  return choice.restricted ? [me, ...choice.others] : [];
}

export function AccessFields(props: {
  choice: AccessChoice;
  onChange: (choice: AccessChoice) => void;
  members: Schemas["MemberOut"][];
  me: string;
}) {
  const { choice, onChange, members, me } = props;
  const addable = members.filter((m) => m.username !== me && !choice.others.includes(m.username));
  return (
    <>
      <div className="switch">
        <input
          type="checkbox"
          id="restricted"
          role="switch"
          aria-checked={choice.restricted}
          checked={choice.restricted}
          onChange={(e) => onChange({ ...choice, restricted: e.target.checked })}
        />
        <label htmlFor="restricted">
          Restricted
          <span className="hint">
            Only the named members below see the title and content. Other members see that it exists
            and its hash.
          </span>
        </label>
      </div>
      {choice.restricted && (
        <div className="picker">
          <span className="label" id="named-l">
            Named members
          </span>
          <div className="chips" role="group" aria-labelledby="named-l">
            <span className="chip">
              <Icon name="i-user" style={{ width: 12, height: 12 }} />
              {me} <span className="muted">you</span>
            </span>
            {choice.others.map((u) => (
              <button
                key={u}
                className="chip"
                type="button"
                aria-pressed="true"
                onClick={() =>
                  onChange({ ...choice, others: choice.others.filter((o) => o !== u) })
                }
              >
                <Icon name="i-user" style={{ width: 12, height: 12 }} />
                {u} <span className="x">Remove</span>
              </button>
            ))}
          </div>
          <div className="field">
            <label className="sr" htmlFor="add-member">
              Add named member
            </label>
            <select
              className="select"
              id="add-member"
              value=""
              onChange={(e) =>
                e.target.value &&
                onChange({ ...choice, others: [...choice.others, e.target.value] })
              }
            >
              <option value="">Add a named member</option>
              {addable.map((m) => (
                <option key={m.username} value={m.username}>
                  {m.username} ({ROLE_LABEL[m.role]})
                </option>
              ))}
            </select>
          </div>
        </div>
      )}
    </>
  );
}
