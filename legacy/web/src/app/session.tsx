import { createContext, type ReactNode, useContext, useMemo } from "react";
import { type FetchBlob, type Http, makeFetchBlob, makeHttp, type Schemas } from "./http";

export type Me = Schemas["PrincipalOut"];

interface Session {
  me: Me;
  http: Http;
  fetchBlob: FetchBlob;
  signOut: () => void;
}

const SessionContext = createContext<Session | null>(null);

export function SessionProvider(props: {
  me: Me;
  token: () => string | null;
  signOut: () => void;
  children: ReactNode;
}) {
  const { me, token, signOut, children } = props;
  const value = useMemo(
    () => ({ me, http: makeHttp(token), fetchBlob: makeFetchBlob(token), signOut }),
    [me, token, signOut],
  );
  return <SessionContext value={value}>{children}</SessionContext>;
}

export function useSession(): Session {
  const session = useContext(SessionContext);
  if (!session) throw new Error("useSession outside SessionProvider");
  return session;
}
