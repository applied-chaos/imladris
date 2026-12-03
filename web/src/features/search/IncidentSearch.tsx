import { type KeyboardEvent, useEffect, useId, useState } from "react";
import { useNavigate } from "react-router";
import { type SearchHit, useIncidentSearch } from "./api";
import "./search.css";

const DEBOUNCE_MS = 250;

const KIND_LABEL: Record<SearchHit["kind"], string> = {
  observation: "Observation",
  relationship: "Relationship",
  event: "Event",
  finding: "Finding",
  verdict: "Verdict",
  evidence: "Evidence",
  import: "Import",
};

function useDebounced(value: string): string {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const id = setTimeout(() => setDebounced(value), DEBOUNCE_MS);
    return () => clearTimeout(id);
  }, [value]);
  return debounced;
}

export function IncidentSearch(props: { code: string }) {
  const navigate = useNavigate();
  const listId = useId();
  const [text, setText] = useState("");
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(0);
  const q = useDebounced(text.trim());
  const { data, isFetching } = useIncidentSearch(props.code, q);
  const hits = q === text.trim() ? (data?.hits ?? []) : [];
  const settled = q.length > 0 && q === text.trim() && !isFetching && data !== undefined;
  const showList = open && text.trim().length > 0;

  function go(hit: SearchHit) {
    setOpen(false);
    setText("");
    navigate(hit.path);
  }

  function onKeyDown(e: KeyboardEvent<HTMLInputElement>) {
    if (e.key === "ArrowDown" && hits.length > 0) {
      e.preventDefault();
      setOpen(true);
      setActive((i) => (i + 1) % hits.length);
    } else if (e.key === "ArrowUp" && hits.length > 0) {
      e.preventDefault();
      setActive((i) => (i - 1 + hits.length) % hits.length);
    } else if (e.key === "Enter") {
      const hit = hits[active];
      if (showList && hit) {
        e.preventDefault();
        go(hit);
      }
    } else if (e.key === "Escape") {
      if (open) {
        e.preventDefault();
        setOpen(false);
      } else {
        setText("");
      }
    }
  }

  return (
    <div className="search incident-search">
      <input
        className="input"
        type="search"
        role="combobox"
        placeholder="Search codes, hashes, addresses"
        aria-label="Search this Incident"
        aria-expanded={showList}
        aria-controls={listId}
        aria-autocomplete="list"
        aria-activedescendant={showList && hits[active] ? `${listId}-${active}` : undefined}
        value={text}
        onChange={(e) => {
          setText(e.target.value);
          setActive(0);
          setOpen(true);
        }}
        onFocus={() => setOpen(true)}
        onBlur={() => setOpen(false)}
        onKeyDown={onKeyDown}
      />
      {showList && (
        <ul
          className="incident-search-results"
          id={listId}
          role="listbox"
          aria-label="Search results"
        >
          {hits.map((hit, i) => (
            <li
              key={`${hit.kind}-${hit.code}`}
              id={`${listId}-${i}`}
              role="option"
              aria-selected={i === active}
              onMouseDown={(e) => {
                e.preventDefault();
                go(hit);
              }}
              onMouseEnter={() => setActive(i)}
            >
              <span className="kind">{KIND_LABEL[hit.kind]}</span>
              <span className="code">{hit.code}</span>
              {hit.title && <span>{hit.title}</span>}
            </li>
          ))}
          {settled && hits.length === 0 && (
            <li className="empty-row" role="presentation">
              No matches in this Incident
            </li>
          )}
        </ul>
      )}
    </div>
  );
}
