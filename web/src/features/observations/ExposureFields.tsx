import { Link } from "react-router";
import { Icon } from "../../app/icon";
import { type ObservationOut, useReferenceSearch } from "./api";
import { CONFIDENCE_LABELS, EXPOSURE_STATUSES } from "./format";
import type { Fields } from "./KindFields";

/** The Exposure fieldset of SCR-RECORD-FORM, without the Citations (the page owns those). */
export function ExposureFields(props: {
  fields: Fields;
  set: (k: string, v: string) => void;
  targets: ObservationOut[];
  duplicate: string | null;
  mergeBase: string;
}) {
  const { fields, set, targets, duplicate, mergeBase } = props;
  const mode = fields.weak ?? "vulnerability";
  const cve = (fields.vulnerability ?? "").trim();
  const { data } = useReferenceSearch(
    "vulnerability",
    cve,
    mode === "vulnerability" && cve.length >= 4,
  );
  const hit = data?.items.find((i) => i.external_id?.toLowerCase() === cve.toLowerCase());
  const missing = mode === "vulnerability" && cve.length >= 8 && data && !hit;

  return (
    <div className="grid2">
      <div className="field span2">
        <label htmlFor="target">Affected Host or Service</label>
        <select
          className="select"
          id="target"
          value={fields.target ?? ""}
          onChange={(e) => set("target", e.target.value)}
        >
          <option value="">Choose a Host or Service</option>
          {targets.map((t) => (
            <option key={t.code} value={t.code}>
              {t.code} {t.name}
            </option>
          ))}
        </select>
      </div>

      <div className="span2 mode" role="radiogroup" aria-label="Weakness">
        <label>
          <input
            type="radio"
            name="weak"
            checked={mode === "vulnerability"}
            onChange={() => set("weak", "vulnerability")}
          />
          <span>
            <strong>Vulnerability</strong>
            <span className="hint">A CVE from Reference Data, shared across Incidents.</span>
          </span>
        </label>
        <label>
          <input
            type="radio"
            name="weak"
            checked={mode === "weakness"}
            onChange={() => set("weak", "weakness")}
          />
          <span>
            <strong>Described weakness</strong>
            <span className="hint">No Reference Data match. Describe it in your own words.</span>
          </span>
        </label>
      </div>

      <fieldset
        className={mode === "vulnerability" ? "field span2" : "field span2 off"}
        disabled={mode !== "vulnerability"}
        style={{ border: 0, padding: 0, margin: 0, minWidth: 0 }}
      >
        <label htmlFor="vuln">Vulnerability</label>
        <div className="vsearch">
          <Icon name="i-search" />
          <input
            className="input mono"
            id="vuln"
            type="search"
            value={fields.vulnerability ?? ""}
            aria-invalid={duplicate ? true : undefined}
            aria-describedby="vuln-err vuln-hit"
            onChange={(e) => set("vulnerability", e.target.value)}
          />
        </div>
        <p className="hit" id="vuln-hit">
          {hit && (
            <>
              <span className="code">{hit.code}</span>
              <span>
                {hit.name}
                {hit.description ? ` ${hit.description}` : ""}
              </span>
              <span className="muted">Reference Data</span>
            </>
          )}
          {missing && (
            <span className="muted">
              {cve} is not in Reference Data. Describe the weakness instead.
            </span>
          )}
        </p>
        {duplicate && (
          <div className="inline-err" id="vuln-err" role="alert">
            <Icon name="i-warn" />
            <span>
              <strong>
                An Exposure of <span className="code">{fields.target}</span> to {cve} already exists
                in this Incident (<span className="code">{duplicate}</span>).
              </strong>{" "}
              <span className="muted">Open it, or merge.</span>
              <span className="inline-acts">
                <Link className="btn btn--sm" to={`${mergeBase}/${duplicate}`}>
                  Open {duplicate}
                </Link>
                <Link className="btn btn--sm" to={`${mergeBase}/${duplicate}/merge`}>
                  <Icon name="i-merge" />
                  Merge
                </Link>
              </span>
            </span>
          </div>
        )}
      </fieldset>

      <fieldset
        className={mode === "weakness" ? "field span2" : "field span2 off"}
        disabled={mode !== "weakness"}
        style={{ border: 0, padding: 0, margin: 0, minWidth: 0 }}
      >
        <legend className="sr">Described weakness</legend>
        <label htmlFor="weak-d">Described weakness</label>
        <textarea
          className="textarea"
          id="weak-d"
          placeholder="What is weak, and how do you know? Used instead of the Vulnerability above."
          value={fields.weakness ?? ""}
          onChange={(e) => set("weakness", e.target.value)}
        />
        {mode === "weakness" && duplicate && (
          <div className="inline-err" role="alert">
            <Icon name="i-warn" />
            <span>
              Already recorded in this Incident as <span className="code">{duplicate}</span>.
            </span>
          </div>
        )}
      </fieldset>

      <div className="field span2">
        <span className="label" id="st-l">
          Status
        </span>
        <div className="seg" role="radiogroup" aria-labelledby="st-l">
          {EXPOSURE_STATUSES.map((s) => (
            <label key={s}>
              <input
                type="radio"
                name="status"
                checked={(fields.status ?? "suspected") === s}
                onChange={() => set("status", s)}
              />
              <span>{s}</span>
            </label>
          ))}
        </div>
      </div>
      <div className="field span2">
        <span className="label" id="cf-l">
          Confidence
        </span>
        <div className="seg" role="radiogroup" aria-labelledby="cf-l">
          {CONFIDENCE_LABELS.map((l) => (
            <label key={l}>
              <input
                type="radio"
                name="conf"
                checked={fields.confidence === l}
                onChange={() => set("confidence", l)}
              />
              <span>{l}</span>
            </label>
          ))}
        </div>
      </div>
    </div>
  );
}
