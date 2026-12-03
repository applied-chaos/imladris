import { type ObservationOut, useReferenceSearch } from "./api";
import { CONFIDENCE_LABELS, IDENTITY_CLASSES, type Kind, THREAT_ACTOR_TYPES } from "./format";

export type Fields = Record<string, string>;

const HOST_TYPES = ["physical", "virtual", "container", "cloud"];

function Text(props: {
  id: string;
  label: string;
  fields: Fields;
  set: (k: string, v: string) => void;
  hint?: string;
  mono?: boolean;
  span?: boolean;
}) {
  return (
    <div className={props.span ? "field span2" : "field"}>
      <label htmlFor={props.id}>{props.label}</label>
      <input
        className={props.mono ? "input mono" : "input"}
        id={props.id}
        value={props.fields[props.id] ?? ""}
        onChange={(e) => props.set(props.id, e.target.value)}
      />
      {props.hint && <span className="hint">{props.hint}</span>}
    </div>
  );
}

const ACCOUNT_TYPES = [
  "windows-local",
  "windows-domain",
  "unix",
  "ssh",
  "ldap",
  "github",
  "twitter",
];

function ThreatActorFields(props: { fields: Fields; set: (k: string, v: string) => void }) {
  const { fields, set } = props;
  const { data } = useReferenceSearch("intrusion_set", "");
  const chosen = new Set((fields.threat_actor_types ?? "").split(",").filter(Boolean));
  const toggle = (t: string) => {
    const next = new Set(chosen);
    if (!next.delete(t)) next.add(t);
    set("threat_actor_types", [...next].join(","));
  };
  return (
    <>
      <Text id="name" label="Name" fields={fields} set={set} span />
      <div className="field span2">
        <span className="label" id="tat-l">
          Threat actor types
        </span>
        <div
          role="group"
          aria-labelledby="tat-l"
          style={{ display: "flex", flexWrap: "wrap", gap: "calc(var(--u) * 3)" }}
        >
          {THREAT_ACTOR_TYPES.map((t) => (
            <label key={t} style={{ display: "flex", gap: "calc(var(--u) * 1.5)" }}>
              <input type="checkbox" checked={chosen.has(t)} onChange={() => toggle(t)} />
              <span className="mono">{t}</span>
            </label>
          ))}
        </div>
      </div>
      <div className="field">
        <label htmlFor="intrusion_set">Attributed to Intrusion Set</label>
        <select
          className="select"
          id="intrusion_set"
          value={fields.intrusion_set ?? ""}
          onChange={(e) => set("intrusion_set", e.target.value)}
        >
          <option value="">Not attributed</option>
          {(data?.items ?? []).map((i) => (
            <option key={i.code} value={i.code}>
              {i.code} {i.name}
            </option>
          ))}
        </select>
        <span className="hint">
          Reference Data, shared across Incidents. Cite Evidence afterwards.
        </span>
      </div>
      {fields.intrusion_set && (
        <div className="field">
          <span className="label" id="attr-cf-l">
            Attribution Confidence
          </span>
          <div className="seg" role="radiogroup" aria-labelledby="attr-cf-l">
            {CONFIDENCE_LABELS.map((l) => (
              <label key={l}>
                <input
                  type="radio"
                  name="attr_conf"
                  checked={fields.attr_conf === l}
                  onChange={() => set("attr_conf", l)}
                />
                <span>{l}</span>
              </label>
            ))}
          </div>
        </div>
      )}
    </>
  );
}

export function KindFields(props: {
  kind: Kind;
  fields: Fields;
  set: (k: string, v: string) => void;
  hosts: ObservationOut[];
}) {
  const { kind, fields, set, hosts } = props;
  return (
    <div className="grid2">
      {kind === "host" && (
        <>
          <Text id="name" label="Name" fields={fields} set={set} />
          <Text id="os" label="Operating system" fields={fields} set={set} />
          <div className="field">
            <label htmlFor="host_type">Host type</label>
            <select
              className="select"
              id="host_type"
              value={fields.host_type ?? ""}
              onChange={(e) => set("host_type", e.target.value)}
            >
              <option value="">Not stated</option>
              {HOST_TYPES.map((t) => (
                <option key={t}>{t}</option>
              ))}
            </select>
          </div>
        </>
      )}
      {kind === "ip_address" && (
        <Text
          id="address"
          label="Address"
          fields={fields}
          set={set}
          mono
          hint="IPv4 or IPv6, without a prefix length."
        />
      )}
      {kind === "domain_name" && <Text id="name" label="Name" fields={fields} set={set} mono />}
      {kind === "network" && (
        <Text
          id="cidr"
          label="CIDR"
          fields={fields}
          set={set}
          mono
          hint="For example 10.20.4.0/24."
        />
      )}
      {kind === "service" && (
        <>
          <div className="field">
            <label htmlFor="protocol">Protocol</label>
            <select
              className="select"
              id="protocol"
              value={fields.protocol ?? "tcp"}
              onChange={(e) => set("protocol", e.target.value)}
            >
              <option>tcp</option>
              <option>udp</option>
            </select>
          </div>
          <Text id="port" label="Port" fields={fields} set={set} mono />
          <Text id="product" label="Product" fields={fields} set={set} />
          <Text id="version" label="Version" fields={fields} set={set} />
        </>
      )}
      {kind === "file" && (
        <>
          <Text id="name" label="Name" fields={fields} set={set} />
          <Text id="path" label="Path" fields={fields} set={set} mono />
          <Text
            id="sha256"
            label="sha256"
            fields={fields}
            set={set}
            mono
            span
            hint="Give a sha256 or a path."
          />
        </>
      )}
      {kind === "user_account" && (
        <>
          <div className="field">
            <label htmlFor="account_type">Account type</label>
            <input
              className="input mono"
              id="account_type"
              list="account-types"
              value={fields.account_type ?? ""}
              onChange={(e) => set("account_type", e.target.value)}
            />
            <datalist id="account-types">
              {ACCOUNT_TYPES.map((t) => (
                <option key={t} value={t} />
              ))}
            </datalist>
            <span className="hint">STIX account-type-ov, for example windows-domain.</span>
          </div>
          <Text id="login" label="Login" fields={fields} set={set} mono />
        </>
      )}
      {kind === "identity" && (
        <>
          <Text id="name" label="Name" fields={fields} set={set} />
          <div className="field">
            <label htmlFor="identity_class">Identity class</label>
            <select
              className="select"
              id="identity_class"
              value={fields.identity_class ?? "unspecified"}
              onChange={(e) => set("identity_class", e.target.value)}
            >
              {IDENTITY_CLASSES.map((c) => (
                <option key={c}>{c}</option>
              ))}
            </select>
          </div>
        </>
      )}
      {kind === "threat_actor" && <ThreatActorFields fields={fields} set={set} />}
      {(kind === "service" || kind === "file") && (
        <div className="field">
          <label htmlFor="host">Host</label>
          <select
            className="select"
            id="host"
            value={fields.host ?? ""}
            onChange={(e) => set("host", e.target.value)}
          >
            <option value="">None</option>
            {hosts.map((h) => (
              <option key={h.code} value={h.code}>
                {h.code} {h.name}
              </option>
            ))}
          </select>
        </div>
      )}
    </div>
  );
}
