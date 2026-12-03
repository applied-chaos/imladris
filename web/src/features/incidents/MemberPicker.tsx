import { useId } from "react";
import { usePrincipalSearch } from "./api";

/** Username input suggesting humans who have signed in. */
export function MemberPicker(props: {
  value: string;
  onChange: (value: string) => void;
  id?: string;
  label?: string;
  placeholder?: string;
}) {
  const listId = useId();
  const { data = [] } = usePrincipalSearch(props.value);
  return (
    <>
      <input
        className="input"
        type="text"
        aria-expanded={data.length > 0}
        aria-autocomplete="list"
        id={props.id}
        aria-label={props.label}
        placeholder={props.placeholder}
        list={listId}
        autoComplete="off"
        value={props.value}
        onChange={(e) => props.onChange(e.target.value)}
      />
      <datalist id={listId}>
        {data.map((p) => (
          <option key={p.username} value={p.username}>
            {p.display_name}
          </option>
        ))}
      </datalist>
    </>
  );
}
