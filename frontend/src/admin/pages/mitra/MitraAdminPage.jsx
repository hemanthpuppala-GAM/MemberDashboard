import { useCallback, useEffect, useMemo, useState } from "react";
import { BarChart3, CheckCircle2, Eye, EyeOff, Film, FlaskConical, HelpCircle, IndianRupee, MessageSquareText, Share2, Sparkles, ThumbsUp } from "lucide-react";
import { ResponsiveContainer, BarChart, Bar, XAxis, YAxis, Tooltip, CartesianGrid } from "recharts";
import toast from "react-hot-toast";
import Card from "../../ui/Card";
import StatCard from "../../ui/StatCard";
import Tabs from "../../ui/Tabs";
import Drawer from "../../ui/Drawer";
import Button from "../../ui/Button";
import Badge from "../../ui/Badge";
import Toggle from "../../ui/Toggle";
import { api } from "../../../lib/api";
import { usePermissions } from "../../usePermissions";
import WordOfMouthTab from "./WordOfMouthTab";
import AskQrCard from "./AskQrCard";

const TABS = [
  { key: "overview", label: "Overview", icon: BarChart3 },
  { key: "answers", label: "Answers", icon: MessageSquareText },
  { key: "talks", label: "Talks", icon: Film },
  { key: "sharing", label: "Word of mouth", icon: Share2 },
];
/** The nightly topic check (php artisan mitra:topics): Guruji's subjects asked every night, failures listed. */
function TopicCheck({ check }) {
  if (!check) {
    return (
      <Card title="Nightly topic check" description="Every night at 2:13 am Mitra is asked about 120 of Guruji's subjects (pyramid, karma, RAS, kundalini…). The first results appear after tonight's run." />
    );
  }
  const ok = check.failures.length === 0;
  return (
    <Card
      title={`Nightly topic check · ${check.answered} of ${check.total} answered`}
      description={`Last run ${new Date(check.ran_at).toLocaleString()}. Guruji's subjects are asked every night at 2:13 am; a topic that stops getting an answer shows up here. Topics: database/mitra/topics.txt.`}
    >
      {ok ? (
        <p className="text-[13.5px] text-[var(--a-text-muted)]">✅ Every topic was answered from the talks.</p>
      ) : (
        <ul className="flex flex-col gap-1 text-[13.5px]">
          {check.failures.map((f) => (
            <li key={f.topic}>
              <span className="font-medium">{f.topic}</span> <span className="text-[var(--a-text-muted)]">· {REASON[f.reason] || f.reason}</span>
            </li>
          ))}
        </ul>
      )}
    </Card>
  );
}

const inr = (n) => `₹${Number(n || 0).toLocaleString("en-IN")}`;
const LANG = { en: "English", te: "Telugu", ta: "Tamil", kn: "Kannada", hi: "Hindi" };
const REASON = { answered: "Answered", not_in_talks: "Not in the talks", offtopic: "Off topic", crisis: "Crisis", unclear: "Unclear", cap: "Daily cap" };
const STATUS_TONE = { new: "neutral", checked: "info", approved: "success", hidden: "danger" };
const REPORT = { wrong: "❌ Wrong answer", missed_point: "🎯 Missed Sir's point", clip_time: "⏱️ Clip starts in the wrong place", other: "✏️ Something else" };
const CHECK = { good: "Passed the checker", improved: "Improved by the checker (answered again with more passages)", partial: "Flagged by the checker: misses Sir's main point", wrong: "Hidden by the checker: not supported by the passages" };
const input = "w-full rounded-lg border border-[var(--a-border)] bg-[var(--a-bg-surface)] px-3 py-2 text-[13.5px] text-[var(--a-text-primary)]";
const fmtTime = (s) => `${Math.floor(s / 60)}:${String(s % 60).padStart(2, "0")}`;

/** Admin → Dhyana Mitra: what people ask, which answers to approve or hide, which talks are searched. */
export default function MitraAdminPage() {
  const [tab, setTab] = useState("overview");
  const [stats, setStats] = useState(null);
  const [open, setOpen] = useState(null);
  const loadStats = useCallback(() => api.mitraStats().then(setStats).catch((e) => toast.error(e.message)), []);
  useEffect(() => {
    loadStats();
  }, [loadStats]);

  return (
    <div className="flex flex-col gap-6">
      <div>
        <h1 className="text-[22px] font-bold tracking-tight text-[var(--a-text-primary)]">Dhyana Mitra</h1>
        <p className="mt-1 text-[13.5px] text-[var(--a-text-muted)]">
          Answers from Sir's talks, in the asker's language. Public page:{" "}
          <a href={`${import.meta.env.BASE_URL}mitra`} target="_blank" rel="noreferrer" className="text-[var(--a-accent)]">
            /mitra
          </a>
          {stats && (
            <>
              {" "}· {stats.enabled ? `model ${stats.model}` : "switched off (no API key)"} · voice {stats.speech ? "on" : "off"} · today {stats.cap.used_today}/{stats.cap.limit} model answers
            </>
          )}
        </p>
      </div>
      <Tabs tabs={TABS} active={tab} onChange={setTab} />
      {tab === "overview" && <Overview stats={stats} onOpen={setOpen} />}
      {tab === "answers" && <Answers onOpen={setOpen} />}
      {tab === "talks" && <Talks />}
      {tab === "sharing" && <WordOfMouthTab />}
      <AnswerDrawer row={open} onClose={() => setOpen(null)} onSaved={loadStats} />
    </div>
  );
}

function MeaningSearch({ status, passages }) {
  if (!status) return null;
  const pct = passages ? Math.min(100, Math.round((status.passages / passages) * 100)) : 0;
  const text = !status.key
    ? "Off. Add a Gemini API key in Settings → Advanced, and Mitra will find Sir's passages by meaning, across languages, not only by matching words."
    : status.ready
      ? `On. ${status.passages} of ${passages} passages indexed${status.built_at ? `, last built ${new Date(status.built_at).toLocaleString()}` : ""}. New talks are indexed within a few minutes of being added.`
      : "Key saved. Indexing the talks now; this takes a few minutes, and word search answers meanwhile.";
  return (
    <div className="rounded-xl border border-[var(--a-border)] bg-[var(--a-bg-surface)] px-4 py-3 text-[13.5px]">
      <span className="font-semibold text-[var(--a-text)]">Meaning search: </span>
      <span className="text-[var(--a-text-muted)]">{text}</span>
      {status.key && status.ready && pct < 100 && <span className="text-[var(--a-text-muted)]"> ({pct}%)</span>}
    </div>
  );
}

// The spend card can be hidden (e.g. while sharing the screen); each browser remembers its choice.
const SPEND_KEY = "gaw_mitra_hide_spend";
const readHidden = () => {
  try {
    return localStorage.getItem(SPEND_KEY) === "1";
  } catch {
    return false;
  }
};

function Overview({ stats, onOpen }) {
  const [hideSpend, setHideSpend] = useState(readHidden);
  const toggleSpend = () => {
    const next = !hideSpend;
    setHideSpend(next);
    try {
      localStorage.setItem(SPEND_KEY, next ? "1" : "0");
    } catch {
      /* private window: it just won't be remembered */
    }
  };
  if (!stats) return <p className="text-[13.5px] text-[var(--a-text-muted)]">Loading…</p>;
  const t = stats.totals;
  const rate = t.distinct ? Math.round((t.answered / t.distinct) * 100) : 0;
  return (
    <div className="flex flex-col gap-6">
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard icon={MessageSquareText} label={`Questions asked · ${t.distinct} distinct${t.reused ? ` · ${t.reused} reused by meaning` : ""}`} value={t.questions} spark={stats.days.map((d) => d.asked)} />
        <StatCard icon={Sparkles} label={`Answered from the talks · ${rate}%`} value={t.answered} spark={stats.days.map((d) => d.answered)} />
        <StatCard icon={CheckCircle2} label={`Approved by the team · ${t.checked} checked automatically (${t.improved} improved) · ${t.flagged} flagged · ${t.hidden_by_checker} hidden`} value={t.approved} />
        <StatCard icon={HelpCircle} label={`Gaps (not in the talks yet) · ${t.reported ?? 0} reported 👎 to look at`} value={t.gaps} />
        <StatCard icon={Share2} label={`Pass-it-on links · opened ${t.share_opens} times · longest chain ${t.longest_chain}`} value={t.shares} />
        <StatCard icon={ThumbsUp} label={`Helpful 👍 · ${t.down} not helpful`} value={t.up} />
        <StatCard icon={Film} label={`Talks searched · ${stats.library.passages} passages, ${stats.library.qa_rows} Q&A rows`} value={`${stats.library.included}/${stats.library.videos}`} />
        <StatCard
          icon={IndianRupee}
          label={hideSpend ? "Spent on AI answers · hidden" : stats.spend ? `Spent on AI answers · today ${inr(stats.spend.today.inr)} · this month ${inr(stats.spend.month.inr)} · estimate at list prices ($1 = ₹${stats.spend.usd_inr}); exact figures in the Anthropic Console` : `Model tokens: ${Math.round((t.tokens_in + t.tokens_out) / 1000)}k`}
          value={hideSpend ? "₹ •••••" : stats.spend ? inr(stats.spend.total.inr) : "—"}
          action={
            <button
              type="button"
              onClick={toggleSpend}
              title={hideSpend ? "Show the amount" : "Hide the amount (remembered on this browser)"}
              aria-label={hideSpend ? "Show the amount spent" : "Hide the amount spent"}
              className="inline-flex h-8 w-8 items-center justify-center rounded-lg text-[var(--a-text-muted)] hover:bg-[var(--a-accent-muted)] hover:text-[var(--a-accent)]"
            >
              {hideSpend ? <Eye size={16} /> : <EyeOff size={16} />}
            </button>
          }
        />
      </div>
      <TopicCheck check={stats.topic_check} />
      <MeaningSearch status={stats.library.meaning_search} passages={stats.library.passages} />
      <AskQrCard opens={stats.library.qr_opens} />
      <ModelTest />
      <Card title="Last 14 days" description="Questions asked each day, and how many were answered from the talks.">
        <div className="h-56">
          <ResponsiveContainer width="100%" height="100%">
            <BarChart data={stats.days.map((d) => ({ ...d, day: d.day.slice(5) }))}>
              <CartesianGrid strokeDasharray="3 3" stroke="var(--a-border)" />
              <XAxis dataKey="day" tick={{ fontSize: 11 }} />
              <YAxis allowDecimals={false} tick={{ fontSize: 11 }} />
              <Tooltip />
              <Bar dataKey="asked" name="Asked" fill="var(--a-border-strong, #c9a24a)" radius={[4, 4, 0, 0]} />
              <Bar dataKey="answered" name="Answered" fill="var(--a-accent)" radius={[4, 4, 0, 0]} />
            </BarChart>
          </ResponsiveContainer>
        </div>
        <div className="mt-3 flex flex-wrap gap-2 text-[12.5px] text-[var(--a-text-muted)]">
          {Object.entries(stats.by_lang || {}).map(([l, n]) => (
            <span key={l} className="rounded-full bg-[var(--a-bg-surface-2)] px-2.5 py-1">
              {LANG[l] || l}: {n}
            </span>
          ))}
          {Object.entries(stats.by_category || {}).map(([c, n]) => (
            <span key={c} className="rounded-full bg-[var(--a-bg-surface-2)] px-2.5 py-1 capitalize">
              {c}: {n}
            </span>
          ))}
        </div>
      </Card>
      <div className="grid gap-4 lg:grid-cols-2">
        <Card title="Most asked" description="Approve these first: approved answers show as 'Reviewed by the Golden Age team' and become the 'Try one' chips.">
          <RowList rows={stats.top} onOpen={onOpen} empty="No answers yet." />
        </Card>
        <Card title="Recent gaps" description="Questions the talks did not answer. Each is also a desk ticket if the person sent it to the team.">
          <RowList rows={stats.gaps_recent} onOpen={onOpen} empty="No gaps yet." />
        </Card>
      </div>
    </div>
  );
}

/** One short call to the model, with the real error text when it fails (the public page only says "busy"). */
function ModelTest() {
  const [state, setState] = useState(null); // null | running | result object
  const run = async () => {
    setState("running");
    try {
      setState(await api.mitraTest());
    } catch (e) {
      setState({ ok: false, error: e.message });
    }
  };
  return (
    <Card
      title="Test the model"
      description="Sends one Telugu question through the understanding step and shows what came back, or the exact error."
      actions={
        <Button variant="secondary" onClick={run} disabled={state === "running"}>
          <FlaskConical size={15} /> {state === "running" ? "Testing…" : "Run a test"}
        </Button>
      }
    >
      {state && state !== "running" && (
        <div className={`rounded-lg px-3 py-2 text-[13px] ${state.ok ? "bg-[var(--a-success-muted)] text-[var(--a-success)]" : "bg-[var(--a-danger-muted)] text-[var(--a-danger)]"}`}>
          {state.ok ? (
            <>
              OK in {state.ms} ms on {state.model}: {state.lang} ({state.script}) · {state.intent} · "{state.question_en}" · keywords: {(state.keywords || []).join(", ")} · tokens {state.tokens?.in}/{state.tokens?.out}
            </>
          ) : (
            <>
              Failed: {state.error}
              {/workspace/i.test(state.error || "") && (
                <>
                  {" "}
                  — enter the Anthropic workspace ID under{" "}
                  <a href={`${import.meta.env.BASE_URL}admin/settings`} className="underline">
                    Settings → Advanced
                  </a>
                  .
                </>
              )}
            </>
          )}
        </div>
      )}
      {!state && <p className="text-[13px] text-[var(--a-text-muted)]">Nothing run yet.</p>}
    </Card>
  );
}

function RowList({ rows, onOpen, empty }) {
  if (!rows?.length) return <p className="text-[13px] text-[var(--a-text-muted)]">{empty}</p>;
  return (
    <ul className="divide-y divide-[var(--a-border)]">
      {rows.map((r) => (
        <li key={r.id}>
          <button type="button" onClick={() => onOpen(r)} className="flex w-full items-start justify-between gap-3 py-2.5 text-left hover:bg-[var(--a-bg-surface-2)]">
            <span className="min-w-0">
              <span className="block truncate text-[13.5px] text-[var(--a-text-primary)]">{r.question_native || r.question}</span>
              {r.question_en && r.question_en !== r.question && <span className="block truncate text-[12px] text-[var(--a-text-muted)]">{r.question_en}</span>}
            </span>
            <span className="flex shrink-0 items-center gap-2 text-[12px] text-[var(--a-text-muted)]">
              {LANG[r.lang] || r.lang} · ×{r.asks}
              <Badge tone={STATUS_TONE[r.status]}>{r.status}</Badge>
            </span>
          </button>
        </li>
      ))}
    </ul>
  );
}

function Answers({ onOpen }) {
  const [filters, setFilters] = useState({ status: "", found: "", lang: "", check: "", q: "" });
  const [page, setPage] = useState(1);
  const [data, setData] = useState(null);
  const params = useMemo(() => ({ ...Object.fromEntries(Object.entries(filters).filter(([, v]) => v)), page }), [filters, page]);
  useEffect(() => {
    api.mitraAnswers(params).then(setData).catch((e) => toast.error(e.message));
  }, [params]);
  const set = (k) => (e) => {
    setFilters((f) => ({ ...f, [k]: e.target.value }));
    setPage(1);
  };
  return (
    <Card padded={false}>
      <div className="flex flex-wrap items-center gap-2 border-b border-[var(--a-border)] p-4">
        <input className={`${input} max-w-xs`} placeholder="Search questions…" value={filters.q} onChange={set("q")} />
        <select className={`${input} w-auto`} value={filters.found} onChange={set("found")}>
          <option value="">Answered + gaps</option>
          <option value="1">Answered</option>
          <option value="0">Gaps</option>
        </select>
        <select className={`${input} w-auto`} value={filters.status} onChange={set("status")}>
          <option value="">Any status</option>
          <option value="new">New</option>
          <option value="checked">Checked automatically</option>
          <option value="approved">Approved by the team</option>
          <option value="hidden">Hidden</option>
        </select>
        <select className={`${input} w-auto`} value={filters.check} onChange={set("check")}>
          <option value="">Any check result</option>
          <option value="reported">Reported by people (👎)</option>
          <option value="flagged">Flagged for the team</option>
          <option value="hidden">Hidden by the checker</option>
        </select>
        <select className={`${input} w-auto`} value={filters.lang} onChange={set("lang")}>
          <option value="">Any language</option>
          {Object.entries(LANG).map(([k, v]) => (
            <option key={k} value={k}>
              {v}
            </option>
          ))}
        </select>
        <span className="ml-auto text-[12.5px] text-[var(--a-text-muted)]">{data ? `${data.total} answers` : "…"}</span>
      </div>
      {!data ? (
        <p className="p-4 text-[13.5px] text-[var(--a-text-muted)]">Loading…</p>
      ) : data.data.length === 0 ? (
        <p className="p-4 text-[13.5px] text-[var(--a-text-muted)]">Nothing matches.</p>
      ) : (
        <table className="w-full text-[13px]">
          <thead className="text-left text-[11.5px] uppercase tracking-wide text-[var(--a-text-muted)]">
            <tr>
              <th className="px-4 py-2">Question</th>
              <th className="px-2 py-2">Language</th>
              <th className="px-2 py-2">Result</th>
              <th className="px-2 py-2">Asked</th>
              <th className="px-2 py-2">👍 / 👎</th>
              <th className="px-2 py-2">Status</th>
              <th className="px-2 py-2">When</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-[var(--a-border)]">
            {data.data.map((r) => (
              <tr key={r.id} className="cursor-pointer hover:bg-[var(--a-bg-surface-2)]" onClick={() => onOpen(r)}>
                <td className="max-w-[360px] px-4 py-2.5">
                  <div className="truncate text-[var(--a-text-primary)]">{r.question_native || r.question}</div>
                  {r.question_en && r.question_en !== r.question && <div className="truncate text-[12px] text-[var(--a-text-muted)]">{r.question_en}</div>}
                </td>
                <td className="px-2 py-2.5 text-[var(--a-text-muted)]">
                  {LANG[r.lang] || r.lang}
                  {r.script === "latin" ? " (ABC)" : ""}
                </td>
                <td className="px-2 py-2.5">
                  {r.found ? <Badge tone="success">{r.category}</Badge> : <Badge tone={r.reason === "crisis" ? "danger" : "warning"}>{REASON[r.reason] || r.reason}</Badge>}
                  {r.ticket && <span className="ml-1 text-[11.5px] text-[var(--a-text-muted)]">{r.ticket}</span>}
                </td>
                <td className="px-2 py-2.5 text-[var(--a-text-muted)]">×{r.asks}</td>
                <td className="px-2 py-2.5 text-[var(--a-text-muted)]">
                  {r.up} / {r.down}
                </td>
                <td className="px-2 py-2.5">
                  <Badge tone={STATUS_TONE[r.status]}>{r.status}</Badge>
                </td>
                <td className="whitespace-nowrap px-2 py-2.5 text-[var(--a-text-muted)]">{r.created_at ? new Date(r.created_at).toLocaleDateString() : ""}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      {data && data.last_page > 1 && (
        <div className="flex items-center justify-end gap-2 border-t border-[var(--a-border)] p-3 text-[12.5px]">
          <Button variant="secondary" size="sm" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
            Previous
          </Button>
          <span className="text-[var(--a-text-muted)]">
            Page {data.current_page} of {data.last_page}
          </span>
          <Button variant="secondary" size="sm" disabled={page >= data.last_page} onClick={() => setPage((p) => p + 1)}>
            Next
          </Button>
        </div>
      )}
    </Card>
  );
}

function AnswerDrawer({ row, onClose, onSaved }) {
  const { can } = usePermissions();
  const [a, setA] = useState(null);
  const [form, setForm] = useState({});
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    if (!row) return;
    api.mitraAnswers({ q: row.code, page: 1 }).then((d) => {
      const full = d.data.find((x) => x.id === row.id) || row;
      setA(full);
      setForm({ question_native: full.question_native || "", summary_native: full.summary_native || "", summary_latin: full.summary_latin || "", summary_en: full.summary_en || "", category: full.category || "", clip_start: full.clip?.start ?? "", clip_end: full.clip?.end ?? "" });
    });
  }, [row]);
  const save = async (status) => {
    setBusy(true);
    try {
      const payload = { ...(status ? { status } : {}) };
      for (const k of ["question_native", "summary_native", "summary_latin", "summary_en", "category"]) if (form[k] !== "" && form[k] !== (a[k] || "")) payload[k] = form[k];
      if (form.clip_start !== "" && Number(form.clip_start) !== a.clip?.start) payload.clip_start = Number(form.clip_start);
      if (form.clip_end !== "" && Number(form.clip_end) !== a.clip?.end) payload.clip_end = Number(form.clip_end);
      const saved = await api.updateMitraAnswer(a.id, payload);
      setA(saved);
      toast.success(status === "approved" ? "Approved: it now shows as reviewed by the team." : status === "hidden" ? "Hidden from everyone." : "Saved.");
      onSaved?.();
    } catch (e) {
      toast.error(e.message);
    } finally {
      setBusy(false);
    }
  };
  const editable = can("cms.edit");
  return (
    <Drawer open={!!row} onClose={onClose} title="Answer" width="540px">
      {!a ? (
        <p className="text-[13.5px] text-[var(--a-text-muted)]">Loading…</p>
      ) : (
        <div className="flex flex-col gap-4 text-[13.5px]">
          <div className="flex flex-wrap items-center gap-2">
            <Badge tone={STATUS_TONE[a.status]}>{a.status}</Badge>
            {a.found ? <Badge tone="success">{a.category}</Badge> : <Badge tone="warning">{REASON[a.reason] || a.reason}</Badge>}
            <span className="text-[var(--a-text-muted)]">
              {LANG[a.lang] || a.lang}
              {a.script === "latin" ? " (English letters)" : ""} · asked ×{a.asks} · 👍 {a.up} 👎 {a.down} · {a.shares} share links · confidence {a.confidence}
            </span>
            <a className="ml-auto text-[var(--a-accent)]" href={`${import.meta.env.BASE_URL}mitra/a/${a.code}`} target="_blank" rel="noreferrer">
              Open on /mitra ↗
            </a>
          </div>
          <div>
            <div className="text-[11.5px] uppercase tracking-wide text-[var(--a-text-muted)]">Asked</div>
            <div className="text-[var(--a-text-primary)]">{a.question}</div>
            {a.question_en && <div className="text-[var(--a-text-muted)]">{a.question_en}</div>}
          </div>
          {a.reports?.length > 0 && (
            <div className="rounded-lg bg-[var(--a-warning-soft,#fff4e0)] px-3 py-2 text-[12.5px] text-[var(--a-text-primary)]">
              <strong>Reported by people (👎):</strong>
              <ul className="mt-1 flex flex-col gap-0.5">
                {a.reports.map((r) => (
                  <li key={r.id} className={r.open ? "" : "opacity-60"}>
                    {REPORT[r.reason] || r.reason}
                    {r.note && <> · "{r.note}"</>}
                    <span className="text-[var(--a-text-muted)]">
                      {" "}
                      · {new Date(r.at).toLocaleDateString()}
                      {r.open ? "" : " · resolved"}
                    </span>
                  </li>
                ))}
              </ul>
              <div className="mt-1 text-[var(--a-text-muted)]">Approving, hiding or saving a correction marks these as resolved.</div>
            </div>
          )}
          {a.check && (
            <p className={`rounded-lg px-3 py-2 text-[12.5px] ${a.check.verdict === "partial" || a.check.verdict === "wrong" ? "bg-[var(--a-warning-soft,#fff4e0)] text-[var(--a-text-primary)]" : "bg-[var(--a-bg-surface-2)] text-[var(--a-text-muted)]"}`}>
              <strong>{CHECK[a.check.verdict] || a.check.verdict}.</strong> {a.check.note}
            </p>
          )}
          {a.aliases?.length > 0 && (
            <div>
              <div className="text-[11.5px] uppercase tracking-wide text-[var(--a-text-muted)]">Also asked as (this answer was reused)</div>
              <ul className="mt-1 flex flex-col gap-1">
                {a.aliases.map((x) => (
                  <li key={x.id} className="flex items-start justify-between gap-3">
                    <span className="text-[var(--a-text-primary)]">
                      {x.question} <span className="text-[12px] text-[var(--a-text-muted)]">×{x.asks}</span>
                    </span>
                    {editable && (
                      <button
                        type="button"
                        className="shrink-0 text-[12px] text-[var(--a-accent)] hover:underline"
                        title="Not the same question: the next person asking it gets a fresh answer"
                        onClick={async () => {
                          try {
                            await api.unlinkMitraAlias(x.id);
                            setA((p) => ({ ...p, aliases: p.aliases.filter((y) => y.id !== x.id) }));
                            toast.success("Unlinked: that question will be answered fresh next time.");
                          } catch (e) {
                            toast.error(e.message);
                          }
                        }}
                      >
                        Not the same
                      </button>
                    )}
                  </li>
                ))}
              </ul>
            </div>
          )}
          {a.flags && (a.flags.health || a.flags.personal || a.flags.crisis) && (
            <p className="rounded-lg bg-[var(--a-bg-surface-2)] px-3 py-2 text-[12.5px] text-[var(--a-text-muted)]">
              Flags: {["health", "personal", "crisis"].filter((f) => a.flags[f]).join(", ")}
              {a.ticket && <> · desk ticket {a.ticket}</>}
            </p>
          )}
          {a.clip && (
            <div className="rounded-xl border border-[var(--a-border)] p-3">
              <div className="text-[11.5px] uppercase tracking-wide text-[var(--a-text-muted)]">Clip</div>
              <div className="text-[var(--a-text-primary)]">{a.clip.title}</div>
              <a className="text-[var(--a-accent)]" href={a.clip.url} target="_blank" rel="noreferrer">
                {a.clip.video} · {fmtTime(a.clip.start)} → {fmtTime(a.clip.end)} ↗
              </a>
              <div className="mt-2 grid grid-cols-2 gap-2">
                <label className="text-[12px] text-[var(--a-text-muted)]">
                  Start (seconds)
                  <input className={input} type="number" min="0" value={form.clip_start} onChange={(e) => setForm((f) => ({ ...f, clip_start: e.target.value }))} disabled={!editable} />
                </label>
                <label className="text-[12px] text-[var(--a-text-muted)]">
                  End (seconds)
                  <input className={input} type="number" min="0" value={form.clip_end} onChange={(e) => setForm((f) => ({ ...f, clip_end: e.target.value }))} disabled={!editable} />
                </label>
              </div>
              {a.captions?.length > 0 && (
                <ol className="mt-2 space-y-1 text-[12.5px] text-[var(--a-text-muted)]">
                  {a.captions.map((c, i) => (
                    <li key={i}>
                      <span className="tabular-nums text-[var(--a-accent)]">{fmtTime(a.clip.start + c.t)}</span> {c.text}
                    </li>
                  ))}
                </ol>
              )}
            </div>
          )}
          {a.found && (
            <>
              <label className="text-[12px] text-[var(--a-text-muted)]">
                Question shown on the card
                <input className={input} value={form.question_native} onChange={(e) => setForm((f) => ({ ...f, question_native: e.target.value }))} disabled={!editable} />
              </label>
              <label className="text-[12px] text-[var(--a-text-muted)]">
                Summary ({LANG[a.lang] || a.lang})
                <textarea className={`${input} min-h-[90px]`} value={form.summary_native} onChange={(e) => setForm((f) => ({ ...f, summary_native: e.target.value }))} disabled={!editable} />
              </label>
              {a.script === "latin" && (
                <label className="text-[12px] text-[var(--a-text-muted)]">
                  Summary in English letters
                  <textarea className={`${input} min-h-[70px]`} value={form.summary_latin} onChange={(e) => setForm((f) => ({ ...f, summary_latin: e.target.value }))} disabled={!editable} />
                </label>
              )}
              <label className="text-[12px] text-[var(--a-text-muted)]">
                Summary in English
                <textarea className={`${input} min-h-[70px]`} value={form.summary_en} onChange={(e) => setForm((f) => ({ ...f, summary_en: e.target.value }))} disabled={!editable} />
              </label>
              <label className="text-[12px] text-[var(--a-text-muted)]">
                Category
                <select className={input} value={form.category} onChange={(e) => setForm((f) => ({ ...f, category: e.target.value }))} disabled={!editable}>
                  {["wisdom", "practice", "experience", "health", "personal"].map((c) => (
                    <option key={c} value={c}>
                      {c}
                    </option>
                  ))}
                </select>
              </label>
            </>
          )}
          <p className="text-[12px] text-[var(--a-text-muted)]">
            Model {a.model || "—"} · {a.llm_calls} call(s) · {a.tokens_in} in / {a.tokens_out} out tokens{a.reviewed_at ? ` · reviewed ${new Date(a.reviewed_at).toLocaleString()}` : ""}
          </p>
          {editable && (
            <div className="flex flex-wrap gap-2">
              {a.found && (
                <Button onClick={() => save("approved")} disabled={busy}>
                  <CheckCircle2 size={15} /> Approve
                </Button>
              )}
              <Button variant="secondary" onClick={() => save(null)} disabled={busy}>
                Save edits
              </Button>
              <Button variant="secondary" onClick={() => save(a.status === "hidden" ? "new" : "hidden")} disabled={busy}>
                <EyeOff size={15} /> {a.status === "hidden" ? "Unhide" : "Hide"}
              </Button>
            </div>
          )}
        </div>
      )}
    </Drawer>
  );
}

function Talks() {
  const { can } = usePermissions();
  const [rows, setRows] = useState(null);
  const load = useCallback(() => api.mitraVideos().then(setRows).catch((e) => toast.error(e.message)), []);
  useEffect(() => {
    load();
  }, [load]);
  const change = async (v, payload) => {
    try {
      const r = await api.updateMitraVideo(v.id, payload);
      setRows((rs) => rs.map((x) => (x.id === v.id ? { ...x, ...r } : x)));
    } catch (e) {
      toast.error(e.message);
    }
  };
  const editable = can("cms.edit");
  return (
    <Card title="Talks in the library" description="Only talks marked 'Searched' are used for answers, and in them only the parts where Guruji or Master Sreedhar speaks. Guests and members are never shown as a teacher. Add transcripts with `php artisan mitra:ingest`.">
      {!rows ? (
        <p className="text-[13.5px] text-[var(--a-text-muted)]">Loading…</p>
      ) : (
        <table className="w-full text-[13px]">
          <thead className="text-left text-[11.5px] uppercase tracking-wide text-[var(--a-text-muted)]">
            <tr>
              <th className="py-2 pr-2">Searched</th>
              <th className="py-2 pr-2">Title</th>
              <th className="py-2 pr-2">Type</th>
              <th className="py-2 pr-2">Speaker</th>
              <th className="py-2 pr-2">Spoken</th>
              <th className="py-2 pr-2">Length</th>
              <th className="py-2 pr-2">Passages</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-[var(--a-border)]">
            {rows.map((v) => (
              <tr key={v.id}>
                <td className="py-2 pr-2">
                  <Toggle checked={!!v.included} onChange={(val) => change(v, { included: val })} disabled={!editable} />
                </td>
                <td className="max-w-[420px] py-2 pr-2">
                  <a className="block truncate text-[var(--a-text-primary)] hover:text-[var(--a-accent)]" href={v.url} target="_blank" rel="noreferrer" title={v.title}>
                    {v.title}
                  </a>
                  {v.notes && <div className="truncate text-[12px] text-[var(--a-text-muted)]">{v.notes}</div>}
                </td>
                <td className="py-2 pr-2">
                  <select className={`${input} w-auto`} value={v.type} onChange={(e) => change(v, { type: e.target.value })} disabled={!editable}>
                    {["teaching", "practice", "experience", "event", "other"].map((t) => (
                      <option key={t} value={t}>
                        {t}
                      </option>
                    ))}
                  </select>
                </td>
                <td className="py-2 pr-2">
                  <select className={`${input} w-auto`} value={v.speaker} onChange={(e) => change(v, { speaker: e.target.value })} disabled={!editable}>
                    {Object.entries({ sir: "Guruji", sreedhar: "Master Sreedhar", member: "A member", other: "A guest", mixed: "Guruji + others", unknown: "Not known" }).map(([k, label]) => (
                      <option key={k} value={k}>
                        {label}
                      </option>
                    ))}
                  </select>
                </td>
                <td className="py-2 pr-2 text-[var(--a-text-muted)]">{LANG[v.language] || v.language}</td>
                <td className="py-2 pr-2 text-[var(--a-text-muted)]">{v.duration_min} min</td>
                <td className="py-2 pr-2 text-[var(--a-text-muted)]">{v.passages}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </Card>
  );
}
