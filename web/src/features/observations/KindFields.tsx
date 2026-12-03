import type { ObservationOut } from "./api";
import type { Kind } from "./format";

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
