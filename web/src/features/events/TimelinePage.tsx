import { type FormEvent, useState } from "react";
import { Link } from "react-router";
import { Icon } from "../../app/icon";
import { Loading, Work } from "../../app/shell";
import { useCurrentIncident } from "../incidents/IncidentLayout";
import { useObservations } from "../observations/api";
import { AddEventForm } from "./AddEventForm";
import {
  type SavedFilterOut,
  useDeleteFilter,
  useSavedFilters,
  useSaveFilter,
  useTimeline,
} from "./api";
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
import { TimelineBlock } from "./TimelineTable";
import { useTimelineState } from "./useTimelineState";
import "./events.css";

const sameColumns = (a: string[], b: string[]) => a.join() === b.join();

function Picker(props: {
  label: string;
  field: string;
  options: { code: string; name: string }[];
  chosen: string[];
  onAdd: (code: string) => void;
  hint?: string;
}) {
  const id = `pick-${props.field}`;
  const name = (code: string) => props.options.find((o) => o.code === code)?.name;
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
          <span className="chip" key={code}>
            <span className="code" style={{ fontWeight: 400 }}>
              {code}
            </span>{" "}
            {name(code)}
          </span>
        ))}
        <select
          className="select"
          aria-label={`Add ${props.label} filter`}
          value=""
          onChange={(e) => e.target.value && props.onAdd(e.target.value)}
          style={{ width: "auto" }}
        >
          <option value="">+ {props.label}</option>
          {props.options
            .filter((o) => !props.chosen.includes(o.code))
            .map((o) => (
              <option key={o.code} value={o.code}>
                {o.code}
              </option>
            ))}
        </select>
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

export function TimelinePage() {
  const incident = useCurrentIncident();
  const code = incident.code;
  const canWrite = incident.your_role !== "viewer";
  const state = useTimelineState();
  const { filters, columns } = state;
  const timeline = useTimeline(code, filters, columns);
  const { data: saved = [] } = useSavedFilters(code);
  const { data: observations = [] } = useObservations(code);
  const deleteFilter = useDeleteFilter(code);
  const [moreOpen, setMoreOpen] = useState(false);
  const [saving, setSaving] = useState(false);
  const [adding, setAdding] = useState(false);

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

  const data = timeline.data;
  const status = (
    <>
      <b>Timeline</b>
      <span>Clock Skew applied · times in UTC</span>
      {data && (
        <span className="end">
          {data.matched} of {data.total} Events · {data.uncited} without Evidence
        </span>
      )}
    </>
  );

  return (
    <Work status={status} mainClassName="main--gap">
      <div className="head">
        <div className="head-text">
          <h1>{data ? `${data.matched} of ${data.total} Events` : "Timeline"}</h1>
        </div>
        <div className="head-actions">
          <Link className="btn" to={{ pathname: "export", search: state.search }}>
            <Icon name="i-down" />
            Export
          </Link>
          {canWrite && (
            <button className="btn" type="button" onClick={() => setAdding(!adding)}>
              <Icon name="i-plus" />
              Add Event
            </button>
          )}
        </div>
      </div>

      {adding && <AddEventForm incident={code} onDone={() => setAdding(false)} />}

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
          onAdd={(c) => set({ hosts: [...filters.hosts, c] })}
        />
        <Picker
          label="User Account"
          field="account"
          hint="performed the Event"
          options={accounts.map((o) => ({ code: o.code, name: o.name }))}
          chosen={filters.accounts}
          onAdd={(c) => set({ accounts: [...filters.accounts, c] })}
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

      {timeline.error && (
        <div className="inline-warn" role="alert">
          <Icon name="i-warn" />
          <span>{timeline.error.message}</span>
        </div>
      )}
      {!data && !timeline.error && <Loading what="Timeline" />}
      {data && data.events.length === 0 && (
        <div className="empty">
          <h3>No Events match</h3>
          <p>Change the filters or add an Event.</p>
        </div>
      )}
      {data && data.events.length > 0 && (
        <TimelineBlock incident={code} data={data} visible={columns} onColumns={state.setColumns} />
      )}
    </Work>
  );
}
