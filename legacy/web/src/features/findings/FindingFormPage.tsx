import { type FormEvent, useId, useState } from "react";
import { Link, useNavigate } from "react-router";
import { Work } from "../../app/shell";
import { useCurrentIncident } from "../incidents/IncidentLayout";
import { useCreateFinding } from "./api";
import { CONFIDENCE_CHOICES, CONFIDENCE_VALUE, type ConfidenceChoice } from "./format";
import "./findings.css";

export function FindingFormPage() {
  const uid = useId();
  const incident = useCurrentIncident();
  const base = `/incidents/${incident.code}/findings`;
  const navigate = useNavigate();
  const create = useCreateFinding(incident.code);
  const [statement, setStatement] = useState("");
  const [narrative, setNarrative] = useState("");
  const [confidence, setConfidence] = useState<ConfidenceChoice>("not stated");

  function submit(e: FormEvent) {
    e.preventDefault();
    create.mutate(
      { statement, narrative, confidence: CONFIDENCE_VALUE[confidence], citations: [] },
      { onSuccess: (made) => navigate(`${base}/${made.code}`) },
    );
  }

  return (
    <Work status={<b>{incident.code}</b>}>
      <div className="head">
        <div className="head-text">
          <h1>New Finding</h1>
        </div>
      </div>
      <p className="muted">
        State what you found about {incident.code}. Cite the Evidence, Relationships or Findings
        behind it on the next page; until then it is Unsupported.
      </p>
      <form className="cit-form section" onSubmit={submit}>
        <div className="field wide">
          <label htmlFor={`${uid}-s`}>Statement</label>
          <input
            className="input"
            id={`${uid}-s`}
            value={statement}
            required
            maxLength={300}
            onChange={(e) => setStatement(e.target.value)}
          />
        </div>
        <div className="field wide">
          <label htmlFor={`${uid}-n`}>Narrative</label>
          <textarea
            className="input"
            id={`${uid}-n`}
            value={narrative}
            rows={5}
            onChange={(e) => setNarrative(e.target.value)}
          />
        </div>
        <div className="field wide">
          <span className="label">Confidence</span>
          <div className="radios" role="radiogroup" aria-label="Confidence">
            {CONFIDENCE_CHOICES.map((c) => (
              <label key={c}>
                <input
                  type="radio"
                  name={`${uid}-conf`}
                  checked={confidence === c}
                  onChange={() => setConfidence(c)}
                />
                {c}
              </label>
            ))}
          </div>
        </div>
        {create.error && (
          <p className="error wide" role="alert">
            {create.error.message}
          </p>
        )}
        <div className="actions">
          <button className="btn btn--primary" type="submit" disabled={create.isPending}>
            Create Finding
          </button>
          <Link className="btn" to={base}>
            Cancel
          </Link>
        </div>
      </form>
    </Work>
  );
}
