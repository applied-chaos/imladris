import { type FormEvent, useState } from "react";
import { Icon } from "../../app/icon";
import { useObservations } from "../observations/api";
import { type SavedFilterOut, useDeleteFilter, useSavedFilters, useSaveFilter } from "./api";
import {
  activeChips,
  type CitationsFilter,
  DEFAULT_COLUMNS,
  EVENT_KINDS,
  type EventKind,
  type Filters,
  filtersFromBody,
  NO_FILTERS,
  sameFilters,
} from "./filters";
import type { useTimelineState } from "./useTimelineState";

const sameColumns = (a: string[], b: string[]) => a.join() === b.join();

function Picker(props: {
  label: string;
  field: string;
  options: { code: string; name: string }[];
  chosen: string[];
  onChange: (codes: string[]) => void;
  hint?: string;
}) {
  const id = `pick-${props.field}`;
  const [open, setOpen] = useState(false);
  const name = (code: string) => props.options.find((o) => o.code === code)?.name;
  const rest = props.options.filter((o) => !props.chosen.includes(o.code));
  return (
    <div className="field">
      <span className="label" id={`${id}-l`}>
        {props.label}{" "}
        {props.hint && (
          <span className="muted" style={{ fontWeight: 400 }}>
            {props.hint}
          </span>
        )}
      </span>
      <div className="hosts" role="group" aria-labelledby={`${id}-l`}>
        {props.chosen.map((code) => (
          <button
            className="chip"
            type="button"
            aria-pressed="true"
            aria-label={`Remove ${props.label} ${code}`}
            key={code}
            onClick={() => props.onChange(props.chosen.filter((c) => c !== code))}
          >
            <span className="code" style={{ fontWeight: 400 }}>
              {code}
            </span>{" "}
            {name(code)}{" "}
            <span className="x">
              <Icon name="i-x" />
            </span>
          </button>
        ))}
        <button
          className="btn btn--quiet btn--sm"
          type="button"
          aria-haspopup="true"
          aria-expanded={open}
          onClick={() => setOpen(!open)}
        >
          <Icon name="i-plus" />
          {props.label}
        </button>
        {open && (
          <ul className="pickmenu" aria-label={`Add ${props.label} filter`}>
            {rest.length === 0 && <li className="muted">None to add</li>}
            {rest.map((o) => (
              <li key={o.code}>
                <button
                  type="button"
                  onClick={() => {
                    props.onChange([...props.chosen, o.code]);
                    setOpen(false);
                  }}
                >
                  <span className="code">{o.code}</span> {o.name}
                </button>
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  );
}

function SaveForm(props: {
  incident: string;
  filters: Filters;
  columns: string[];
  onDone: () => void;
}) {
  const [name, setName] = useState("");
  const save = useSaveFilter(props.incident);
  function submit(e: FormEvent) {
    e.preventDefault();
    save.mutate(
      { name: name.trim(), filters: props.filters, columns: props.columns },
      { onSuccess: props.onDone },
    );
  }
  return (
    <form className="saved" aria-label="Save filter and columns" onSubmit={submit}>
      <label className="label" htmlFor="sf-name">
        Name
      </label>
      <input
        className="input"
        id="sf-name"
        value={name}
        onChange={(e) => setName(e.target.value)}
        required
        maxLength={100}
      />
      <button
        className="btn btn--primary btn--sm"
        type="submit"
        disabled={save.isPending || !name.trim()}
      >
        Save
      </button>
      <button
        className="btn btn--sm"
        type="button"
        onClick={props.onDone}
        style={{ marginLeft: 0 }}
      >
        Cancel
      </button>
      {save.error && (
        <span className="inline-warn" role="alert">
          <Icon name="i-warn" />
          {save.error.message}
        </span>
      )}
    </form>
  );
}

/** Saved filters, filter bar, active filter chips and the saved-filter note, shared by the Timeline and Export screens. */
export function FilterPanel(props: {
  incident: string;
  canWrite: boolean;
  state: ReturnType<typeof useTimelineState>;
}) {
  const code = props.incident;
  const canWrite = props.canWrite;
  const state = props.state;
  const { filters, columns } = state;
  const { data: saved = [] } = useSavedFilters(code);
  const { data: observations = [] } = useObservations(code);
  const deleteFilter = useDeleteFilter(code);
  const [moreOpen, setMoreOpen] = useState(false);
  const [saving, setSaving] = useState(false);

  const hosts = observations.filter((o) => o.kind === "host");
  // The User Account kind arrives with #10; until then this list is empty.
  const accounts = observations.filter((o) => String(o.kind) === "user_account");
  const label = (c: string) => {
    const o = observations.find((x) => x.code === c);
    return o ? `${c} ${o.name}` : c;
  };
  const chips = activeChips(filters, label);
  const set = (patch: Partial<Filters>) => state.setFilters({ ...filters, ...patch });
  const applied = saved.find((s) => sameFilters(filtersFromBody(s.filters), filters));
  const acceptedOnly = filters.review.length === 1 && filters.review[0] === "accepted";

  function apply(s: SavedFilterOut) {
    state.apply(
      filtersFromBody(s.filters),
      sameColumns(s.columns, DEFAULT_COLUMNS) ? null : s.columns,
    );
  }

  return (
    <>
      <div className="saved" role="group" aria-label="Saved filters">
        <span className="label">Saved filters</span>
        {saved.map((s) => (
          <span key={s.id} style={{ display: "inline-flex", gap: 4 }}>
            <button
              className="chip"
              type="button"
              aria-pressed={applied?.id === s.id}
              onClick={() => apply(s)}
            >
              {s.name}
            </button>
            {canWrite && applied?.id === s.id && (
              <button
                className="btn btn--quiet btn--sm"
                type="button"
                aria-label={`Delete saved filter ${s.name}`}
                onClick={() => deleteFilter.mutate(s.id)}
              >
                <Icon name="i-x" />
              </button>
            )}
          </span>
        ))}
        {canWrite && !saving && (
          <button
            className="btn btn--sm"
            type="button"
            title="Saves the filters and the column set (visible columns and their order) under a name"
            onClick={() => setSaving(true)}
          >
            <Icon name="i-plus" />
            Save filter and columns
          </button>
        )}
      </div>
      {saving && (
        <SaveForm
          incident={code}
          filters={filters}
          columns={columns}
          onDone={() => setSaving(false)}
        />
      )}

      <form className="fbar" aria-label="Timeline filters" onSubmit={(e) => e.preventDefault()}>
        <label className="toggle">
          <input
            type="checkbox"
            checked={acceptedOnly}
            onChange={(e) => set({ review: e.target.checked ? ["accepted"] : [] })}
          />
          Accepted only{" "}
          <span className="muted" style={{ fontWeight: 400 }}>
            Review State
          </span>
        </label>
        <Picker
          label="Host"
          field="host"
          options={hosts.map((o) => ({ code: o.code, name: o.name }))}
          chosen={filters.hosts}
          onChange={(hosts) => set({ hosts })}
        />
        <Picker
          label="User Account"
          field="account"
          hint="performed the Event"
          options={accounts.map((o) => ({ code: o.code, name: o.name }))}
          chosen={filters.accounts}
          onChange={(accounts) => set({ accounts })}
        />
        <div className="field">
          <label htmlFor="from">From (UTC)</label>
          <input
            className="input mono"
            id="from"
            value={filters.from}
            placeholder="2026-11-27 22:00"
            onChange={(e) => set({ from: e.target.value })}
          />
        </div>
        <div className="field">
          <label htmlFor="to">To (UTC)</label>
          <input
            className="input mono"
            id="to"
            value={filters.to}
            placeholder="2026-11-30 23:59"
            onChange={(e) => set({ to: e.target.value })}
          />
        </div>
        <div className="field">
          <label htmlFor="ek">Event kind</label>
          <select
            className="select"
            id="ek"
            value={filters.kind}
            onChange={(e) => set({ kind: e.target.value as EventKind | "" })}
          >
            <option value="">All kinds</option>
            {EVENT_KINDS.map((k) => (
              <option key={k.value} value={k.value}>
                {k.label}
              </option>
            ))}
          </select>
        </div>
        <div className="field grow">
          <label htmlFor="tx">Text</label>
          <input
            className="input"
            id="tx"
            type="search"
            placeholder="Description or code"
            value={filters.text}
            onChange={(e) => set({ text: e.target.value })}
          />
        </div>
        <button
          className="btn btn--sm more"
          type="button"
          aria-expanded={moreOpen}
          aria-controls="more"
          onClick={() => setMoreOpen(!moreOpen)}
        >
          <Icon name="i-filter" />
          More filters
        </button>
      </form>
      {moreOpen && (
        <div className="fmore" id="more" role="group" aria-label="More filters">
          <div className="field">
            <label htmlFor="ta">Threat Actor</label>
            <input
              className="input mono"
              id="ta"
              placeholder="TA-001"
              value={filters.threatActor}
              onChange={(e) => set({ threatActor: e.target.value })}
            />
          </div>
          <div className="field">
            <label htmlFor="au">
              Author{" "}
              <span className="muted" style={{ fontWeight: 400 }}>
                recorded the Event
              </span>
            </label>
            <input
              className="input"
              id="au"
              placeholder="j.okafor or agent:triage-bot"
              value={filters.author}
              onChange={(e) => set({ author: e.target.value })}
            />
          </div>
          <div className="field">
            <label htmlFor="tq">Attack Pattern</label>
            <input
              className="input mono"
              id="tq"
              placeholder="T1021.001 or name"
              value={filters.attackPattern}
              onChange={(e) => set({ attackPattern: e.target.value })}
            />
          </div>
          <div className="field">
            <label htmlFor="ci">Citations</label>
            <select
              className="select"
              id="ci"
              value={filters.citations}
              onChange={(e) => set({ citations: e.target.value as CitationsFilter })}
            >
              <option value="all">All</option>
              <option value="cites">Cites Evidence</option>
              <option value="without">Without Evidence</option>
            </select>
          </div>
        </div>
      )}
      {chips.length > 0 && (
        <div className="active" role="group" aria-label="Active filters">
          <span className="label">Active filters ({chips.length})</span>
          {chips.map((c) => (
            <button
              className="chip"
              type="button"
              aria-pressed="true"
              aria-label={`Remove filter ${c.name}: ${c.value}`}
              key={c.id}
              onClick={() => state.setFilters(c.remove(filters))}
            >
              {c.name}: <b>{c.value}</b>{" "}
              <span className="x">
                <Icon name="i-x" />
              </span>
            </button>
          ))}
          <button
            className="btn btn--quiet btn--sm"
            type="button"
            onClick={() => state.setFilters(NO_FILTERS)}
          >
            Clear all
          </button>
        </div>
      )}
      {applied && (
        <p className="muted" style={{ fontSize: "var(--t-xs)" }}>
          Saved filter applied: <b style={{ color: "var(--text-strong)" }}>{applied.name}</b>,
          filters unchanged.{" "}
          {sameColumns(applied.columns, columns)
            ? "Columns match the saved set."
            : "Columns differ from the saved set; not yet saved."}{" "}
          Clock Skew applied; recorded time muted. Ruler gaps compressed.
        </p>
      )}
    </>
  );
}
