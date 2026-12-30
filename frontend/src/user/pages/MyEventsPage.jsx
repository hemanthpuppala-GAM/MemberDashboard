import { useCallback, useEffect, useRef, useState } from "react";
import { Link } from "react-router-dom";
import { CalendarPlus } from "lucide-react";
import Card from "../ui/Card";
import { memberAuthApi } from "../../lib/memberAuth";
import { useMemberAuth } from "../../auth/MemberAuthContext";
import EventForm from "../../hosting/EventForm";
import { STATUS, flatErrors, placeOf, waNumber, whenLines } from "../../hosting/eventUtil";

const TONE = {
  pending: "bg-[#FBF3DC] text-[#7A5E22]",
  changes: "bg-[#FBE9D6] text-[#8A4310]",
  approved: "bg-[#DDEBDF] text-[#1F5132]",
  declined: "bg-[#EFEAE0] text-[#5A5546]",
  cancelled: "bg-[#EFEAE0] text-[#5A5546]",
};

/** Dashboard → My events: an approved volunteer proposes events, follows the decision, keeps the WhatsApp link current. */
export default function MyEventsPage() {
  const { user } = useMemberAuth();
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  const [editing, setEditing] = useState(null); // null | "new" | event
  const [sent, setSent] = useState(false);
  const top = useRef(null);

  const load = useCallback(() => memberAuthApi.events().then(setData).catch((e) => setError(e.message)), []);
  useEffect(() => {
    load();
  }, [load]);

  const save = async (payload) => {
    if (editing === "new") await memberAuthApi.proposeEvent(payload);
    else await memberAuthApi.updateEvent(editing.id, payload);
    setEditing(null);
    setSent(true);
    await load();
    top.current?.scrollIntoView({ block: "end" });
  };

  const header = (
    <div ref={top} className="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h2 className="font-display text-[22px] text-[var(--color-ink)]">My events</h2>
        <p className="mt-1 text-[14px] text-[var(--color-ink-soft)]">Hold a meditation, a gathering or a workshop. The team checks each one before it goes on the website.</p>
      </div>
      {data?.standing === "approved" && !editing && (
        <button type="button" className="hf-btn gold" onClick={() => { setEditing("new"); setSent(false); }}><CalendarPlus size={18} /> New event</button>
      )}
    </div>
  );

  let body;
  if (!data) {
    body = <p className="text-[14px] text-[var(--color-muted)]">{error || "Loading…"}</p>;
  } else if (editing) {
    body = (
      <Card title={editing === "new" ? "Tell us about your event" : "Change your event"}>
        {editing.admin_note && <Note text={editing.admin_note} />}
        <EventForm key={editing.id ?? "new"} event={editing === "new" ? null : editing} phone={user?.phone} onSave={save} onCancel={() => setEditing(null)} saveLabel="Send for approval" />
      </Card>
    );
  } else {
    body = (
      <>
        {sent && <p role="status" className="rounded-2xl bg-[#DDEBDF] px-4 py-3 text-[14.5px] text-[#1F5132]">Sent. The team will check it and you will get an email.</p>}
        {data.standing !== "approved" && (
          <Card>
            <p className="text-[14.5px] leading-relaxed text-[var(--color-ink-soft)]">
              {data.standing === "waiting"
                ? "Thank you for your volunteer form. Once the team approves you as a volunteer, you can add events here."
                : "Only approved volunteers can hold events. Please fill in the volunteer form first."}
            </p>
            {!data.standing && <Link to="/volunteer" className="hf-btn gold mt-4">Become a volunteer</Link>}
          </Card>
        )}
        {data.standing === "approved" && !data.events.length && (
          <Card><p className="text-[14.5px] text-[var(--color-ink-soft)]">You have no events yet. Press “New event” to add your first one.</p></Card>
        )}
        {data.events.map((e) => <EventCard key={e.id} e={e} canEdit={data.standing === "approved"} onEdit={() => { setEditing(e); setSent(false); }} onChange={load} />)}
      </>
    );
  }

  return <div className="flex flex-col gap-5">{header}{body}</div>;
}

function Note({ text }) {
  return (
    <p className="mb-4 rounded-xl bg-[#FBF3DC] px-4 py-3 text-[14.5px] leading-relaxed whitespace-pre-line text-[#14241C]">
      <strong>From the team:</strong> {text}
    </p>
  );
}

function EventCard({ e, canEdit, onEdit, onChange }) {
  const [people, setPeople] = useState(null);
  const [copied, setCopied] = useState(false);
  const [error, setError] = useState("");
  const [asking, setAsking] = useState(false);
  const [day, time] = whenLines(e);
  const live = e.status === "approved" && !e.is_over;

  const run = async (fn) => {
    setError("");
    try {
      await fn();
    } catch (err) {
      setError(err.message || "Something went wrong. Please try again.");
    }
  };
  const showPeople = () => (people ? setPeople(null) : run(async () => setPeople(await memberAuthApi.eventPeople(e.id))));
  const copy = () => run(async () => {
    await navigator.clipboard.writeText(e.url);
    setCopied(true);
  });

  return (
    <Card>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0">
          <h3 className="font-display text-[19px] text-[var(--color-ink)]">{e.title}</h3>
          <p className="mt-1 text-[14px] leading-relaxed text-[var(--color-ink-soft)]">{day}<br />{time}<br />{placeOf(e)}</p>
        </div>
        <span className={`rounded-full px-3 py-1 text-[13px] font-semibold ${TONE[e.status]}`}>{e.is_over && e.status === "approved" ? "Over" : STATUS[e.status]}</span>
      </div>

      {e.admin_note && e.status !== "approved" && <div className="mt-4 -mb-4"><Note text={e.admin_note} /></div>}

      {canEdit && !e.is_over && !["cancelled", "declined"].includes(e.status) && <WhatsappLink e={e} onChange={onChange} />}

      <div className="mt-4 flex flex-wrap items-center gap-2">
        {e.status === "approved" && canEdit && (
          <button type="button" className="hf-btn small" onClick={showPeople} aria-expanded={Boolean(people)}>{e.registered} registered</button>
        )}
        {live && <button type="button" className="hf-btn small" onClick={copy}>{copied ? "Link copied" : "Copy the event link"}</button>}
        {live && <Link className="hf-btn small" to={`/event/${e.slug}`}>See the page</Link>}
        {canEdit && ["pending", "changes", "declined"].includes(e.status) && <button type="button" className="hf-btn small" onClick={onEdit}>Change details</button>}
        {!e.is_over && !["cancelled", "declined"].includes(e.status) && !asking && <button type="button" className="hf-btn small" onClick={() => setAsking(true)}>Cancel event</button>}
      </div>
      {asking && (
        <div className="mt-3 flex flex-wrap items-center gap-2 rounded-xl bg-[#F6F1E6] p-3 text-[14px]">
          <span className="mr-1">{live && e.registered ? "Everyone who registered gets an email. Cancel this event?" : "Cancel this event?"}</span>
          <button type="button" className="hf-btn small" onClick={() => run(async () => { await memberAuthApi.cancelEvent(e.id); await onChange(); })}>Yes, cancel it</button>
          <button type="button" className="hf-btn small" onClick={() => setAsking(false)}>Keep it</button>
        </div>
      )}
      {live && <p className="mt-3 text-[13px] text-[var(--color-muted)]">To change the date, time or place of an approved event, please ask the team.</p>}
      {error && <p role="alert" className="mt-3 text-[13.5px] font-medium text-[#9B2C2C]">{error}</p>}

      {people && (
        <ul className="mt-4 divide-y divide-[rgba(138,111,52,0.18)]">
          {!people.length && <li className="py-2 text-[14px] text-[var(--color-muted)]">No one has registered yet.</li>}
          {people.map((p) => (
            <li key={p.id} className="flex flex-wrap items-center justify-between gap-2 py-3 text-[14.5px]">
              <span className="min-w-0"><strong>{p.name}</strong>{p.people > 1 ? `, ${p.people} people` : ""}<br /><span className="text-[13.5px] text-[var(--color-ink-soft)]">{[p.phone, p.city].filter(Boolean).join(", ")}</span></span>
              <a className="hf-btn small" href={`https://wa.me/${waNumber(p.phone)}`} target="_blank" rel="noopener noreferrer">Message on WhatsApp</a>
            </li>
          ))}
        </ul>
      )}
    </Card>
  );
}

function WhatsappLink({ e, onChange }) {
  const [url, setUrl] = useState(e.whatsapp_url || "");
  const [tell, setTell] = useState(true);
  const [msg, setMsg] = useState(null); // { ok, text }
  const [busy, setBusy] = useState(false);
  const changed = url.trim() !== (e.whatsapp_url || "");
  const canTell = e.status === "approved" && e.registered > 0 && url.trim() !== "";

  const save = async (ev) => {
    ev.preventDefault();
    setBusy(true);
    try {
      await memberAuthApi.eventWhatsapp(e.id, url.trim() || null, canTell && tell);
      setMsg({ ok: true, text: canTell && tell ? "Saved. Everyone who registered gets the new link by email." : "Saved." });
      await onChange();
    } catch (err) {
      setMsg({ ok: false, text: flatErrors(err).whatsapp_url || err.message });
    } finally {
      setBusy(false);
    }
  };

  return (
    <form onSubmit={save} className="mt-4 rounded-2xl bg-[#F6F1E6] p-4" noValidate>
      <label className="hf-field">
        <span>WhatsApp group link</span>
        <span className="flex flex-wrap gap-2">
          <input className="hf-input !w-auto min-w-[200px] flex-1" type="url" value={url} placeholder="https://chat.whatsapp.com/…" onChange={(x) => { setUrl(x.target.value); setMsg(null); }} />
          <button type="submit" className="hf-btn gold" disabled={busy || !changed}>Save link</button>
        </span>
        <small>People get this link after they register. Change it any time.</small>
      </label>
      {changed && canTell && (
        <label className="mt-3 flex items-center gap-2.5 text-[14px]">
          <input type="checkbox" className="h-5 w-5 accent-[#A8853A]" checked={tell} onChange={(x) => setTell(x.target.checked)} />
          Email the new link to everyone who registered
        </label>
      )}
      {msg && <p role="status" className={`mt-2 text-[13.5px] font-medium ${msg.ok ? "text-[#1F5132]" : "text-[#9B2C2C]"}`}>{msg.text}</p>}
    </form>
  );
}
