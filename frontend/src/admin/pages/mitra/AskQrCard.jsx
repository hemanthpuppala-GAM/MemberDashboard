import { useState } from "react";
import QRCode from "qrcode";
import { QRCodeCanvas } from "qrcode.react";
import Card from "../../ui/Card";
import Button from "../../ui/Button";
import LOGO from "../../../assets/logo-coin-tight.png";

/**
 * "Scan to ask": Mitra's own QR for posters, Zoom screens and WhatsApp. Scans open Mitra (counted below); the
 * poster is drawn in the browser (1080×1350, the size Instagram and WhatsApp show best).
 */
export default function AskQrCard({ opens }) {
  const url = `${window.location.origin}${import.meta.env.BASE_URL}mitra?src=qr`;
  const [busy, setBusy] = useState(false);

  const poster = async () => {
    setBusy(true);
    try {
      await Promise.all([`600 80px "Cormorant Garamond"`, `600 40px "Manrope"`].map((f) => document.fonts?.load(f).catch(() => null)));
      const W = 1080;
      const H = 1350;
      const c = document.createElement("canvas");
      c.width = W;
      c.height = H;
      const x = c.getContext("2d");
      const bg = x.createLinearGradient(0, 0, 0, H);
      bg.addColorStop(0, "#16281f");
      bg.addColorStop(1, "#0b1510");
      x.fillStyle = bg;
      x.fillRect(0, 0, W, H);
      x.textAlign = "center";
      const logo = await new Promise((res) => {
        const i = new Image();
        i.onload = () => res(i);
        i.onerror = () => res(null);
        i.src = LOGO;
      });
      if (logo) x.drawImage(logo, W / 2 - 60, 20, 120, 120);
      x.fillStyle = "#c9a24a";
      x.font = `600 26px "Manrope", sans-serif`;
      x.fillText("G O L D E N   A G E   W I S D O M", W / 2, 172);
      x.fillStyle = "#fff8e6";
      x.font = `600 86px "Cormorant Garamond", Georgia, serif`;
      x.fillText("Have a question", W / 2, 262);
      x.fillText("about meditation?", W / 2, 345);
      x.fillStyle = "#efe4c8";
      x.font = `500 38px "Manrope", sans-serif`;
      x.fillText("Ask Dhyana Mitra", W / 2, 408);
      const qr = await QRCode.toDataURL(url, { margin: 1, width: 520, color: { dark: "#14241c", light: "#fff8e6" } });
      const img = await new Promise((res, rej) => {
        const i = new Image();
        i.onload = () => res(i);
        i.onerror = rej;
        i.src = qr;
      });
      x.fillStyle = "#fff8e6";
      x.beginPath();
      x.roundRect((W - 580) / 2, 460, 580, 580, 36);
      x.fill();
      x.drawImage(img, (W - 520) / 2, 490, 520, 520);
      x.fillStyle = "#fff8e6";
      x.font = `600 36px "Manrope", sans-serif`;
      x.fillText("Scan with your phone camera", W / 2, 1110);
      x.fillStyle = "#cfc3a4";
      x.font = `400 28px "Manrope", sans-serif`;
      x.fillText("Ask in Telugu, Kannada, Tamil, Hindi or English", W / 2, 1160);
      x.fillStyle = "#c9a24a";
      x.font = `600 28px "Manrope", sans-serif`;
      x.fillText("Answers only from Guruji Dr. HariKrishna's talks", W / 2, 1230);
      const blob = await new Promise((r) => c.toBlob(r, "image/png"));
      const href = URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = href;
      a.download = "dhyana-mitra-scan-to-ask.png";
      a.click();
      setTimeout(() => URL.revokeObjectURL(href), 4000);
    } finally {
      setBusy(false);
    }
  };

  return (
    <Card title="Scan to ask" description="Mitra's own QR: put it on posters, show it on Zoom, or send it on WhatsApp. People scan it with their phone camera and ask in their own language. It's also on Mitra's home screen ('QR to ask').">
      <div className="flex flex-wrap items-center gap-5">
        <div className="rounded-xl bg-[#fff8e6] p-3">
          <QRCodeCanvas value={url} size={132} level="M" bgColor="#fff8e6" fgColor="#14241c" />
        </div>
        <div className="flex flex-col gap-2 text-[13.5px]">
          <div className="text-[var(--a-text-primary)]">
            <span className="text-[22px] font-semibold tabular-nums">{opens ?? 0}</span> times opened by scanning
          </div>
          <div className="break-all text-[12px] text-[var(--a-text-muted)]">{url}</div>
          <Button as="button" size="sm" className="w-fit" onClick={poster} disabled={busy}>
            {busy ? "Making…" : "Download poster (PNG)"}
          </Button>
        </div>
      </div>
    </Card>
  );
}
