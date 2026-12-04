import { type FormEvent, useEffect, useRef, useState } from "react";
import { Link, useNavigate, useSearchParams } from "react-router";
import { shortHash, utcMinutes, zonedToUtc } from "../../app/format";
import { Icon } from "../../app/icon";
import { useSession } from "../../app/session";
import { Work } from "../../app/shell";
import { useMembers } from "../incidents/api";
import { useCurrentIncident } from "../incidents/IncidentLayout";
import { type AccessChoice, AccessFields, OPEN, restrictedTo } from "./AccessFields";
import { useAddEvidence, useEvidenceList } from "./api";
import {
  EVIDENCE_TYPES,
  type EvidenceType,
  formatSize,
  parseSize,
  sha256Hex,
  typeLabel,
} from "./format";
import "./evidence.css";

type Mode = "upload" | "register";

const METHODS = [
  "Exported with wevtutil epl",
  "Disk or memory image",
  "Log export from appliance",
  "Screen capture",
  "Other (describe below)",
];
const ZONES = ["UTC", "Europe/London", "America/New_York"];
const SHA256 = /^[0-9a-fA-F]{64}$/;

function nowUtc() {
  const iso = new Date().toISOString();
  return { date: iso.slice(0, 10), time: iso.slice(11, 16) };
}

type Hashing =
  | { state: "idle" }
  | { state: "hashing"; hashed: number }
  | { state: "done"; sha256: string }
  | { state: "failed"; message: string };

function FilePicker(props: {
  file: File | null;
  hashing: Hashing;
  onChoose: (file: File) => void;
}) {
  const { file, hashing } = props;
  const input = useRef<HTMLInputElement>(null);
  const percent =
    hashing.state === "done"
      ? 100
      : hashing.state === "hashing" && file && file.size > 0
        ? Math.floor((hashing.hashed / file.size) * 100)
        : 0;
  return (
    <div className="drop">
      <Icon name="i-file" />
      <input
        ref={input}
        className="sr"
        type="file"
        aria-label="File to upload"
        onChange={(e) => {
          const chosen = e.target.files?.[0];
          if (chosen) props.onChoose(chosen);
        }}
      />
      {file ? (
        <div className="file">
          <div>
            <strong className="mono" style={{ color: "var(--text-strong)" }}>
              {file.name}
            </strong>{" "}
            <span className="muted">{formatSize(file.size)}</span>
          </div>
          <div
            className="meter"
            role="progressbar"
            aria-label="SHA-256 progress"
            aria-valuenow={percent}
            aria-valuemin={0}
            aria-valuemax={100}
          >
            <i style={{ width: `${percent}%` }} />
          </div>
          {hashing.state === "done" ? (
            <>
              <div className="hashline">
                <Icon name="i-check" />
                <span>
                  SHA-256 computed in your browser, {formatSize(file.size)} of{" "}
                  {formatSize(file.size)}
                </span>
              </div>
              <div className="hashline">
                <span className="muted">sha256</span>
                <span className="hash mono">{hashing.sha256}</span>
              </div>
            </>
          ) : hashing.state === "failed" ? (
            <div className="inline-warn" role="alert">
              <Icon name="i-warn" />
              <span>Could not compute the SHA-256: {hashing.message}. Choose the file again.</span>
            </div>
          ) : (
            <div className="hashline">
              <span className="muted">
                Computing SHA-256 in your browser
                {hashing.state === "hashing" &&
                  `, ${formatSize(hashing.hashed)} of ${formatSize(file.size)}`}
                …
              </span>
            </div>
          )}
        </div>
      ) : (
        <div className="file">
          <strong>No file chosen</strong>
          <span className="muted">The file is hashed in your browser before anything is sent.</span>
        </div>
      )}
      <button className="btn" type="button" onClick={() => input.current?.click()}>
        {file ? "Choose another file" : "Choose file"}
      </button>
    </div>
  );
}

export function EvidenceUploadPage() {
  const incident = useCurrentIncident();
  const base = `/incidents/${incident.code}/evidence`;
  const { me } = useSession();
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const { data: items = [] } = useEvidenceList(incident.code);
  const { data: members = [] } = useMembers(incident.code);
  const add = useAddEvidence(incident.code);

  const [mode, setMode] = useState<Mode>("upload");
  const [file, setFile] = useState<File | null>(null);
  const [hashing, setHashing] = useState<Hashing>({ state: "idle" });
  const [regHash, setRegHash] = useState("");
  const [regSize, setRegSize] = useState("");
  const [regLocation, setRegLocation] = useState("");
  const [source, setSource] = useState("");
  const [method, setMethod] = useState(METHODS[0] as string);
  const [when, setWhen] = useState(nowUtc);
  const [zone, setZone] = useState("UTC");
  const [by, setBy] = useState(me.username);
  const [type, setType] = useState<EvidenceType>("file");
  const [title, setTitle] = useState("");
  const [description, setDescription] = useState("");
  const [supersedes, setSupersedes] = useState(params.get("supersedes") ?? "");
  const [access, setAccess] = useState<AccessChoice>(OPEN);
  const [errors, setErrors] = useState<string[]>([]);

  const hashRun = useRef<AbortController | null>(null);
  useEffect(() => () => hashRun.current?.abort(), []);

  const choose = async (chosen: File) => {
    hashRun.current?.abort();
    const run = new AbortController();
    hashRun.current = run;
    setFile(chosen);
    setHashing({ state: "hashing", hashed: 0 });
    try {
      const sha256 = await sha256Hex(chosen, {
        signal: run.signal,
        onProgress: (hashed) => {
          if (!run.signal.aborted) setHashing({ state: "hashing", hashed });
        },
      });
      if (!run.signal.aborted) setHashing({ state: "done", sha256 });
    } catch (error) {
      if (run.signal.aborted) return;
      setHashing({
        state: "failed",
        message: error instanceof Error ? error.message : "the file could not be read",
      });
    }
  };

  const collectedAt = zonedToUtc(when.date, when.time, zone);
  const hash =
    mode === "upload"
      ? hashing.state === "done"
        ? hashing.sha256
        : null
      : SHA256.test(regHash)
        ? regHash.toLowerCase()
        : null;
  const duplicate = hash ? items.find((i) => i.sha256 === hash) : undefined;

  const submit = (event: FormEvent) => {
    event.preventDefault();
    const problems: string[] = [];
    if (!title.trim()) problems.push("Enter a title.");
    if (!source.trim()) problems.push("Enter the source system.");
    if (!collectedAt) problems.push("Enter the collection date as YYYY-MM-DD and time as HH:MM.");
    const size = parseSize(regSize);
    if (mode === "upload") {
      if (!file) problems.push("Choose a file to upload.");
      else if (hashing.state === "failed") problems.push("The hash failed; choose the file again.");
      else if (hashing.state !== "done") problems.push("Wait for the hash to finish.");
    } else {
      if (!hash) problems.push("Enter the SHA-256 as 64 hex characters.");
      if (size === null) problems.push("Enter the size, e.g. 16 GB.");
      if (!regLocation.trim()) problems.push("Enter where the item is held.");
    }
    setErrors(problems);
    if (problems.length > 0 || !collectedAt) return;

    const meta = {
      title: title.trim(),
      type,
      description,
      source_system: source.trim(),
      collection_method: method,
      collected_at: collectedAt.toISOString(),
      collected_by: by,
    };
    let body: FormData | (typeof meta & Record<string, unknown>);
    if (mode === "upload" && file && hash) {
      body = new FormData();
      for (const [key, value] of Object.entries({ ...meta, sha256: hash })) body.append(key, value);
      if (supersedes) body.append("supersedes", supersedes);
      for (const name of restrictedTo(access, me.username)) body.append("restricted_to", name);
      body.append("file", file);
    } else {
      body = {
        ...meta,
        sha256: hash ?? "",
        size_bytes: size ?? 0,
        external_location: regLocation.trim(),
        ...(supersedes ? { supersedes } : {}),
        ...(access.restricted ? { restricted_to: restrictedTo(access, me.username) } : {}),
      };
    }
    add.mutate(body as Parameters<typeof add.mutate>[0], {
      onSuccess: (created) => navigate(`${base}/${created.code}`),
    });
  };

  const status = (
    <>
      <b>New Evidence</b>
      {hash && <span>sha256 {shortHash(hash)}</span>}
      <span>{mode === "upload" ? "hashed locally, nothing saved yet" : "nothing saved yet"}</span>
      {duplicate && <span className="end">duplicate of {duplicate.code}</span>}
    </>
  );

  if (incident.your_role === "viewer") {
    return (
      <Work status={<b>{incident.code}</b>}>
        <div className="empty">
          <h3>Viewers cannot add Evidence</h3>
          <p>Ask a Lead to make you an Analyst, or ask an Analyst to add it.</p>
        </div>
      </Work>
    );
  }

  return (
    <Work status={status}>
      <div className="head">
        <div className="head-text">
          <h1>Add Evidence</h1>
        </div>
      </div>

      <div className="callout callout--warn">
        <Icon name="i-lock" style={{ color: "var(--warn)" }} />
        <div>
          <strong>Evidence is immutable after saving.</strong>{" "}
          <span className="muted">
            You cannot edit its file, hash, provenance or title. To correct a mistake, add new
            Evidence and mark it as superseding this one. The original stays on record.
          </span>
        </div>
      </div>

      <form className="form" aria-label="Add Evidence" onSubmit={submit} noValidate>
        <fieldset className="fieldset">
          <legend>Source</legend>
          <div className="mode" role="radiogroup" aria-label="How to add the item">
            <label>
              <input
                type="radio"
                name="mode"
                checked={mode === "upload"}
                onChange={() => setMode("upload")}
              />
              <span>
                <strong>Upload file</strong>
                <span className="hint">
                  The file is hashed in your browser and stored with the Incident.
                </span>
              </span>
            </label>
            <label>
              <input
                type="radio"
                name="mode"
                checked={mode === "register"}
                onChange={() => setMode("register")}
              />
              <span>
                <strong>Register by hash</strong>
                <span className="hint">
                  For large items such as a 16 GB memory image. Nothing is uploaded; the hash and
                  external location are recorded.
                </span>
              </span>
            </label>
          </div>
          {mode === "upload" && <FilePicker file={file} hashing={hashing} onChoose={choose} />}
          {duplicate && (
            <div className="inline-warn" role="alert">
              <Icon name="i-warn" />
              <span>
                <strong>
                  Same sha256 as{" "}
                  <Link className="code" to={`${base}/${duplicate.code}`}>
                    {duplicate.code}
                  </Link>{" "}
                  already in this Incident.
                </strong>{" "}
                <span className="muted">
                  Saving adds a second copy. Cancel, or mark it as superseding {duplicate.code}{" "}
                  below.
                </span>
              </span>
            </div>
          )}
        </fieldset>

        <fieldset
          className="fieldset"
          disabled={mode !== "register"}
          style={{ opacity: mode === "register" ? 1 : 0.6 }}
        >
          <legend className="sr">Register by hash</legend>
          <div className="grid2">
            <div className="field span2">
              <label htmlFor="r-hash">SHA-256</label>
              <input
                className="input mono"
                id="r-hash"
                type="text"
                placeholder="64 hex characters"
                value={regHash}
                onChange={(e) => setRegHash(e.target.value.trim())}
              />
            </div>
            <div className="field">
              <label htmlFor="r-size">Size</label>
              <input
                className="input mono"
                id="r-size"
                type="text"
                placeholder="e.g. 16 GB"
                value={regSize}
                onChange={(e) => setRegSize(e.target.value)}
              />
            </div>
            <div className="field">
              <label htmlFor="r-loc">External location</label>
              <input
                className="input mono"
                id="r-loc"
                type="text"
                placeholder="evidence-store/INC-0031/EV-025 or sealed drive label"
                value={regLocation}
                onChange={(e) => setRegLocation(e.target.value)}
              />
            </div>
          </div>
          <span className="hint">
            Used instead of the file above when Register by hash is selected. Provenance below is
            the same.
          </span>
        </fieldset>

        <fieldset className="fieldset">
          <legend>Provenance</legend>
          <div className="grid2">
            <div className="field">
              <label htmlFor="src">Source system</label>
              <input
                className="input"
                id="src"
                value={source}
                onChange={(e) => setSource(e.target.value)}
              />
              <span className="hint">Where this was taken from.</span>
            </div>
            <div className="field">
              <label htmlFor="method">Collection method</label>
              <select
                className="select"
                id="method"
                value={method}
                onChange={(e) => setMethod(e.target.value)}
              >
                {METHODS.map((m) => (
                  <option key={m}>{m}</option>
                ))}
              </select>
            </div>
            <div className="field span2">
              <span className="label" id="when-l">
                Collected at
              </span>
              <div className="tz" role="group" aria-labelledby="when-l">
                <input
                  className="input mono"
                  value={when.date}
                  aria-label="Date"
                  onChange={(e) => setWhen({ ...when, date: e.target.value.trim() })}
                />
                <input
                  className="input mono"
                  value={when.time}
                  aria-label="Time"
                  onChange={(e) => setWhen({ ...when, time: e.target.value.trim() })}
                />
                <select
                  className="select"
                  aria-label="Timezone"
                  value={zone}
                  onChange={(e) => setZone(e.target.value)}
                >
                  {ZONES.map((z) => (
                    <option key={z}>{z}</option>
                  ))}
                </select>
              </div>
              <span className="hint">
                {collectedAt
                  ? `Stored as ${utcMinutes(collectedAt.toISOString())}.`
                  : "Use YYYY-MM-DD and HH:MM."}
              </span>
            </div>
            <div className="field">
              <label htmlFor="by">Collected by</label>
              <select className="select" id="by" value={by} onChange={(e) => setBy(e.target.value)}>
                {[
                  me.username,
                  ...members.map((m) => m.username).filter((u) => u !== me.username),
                ].map((u) => (
                  <option key={u} value={u}>
                    {u}
                  </option>
                ))}
              </select>
              <span className="hint">
                Defaults to you, the Author. Change it if someone else collected this.
              </span>
            </div>
          </div>
        </fieldset>

        <fieldset className="fieldset">
          <legend>Description</legend>
          <div className="grid2">
            <div className="field">
              <label htmlFor="type">Type</label>
              <select
                className="select"
                id="type"
                value={type}
                onChange={(e) => setType(e.target.value as EvidenceType)}
              >
                {EVIDENCE_TYPES.map((t) => (
                  <option key={t} value={t}>
                    {typeLabel(t)}
                  </option>
                ))}
              </select>
            </div>
            <div className="field">
              <label htmlFor="title">Title</label>
              <input
                className="input"
                id="title"
                value={title}
                onChange={(e) => setTitle(e.target.value)}
              />
            </div>
            <div className="field span2">
              <label htmlFor="desc">Description</label>
              <textarea
                className="textarea"
                id="desc"
                value={description}
                onChange={(e) => setDescription(e.target.value)}
              />
            </div>
          </div>
        </fieldset>

        <fieldset className="fieldset">
          <legend>Access and supersession</legend>
          <AccessFields choice={access} onChange={setAccess} members={members} me={me.username} />
          <div className="field">
            <label htmlFor="supersedes">
              Supersedes{" "}
              <span className="muted" style={{ fontWeight: 400 }}>
                optional
              </span>
            </label>
            <select
              className="select"
              id="supersedes"
              value={supersedes}
              onChange={(e) => setSupersedes(e.target.value)}
            >
              <option value="">None</option>
              {items.map((i) => (
                <option key={i.code} value={i.code}>
                  {i.code} {i.view === "full" ? i.title : "Restricted Evidence"}
                  {i.superseded_by.length > 0 ? " (already superseded)" : ""}
                </option>
              ))}
            </select>
            <span className="hint">The older item stays visible and is marked superseded.</span>
          </div>
        </fieldset>

        {(errors.length > 0 || add.error) && (
          <div className="inline-warn" role="alert">
            <Icon name="i-warn" />
            <span>
              {errors.map((e) => (
                <span key={e} style={{ display: "block" }}>
                  {e}
                </span>
              ))}
              {add.error && <span style={{ display: "block" }}>{add.error.message}</span>}
            </span>
          </div>
        )}

        <div className="actions">
          <button className="btn btn--primary" type="submit" disabled={add.isPending}>
            Save Evidence
          </button>
          <Link className="btn" to={base}>
            Cancel
          </Link>
        </div>
      </form>
    </Work>
  );
}
