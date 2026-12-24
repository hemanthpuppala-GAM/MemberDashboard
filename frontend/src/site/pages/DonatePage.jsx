import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { SitePage, SiteHeader, Breadcrumb, SiteFooter } from "../SiteChrome";
import { useDonationMethods, useSiteSettings } from "../usePublicData";
import { CONTACT_EMAIL } from "../sitePages";
import { FUND_COUNTRIES, GOLDEN_FUND, guessCountry } from "../goldenFund";
import { storageUrl } from "../../lib/api";
import { displayNumber } from "../../ask/support";
import "./donate.css";
import CmsExtraSections from "../cms/CmsExtraSections";
import { useSiteContent } from "../useSiteContent";

const PAD = "clamp(20px,5vw,72px)";
const KICKER = { display: "inline-flex", alignItems: "center", gap: 10, fontSize: 11, fontWeight: 700, letterSpacing: ".3em", textTransform: "uppercase", color: "#7A5E22" };
const SMALL_CAPS = { fontSize: 10.5, fontWeight: 700, letterSpacing: ".16em", textTransform: "uppercase", color: "#7A5E22" };
const rise = (delay = 0) => ({ animation: `gaw-rise .9s ${delay}s both` });

/** Same fields, labels and order as the admin's Donation methods form (DonationMethod has no explicit type). */
const BANK_FIELDS = [
  ["account_holder", "Account holder"],
  ["bank_name", "Bank"],
  ["account_number", "Account number"],
  ["ifsc", "IFSC"],
  ["branch", "Branch"],
  ["swift", "SWIFT"],
];
const COPYABLE = new Set(["account_number", "ifsc", "swift"]);

/** One "label / value" line; account numbers, codes and UPI IDs get a copy button. */
function DetailRow({ label, value, copy, first }) {
  const [copied, setCopied] = useState(false);
  const doCopy = async () => {
    try {
      await navigator.clipboard.writeText(value);
      setCopied(true);
      setTimeout(() => setCopied(false), 1600);
    } catch {
      // clipboard blocked — the value is on screen to copy by hand
    }
  };
  return (
    <div style={{ display: "flex", alignItems: "center", justifyContent: "space-between", gap: 12, minHeight: 48, padding: "6px 6px 6px 14px", borderTop: first ? 0 : "1px solid rgba(138,111,52,.16)" }}>
      <span style={{ display: "flex", flexDirection: "column", gap: 2, minWidth: 0 }}>
        <span style={{ ...SMALL_CAPS, fontSize: 9.5, color: "#8A7A5A" }}>{label}</span>
        <span style={{ fontSize: 14.5, fontWeight: 600, color: "#12201A", overflowWrap: "anywhere", fontVariantNumeric: "tabular-nums" }}>
          {String(value).includes("@") ? <>{value.slice(0, value.indexOf("@"))}<wbr />{value.slice(value.indexOf("@"))}</> : value}
        </span>
      </span>
      {copy && (
        <button type="button" onClick={doCopy} className="don-copy" aria-label={`Copy ${label}`} style={{ flex: "none", minWidth: 72, height: 36, padding: "0 12px", borderRadius: 999, fontSize: 10.5, fontWeight: 700, letterSpacing: ".12em", textTransform: "uppercase", cursor: "pointer" }}>
          <span aria-live="polite">{copied ? "Copied ✓" : "Copy"}</span>
        </button>
      )}
    </div>
  );
}

function MethodCard({ m, delay }) {
  const bank = BANK_FIELDS.filter(([k]) => m[k]);
  return (
    <article
      style={{ breakInside: "avoid", marginBottom: 18, display: "flex", flexDirection: "column", gap: 14, padding: "20px 20px 22px", borderRadius: 20, background: "rgba(255,253,248,.7)", border: "1px solid rgba(255,255,255,.75)", boxShadow: "0 1px 0 rgba(255,255,255,.8) inset,0 14px 34px -16px rgba(60,42,16,.32)", ...rise(delay) }}
    >
      <div style={{ display: "flex", flexDirection: "column", gap: 6 }}>
        <h2 className="serif" style={{ margin: 0, fontWeight: 500, fontSize: 26, lineHeight: 1.1, color: "#12201A" }}>
          {m.label}
        </h2>
        {m.notes && <p style={{ margin: 0, fontSize: 13.5, lineHeight: 1.55, color: "#3A3128", textWrap: "pretty", whiteSpace: "pre-line" }}>{m.notes}</p>}
      </div>

      {m.qr_image_path && (
        <figure style={{ margin: 0, display: "flex", flexDirection: "column", alignItems: "center", gap: 8, padding: "16px 12px 12px", borderRadius: 16, background: "#F3EAD3" }}>
          <img src={storageUrl(m.qr_image_path)} alt={`QR code — ${m.label}`} loading="lazy" style={{ display: "block", width: 176, height: 176, objectFit: "contain", padding: 8, borderRadius: 12, background: "#fff", boxShadow: "0 0 0 1px rgba(138,111,52,.25)" }} />
          <figcaption style={{ fontSize: 11.5, color: "#5A5546" }}>Scan with any UPI app</figcaption>
        </figure>
      )}

      {(m.upi_id || bank.length > 0) && (
        <div style={{ borderRadius: 14, background: "rgba(243,234,211,.55)", overflow: "hidden" }}>
          {m.upi_id && <DetailRow label="UPI ID" value={m.upi_id} copy first />}
          {bank.map(([k, label], i) => (
            <DetailRow key={k} label={label} value={m[k]} copy={COPYABLE.has(k)} first={!m.upi_id && i === 0} />
          ))}
        </div>
      )}

      {m.payout_link && (
        <a
          href={m.payout_link}
          target="_blank"
          rel="noopener noreferrer"
          className="gaw-pill-gold"
          style={{ alignSelf: "flex-start", display: "inline-flex", alignItems: "center", gap: 8, height: 44, padding: "0 22px", borderRadius: 999, fontSize: 11.5, fontWeight: 700, letterSpacing: ".12em", textTransform: "uppercase" }}
        >
          Give online <span aria-hidden="true">↗</span>
        </a>
      )}
    </article>
  );
}

const P = { margin: 0, fontSize: 14, lineHeight: 1.6, color: "#3A3128", textWrap: "pretty" };

/** One country's Golden Fund: who receives the gift, its tax status, how to give and get a receipt. */
function FundCard({ f }) {
  const pending = f.taxStatus !== "approved";
  return (
    <article style={{ display: "flex", flexDirection: "column", gap: 16, maxWidth: 660, padding: "22px 22px 24px", borderRadius: 20, background: "rgba(255,253,248,.75)", border: "1px solid rgba(138,111,52,.22)", boxShadow: "0 18px 40px -28px rgba(18,32,26,.35)", ...rise(0.25) }}>
      <div style={{ display: "flex", flexDirection: "column", gap: 6 }}>
        <span style={SMALL_CAPS}>The Golden Fund · {f.name}</span>
        <h2 className="serif" style={{ margin: 0, fontWeight: 500, fontSize: 26, lineHeight: 1.15, color: "#12201A" }}>{f.entity}</h2>
        <p style={{ ...P, fontSize: 13.5, color: "#5A5546" }}>
          {f.entityType[0].toUpperCase() + f.entityType.slice(1)}
          {f.ein && <> · EIN {f.ein}</>}
        </p>
      </div>

      {f.taxStatus && (
        <p style={{ ...P, padding: "12px 14px", borderRadius: 14, background: pending ? "rgba(243,234,211,.7)" : "rgba(214,236,222,.7)" }}>
          {pending ? (
            <><strong><span style={{ fontVariantLigatures: "none", fontFeatureSettings: '"liga" 0, "dlig" 0' }}>501(c)(3)</span> status:</strong> applied with the IRS, approval pending.</>
          ) : (
            <>Recognised by the IRS as a <span style={{ fontVariantLigatures: "none", fontFeatureSettings: '"liga" 0, "dlig" 0' }}>501(c)(3)</span> public charity{f.taxSince ? ` since ${f.taxSince}` : ""}. Gifts are tax-deductible to the extent allowed by law.</>
          )}
        </p>
      )}

      {f.bank && (
        <div style={{ display: "flex", flexDirection: "column", gap: 8 }}>
          <span style={SMALL_CAPS}>1 · Send by bank transfer</span>
          <div style={{ borderRadius: 14, background: "rgba(243,234,211,.55)", overflow: "hidden" }}>
            <DetailRow label="Account name" value={f.bank.accountName} first />
            <DetailRow label="Sort code" value={f.bank.sortCode} copy />
            <DetailRow label="Account number" value={f.bank.accountNumber} copy />
            <DetailRow label="Reference" value="Your name" />
          </div>
          <p style={{ ...P, fontSize: 12.5, color: "#5A5546" }}>Your bank will check the name before you send. It should match {f.bank.accountName}.</p>
        </div>
      )}

      {f.zelle && (
      <div style={{ display: "flex", flexDirection: "column", gap: 8 }}>
        <span style={SMALL_CAPS}>1 · Send with Zelle</span>
        {f.zelleQr && (
          <figure style={{ margin: 0, display: "flex", flexDirection: "column", alignItems: "center", gap: 8, padding: "16px 12px 12px", borderRadius: 16, background: "#F3EAD3" }}>
            <img src={f.zelleQr} alt={`Zelle QR code — ${f.zelleName}`} width="200" height="200" loading="lazy" style={{ display: "block", width: 200, height: 200, padding: 6, borderRadius: 12, background: "#fff", imageRendering: "pixelated" }} />
            <figcaption style={{ display: "flex", flexDirection: "column", alignItems: "center", gap: 2, textAlign: "center" }}>
              <span style={{ fontSize: 13.5, fontWeight: 700, color: "#12201A" }}>{f.zelleName}</span>
              <span style={{ fontSize: 11.5, color: "#5A5546" }}>Scan with your bank app&apos;s Zelle, or use the email below</span>
            </figcaption>
          </figure>
        )}
        <div style={{ borderRadius: 14, background: "rgba(243,234,211,.55)", overflow: "hidden" }}>
          <DetailRow label="Zelle" value={f.zelle} copy first />
        </div>
        <p style={{ ...P, fontSize: 12.5, color: "#5A5546" }}>Zelle works from US bank accounts. Check the name shows Golden Age Spiritual Movement Inc before you send.</p>
      </div>
      )}

      <div style={{ display: "flex", flexDirection: "column", gap: 6 }}>
        <span style={SMALL_CAPS}>2 · Ask for your receipt</span>
        <p style={P}>
          Email <a href={`mailto:${f.receiptEmail}?subject=${encodeURIComponent("Golden Fund receipt")}`} style={{ fontWeight: 600 }}>{f.receiptEmail}</a> with your name, the amount and the date. We reply with a written receipt for your records.
          {f.phone && (
            <>
              {" "}Questions? Call or WhatsApp{" "}
              <a href={`https://wa.me/${f.phone.replace(/\D/g, "")}`} target="_blank" rel="noopener noreferrer" style={{ fontWeight: 600, whiteSpace: "nowrap" }}>{f.phone}</a>.
            </>
          )}
        </p>
      </div>

      <ul style={{ ...P, fontSize: 13, color: "#5A5546", margin: 0, paddingLeft: 18, display: "flex", flexDirection: "column", gap: 4 }}>
        <li>All meditation sessions, Mitra and the teachings stay free. Giving is voluntary.</li>
        <li>Gifts go only to {f.entity} and support the movement's free meditation work.</li>
        <li>We will never ask you to pay by gift card, crypto or to a personal account, or send you different bank details. If anyone does, it is not us.</li>
        <li>Your name and email are used only for your receipt and are never shared.</li>
      </ul>
    </article>
  );
}

/** The Golden Fund: picks the visitor's country, shows that country's fund or "not open yet". */
function GoldenFund() {
  const [country, setCountry] = useState(() => {
    const q = new URLSearchParams(window.location.search).get("country")?.toUpperCase();
    return GOLDEN_FUND[q] ? q : guessCountry();
  });
  const f = GOLDEN_FUND[country];
  return (
    <section aria-label="The Golden Fund" style={{ display: "flex", flexDirection: "column", gap: 14 }}>
      <div role="group" aria-label="Your country" style={{ display: "flex", flexWrap: "wrap", alignItems: "center", gap: 8 }}>
        <span style={{ ...SMALL_CAPS, marginRight: 4 }}>Giving from</span>
        {FUND_COUNTRIES.map((k) => (
          <button
            key={k}
            type="button"
            onClick={() => setCountry(k)}
            aria-pressed={k === country}
            className="don-copy"
            style={{ minHeight: 40, padding: "0 16px", borderRadius: 999, fontSize: 12, fontWeight: 700, letterSpacing: ".08em", cursor: "pointer", ...(k === country ? { background: "#14241C", color: "#E8CF83", borderColor: "#14241C" } : {}) }}
          >
            {GOLDEN_FUND[k].name}
          </button>
        ))}
      </div>
      {f.open ? (
        <FundCard f={f} />
      ) : (
        <div style={{ maxWidth: 660, padding: "20px 22px", borderRadius: 20, background: "rgba(255,253,248,.6)", border: "1px solid rgba(138,111,52,.22)", display: "flex", flexDirection: "column", gap: 8 }}>
          <span style={SMALL_CAPS}>The Golden Fund · {f.name}</span>
          <p style={P}>
            The Golden Fund is not open in {f.name === "UK" || f.name === "UAE" ? `the ${f.name}` : f.name} yet. We will announce it here once a registered trust is in place. Please do not send money to anyone claiming to collect for us there.
          </p>
        </div>
      )}
    </section>
  );
}

/** /donate — ways to give, from Admin → Donations (active methods, in the admin's order). */
export default function DonatePage() {
  const c = useSiteContent("donate");
  const methods = useDonationMethods();
  const settings = useSiteSettings();
  const web = String(settings?.["support.web"] || "").replace(/\D/g, "");
  useEffect(() => {
    const prev = document.title;
    document.title = "Donate · Golden Age Wisdom";
    return () => {
      document.title = prev;
    };
  }, []);

  const list = Array.isArray(methods) ? methods : [];
  const contact = web ? (
    <>
      message us on WhatsApp at{" "}
      <a href={`https://wa.me/${web}?text=${encodeURIComponent("Hello — I would like to support Golden Age Wisdom.")}`} target="_blank" rel="noopener noreferrer" style={{ fontWeight: 600, whiteSpace: "nowrap" }}>
        {displayNumber(web)}
      </a>
    </>
  ) : (
    <>
      write to <a href={`mailto:${CONTACT_EMAIL}?subject=Supporting%20the%20mission`}>{CONTACT_EMAIL}</a>
    </>
  );

  return (
    <SitePage>
      <SiteHeader />
      <Breadcrumb current="Donate" />

      <main style={{ flex: 1, width: "100%", maxWidth: 1120, margin: "0 auto", padding: `clamp(22px,4vh,44px) ${PAD} clamp(40px,6vh,72px)`, display: "flex", flexDirection: "column", gap: "clamp(22px,4vh,36px)" }}>
        <header style={{ display: "flex", flexDirection: "column", gap: 14, maxWidth: 660 }}>
          <span style={{ ...KICKER, ...rise() }}>
            <span aria-hidden="true" style={{ width: 6, height: 6, borderRadius: "50%", background: "#C9A24A" }} />
            {c.kicker}
          </span>
          <h1 className="serif" style={{ margin: 0, fontWeight: 500, fontSize: "clamp(34px,4.2vw,58px)", lineHeight: 1.02, letterSpacing: "-.015em", textWrap: "balance", color: "#12201A", ...rise(0.1) }}>
            {c.title} <em style={{ color: "#8A6F34" }}>{c.titleAccent}</em>
          </h1>
          <p style={{ margin: 0, fontSize: "clamp(15px,1.15vw,17px)", lineHeight: 1.6, color: "#3A3128", textWrap: "pretty", ...rise(0.2) }}>
            {c.intro}
          </p>
        </header>

        <GoldenFund />

        {list.length > 0 && (
          <div style={{ columnWidth: 320, columnGap: 18 }}>
            {list.map((m, i) => (
              <MethodCard key={m.id ?? i} m={m} delay={0.25 + i * 0.08} />
            ))}
          </div>
        )}

        <p style={{ margin: 0, maxWidth: 660, fontSize: 13.5, lineHeight: 1.65, color: "#5A5546", textWrap: "pretty" }}>
          {c.questionsLead} {contact}.{" "}
          {c.noGiveLead} <Link to="/volunteer">{c.sevaLabel}</Link>.
        </p>
      </main>

      <CmsExtraSections slug="donate" />
      <SiteFooter title={c.footerTitle} sub={c.footerSub} />
    </SitePage>
  );
}
