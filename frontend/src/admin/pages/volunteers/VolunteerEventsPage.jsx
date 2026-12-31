import { useCallback, useEffect, useState } from "react";
import { Check, ExternalLink, Pencil, X } from "lucide-react";
import toast from "react-hot-toast";
import Badge from "../../ui/Badge";
import Button from "../../ui/Button";
import Card from "../../ui/Card";
import Drawer from "../../ui/Drawer";
import Field, { TextArea } from "../../ui/Field";
import Tabs from "../../ui/Tabs";
import { api } from "../../../lib/api";
import { usePermissions } from "../../usePermissions";
import CityForm from "../../../hosting/CityForm";
import EventForm from "../../../hosting/EventForm";
import { STATUS, TYPES, labelOf, placeOf, weekly, whenLines } from "../../../hosting/eventUtil";

const TONE = { pending: "warning", changes: "info", approved: "success", declined: "neutral", cancelled: "neutral" };
const inTab = {
  pending: (e) => e.status === "pending",
  approved: (e) => e.status === "approved" && !e.is_over,
  other: (e) => e.status !== "pending" && (e.status !== "approved" || e.is_over),
};

/** Admin → Volunteers → Event requests: nothing a volunteer proposes is public until it is approved here. */
export default function VolunteerEventsPage() {
  const [events, setEvents] = useState(null);
  const [cities, setCities] = useState(null);
  const [tab, setTab] = useState(() => (new URLSearchParams(window.location.search).get("tab") === "cities" ? "cities" : "pending"));
  const [openId, setOpenId] = useState(null);

  const load = useCallback(() => Promise.all([api.volunteerEvents().then(setEvents), api.volunteerCities().then(setCities)]).catch((e) => toast.error(e.message)), []);
  useEffect(() => {
    load();
  }, [load]);

  const count = (k) => (events ? events.filter(inTab[k]).length : null);
  const shown = tab === "cities" ? [] : (events ?? []).filter(inTab[tab]);
  const newCities = cities?.filter((c) => c.status === "pending").length;
  const open = events?.find((e) => e.id === openId);

  return (
    <div className="flex flex-col gap-5">
      <Card title="Event requests" description="Members ask to hold an event here. It goes on the website only after you approve it. Each request shows whether the person is an approved volunteer." padded>
        <Tabs
          tabs={[{ key: "pending", label: "Waiting", badge: count("pending") }, { key: "approved", label: "Approved", badge: count("approved") }, { key: "other", label: "Past and closed", badge: count("other") }, { key: "cities", label: newCities ? `Cities (${newCities} waiting)` : "Cities", badge: cities?.length ?? null }]}
          active={tab}
          onChange={setTab}
          className="flex-wrap"
        />
        {tab === "cities" && cities && <Cities cities={cities} onChange={load} />}
        {!events && <p className="py-6 text-[13.5px] text-[var(--a-text-muted)]">Loading…</p>}
        {events && tab !== "cities" && !shown.length && <p className="py-6 text-[13.5px] text-[var(--a-text-muted)]">{tab === "pending" ? "No requests are waiting." : "Nothing here yet."}</p>}
        <ul className="divide-y divide-[var(--a-border)]">
          {shown.map((e) => {
            const [day, time] = whenLines(e);
            return (
              <li key={e.id}>
                <button type="button" onClick={() => setOpenId(e.id)} className="flex w-full flex-wrap items-center justify-between gap-3 rounded-lg px-2 py-4 text-left hover:bg-[var(--a-bg-surface-2)]">
                  <span className="min-w-0">
                    <span className="block text-[14.5px] font-semibold text-[var(--a-text-primary)]">{e.title}</span>
                    <span className="mt-0.5 block text-[13px] text-[var(--a-text-muted)]">{day}, {time}</span>
                    <span className="block text-[13px] text-[var(--a-text-muted)]">{placeOf(e)}, hosted by {e.host_name}</span>
                  </span>
                  <span className="flex items-center gap-2">
                    {e.status === "approved" && <span className="text-[13px] text-[var(--a-text-muted)]">{e.registered} registered</span>}
                    <Badge tone={TONE[e.status]} dot>{STATUS[e.status]}</Badge>
                  </span>
                </button>
              </li>
            );
          })}
        </ul>
      </Card>
      <Drawer open={Boolean(open)} onClose={() => setOpenId(null)} title="Event request" width="min(560px, 100vw)">
        {open && <Detail key={`${open.id}-${open.status}`} e={open} cities={(cities ?? []).filter((c) => c.status === "approved")} onChange={load} />}
      </Drawer>
    </div>
  );
}

function Row({ label, children }) {
  if (!children) return null;
  return (
    <div className="grid grid-cols-[110px_minmax(0,1fr)] gap-3 py-1.5 text-[13.5px]">
      <dt className="text-[var(--a-text-muted)]">{label}</dt>
      <dd className="break-words whitespace-pre-line text-[var(--a-text-primary)]">{children}</dd>
    </div>
  );
}
const Out = ({ href }) => <a href={href} target="_blank" rel="noopener noreferrer" className="underline">{href}</a>;

const VOLUNTEER = { approved: "Approved volunteer", waiting: "Volunteer form not approved yet", none: "Member, no volunteer form" };

function Cities({ cities, onChange }) {
  const canEdit = usePermissions().can("volunteers.edit");
  const [editing, setEditing] = useState(null); // null | "new" | city
  const [declining, setDeclining] = useState(null);
  const [note, setNote] = useState("");
  const [busy, setBusy] = useState(false);

  const decide = async (c, status) => {
    setBusy(true);
    try {
      await api.decideVolunteerCity(c.id, status, status === "declined" ? note.trim() || null : null);
      toast.success(status === "approved" ? `${c.name} is open` : `${c.name} is not open`);
      setDeclining(null);
      setNote("");
      await onChange();
    } catch (err) {
      toast.error(err.message);
    } finally {
      setBusy(false);
    }
  };

  if (editing) {
    return (
      <div className="pt-5">
        <CityForm
          city={editing === "new" ? null : editing}
          forAdmin
          saveLabel={editing === "new" ? "Open this city" : "Save changes"}
          onCancel={() => setEditing(null)}
          onSave={async (payload) => {
            await api.saveVolunteerCity(editing.id, { ...payload, note: editing.note ?? null });
            toast.success("Saved");
            setEditing(null);
            await onChange();
          }}
        />
      </div>
    );
  }
  return (
    <div className="pt-4">
      {canEdit && <Button size="sm" onClick={() => setEditing("new")}>Add a city</Button>}
      {!cities.length && <p className="py-5 text-[13.5px] text-[var(--a-text-muted)]">No cities yet.</p>}
      <ul className="mt-2 divide-y divide-[var(--a-border)]">
        {cities.map((c) => (
          <li key={c.id} className="flex flex-col gap-2 py-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <span className="text-[14.5px] font-semibold text-[var(--a-text-primary)]">{c.name}, {c.country}</span>
              <Badge tone={TONE[c.status]} dot>{{ pending: "Waiting for approval", approved: "Open", declined: "Not open" }[c.status]}</Badge>
            </div>
            <p className="text-[13px] whitespace-pre-line text-[var(--a-text-muted)]">
              {[c.about, c.host ? `Asked by ${[c.host.name, c.host.phone, c.host.email, VOLUNTEER[c.host.volunteer ?? "none"]].filter(Boolean).join(", ")}` : "Added by the team", c.note && `Their message: ${c.note}`, c.whatsapp_url && `WhatsApp: ${c.whatsapp_url}`, c.status === "approved" && `Approved events: ${c.events}`].filter(Boolean).join("\n")}
            </p>
            {canEdit && declining === c.id && (
              <Field label="Note to the volunteer">
                <TextArea rows={2} value={note} maxLength={1000} onChange={(x) => setNote(x.target.value)} />
              </Field>
            )}
            <div className="flex flex-wrap gap-2">
              {canEdit && c.status !== "approved" && declining !== c.id && <Button size="sm" icon={Check} disabled={busy} onClick={() => decide(c, "approved")}>Approve</Button>}
              {c.status === "approved" && <Button as="a" href={c.url} target="_blank" rel="noopener noreferrer" variant="secondary" size="sm" icon={ExternalLink}>See the page</Button>}
              {canEdit && declining !== c.id && <Button variant="secondary" size="sm" icon={Pencil} onClick={() => setEditing(c)}>Edit</Button>}
              {canEdit && c.status !== "declined" && declining !== c.id && <Button variant="danger-ghost" size="sm" onClick={() => { setDeclining(c.id); setNote(""); }}>{c.status === "approved" ? "Close page" : "Decline"}</Button>}
              {declining === c.id && <Button variant="danger" size="sm" disabled={busy} onClick={() => decide(c, "declined")}>{c.status === "approved" ? "Close this page" : "Decline this city"}</Button>}
              {declining === c.id && <Button variant="secondary" size="sm" onClick={() => setDeclining(null)}>Back</Button>}
            </div>
          </li>
        ))}
      </ul>
    </div>
  );
}

function Detail({ e, cities, onChange }) {
  const canEdit = usePermissions().can("volunteers.edit");
  const [note, setNote] = useState("");
  const [busy, setBusy] = useState(false);
  const [editing, setEditing] = useState(false);
  const [cancelling, setCancelling] = useState(false);
  const [people, setPeople] = useState([]);

  useEffect(() => {
    if (e.registered) api.volunteerEventPeople(e.id).then(setPeople).catch(() => {});
  }, [e.id, e.registered]);

  const act = async (fn, done) => {
    setBusy(true);
    try {
      await fn();
      toast.success(done);
      await onChange();
    } catch (err) {
      toast.error(err.errors ? Object.values(err.errors).flat()[0] : err.message);
    } finally {
      setBusy(false);
    }
  };
  const decide = (status, done) => act(() => api.decideVolunteerEvent(e.id, status, note.trim() || null), done);

  if (editing) {
    return (
      <EventForm
        event={e}
        cities={cities}
        forAdmin
        saveLabel="Save changes"
        onCancel={() => setEditing(false)}
        onSave={async (payload) => {
          await api.updateVolunteerEvent(e.id, payload);
          toast.success("Saved");
          setEditing(false);
          await onChange();
        }}
      />
    );
  }

  const [day, time] = whenLines(e);
  const undecided = ["pending", "changes", "declined"].includes(e.status);
  const live = e.status === "approved" && !e.is_over;
  return (
    <div className="flex flex-col gap-5">
      <div>
        <Badge tone={TONE[e.status]} dot>{STATUS[e.status]}</Badge>
        <h3 className="mt-2 text-[18px] font-semibold text-[var(--a-text-primary)]">{e.title}</h3>
      </div>
      <dl>
        <Row label="Type">{labelOf(TYPES, e.type)}</Row>
        <Row label="When">{[day, time, weekly(e)].filter(Boolean).join("\n")}</Row>
        <Row label="Where">{[placeOf(e), e.address].filter(Boolean).join("\n")}</Row>
        <Row label="Map">{e.map_url && <Out href={e.map_url} />}</Row>
        <Row label="Online link">{e.join_url && <Out href={e.join_url} />}</Row>
        <Row label="About">{e.description}</Row>
        <Row label="Language">{e.language}</Row>
        <Row label="Bring">{e.bring}</Row>
        <Row label="Places">{e.capacity ? `${e.capacity} (${e.registered} taken)` : `No limit (${e.registered} registered)`}</Row>
        <Row label="WhatsApp">{e.whatsapp_url && <Out href={e.whatsapp_url} />}</Row>
        <Row label="Hosted by">{[e.host_name, e.contact_phone].filter(Boolean).join("\n")}</Row>
        <Row label="Added by">{e.host && [e.host.name, VOLUNTEER[e.host.volunteer ?? "none"], e.host.member_code, e.host.phone, e.host.email].filter(Boolean).join("\n")}</Row>
        <Row label="Their message">{e.note}</Row>
        <Row label="Your note">{e.admin_note}</Row>
      </dl>

      {canEdit && undecided && (
        <div className="flex flex-col gap-3 rounded-xl border border-[var(--a-border)] p-4">
          <Field label="Note to the volunteer" hint="Needed when you ask for changes. It goes in their email.">
            <TextArea rows={3} value={note} maxLength={1000} onChange={(x) => setNote(x.target.value)} />
          </Field>
          <div className="flex flex-wrap gap-2">
            <Button icon={Check} disabled={busy} onClick={() => decide("approved", "Approved. It is on the website now.")}>Approve</Button>
            {e.status !== "changes" && <Button variant="secondary" disabled={busy || !note.trim()} onClick={() => decide("changes", "Sent back to the volunteer")}>Ask for changes</Button>}
            {e.status !== "declined" && <Button variant="danger-ghost" icon={X} disabled={busy} onClick={() => decide("declined", "Declined")}>Decline</Button>}
          </div>
        </div>
      )}

      <div className="flex flex-wrap gap-2">
        {live && <Button as="a" href={e.url} target="_blank" rel="noopener noreferrer" variant="secondary" size="sm" icon={ExternalLink}>See the page</Button>}
        {canEdit && e.status !== "cancelled" && <Button variant="secondary" size="sm" icon={Pencil} onClick={() => setEditing(true)}>Edit details</Button>}
        {canEdit && live && !cancelling && <Button variant="danger-ghost" size="sm" onClick={() => setCancelling(true)}>Cancel event</Button>}
      </div>
      {live && canEdit && <p className="-mt-2 text-[12.5px] text-[var(--a-text-muted)]">If you change the time or place, everyone who registered gets an email.</p>}
      {cancelling && (
        <div className="flex flex-col gap-3 rounded-xl border border-[var(--a-border)] p-4">
          <Field label="Why is it cancelled?" hint="The volunteer sees this. Everyone who registered gets a cancellation email.">
            <TextArea rows={2} value={note} maxLength={1000} onChange={(x) => setNote(x.target.value)} />
          </Field>
          <div className="flex gap-2">
            <Button variant="danger" disabled={busy} onClick={() => act(() => api.cancelVolunteerEvent(e.id, note.trim() || null), "Event cancelled")}>Cancel this event</Button>
            <Button variant="secondary" onClick={() => setCancelling(false)}>Keep it</Button>
          </div>
        </div>
      )}

      {people.length > 0 && (
        <div>
          <h4 className="mb-1 text-[13.5px] font-semibold text-[var(--a-text-primary)]">Registered</h4>
          <ul className="divide-y divide-[var(--a-border)]">
            {people.map((p) => (
              <li key={p.id} className="py-2 text-[13.5px] text-[var(--a-text-primary)]">
                {p.name}{p.people > 1 ? ` (${p.people} people)` : ""}
                <span className="block text-[12.5px] break-words text-[var(--a-text-muted)]">{[p.phone, p.email, p.city].filter(Boolean).join(", ")}</span>
              </li>
            ))}
          </ul>
        </div>
      )}
    </div>
  );
}
