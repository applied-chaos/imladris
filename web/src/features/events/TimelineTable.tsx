import { useState } from "react";
import { utcMinutes } from "../../app/format";
import { Icon } from "../../app/icon";
import type { EventOut, TimelineOut } from "./api";
import { moveColumn, popoverOrder } from "./filters";
import {
  duration,
  GAP_MINUTES,
  minutesBetween,
  recordedClock,
  skewTitle,
  timeSpan,
  utcDay,
} from "./format";

type Column = TimelineOut["columns"][number];

function names(refs: { name: string }[]) {
  return refs.map((r) => r.name).join(", ");
}

function None(props: { title: string }) {
  return (
    <span className="none muted" title={props.title}>
      <span className="sr">none</span>
    </span>
  );
}

function TimeCell(props: { event: EventOut }) {
  const { event } = props;
  const end = event.end_time;
  return (
    <td className="tm">
      {event.skew && (
        <span className="skew" title={skewTitle(event.skew, event.other_skew_hosts)}>
          <Icon name="i-clock" />
          {event.skew.label}
        </span>
      )}
      <span className="t">{timeSpan(event)}</span>
      {event.skew && <span className="orig">was {recordedClock(event.recorded_time)}</span>}
      {end && (
        <span
          className="spanline"
          role="img"
          aria-label={`Span of ${duration(minutesBetween(event.time, end), "span")}`}
        >
          <i />
          <span>{duration(minutesBetween(event.time, end), "span")}</span>
        </span>
      )}
    </td>
  );
}

function Cell(props: { column: string; event: EventOut }) {
  const { column, event: e } = props;
  switch (column) {
    case "precision":
      return <td>{e.precision}</td>;
    case "event":
      return <td className="code">{e.code}</td>;
    case "description":
      return <td>{e.description}</td>;
    case "host":
      return (
        <td className="host">
          {e.hosts.length ? names(e.hosts) : <None title="No Host recorded" />}
        </td>
      );
    case "user_account":
      return e.user_accounts.length ? (
        <td className="acct" title={e.user_accounts.map((a) => `${a.code} ${a.name}`).join(", ")}>
          {names(e.user_accounts)}
        </td>
      ) : (
        <td>
          <None title="No User Account recorded" />
        </td>
      );
    case "threat_actor":
      return (
        <td>
          {e.threat_actors.length ? e.threat_actors.join(", ") : <None title="None linked" />}
        </td>
      );
    case "attack_pattern":
      return (
        <td className="mono">
          {e.attack_patterns.length ? e.attack_patterns.join(", ") : <None title="None linked" />}
        </td>
      );
    case "author":
      return (
        <td className="auth">
          {e.author.startsWith("agent:") ? (
            <span className="mark">
              <Icon name="i-agent" />
              {e.author}
            </span>
          ) : (
            e.author
          )}
        </td>
      );
    case "recorded_at":
      return <td className="mono">{utcMinutes(e.recorded_at)}</td>;
    case "citations":
      return (
        <td>
          {e.system ? (
            <span className="muted">system record</span>
          ) : e.uncited ? (
            <span className="mark mark--unsupported">
              <Icon name="dr" />
              <b>no Evidence</b>
            </span>
          ) : (
            <span className="mark mark--supported">
              <Icon name="fix" />
              {e.citation_count} {e.citation_count === 1 ? "Citation" : "Citations"}
            </span>
          )}
        </td>
      );
    case "review_state":
      return (
        <td>
          <span
            className={
              e.review_state === "accepted" ? "review" : `review review--${e.review_state}`
            }
          >
            {e.review_state}
          </span>
        </td>
      );
    case "import":
      return <td className="code">{e.import_code ?? <None title="Not imported" />}</td>;
    default:
      return <td />;
  }
}

function EventRows(props: { events: EventOut[]; columns: Column[] }) {
  const width = props.columns.length;
  const rows: React.ReactNode[] = [];
  let previous: EventOut | null = null;
  for (const e of props.events) {
    const day = utcDay(e.time);
    const quiet = previous ? minutesBetween(previous.end_time ?? previous.time, e.time) : 0;
    if (previous && quiet >= GAP_MINUTES) {
      rows.push(
        <tr className="gap" key={`gap-${e.code}`}>
          <td className="rl" aria-hidden="true">
            <i />
          </td>
          <td colSpan={width}>
            <span>
              <Icon name="i-clock" />
              {duration(quiet, "gap")} compressed
            </span>
          </td>
        </tr>,
      );
    }
    if (!previous || utcDay(previous.time) !== day) {
      rows.push(
        <tr className="day" key={`day-${day}`}>
          <td className="rl" aria-hidden="true">
            <i />
          </td>
          <th colSpan={width} scope="colgroup">
            {day} UTC
          </th>
        </tr>,
      );
    }
    rows.push(
      <tr className={e.end_time ? "is-span" : undefined} key={e.code}>
        <td className="rl" aria-hidden="true">
          <i />
        </td>
        {props.columns.map((c) =>
          c.key === "time" ? (
            <TimeCell key={c.key} event={e} />
          ) : (
            <Cell key={c.key} column={c.key} event={e} />
          ),
        )}
      </tr>,
    );
    previous = e;
  }
  return <>{rows}</>;
}

function ColumnsPopover(props: {
  data: TimelineOut;
  visible: string[];
  onChange: (columns: string[]) => void;
  onReset: () => void;
}) {
  const { data, visible } = props;
  const label = (key: string) => data.available_columns.find((c) => c.key === key)?.label ?? key;
  const order = popoverOrder(
    data.available_columns.map((c) => c.key),
    visible,
  );
  const [dragging, setDragging] = useState<string | null>(null);

  function drop(onto: string) {
    if (!dragging || dragging === onto || onto === "time") return;
    const rest = visible.filter((k) => k !== dragging);
    rest.splice(rest.indexOf(onto), 0, dragging);
    props.onChange(rest);
    setDragging(null);
  }

  return (
    <div className="pop" id="cols" role="dialog" aria-label="Columns">
      <div className="pop-head">
        Columns <span>Drag to reorder</span>
      </div>
      <ul>
        {order.map((key) => {
          const on = visible.includes(key);
          const fixed = key === "time";
          return (
            <li
              className={on ? undefined : "off"}
              key={key}
              draggable={on && !fixed}
              onDragStart={() => setDragging(key)}
              onDragOver={(e) => on && e.preventDefault()}
              onDrop={() => drop(key)}
            >
              <button
                className="grip"
                type="button"
                disabled={fixed || !on}
                aria-label={
                  fixed ? "Time is fixed in first position" : `Drag to reorder ${label(key)}`
                }
                onKeyDown={(e) => {
                  if (e.key === "ArrowUp" || e.key === "ArrowDown") {
                    e.preventDefault();
                    props.onChange(moveColumn(visible, key, e.key === "ArrowUp" ? -1 : 1));
                  }
                }}
              />
              <input
                type="checkbox"
                id={`c-${key}`}
                checked={on}
                disabled={fixed}
                onChange={() =>
                  props.onChange(order.filter((k) => (k === key ? !on : visible.includes(k))))
                }
              />
              <label htmlFor={`c-${key}`}>{label(key)}</label>
              {fixed && (
                <span className="note">
                  <Icon name="i-lock" />
                  always shown
                </span>
              )}
            </li>
          );
        })}
      </ul>
      <div className="pop-foot">
        <span>Saved with the filter</span>
        <button className="btn btn--quiet btn--sm" type="button" onClick={props.onReset}>
          <Icon name="i-undo" />
          Reset to default
        </button>
      </div>
    </div>
  );
}

export function TimelineBlock(props: {
  incident: string;
  data: TimelineOut;
  visible: string[];
  onColumns: (columns: string[] | null) => void;
  wrapped?: boolean;
}) {
  const { data } = props;
  const [open, setOpen] = useState(false);
  const caption = `Timeline of ${props.incident}, ${data.matched} of ${data.total} Events`;
  const table = (
    <table className="tl" aria-label={caption}>
      <thead>
        <tr>
          <th className="rl">
            <span className="sr">Time ruler</span>
          </th>
          {data.columns.map((c) =>
            c.key === "time" ? (
              <th scope="col" className="num" key={c.key}>
                Time (UTC, skew applied)
              </th>
            ) : (
              <th scope="col" key={c.key}>
                {c.label}
              </th>
            ),
          )}
        </tr>
      </thead>
      <tbody>
        <EventRows events={data.events} columns={data.columns} />
      </tbody>
    </table>
  );
  return (
    <div className="tlwrap">
      <div className="tltools">
        <button
          className="btn btn--sm"
          type="button"
          aria-haspopup="dialog"
          aria-expanded={open}
          aria-controls="cols"
          onClick={() => setOpen(!open)}
        >
          <Icon name="i-filter" />
          Columns
        </button>
        <span>
          {data.columns.length} of {data.available_columns.length} columns shown
        </span>
      </div>
      {open && (
        <ColumnsPopover
          data={data}
          visible={props.visible}
          onChange={props.onColumns}
          onReset={() => props.onColumns(null)}
        />
      )}
      {props.wrapped ? <div className="tl-wrap">{table}</div> : table}
    </div>
  );
}
