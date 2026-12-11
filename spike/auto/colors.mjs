// CSS colour parsing and sRGB <-> OKLCH conversion (Björn Ottosson's OKLab), no dependencies.

const isNumber = (s) => /^-?(\d+\.?\d*|\.\d+)(%|deg)?$/.test(s);
const NAMED = { white: [255, 255, 255, 1], black: [0, 0, 0, 1], transparent: null };

/** Parses #hex, rgb()/rgba(), hsl()/hsla() and white/black. Returns [r, g, b, a] (0-255, alpha 0-1) or null. */
export function parse(token) {
  const t = token.trim().toLowerCase();
  if (t in NAMED) return NAMED[t];
  let m = t.match(/^#([0-9a-f]{3,8})$/);
  if (m) {
    let h = m[1];
    if (h.length === 3 || h.length === 4) h = [...h].map((c) => c + c).join('');
    if (h.length !== 6 && h.length !== 8) return null;
    const n = (i) => parseInt(h.slice(i, i + 2), 16);
    return [n(0), n(2), n(4), h.length === 8 ? n(6) / 255 : 1];
  }
  m = t.match(/^rgba?\(([^)]+)\)$/);
  if (m) {
    const p = m[1].split(/[\s,/]+/).filter(Boolean);
    if (p.length < 3 || !p.every(isNumber)) return null; // var(), calc(): left alone
    const v = (s) => (s.endsWith('%') ? (parseFloat(s) * 255) / 100 : parseFloat(s));
    return [v(p[0]), v(p[1]), v(p[2]), p[3] === undefined ? 1 : p[3].endsWith('%') ? parseFloat(p[3]) / 100 : parseFloat(p[3])];
  }
  m = t.match(/^hsla?\(([^)]+)\)$/);
  if (m) {
    const p = m[1].split(/[\s,/]+/).filter(Boolean);
    if (p.length < 3 || !p.every(isNumber)) return null;
    const h = parseFloat(p[0]), s = parseFloat(p[1]) / 100, l = parseFloat(p[2]) / 100;
    const a = p[3] === undefined ? 1 : p[3].endsWith('%') ? parseFloat(p[3]) / 100 : parseFloat(p[3]);
    const k = (n) => (n + h / 30) % 12;
    const f = (n) => l - s * Math.min(l, 1 - l) * Math.max(-1, Math.min(k(n) - 3, 9 - k(n), 1));
    return [f(0) * 255, f(8) * 255, f(4) * 255, a];
  }
  return null;
}

export function format([r, g, b, a]) {
  const c = (x) => Math.round(Math.min(255, Math.max(0, x)));
  if (a >= 1) return '#' + [r, g, b].map((x) => c(x).toString(16).padStart(2, '0')).join('');
  return `rgba(${c(r)}, ${c(g)}, ${c(b)}, ${+a.toFixed(3)})`;
}

// pow, not Math.cbrt: the PHP port (DarkMode\ColorRemap) must give identical results.
const cbrt = (x) => Math.sign(x) * Math.abs(x) ** (1 / 3);
const lin = (x) => ((x /= 255) <= 0.04045 ? x / 12.92 : ((x + 0.055) / 1.055) ** 2.4);
const gam = (x) => 255 * (x <= 0.0031308 ? 12.92 * x : 1.055 * x ** (1 / 2.4) - 0.055);

export function toOklch([r, g, b, a]) {
  const [R, G, B] = [lin(r), lin(g), lin(b)];
  const l = cbrt(0.4122214708 * R + 0.5363325363 * G + 0.0514459929 * B);
  const m = cbrt(0.2119034982 * R + 0.6806995451 * G + 0.1073969566 * B);
  const s = cbrt(0.0883024619 * R + 0.2817188376 * G + 0.6299787005 * B);
  const L = 0.2104542553 * l + 0.793617785 * m - 0.0040720468 * s;
  const A = 1.9779984951 * l - 2.428592205 * m + 0.4505937099 * s;
  const Bb = 0.0259040371 * l + 0.7827717662 * m - 0.808675766 * s;
  return [L, Math.hypot(A, Bb), (Math.atan2(Bb, A) * 180) / Math.PI, a];
}

export function fromOklch([L, C, H, a]) {
  // Reduce chroma until the colour fits in sRGB (simple gamut mapping).
  for (let c = C; c >= 0; c -= 0.005) {
    const A = c * Math.cos((H * Math.PI) / 180), B = c * Math.sin((H * Math.PI) / 180);
    const l = (L + 0.3963377774 * A + 0.2158037573 * B) ** 3;
    const m = (L - 0.1055613458 * A - 0.0638541728 * B) ** 3;
    const s = (L - 0.0894841775 * A - 1.291485548 * B) ** 3;
    const rgb = [
      4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s,
      -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s,
      -0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s,
    ];
    if (rgb.every((x) => x >= -0.0005 && x <= 1.0005)) return [...rgb.map(gam), a];
  }
  const g = gam(L ** 3);
  return [g, g, g, a];
}

/** WCAG 2 relative luminance and contrast ratio. */
export function luminance([r, g, b]) {
  return 0.2126 * lin(r) + 0.7152 * lin(g) + 0.0722 * lin(b);
}
export function contrast(x, y) {
  const [a, b] = [luminance(x), luminance(y)].sort((p, q) => q - p);
  return (a + 0.05) / (b + 0.05);
}
