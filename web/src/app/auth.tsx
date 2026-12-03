import { type User, UserManager, WebStorageStateStore } from "oidc-client-ts";
import { type ReactNode, useEffect, useState } from "react";
import { makeHttp, type Schemas } from "./http";
import { type Me, SessionProvider } from "./session";

const CALLBACK_PATH = "/auth/callback";

async function userManager(): Promise<UserManager> {
  const config = await makeHttp(() => null)<Schemas["ClientConfig"]>("GET", "/config");
  return new UserManager({
    authority: config.oidc_issuer,
    client_id: config.oidc_client_id,
    redirect_uri: `${window.location.origin}${CALLBACK_PATH}`,
    post_logout_redirect_uri: window.location.origin,
    response_type: "code",
    scope: "openid profile",
    extraQueryParams: { audience: config.oidc_audience },
    automaticSilentRenew: true,
    userStore: new WebStorageStateStore({ store: window.sessionStorage }),
  });
}

async function signIn(manager: UserManager): Promise<User | null> {
  const { pathname, search, hash } = window.location;
  if (pathname === CALLBACK_PATH) {
    const user = await manager.signinRedirectCallback();
    const returnTo = typeof user.state === "string" ? user.state : "/";
    window.history.replaceState(null, "", returnTo);
    return user;
  }
  const user = await manager.getUser();
  if (user && !user.expired) return user;
  await manager.signinRedirect({ state: `${pathname}${search}${hash}` });
  return null;
}

type Ready = { me: Me; manager: UserManager; user: User };

// Module-level so React StrictMode's double effect cannot consume the sign-in callback twice.
let started: Promise<Ready | null> | undefined;

function start(): Promise<Ready | null> {
  started ??= (async () => {
    const manager = await userManager();
    const user = await signIn(manager);
    if (!user) return null;
    const me = await makeHttp(() => user.access_token)<Me>("GET", "/me");
    return { me, manager, user };
  })();
  return started;
}

type AuthState =
  | { kind: "loading" }
  | { kind: "error"; message: string }
  | ({ kind: "ready" } & Ready);

/** Signs the human in through the OIDC provider (authorisation code + PKCE) before rendering. */
export function AuthGate(props: { children: ReactNode }) {
  const [state, setState] = useState<AuthState>({ kind: "loading" });

  useEffect(() => {
    let live = true;
    const renewed = (user: User) => setState((s) => (s.kind === "ready" ? { ...s, user } : s));
    start()
      .then((ready) => {
        if (!ready || !live) return;
        ready.manager.events.addUserLoaded(renewed);
        setState({ kind: "ready", ...ready });
      })
      .catch((error: unknown) => {
        if (live) setState({ kind: "error", message: String(error) });
      });
    return () => {
      live = false;
      void started?.then((ready) => ready?.manager.events.removeUserLoaded(renewed));
    };
  }, []);

  if (state.kind === "loading") return <p className="muted">Signing in…</p>;
  if (state.kind === "error") return <p role="alert">Sign-in failed: {state.message}</p>;
  const { manager, user, me } = state;
  return (
    <SessionProvider
      me={me}
      token={() => user.access_token}
      signOut={() => void manager.signoutRedirect()}
    >
      {props.children}
    </SessionProvider>
  );
}
