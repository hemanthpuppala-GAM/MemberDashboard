import { useCallback, useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { Copy, Trash2 } from "lucide-react";
import toast from "react-hot-toast";
import Button from "../../ui/Button";
import Card from "../../ui/Card";
import Drawer from "../../ui/Drawer";
import Field, { Select, TextInput } from "../../ui/Field";
import { api } from "../../../lib/api";
import { usePermissions } from "../../usePermissions";
import { blankDay, tree } from "../../../detox/art";
import "./detoxJourneys.css";

const LENGTH = 41;
const LANG = { en: "English", te: "Telugu", kn: "Kannada" };
const ALL_DAYS = Array.from({ length: LENGTH }, (_, i) => i + 1);
const ticked = (j) => j.marks.filter(Boolean).length;
const plain = (iso) => new Date(`${iso}T12:00:00`).toLocaleDateString("en-GB", { day: "numeric", month: "short", year: "numeric" });
const digits = (phone) => String(phone ?? "").replace(/\D/g, "");

const FILTERS = [
  ["all", "Started", () => true],
  ["today", "Ticked today", (j) => j.state === "active" && j.marks.at(-1) > 0],
  ["quiet", "Quiet", (j) => j.quiet >= 3],
  ["help", "Need a call", (j) => j.needs_call],
  ["done", "Finished", (j) => j.state === "done"],
];

const where = (j) => (j.state === "waiting" ? `Starts ${plain(j.starts_on)}` : j.state === "done" ? "Finished" : j.state === "paused" ? `Paused on day ${j.day}` : `Day ${j.day}`);

/** Admin → Detox journeys. Feelings, private notes, photos, letters and the enema tick are never sent here. */
export default function DetoxJourneysPage() {
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  const [filter, setFilter] = useState("all");
  const [group, setGroup] = useState("");
  const [name, setName] = useState("");
  const [open, setOpen] = useState(null);
  const { can } = usePermissions();
  const canEdit = can("detox.edit");

  const load = useCallback(() => api.detoxJourneys().then((d) => { setData(d); setError(""); }).catch((e) => setError(e.message)), []);
  useEffect(() => {
    load();
  }, [load]);

  if (!data) return <Card>{error || "Loading…"}</Card>;
  const all = data.journeys;
  const active = all.filter((j) => j.state === "active").length;
  const notes = { all: `in ${data.groups.length} group${data.groups.length === 1 ? "" : "s"} or alone`, today: `of ${active} on the journey now`, quiet: "no ticks for 3 days or more", help: "said they feel unwell", done: "reached day 41" };
  const test = FILTERS.find(([k]) => k === filter)[2];
  const shown = all.filter((j) => test(j) && (!group || (group === "-" ? !j.group : j.group === group)) && (!name || (j.name ?? "").toLowerCase().includes(name.trim().toLowerCase())));
  const care = [...all.filter((j) => j.needs_call), ...all.filter((j) => j.quiet >= 3 && !j.needs_call)];

  const copy = () => {
    const safe = (v) => `"${String(v ?? "").replace(/^(?=[=+\-@])/, "'").replaceAll('"', '""')}"`;
    const lines = [["Name", "Group", "Where", "Days ticked", "Quiet days"], ...shown.map((j) => [j.name, j.group ?? "Alone", where(j), ticked(j), j.quiet])];
    navigator.clipboard.writeText(lines.map((l) => l.map(safe).join(",")).join("\n")).then(() => toast.success("Copied. Paste it into a sheet."), () => toast.error("This browser did not allow copying."));
  };
  const contacted = (j) => api.detoxContacted(j.id).then(() => { toast.success("Marked as contacted"); load(); }).catch((e) => toast.error(e.message));

  return (
    <div className="dxa flex flex-col gap-5">
      <div className="dxa-tiles">
        {FILTERS.map(([key, label, fn]) => (
          <button key={key} type="button" aria-pressed={filter === key} onClick={() => setFilter(filter === key ? "all" : key)}>
            <b>{label}</b>
            <strong>{all.filter(fn).length}</strong>
            <span>{notes[key]}</span>
          </button>
        ))}
      </div>

      <Card title="Everyone’s 41 days" description="One row for each member. Tap a name to see the tree." actions={<Button variant="secondary" size="sm" icon={Copy} onClick={copy}>Copy as a list</Button>}>
        <div className="mb-4 grid gap-3 sm:grid-cols-2">
          <Select aria-label="Group" value={group} onChange={(e) => setGroup(e.target.value)}>
            <option value="">All groups</option>
            {data.groups.map((g) => <option key={g.id}>{g.name}</option>)}
            <option value="-">On their own</option>
          </Select>
          <TextInput aria-label="Find a name" placeholder="Find a name" value={name} onChange={(e) => setName(e.target.value)} />
        </div>
        {shown.length ? <Grid list={shown} onOpen={setOpen} /> : <p className="dxa-muted">{all.length ? "No one matches. Clear a filter above." : "No one has started yet."}</p>}
      </Card>

      <div className="grid gap-5 lg:grid-cols-2">
        <Card title="Needs attention">
          {!care.length && <p className="dxa-muted">No one needs a call right now.</p>}
          {care.map((j) => (
            <div key={j.id} className="dxa-row">
              <div>
                <button type="button" className="dxa-name" onClick={() => setOpen(j)}>{j.name}</button>
                <p className={j.needs_call ? "dxa-bad" : "dxa-muted"}>{j.needs_call ? `Felt unwell on day ${j.unwell_day}.${canEdit ? " Call first." : ""}` : `Quiet for ${j.quiet} days.`}</p>
              </div>
              {canEdit && <Reach j={j} />}
              {j.needs_call && canEdit && <Button variant="secondary" size="sm" onClick={() => contacted(j)}>I have spoken to them</Button>}
            </div>
          ))}
        </Card>
        <div className="flex flex-col gap-5">
          <Groups groups={data.groups} canEdit={canEdit} onChange={load} />
          {canEdit && <Whatsapp link={data.whatsapp_link} onChange={load} />}
        </div>
      </div>

      <Person key={open?.id} j={open} canEdit={canEdit} canProfile={can("members.view")} onClose={() => setOpen(null)} />
    </div>
  );
}

function Reach({ j }) {
  if (!digits(j.phone)) return <span className="dxa-muted">No phone number</span>;
  return (
    <div className="flex gap-2">
      <Button as="a" href={`tel:${j.phone}`} variant="secondary" size="sm">Call</Button>
      <Button as="a" href={`https://wa.me/${digits(j.phone)}`} target="_blank" rel="noopener noreferrer" variant="secondary" size="sm">WhatsApp</Button>
    </div>
  );
}

function Grid({ list, onOpen }) {
  const perDay = ALL_DAYS.map((d) => {
    const on = list.filter((j) => j.marks.length >= d);
    return on.length ? [on.filter((j) => j.marks[d - 1] > 0).length, on.length] : null;
  });
  return (
    <>
      <div className="dxa-grid" tabIndex={0} role="region" aria-label="Everyone’s 41 days">
        <table>
          <thead>
            <tr className="dxa-bars">
              <th scope="row">Ticked that day</th>
              {perDay.map((p, i) => <td key={i} title={p ? `Day ${i + 1}: ${p[0]} of ${p[1]} ticked` : undefined}>{p && <i style={{ height: `${(p[0] / p[1]) * 60}px` }} />}</td>)}
              <td className="dxa-sum" />
            </tr>
            <tr>
              <th scope="row">Day</th>
              {ALL_DAYS.map((d) => <td key={d}>{d === 1 || d % 5 === 0 ? d : ""}</td>)}
              <td className="dxa-sum">Days ticked</td>
            </tr>
          </thead>
          <tbody>
            {list.map((j) => (
              <tr key={j.id}>
                <th scope="row"><button type="button" onClick={() => onOpen(j)}>{j.name}</button></th>
                {ALL_DAYS.map((d) => {
                  if (d > j.marks.length) return <td key={d} />;
                  const v = j.marks[d - 1];
                  const bad = j.unwell_day === d;
                  return <td key={d} className={`dxa-c${Math.min(3, Math.ceil(v / 2))} ${bad ? "dxa-un" : ""}`} title={`${j.name}, day ${d}: ${v ? `${v} of 5` : "no ticks"}${bad ? ". Felt unwell" : ""}`}>{bad ? "!" : ""}</td>;
                })}
                <td className="dxa-sum">{j.state === "waiting" ? where(j) : `${ticked(j)} of ${j.day}`}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <p className="dxa-key">
        <span><i className="dxa-c0" />No ticks</span>
        <span><i className="dxa-c1" />1–2 of 5</span>
        <span><i className="dxa-c2" />3–4 of 5</span>
        <span><i className="dxa-c3" />All 5</span>
        <span><i className="dxa-un">!</i>Felt unwell</span>
      </p>
    </>
  );
}

function Groups({ groups, canEdit, onChange }) {
  const [name, setName] = useState("");
  const [date, setDate] = useState("");
  const [busy, setBusy] = useState(false);
  const run = (call, done) => {
    setBusy(true);
    return call.then(() => { toast.success(done); onChange(); return true; }).catch((e) => { toast.error(e.message); return false; }).finally(() => setBusy(false));
  };
  const add = async (e) => {
    e.preventDefault();
    if (await run(api.addDetoxGroup({ name: name.trim(), starts_on: date }), "Group created")) {
      setName("");
      setDate("");
    }
  };
  return (
    <Card title="Groups" description="People who begin on the same day. Members can choose a group that has not started yet.">
      {groups.map((g) => (
        <div key={g.id} className="dxa-row">
          <div>
            <b>{g.name}</b>
            <p className="dxa-muted">Starts {plain(g.starts_on)}</p>
          </div>
          <span>{g.members} member{g.members === 1 ? "" : "s"}</span>
          {canEdit && g.members === 0 && <Button variant="danger-ghost" size="sm" icon={Trash2} disabled={busy} onClick={() => run(api.deleteDetoxGroup(g.id), "Group removed")}>Remove</Button>}
        </div>
      ))}
      {canEdit && (
        <form onSubmit={add} className="mt-4 grid items-end gap-3 sm:grid-cols-[1fr_1fr_auto]">
          <Field label="New group name" htmlFor="dxa-gn"><TextInput id="dxa-gn" required maxLength={80} value={name} onChange={(e) => setName(e.target.value)} /></Field>
          <Field label="Starts on" htmlFor="dxa-gd"><TextInput id="dxa-gd" type="date" required value={date} onChange={(e) => setDate(e.target.value)} /></Field>
          <Button type="submit" disabled={busy}>Create</Button>
        </form>
      )}
    </Card>
  );
}

function Whatsapp({ link, onChange }) {
  const [value, setValue] = useState(link ?? "");
  const [error, setError] = useState("");
  const save = (e) => {
    e.preventDefault();
    api.saveDetoxWhatsapp(value.trim()).then((r) => { setValue(r.whatsapp_link ?? ""); setError(""); toast.success("Saved"); onChange(); }).catch((er) => setError(er.errors?.whatsapp_link?.[0] ?? er.message));
  };
  return (
    <Card title="Detox WhatsApp group" description="Only members who passed the health check and started see this link.">
      <form onSubmit={save} className="flex flex-col gap-3">
        <Field label="Invite link" htmlFor="dxa-wa" error={error} hint="Starts with https://chat.whatsapp.com/. Leave it empty to hide the button.">
          <TextInput id="dxa-wa" value={value} onChange={(e) => setValue(e.target.value)} />
        </Field>
        <div><Button type="submit">Save link</Button></div>
      </form>
    </Card>
  );
}

function Person({ j, canEdit, canProfile, onClose }) {
  const [full, setFull] = useState(null);
  const [error, setError] = useState("");
  const id = j?.id;
  useEffect(() => {
    if (id) api.detoxJourney(id).then(setFull).catch((e) => setError(e.message));
  }, [id]);

  const sat = new Set(full?.sat);
  const days = Object.fromEntries((full?.leaves ?? []).map((r) => [r.day, r]));
  const rec = (d) => {
    const r = days[d] ?? blankDay(d);
    return sat.has(d) && !r.rules[0] ? { ...r, rules: [1, ...r.rules.slice(1)], auto: true } : r;
  };
  return (
    <Drawer open={Boolean(j)} onClose={onClose} title={j?.name ?? ""} width="min(440px, 100vw)">
      {j && (
        <div className="dxa flex flex-col gap-4">
          <p>{[j.group ?? "On their own", where(j), LANG[j.lang]].join(" · ")}</p>
          {error && <p className="dxa-bad">{error}</p>}
          {full && full.day > 0 && <div className="dxa-tree" dangerouslySetInnerHTML={{ __html: tree(rec, full.day, { flat: true, label: `${j.name}’s tree` }) }} />}
          {j.day > 0 && <p>Ticked {ticked(j)} of {j.day} days{j.quiet >= 3 ? `, quiet for ${j.quiet} days` : ""}.</p>}
          {j.doctor_advised && <p>Needed a doctor’s advice before starting.</p>}
          {j.unwell_day && <p className="dxa-bad">Felt unwell on day {j.unwell_day}.</p>}
          {full && canEdit && (
            <div>
              <b>Notes shared with the team</b>
              {!full.notes.length && <p className="dxa-muted">None yet.</p>}
              {full.notes.map((n, i) => <p key={i} className="dxa-note"><b>Day {n.day}</b> {n.body}</p>)}
            </div>
          )}
          <p className="dxa-muted">Other notes, photos, daily feelings, the letter and the enema tick are private. The team cannot open them.</p>
          <div className="flex flex-wrap items-center gap-2">
            {canEdit && <Reach j={j} />}
            {canProfile && <Button as={Link} to={`/admin/members/${j.member_id}`} variant="ghost" size="sm">Member profile</Button>}
          </div>
        </div>
      )}
    </Drawer>
  );
}
