import { useCallback, useEffect, useRef, useState } from "react";

const MAX_SECONDS = 20;
const TARGET_RATE = 16000;

/**
 * Records the microphone to a plain 16 kHz mono WAV (Web Audio, so it works on iPhone Safari too, where
 * MediaRecorder gives formats the speech service can't read). `stop()` resolves to the Blob, or null.
 */
export function useRecorder() {
  const [recording, setRecording] = useState(false);
  const [error, setError] = useState(null); // null | denied | nomic | unsupported
  const ctxRef = useRef(null);
  const streamRef = useRef(null);
  const chunksRef = useRef([]);
  const rateRef = useRef(TARGET_RATE);
  const resolveRef = useRef(null);
  const timerRef = useRef(null);
  const nodeRef = useRef(null);
  const supported = typeof window !== "undefined" && !!(window.AudioContext || window.webkitAudioContext) && !!navigator.mediaDevices?.getUserMedia;

  const finish = useCallback(() => {
    clearTimeout(timerRef.current);
    try {
      nodeRef.current?.disconnect();
    } catch {
      /* already gone */
    }
    streamRef.current?.getTracks().forEach((t) => t.stop());
    const ctx = ctxRef.current;
    const chunks = chunksRef.current;
    const rate = rateRef.current;
    ctxRef.current = null;
    streamRef.current = null;
    chunksRef.current = [];
    setRecording(false);
    ctx?.close().catch(() => {});
    const blob = chunks.length ? encodeWav(downsample(concat(chunks), rate, TARGET_RATE), TARGET_RATE) : null;
    resolveRef.current?.(blob);
    resolveRef.current = null;
  }, []);

  const start = useCallback(async () => {
    if (!supported) {
      setError("unsupported");
      return false;
    }
    setError(null);
    let stream;
    try {
      stream = await navigator.mediaDevices.getUserMedia({ audio: { channelCount: 1, echoCancellation: true, noiseSuppression: true } });
    } catch (e) {
      const name = e?.name || "";
      setError(name === "NotFoundError" || name === "NotReadableError" || name === "OverconstrainedError" || name === "AbortError" ? "nomic" : "denied");
      return false;
    }
    const Ctx = window.AudioContext || window.webkitAudioContext;
    const ctx = new Ctx();
    await ctx.resume().catch(() => {});
    const source = ctx.createMediaStreamSource(stream);
    // ScriptProcessor is deprecated but still the one API every phone browser runs without a worklet file.
    const node = ctx.createScriptProcessor(4096, 1, 1);
    chunksRef.current = [];
    rateRef.current = ctx.sampleRate;
    node.onaudioprocess = (e) => {
      chunksRef.current.push(new Float32Array(e.inputBuffer.getChannelData(0)));
    };
    source.connect(node);
    node.connect(ctx.destination);
    ctxRef.current = ctx;
    streamRef.current = stream;
    nodeRef.current = node;
    setRecording(true);
    timerRef.current = setTimeout(finish, MAX_SECONDS * 1000);
    return true;
  }, [supported, finish]);

  const stop = useCallback(
    () =>
      new Promise((resolve) => {
        if (!ctxRef.current) return resolve(null);
        resolveRef.current = resolve;
        finish();
      }),
    [finish],
  );

  useEffect(() => () => finish(), [finish]);

  return { supported, recording, error, start, stop, maxSeconds: MAX_SECONDS };
}

function concat(chunks) {
  const n = chunks.reduce((s, c) => s + c.length, 0);
  const out = new Float32Array(n);
  let o = 0;
  for (const c of chunks) {
    out.set(c, o);
    o += c.length;
  }
  return out;
}

function downsample(samples, from, to) {
  if (from === to) return samples;
  const ratio = from / to;
  const n = Math.floor(samples.length / ratio);
  const out = new Float32Array(n);
  for (let i = 0; i < n; i++) {
    const start = Math.floor(i * ratio);
    const end = Math.min(samples.length, Math.floor((i + 1) * ratio));
    let sum = 0;
    for (let j = start; j < end; j++) sum += samples[j];
    out[i] = end > start ? sum / (end - start) : 0;
  }
  return out;
}

function encodeWav(samples, rate) {
  const buf = new ArrayBuffer(44 + samples.length * 2);
  const v = new DataView(buf);
  const str = (o, s) => [...s].forEach((ch, i) => v.setUint8(o + i, ch.charCodeAt(0)));
  str(0, "RIFF");
  v.setUint32(4, 36 + samples.length * 2, true);
  str(8, "WAVE");
  str(12, "fmt ");
  v.setUint32(16, 16, true);
  v.setUint16(20, 1, true);
  v.setUint16(22, 1, true);
  v.setUint32(24, rate, true);
  v.setUint32(28, rate * 2, true);
  v.setUint16(32, 2, true);
  v.setUint16(34, 16, true);
  str(36, "data");
  v.setUint32(40, samples.length * 2, true);
  let o = 44;
  for (let i = 0; i < samples.length; i++, o += 2) {
    const s = Math.max(-1, Math.min(1, samples[i]));
    v.setInt16(o, s < 0 ? s * 0x8000 : s * 0x7fff, true);
  }
  return new Blob([buf], { type: "audio/wav" });
}
