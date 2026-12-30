import { useEffect, useState } from "react";
import { Link, useParams } from "react-router-dom";
import { SitePage, SiteHeader, Breadcrumb } from "../site/SiteChrome";
import { memberFetch, oauthRedirectUrl } from "../lib/memberAuth";
import { useMemberAuth } from "../auth/MemberAuthContext";
import { weekly, whenLines } from "./eventUtil";
import "./hosting.css";

const PAD = "clamp(20px,5vw,72px)";

/** /city/:slug — one link to share in a city: its coming sessions, its WhatsApp group (signed-in members), how to hold one. */
export default function CityPage() {
  const { slug } = useParams();
  const { user, loading } = useMemberAuth();
  const [data, setData] = useState(null);
  const [missing, setMissing] = useState(false);

  useEffect(() => {
    if (loading) return;
    memberFetch(`/cities/${encodeURIComponent(slug)}`).then(setData).catch(() => setMissing(true));
  }, [slug, loading, user?.id]);

  const city = data?.city;
  useEffect(() => {
    if (city) document.title = `Meditation in ${city.name} · Golden Age Wisdom`;
  }, [city]);

  const signIn = () => {
    try {
      sessionStorage.setItem("gaw_after_signin", `/city/${slug}`);
    } catch {
      /* storage blocked: they land on the dashboard */
    }
    window.location.href = oauthRedirectUrl("google");
  };

  return (
    <SitePage>
      <SiteHeader active="events" />
      <Breadcrumb current={city?.name ?? "City"} />
      <main style={{ padding: `clamp(20px,3vw,40px) ${PAD} 80px`, minHeight: "70vh" }}>
        {missing && (
          <div className="ev-card" style={{ maxWidth: 560 }}>
            <h2 className="serif">This city page is not open</h2>
            <p>The link may be old, or the page is still waiting for approval.</p>
            <Link to="/events" className="hf-btn gold">See all events</Link>
          </div>
        )}
        {!missing && !city && <p style={{ color: "#5A5546" }}>Loading…</p>}
        {city && (
          <div className="ev">
            <section>
              <h1 className="serif">Meditation in {city.name}</h1>
              <p className="ev-about" style={{ marginTop: 14 }}>{city.about || `Free group sessions held by our volunteers in ${city.name}. Everyone is welcome.`}</p>
              <ul className="city-list">
                {data.events.map((e) => <Row key={e.slug} e={e} />)}
              </ul>
              {!data.events.length && <p className="ev-about" style={{ marginTop: 24 }}>No sessions are planned right now. Please check again soon.</p>}
            </section>
            <aside style={{ display: "grid", gap: 18 }}>
              {city.has_group && (
                <div className="ev-card done city-group">
                  <h2 className="serif">{city.name} WhatsApp group</h2>
                  <p>{data.whatsapp_url ? "Join to hear about new sessions." : "Sign in to join and hear about new sessions. It is free."}</p>
                  {data.whatsapp_url
                    ? <a href={data.whatsapp_url} target="_blank" rel="noopener noreferrer" className="hf-btn gold">Join the WhatsApp group</a>
                    : <button type="button" onClick={signIn} className="hf-btn gold">Sign in with Google</button>}
                </div>
              )}
              <div className="ev-card">
                <h2 className="serif">Hold a session here</h2>
                <p>{user?.volunteer === "approved" ? `Add your session in ${city.name}. The team checks it first.` : "Become a volunteer first. Once the team approves you, you can add your sessions."}</p>
                <Link to={user?.volunteer ? "/dashboard/events" : "/volunteer"} className="hf-btn">{user?.volunteer ? "Open my events" : "Become a volunteer"}</Link>
              </div>
            </aside>
          </div>
        )}
      </main>
    </SitePage>
  );
}

function Row({ e }) {
  const [day, time] = whenLines(e);
  const d = new Date(e.starts_at);
  const part = (o) => d.toLocaleDateString("en-GB", { ...o, timeZone: e.timezone });
  return (
    <li>
      <span className="city-date" aria-hidden="true"><b className="serif">{part({ day: "numeric" })}</b>{part({ month: "short" })}</span>
      <div>
        <h2>{e.title}</h2>
        <p>{day}, {time}</p>
        {e.repeat_until && <p>{weekly(e)}</p>}
        <p>{[e.venue, e.language].filter(Boolean).join(" · ")}{e.mode === "both" ? " · also online" : ""}</p>
        <Link to={`/event/${e.slug}`} className="hf-btn gold small">{e.seats_left === 0 ? "Full, see details" : "See details and register"}</Link>
      </div>
    </li>
  );
}
