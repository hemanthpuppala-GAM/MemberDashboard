import { CONTACT_EMAIL } from "./sitePages";
import ZELLE_QR_US from "../assets/zelle-qr-us.png";

/**
 * The Golden Fund, one entry per country. Each country's money goes only to that country's own
 * legal entity: funds never mix. A country is open only when it has an entity and a way to give.
 *
 * Rules for every entry (NPO credibility):
 * - USA: no bank account or routing numbers (Zelle only). UK: sort code and account number are shown, as is usual
 *   there, with the account name so donors' banks can confirm the payee.
 * - Say "tax-deductible" (USA), "Gift Aid" (UK) or "80G" (India) only once that status is granted.
 * - Have a CPA or lawyer read the wording before a new country goes live.
 */
export const GOLDEN_FUND = {
  US: {
    name: "USA",
    open: true,
    entity: "Golden Age Spiritual Movement Inc.",
    entityType: "a Texas nonprofit corporation",
    ein: "43-2955434",
    // Form 1023 filed, awaiting the IRS. When approved: set taxStatus to "approved" and taxSince to the date.
    taxStatus: "pending",
    taxSince: "",
    zelle: "goldenagesmusa@gmail.com",
    // Zelle QR from the bank app (decodes to a Zelle payment to Golden Age Spiritual Movement Inc / the email above).
    zelleQr: ZELLE_QR_US,
    zelleName: "Golden Age Spiritual Movement Inc",
    receiptEmail: CONTACT_EMAIL,
  },
  GB: {
    name: "UK",
    open: true,
    entity: "Goldenage Spiritual Movement",
    // Not a registered charity: no charity number and no Gift Aid line until it is registered with the Charity Commission.
    entityType: "a UK non-profit community organisation",
    bank: {
      accountName: "Goldenage Spiritual Movement",
      rows: [["Sort code", "40-18-57"], ["Account number", "60791369"]],
      note: "Your bank will check the name before you send. It should match Goldenage Spiritual Movement.",
    },
    receiptEmail: "goldenagewisdomuk@gmail.com",
    phone: "+44 7448 666599",
  },
  IN: {
    name: "India",
    open: true,
    entity: "Golden Age Spiritual Movement India Trust",
    // No 80G line until the trust has 80G approval. No FCRA registration: rupee gifts from Indian accounts only.
    entityType: "a trust in India",
    bank: {
      accountName: "Golden Age Spiritual Movement",
      rows: [["Bank", "HDFC Bank", false], ["Account number", "50200127948675"], ["IFSC", "HDFC0006413"]],
      note: "For rupee gifts from Indian bank accounts (NEFT, IMPS or RTGS). Check the account name shows Golden Age Spiritual Movement before you send. Giving from abroad? Please use your country's fund.",
    },
    receiptEmail: CONTACT_EMAIL,
  },
  AE: { name: "UAE", open: false },
};

export const FUND_COUNTRIES = ["US", "IN", "GB", "AE"];

/** Best guess of the visitor's country from their time zone (no location permission, no lookup). */
export function guessCountry() {
  let tz = "";
  try {
    tz = Intl.DateTimeFormat().resolvedOptions().timeZone || "";
  } catch {
    // older browsers: fall through to US
  }
  if (/^Asia\/(Kolkata|Calcutta)$/.test(tz)) return "IN";
  if (tz === "Europe/London") return "GB";
  if (tz === "Asia/Dubai") return "AE";
  if (/^(America\/|US\/|Pacific\/Honolulu)/.test(tz)) return "US";
  return "US";
}
