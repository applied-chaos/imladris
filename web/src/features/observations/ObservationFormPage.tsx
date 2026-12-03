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
import { CitationEditor, toCitationIn } from "./CitationEditor";
import { ExposureFields } from "./ExposureFields";
import { CONFIDENCE_VALUE, type ConfidenceLabel, KINDS, type Kind, kindLabel } from "./format";
import { type Fields, KindFields } from "./KindFields";
import {
  type CitationDraft,
  type RelationshipDraft,
  RelationshipFields,
  toRelationshipIn,
} from "./RelationshipFields";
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
    case "user_account":
      return { kind, account_type: f.account_type?.trim() ?? "", login: f.login?.trim() ?? "" };
    case "identity":
      return {
        kind,
        name: f.name?.trim() ?? "",
        identity_class: f.identity_class || "unspecified",
      };
    case "threat_actor":
      return {
        kind,
        name: f.name?.trim() ?? "",
        threat_actor_types: (f.threat_actor_types ?? "").split(",").filter(Boolean),
      };
    case "exposure": {
      const weakness = (f.weak ?? "vulnerability") === "weakness";
      return {
        kind,
        target: f.target ?? "",
        status: f.status || "suspected",
        ...(f.confidence ? { confidence: CONFIDENCE_VALUE[f.confidence as ConfidenceLabel] } : {}),
        ...(weakness
          ? { weakness: f.weakness?.trim() ?? "" }
          : { vulnerability: f.vulnerability?.trim() ?? "" }),
      };
    }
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
  const [cites, setCites] = useState<CitationDraft[]>([]);
  const [duplicate, setDuplicate] = useState<string | null>(null);
  const { me } = useSession();
  const [problem, setProblem] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const set = (k: string, v: string) => setFields({ ...fields, [k]: v });
  const hosts = existing.filter((o) => o.kind === "host");
  const targets = existing.filter((o) => o.kind === "host" || o.kind === "service");
  const label = kindLabel(kind);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setProblem(null);
    setDuplicate(null);
    setSaving(true);
    let code = created;
    try {
      if (!code) {
        code = (await create.mutateAsync(build(kind, fields))).code;
        setCreated(code);
      }
      if (kind === "exposure" || kind === "threat_actor") {
        for (const c of cites) {
          if (c.evidence)
            await http(
              "POST",
              `/incidents/${incident.code}/observations/${code}/citations`,
              toCitationIn(c),
            );
        }
        setCites([]);
      }
      if (kind === "threat_actor" && fields.intrusion_set) {
        await http("POST", `/incidents/${incident.code}/reference-links`, {
          type: "attributed-to",
          source: code,
          reference: fields.intrusion_set,
          confidence: fields.attr_conf
            ? CONFIDENCE_VALUE[fields.attr_conf as ConfidenceLabel]
            : null,
          citations: [],
        });
        set("intrusion_set", "");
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
      const message = err instanceof Error ? err.message : "Could not save";
      const clash = /Already recorded in this Incident as ([A-Z]{2}-\d+)/.exec(message);
      if (kind === "exposure" && !created && clash) setDuplicate(clash[1] ?? null);
      else setProblem(message);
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
            <dl className="attrs">
              <dt>Service</dt>
              <dd>protocol, port, product (optional), version (optional)</dd>
              <dt>User Account</dt>
              <dd>
                account type (STIX <span className="mono">account-type-ov</span>, for example{" "}
                <span className="mono">windows-domain</span>), login
              </dd>
              <dt>Identity</dt>
              <dd>
                name, identity class (<span className="mono">individual</span>,{" "}
                <span className="mono">organization</span>, ...)
              </dd>
              <dt>Threat Actor</dt>
              <dd>
                name, threat actor types, optional <span className="mono">attributed-to</span>{" "}
                Intrusion Set
              </dd>
            </dl>
            <p className="hint">
              Host, IP Address, Domain Name, Network, Service and File are unique within an Incident
              by their natural key, for example protocol, port and Host for a Service.
            </p>
          </details>
        </fieldset>

        <fieldset className="fieldset" disabled={created !== null}>
          <legend>{label}</legend>
          {kind === "exposure" ? (
            <ExposureFields
              fields={fields}
              set={set}
              targets={targets}
              duplicate={duplicate}
              mergeBase={base}
            />
          ) : (
            <KindFields kind={kind} fields={fields} set={set} hosts={hosts} />
          )}
        </fieldset>

        {(kind === "exposure" || kind === "threat_actor") && (
          <fieldset className="fieldset">
            <legend>
              Citations <span className="muted n">{cites.length}</span>
            </legend>
            <CitationEditor evidence={evidence} citations={cites} onChange={setCites} />
          </fieldset>
        )}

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

        <p className="hint who-line">
          Author <strong>{me.username}</strong> (you). Review State on save:{" "}
          <span className={me.kind === "agent" ? "review review--proposed" : "review"}>
            {me.kind === "agent" ? "proposed" : "accepted"}
          </span>
        </p>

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
