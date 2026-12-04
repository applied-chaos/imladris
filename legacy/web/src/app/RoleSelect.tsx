import { parseRole, ROLE_LABEL, type Role } from "./roles";

interface Props {
  value: Role;
  options: readonly Role[];
  onChange: (role: Role) => void;
  className?: string;
  id?: string;
  disabled?: boolean;
  "aria-label"?: string;
  "aria-describedby"?: string | undefined;
}

export function RoleSelect({ value, options, onChange, className = "select", ...rest }: Props) {
  return (
    <select
      {...rest}
      className={className}
      value={value}
      onChange={(e) => {
        const role = parseRole(e.target.value);
        if (role) onChange(role);
      }}
    >
      {options.map((r) => (
        <option key={r} value={r}>
          {ROLE_LABEL[r]}
        </option>
      ))}
    </select>
  );
}
