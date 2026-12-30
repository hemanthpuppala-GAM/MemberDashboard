import { useEffect, useState } from "react";
import { Navigate, useNavigate, useSearchParams } from "react-router-dom";
import { memberAuthApi, setMemberToken } from "../lib/memberAuth";
import { useMemberAuth } from "../auth/MemberAuthContext";

/** Pages like /support/my set this before starting Google sign-in so the member comes back to them. */
function takeReturnPath() {
  try {
    const p = sessionStorage.getItem("gaw_after_signin");
    sessionStorage.removeItem("gaw_after_signin");
    if (p && p.startsWith("/") && !p.startsWith("//")) return p;
  } catch {
    /* storage blocked */
  }
  return "/dashboard";
}

/** Lands here after OAuth callback with ?token=… — stores session and opens the dashboard. */
export default function AuthCallbackPage() {
  const [params] = useSearchParams();
  const { applySession, user } = useMemberAuth();
  const navigate = useNavigate();
  const [error, setError] = useState("");

  useEffect(() => {
    const token = params.get("token");
    if (!token) {
      setError("Missing sign-in token.");
      return;
    }

    let current = true;
    setMemberToken(token);
    memberAuthApi
      .me()
      .then(({ user: u }) => {
        if (!current) return;
        applySession(token, u);
        navigate(takeReturnPath(), { replace: true });
      })
      .catch(() => {
        if (!current) return;
        setMemberToken(null);
        setError("Could not finish sign-in. Please try again.");
      });
    return () => {
      current = false;
    };
  }, [params, applySession, navigate]);

  // With a token, the effect above picks the page to open.
  if (user && !params.get("token")) return <Navigate to="/dashboard" replace />;

  return (
    <div className="flex min-h-dvh items-center justify-center bg-[var(--color-bg)] px-4">
      <div className="max-w-sm text-center">
        {error ? (
          <>
            <p className="text-[15px] text-[var(--color-ink)]">{error}</p>
            <a href="/join" className="mt-4 inline-block text-[14px] text-[var(--color-blue-dark)] hover:underline">
              Back to sign-in
            </a>
          </>
        ) : (
          <p className="text-[15px] text-[var(--color-muted)]">Finishing sign-in…</p>
        )}
      </div>
    </div>
  );
}
