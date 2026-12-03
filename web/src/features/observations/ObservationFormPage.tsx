import { type FormEvent, useState } from "react";
import { Link, useNavigate } from "react-router";
import { Icon } from "../../app/icon";
import { useSession } from "../../app/session";
import { Work } from "../../app/shell";
import { useEvidenceList } from "../evidence/api";
import { useCurrentIncident } from "../incidents/IncidentLayout";
import {
  type ObservationBody,
  useCreateObservation,
  useObservations,
  useRelationshipTypes,
} from "./api";
import { KINDS, type Kind, kindLabel } from "./format";
import { type Fields, KindFields } from "./KindFields";
import { type RelationshipDraft, RelationshipFields, toRelationshipIn } from "./RelationshipFields";
import "../evidence/evidence.css";
import "./observations.css";

function build(kind: Kind, f: Fields): ObservationBody {
  const opt = (k: string) => (f[k]?.trim() ? { [k]: f[k]?.trim() } : {});
  switch (kind) {
    case "host":
      return { kind, name: f.name ?? "", ...opt("os"), ...opt("host_type") };
    case "ip_address":
      return { kind, address: f.address ?? "" };
    case "domain_name":
      return { kind, name: f.name ?? "" };
    case "network":
      return { kind, cidr: f.cidr ?? "" };
    case "service":
      return {
        kind,
        protocol: (f.protocol || "tcp") as "tcp" | "udp",
        port: Number(f.port),
        ...opt("product"),
        ...opt("version"),
        ...opt("host"),
      };
    case "file":
      return {
        kind,
        ...opt("name"),
        ...opt("path"),
        ...opt("sha256"),
        ...opt("host"),
      };
  }
}

export function ObservationFormPage() {
  const incident = useCurrentIncident();
  const base = `/incidents/${incident.code}/observations`;
  const navigate = useNavigate();
  const { http } = useSession();
  const { data: existing = [] } = useObservations(incident.code);
  const { data: types = [] } = useRelationshipTypes(incident.code);
  const { data: evidence = [] } = useEvidenceList(incident.code);
  const create = useCreateObservation(incident.code);

  const [kind, setKind] = useState<Kind>("host");
  const [fields, setFields] = useState<Fields>({});
  const [queued, setQueued] = useState<RelationshipDraft[]>([]);
  const [created, setCreated] = useState<string | null>(null);
  const [problem, setProblem] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const set = (k: string, v: string) => setFields({ ...fields, [k]: v });
  const hosts = existing.filter((o) => o.kind === "host");
  const label = kindLabel(kind);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setProblem(null);
    setSaving(true);
    let code = created;
    try {
      if (!code) {
        code = (await create.mutateAsync(build(kind, fields))).code;
        setCreated(code);
      }
      for (const draft of queued) {
        await http(
          "POST",
          `/incidents/${incident.code}/relationships`,
          toRelationshipIn(code, draft),
        );
        setQueued((q) => q.filter((d) => d !== draft));
      }
      navigate(`${base}/${code}`);
    } catch (err) {
      setProblem(err instanceof Error ? err.message : "Could not save");
      setSaving(false);
    }
  }

  return (
    <Work status={<b>{incident.code}</b>}>
      <div className="head">
        <div className="head-text">
          <h1>New Observation</h1>
        </div>
      </div>

      <form className="form" aria-label="New Observation" onSubmit={submit}>
        <fieldset className="fieldset" disabled={created !== null}>
          <legend>Observation type</legend>
          <div className="types" role="radiogroup" aria-label="Observation type">
            {KINDS.map((k) => (
              <label key={k.kind}>
                <input
                  type="radio"
                  name="otype"
                  checked={kind === k.kind}
                  onChange={() => {
                    setKind(k.kind);
                    setFields({});
                  }}
                />
                <span>
                  {k.label}
                  <span className="code">{k.prefix}</span>
                </span>
              </label>
            ))}
          </div>
          <details className="how">
            <summary>Fields for the other types</summary>
            <p className="hint">
              Host, IP Address, Domain Name, Network, Service and File are unique within an Incident
              by their natural key, for example protocol, port and Host for a Service.
            </p>
          </details>
        </fieldset>

        <fieldset className="fieldset" disabled={created !== null}>
          <legend>{label}</legend>
          <KindFields kind={kind} fields={fields} set={set} hosts={hosts} />
        </fieldset>

        <fieldset className="fieldset">
          <legend>
            Relationships{" "}
            <span className="muted" style={{ fontWeight: 400, fontSize: "var(--t-sm)" }}>
              optional
            </span>
          </legend>
          <RelationshipFields
            recordKind={kind}
            candidates={existing}
            types={types}
            evidence={evidence}
            onAdd={(d) => setQueued([...queued, d])}
          />
          {queued.length === 0 ? (
            <p className="hint">None added. Relationships can also be added from the new record.</p>
          ) : (
            <ul>
              {queued.map((d, i) => (
                // biome-ignore lint/suspicious/noArrayIndexKey: queued drafts have no identity yet
                <li key={i}>
                  <span className="mono">{d.type}</span>{" "}
                  {d.direction === "outgoing" ? "to" : "from"}{" "}
                  <span className="code">{d.other.code}</span> {d.other.name}
                  {d.citations.length > 0 && ` · ${d.citations.length} Citation`}
                </li>
              ))}
            </ul>
          )}
        </fieldset>

        {problem && (
          <div className="inline-warn" role="alert">
            <Icon name="i-warn" />
            <span>{problem}</span>
          </div>
        )}

        <div className="actions">
          <button className="btn btn--primary" type="submit" disabled={saving}>
            Create {label}
          </button>
          <Link className="btn" to={base}>
            Cancel
          </Link>
        </div>
      </form>
    </Work>
  );
}
