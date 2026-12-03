import { type FormEvent, useId, useState } from "react";
import { Icon } from "../../app/icon";
import { useEvidenceList } from "../evidence/api";
import { useAddRelationshipCitation } from "./api";

export function AddCitation(props: { incident: string; relationship: string }) {
  const uid = useId();
  const [open, setOpen] = useState(false);
  const [evidence, setEvidence] = useState("");
  const [stance, setStance] = useState<"supports" | "refutes">("supports");
  const [locator, setLocator] = useState("");
  const list = useEvidenceList(props.incident);
  const add = useAddRelationshipCitation(props.incident, props.relationship);

  async function submit(e: FormEvent) {
    e.preventDefault();
    await add.mutateAsync({ evidence, stance, locator, excerpt: "" });
    setOpen(false);
    setEvidence("");
    setLocator("");
  }

  if (!open) {
    return (
      <button className="btn btn--sm" type="button" onClick={() => setOpen(true)}>
        <Icon name="i-plus" />
        Add Citation
      </button>
    );
  }
  return (
    <form className="form graph-cite-form" aria-label="Add Citation" onSubmit={submit}>
      <div className="field">
        <label htmlFor={`${uid}-ev`}>Evidence</label>
        <select
          className="select"
          id={`${uid}-ev`}
          value={evidence}
          onChange={(e) => setEvidence(e.target.value)}
          required
        >
          <option value="">Choose Evidence</option>
          {(list.data ?? []).map((ev) => (
            <option key={ev.code} value={ev.code}>
              {ev.view === "full" ? `${ev.code} ${ev.title}` : ev.code}
            </option>
          ))}
        </select>
      </div>
      <div className="seg" role="radiogroup" aria-label="Stance">
        {(["supports", "refutes"] as const).map((s) => (
          <label key={s}>
            <input
              type="radio"
              name={`${uid}-stance`}
              checked={stance === s}
              onChange={() => setStance(s)}
            />
            <span>
              <Icon name={s} />
              {s}
            </span>
          </label>
        ))}
      </div>
      <div className="field">
        <label htmlFor={`${uid}-loc`}>Locator</label>
        <input
          className="input mono"
          id={`${uid}-loc`}
          value={locator}
          onChange={(e) => setLocator(e.target.value)}
        />
      </div>
      {add.error && (
        <span className="error" role="alert">
          {add.error.message}
        </span>
      )}
      <div className="chips">
        <button className="btn btn--sm btn--primary" type="submit" disabled={add.isPending}>
          Save Citation
        </button>
        <button className="btn btn--sm" type="button" onClick={() => setOpen(false)}>
          Cancel
        </button>
      </div>
    </form>
  );
}
