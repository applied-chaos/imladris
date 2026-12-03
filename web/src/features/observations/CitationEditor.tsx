import { useId } from "react";
import { Icon } from "../../app/icon";
import type { EvidenceView } from "../evidence/api";
import type { CitationDraft } from "./RelationshipFields";

export function emptyCitation(): CitationDraft {
  return { evidence: "", stance: "supports", locator: "", excerpt: "" };
}

export function toCitationIn(c: CitationDraft) {
  return { evidence: c.evidence, stance: c.stance, locator: c.locator, excerpt: c.excerpt };
}

/** Citation rows as drawn in SCR-RECORD-FORM: full width, or stacked for the aside. */
export function CitationEditor(props: {
  evidence: EvidenceView[];
  citations: CitationDraft[];
  onChange: (next: CitationDraft[]) => void;
  aside?: boolean;
}) {
  const uid = useId();
  const { citations, onChange, aside } = props;
  const patch = (i: number, change: Partial<CitationDraft>) =>
    onChange(citations.map((c, n) => (n === i ? { ...c, ...change } : c)));
  const options = (
    <>
      <option value="">Choose Evidence</option>
      {props.evidence.map((e) => (
        <option key={e.code} value={e.code}>
          {e.view === "full" ? `${e.code} ${e.title}` : e.code}
        </option>
      ))}
    </>
  );
  const stance = (c: CitationDraft, i: number) => (
    <div
      className="seg"
      role="radiogroup"
      aria-label={aside ? "Stance" : undefined}
      aria-labelledby={aside ? undefined : `${uid}-st${i}`}
    >
      {(["supports", "refutes"] as const).map((s) => (
        <label key={s}>
          <input
            type="radio"
            name={`${uid}-stance${i}`}
            checked={c.stance === s}
            onChange={() => patch(i, { stance: s })}
          />
          <span>
            <Icon name={s} />
            {s}
          </span>
        </label>
      ))}
    </div>
  );

  return (
    <>
      {citations.map((c, i) => (
        // biome-ignore lint/suspicious/noArrayIndexKey: rows have no identity until saved
        <div className={aside ? "cite cite--aside" : "cite"} key={i}>
          {aside ? (
            <>
              <select
                className="select"
                aria-label="Evidence"
                value={c.evidence}
                onChange={(e) => patch(i, { evidence: e.target.value })}
              >
                {options}
              </select>
              {stance(c, i)}
              <input
                className="input mono"
                aria-label="Locator"
                value={c.locator}
                onChange={(e) => patch(i, { locator: e.target.value })}
              />
            </>
          ) : (
            <>
              <div className="field">
                <label htmlFor={`${uid}-ev${i}`}>Evidence</label>
                <select
                  className="select"
                  id={`${uid}-ev${i}`}
                  value={c.evidence}
                  onChange={(e) => patch(i, { evidence: e.target.value })}
                >
                  {options}
                </select>
              </div>
              <div className="field">
                <span className="label" id={`${uid}-st${i}`}>
                  Stance
                </span>
                {stance(c, i)}
              </div>
              <div className="field">
                <label htmlFor={`${uid}-lo${i}`}>Locator</label>
                <input
                  className="input mono"
                  id={`${uid}-lo${i}`}
                  value={c.locator}
                  onChange={(e) => patch(i, { locator: e.target.value })}
                />
              </div>
            </>
          )}
        </div>
      ))}
      <div>
        <button
          className="btn btn--sm"
          type="button"
          onClick={() => onChange([...citations, emptyCitation()])}
        >
          <Icon name="i-plus" />
          Add Citation
        </button>
      </div>
    </>
  );
}
