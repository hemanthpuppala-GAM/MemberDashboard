import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { GitBranch, Link2, Share2, Users, Eye, MessageCircleQuestion, PlayCircle } from "lucide-react";
import { ResponsiveContainer, BarChart, Bar, XAxis, YAxis, Tooltip, CartesianGrid } from "recharts";
import Card from "../../ui/Card";
import StatCard from "../../ui/StatCard";
import Drawer from "../../ui/Drawer";
import { api } from "../../../lib/api";

const LANG = { en: "English", te: "Telugu", ta: "Tamil", kn: "Kannada", hi: "Hindi" };
const CHANNEL = { whatsapp: "WhatsApp", instagram: "Instagram", status: "WhatsApp Status", link: "Copied link", qr: "QR code", native: "Phone share", other: "Other" };
const when = (iso) => (iso ? new Date(iso).toLocaleDateString() : "");

/**
 * Admin → Dhyana Mitra → Word of mouth. How Sir's teachings travel person to person: who passes them on, which
 * travel furthest, and each answer's pass-it-on chain. "Reached" = people (devices), not page loads.
 */
export default function WordOfMouthTab() {
  const [data, setData] = useState(null);
  const [err, setErr] = useState("");
  const [tree, setTree] = useState(null); // answer id being viewed
  useEffect(() => {
    api.mitraSharing().then(setData).catch((e) => setErr(e.message));
  }, []);
  if (err) return <p className="text-[13.5px] text-[var(--a-danger,#b42318)]">{err}</p>;
  if (!data) return <p className="text-[13.5px] text-[var(--a-text-muted)]">Loading…</p>;
  const t = data.totals;
  return (
    <div className="flex flex-col gap-6">
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard icon={Link2} label={`Share links · ${t.visitor_links} by visitors`} value={t.links} />
        <StatCard icon={Users} label={`People reached · ${t.opens} page opens`} value={t.reached} />
        <StatCard icon={Share2} label="Passed on by the people who received them" value={t.passed_on} />
        <StatCard icon={GitBranch} label={`Longest chain (hops) · ${t.sharers} members sharing`} value={t.longest_chain} />
        <StatCard icon={MessageCircleQuestion} label="New askers: came through a shared link, then asked their own question" value={t.new_askers ?? 0} />
        <StatCard icon={PlayCircle} label={`Guruji's clip played from shares · ${t.subscribes ?? 0} Subscribe taps`} value={t.plays ?? 0} />
        <StatCard icon={Share2} label="Shares linked automatically (without the Pass it on button)" value={t.auto_linked ?? 0} />
      </div>

      <Card title="Last 12 weeks" description="New share links each week, and how many of them were passed on by someone who received one.">
        <div className="h-52">
          <ResponsiveContainer width="100%" height="100%">
            <BarChart data={data.weeks.map((w) => ({ ...w, week: w.week.slice(5) }))}>
              <CartesianGrid strokeDasharray="3 3" stroke="var(--a-border)" />
              <XAxis dataKey="week" tick={{ fontSize: 11 }} />
              <YAxis allowDecimals={false} tick={{ fontSize: 11 }} />
              <Tooltip />
              <Bar dataKey="links" name="Share links" fill="var(--a-border-strong, #c9a24a)" radius={[4, 4, 0, 0]} />
              <Bar dataKey="passed_on" name="Passed on" fill="var(--a-accent)" radius={[4, 4, 0, 0]} />
            </BarChart>
          </ResponsiveContainer>
        </div>
        <div className="mt-3 flex flex-wrap gap-2 text-[12.5px] text-[var(--a-text-muted)]">
          {Object.entries(data.by_channel || {}).map(([c, n]) => (
            <span key={c} className="rounded-full bg-[var(--a-bg-surface-2)] px-2.5 py-1">
              {CHANNEL[c] || c}: {n}
            </span>
          ))}
          {Object.entries(data.by_lang || {}).map(([l, n]) => (
            <span key={l} className="rounded-full bg-[var(--a-bg-surface-2)] px-2.5 py-1">
              {LANG[l] || l}: {n}
            </span>
          ))}
        </div>
      </Card>

      <Card title="Top sharers" description="Members whose teachings travel furthest. Reached counts everyone further down their chains too.">
        {data.top_sharers.length === 0 ? (
          <p className="text-[13.5px] text-[var(--a-text-muted)]">No member has shared a teaching yet. Visitors' shares count in the totals above.</p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-[13px]">
              <thead className="text-left text-[11.5px] uppercase tracking-wide text-[var(--a-text-muted)]">
                <tr>
                  <th className="py-2 pr-2">Member</th>
                  <th className="px-2 py-2">Shared</th>
                  <th className="px-2 py-2">People reached</th>
                  <th className="px-2 py-2">Passed on by others</th>
                  <th className="px-2 py-2">New askers</th>
                  <th className="px-2 py-2">Longest chain</th>
                  <th className="px-2 py-2">Last shared</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[var(--a-border)]">
                {data.top_sharers.map((r) => (
                  <tr key={r.member_id}>
                    <td className="py-2.5 pr-2">
                      <Link className="text-[var(--a-accent)] hover:underline" to={`/admin/members/${r.member_id}`}>
                        {r.name}
                      </Link>
                    </td>
                    <td className="px-2 py-2.5 tabular-nums">{r.links}</td>
                    <td className="px-2 py-2.5 tabular-nums font-semibold text-[var(--a-text-primary)]">{r.reached}</td>
                    <td className="px-2 py-2.5 tabular-nums">{r.passed_on_by_others}</td>
                    <td className="px-2 py-2.5 tabular-nums">{r.new_askers ?? 0}</td>
                    <td className="px-2 py-2.5 tabular-nums">{r.longest_chain}</td>
                    <td className="whitespace-nowrap px-2 py-2.5 text-[var(--a-text-muted)]">{when(r.last_shared)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>

      <Card title="Most-shared teachings" description="Tap one to see its pass-it-on chain: who shared it, who passed it on, and how many people each link reached.">
        {data.top_answers.length === 0 ? (
          <p className="text-[13.5px] text-[var(--a-text-muted)]">Nothing shared yet.</p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-[13px]">
              <thead className="text-left text-[11.5px] uppercase tracking-wide text-[var(--a-text-muted)]">
                <tr>
                  <th className="py-2 pr-2">Teaching</th>
                  <th className="px-2 py-2">Links</th>
                  <th className="px-2 py-2">People reached</th>
                  <th className="px-2 py-2">Passed on</th>
                  <th className="px-2 py-2">New askers</th>
                  <th className="px-2 py-2">Longest chain</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[var(--a-border)]">
                {data.top_answers.map((r) => (
                  <tr key={r.answer_id} className="cursor-pointer hover:bg-[var(--a-bg-surface-2)]" onClick={() => setTree(r.answer_id)}>
                    <td className="max-w-[380px] py-2.5 pr-2">
                      <div className="truncate text-[var(--a-text-primary)]">{r.question}</div>
                      {r.question_en && r.question_en !== r.question && <div className="truncate text-[12px] text-[var(--a-text-muted)]">{r.question_en}</div>}
                    </td>
                    <td className="px-2 py-2.5 tabular-nums">{r.links}</td>
                    <td className="px-2 py-2.5 tabular-nums font-semibold text-[var(--a-text-primary)]">{r.reached}</td>
                    <td className="px-2 py-2.5 tabular-nums">{r.passes}</td>
                    <td className="px-2 py-2.5 tabular-nums">{r.new_askers ?? 0}</td>
                    <td className="px-2 py-2.5 tabular-nums">{r.longest_chain}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>

      <p className="text-[12px] text-[var(--a-text-muted)]">
        <Eye className="mr-1 inline h-3.5 w-3.5" />
        People reached counts each phone or computer once per link. The person who opened a link is never identified: only a one-way code is kept.
      </p>

      <ChainDrawer answerId={tree} onClose={() => setTree(null)} />
    </div>
  );
}

function ChainDrawer({ answerId, onClose }) {
  const [data, setData] = useState(null);
  useEffect(() => {
    if (!answerId) return;
    let live = true;
    api.mitraSharingTree(answerId).then((d) => live && setData(d));
    return () => {
      live = false;
      setData(null);
    };
  }, [answerId]);
  return (
    <Drawer open={!!answerId} onClose={onClose} title="Pass-it-on chain" width="520px">
      {!data ? (
        <p className="text-[13.5px] text-[var(--a-text-muted)]">Loading…</p>
      ) : (
        <div className="flex flex-col gap-3 text-[13.5px]">
          <div>
            <div className="text-[var(--a-text-primary)]">{data.answer.question}</div>
            {data.answer.question_en && data.answer.question_en !== data.answer.question && <div className="text-[var(--a-text-muted)]">{data.answer.question_en}</div>}
            <div className="mt-1 text-[12px] text-[var(--a-text-muted)]">
              {data.links} share links{data.shown < data.links ? ` · showing the first ${data.shown}` : ""}
            </div>
          </div>
          <ul className="flex flex-col gap-1">
            {data.roots.map((n) => (
              <Node key={n.id} n={n} depth={0} />
            ))}
          </ul>
        </div>
      )}
    </Drawer>
  );
}

function Node({ n, depth }) {
  return (
    <li>
      <div className="flex items-baseline gap-2 rounded-md py-1 pr-2" style={{ paddingLeft: depth * 18 }}>
        <span className="text-[var(--a-text-muted)]">{depth ? "↳" : "●"}</span>
        <span className="text-[var(--a-text-primary)]">
          {n.member_id ? (
            <Link className="text-[var(--a-accent)] hover:underline" to={`/admin/members/${n.member_id}`}>
              {n.sharer}
            </Link>
          ) : (
            n.sharer
          )}
        </span>
        <span className="text-[12px] text-[var(--a-text-muted)]">
          hop {n.hops}
          {n.auto ? " (brought here by the link above)" : ""} · {CHANNEL[n.channel] || n.channel} · reached {n.reached} ({n.opens} opens)
          {n.passes ? ` · passed on ${n.passes}×` : ""}
          {n.new_askers ? ` · ${n.new_askers} asked their own question` : ""}
          {n.plays ? ` · ${n.plays} played the clip` : ""} · {when(n.at)}
        </span>
      </div>
      {n.children?.length > 0 && (
        <ul>
          {n.children.map((c) => (
            <Node key={c.id} n={c} depth={depth + 1} />
          ))}
        </ul>
      )}
    </li>
  );
}

/** On a member's profile: the Dhyana Mitra teachings they passed on and how far they travelled. */
export function MemberForwardsCard({ memberId }) {
  const [data, setData] = useState(null);
  useEffect(() => {
    if (!memberId) return;
    api.memberMitraShares(memberId).then(setData).catch(() => setData(false));
  }, [memberId]);
  if (data === false) return null;
  return (
    <Card title="Dhyana Mitra forwards" description="Teachings this member passed on, and how far they travelled (people reached includes everyone further down the chain).">
      {!data ? (
        <p className="text-[13.5px] text-[var(--a-text-muted)]">Loading…</p>
      ) : data.links === 0 ? (
        <p className="text-[13.5px] text-[var(--a-text-muted)]">No teachings shared yet.</p>
      ) : (
        <div className="flex flex-col gap-3 text-[13.5px]">
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
            {[
              ["Shared", data.links],
              ["People reached", data.reached],
              ["Passed on by others", data.passed_on_by_others],
              ["New askers", data.new_askers ?? 0],
              ["Longest chain", data.longest_chain],
            ].map(([k, v]) => (
              <div key={k}>
                <div className="text-[20px] font-semibold tabular-nums text-[var(--a-text-primary)]">{v}</div>
                <div className="text-[12px] text-[var(--a-text-muted)]">{k}</div>
              </div>
            ))}
          </div>
          {data.top.length > 0 && (
            <div>
              <div className="text-[11.5px] uppercase tracking-wide text-[var(--a-text-muted)]">Travelled furthest</div>
              <ul className="mt-1 flex flex-col gap-0.5">
                {data.top.map((r) => (
                  <li key={r.answer_id} className="flex justify-between gap-3">
                    <span className="truncate text-[var(--a-text-primary)]">{r.question}</span>
                    <span className="shrink-0 tabular-nums text-[var(--a-text-muted)]">{r.reached} reached</span>
                  </li>
                ))}
              </ul>
            </div>
          )}
          <div className="text-[12px] text-[var(--a-text-muted)]">Last shared {when(data.last_shared)}</div>
        </div>
      )}
    </Card>
  );
}
