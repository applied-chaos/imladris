import { useState } from "react";
import { Link } from "react-router";
import { Icon } from "../../app/icon";
import { Loading, Work } from "../../app/shell";
import { useCurrentIncident } from "../incidents/IncidentLayout";
import { AddEventForm } from "./AddEventForm";
import { useTimeline } from "./api";
import { FilterPanel } from "./FilterPanel";
import { TimelineBlock } from "./TimelineTable";
import { useTimelineState } from "./useTimelineState";
import "./events.css";

export function TimelinePage() {
  const incident = useCurrentIncident();
  const code = incident.code;
  const canWrite = incident.your_role !== "viewer";
  const state = useTimelineState();
  const { filters, columns } = state;
  const timeline = useTimeline(code, filters, columns);
  const [adding, setAdding] = useState(false);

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

      <FilterPanel incident={code} canWrite={canWrite} state={state} />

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
