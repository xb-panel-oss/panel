import type { Theme } from './campaignShared';

// 头图插画，与用户端 ios-app.js 的 cpSceneSvg / cpSpringSceneSvg 画法一致（颜色变量在 styles.css 的 .cpv-scope）。
// 返回的 SVG 只由固定数字拼成，不含任何用户输入。

const f = (n: number) => n.toFixed(1);
function random(seed: number) {
  let s = seed;
  return () => { s = (s * 9301 + 49297) % 233280; return s / 233280; };
}
const wrap = (h: number, body: string) => `<svg viewBox="0 0 390 ${h}" preserveAspectRatio="xMaxYMax slice" aria-hidden="true">${body}</svg>`;

function winter(h: number): string {
  const rnd = random(7);
  let dots = '';
  for (let i = 0; i < 46; i++) dots += `<circle cx="${f(rnd() * 390)}" cy="${f(rnd() * (h - 40))}" r="${f(0.5 + rnd() * 1.2)}" opacity="${(0.2 + rnd() * 0.55).toFixed(2)}"/>`;
  const pine = (x: number, hh: number) => {
    let p = '';
    for (let k = 0; k < 3; k++) {
      const top = h - hh + k * hh * 0.26;
      const bw = hh * 0.62 * (0.55 + k * 0.22);
      p += `<path d="M${x} ${f(top)}L${f(x - bw / 2)} ${f(top + hh * 0.42)}L${f(x + bw / 2)} ${f(top + hh * 0.42)}Z"/>`;
    }
    return `${p}<rect x="${x - 1}" y="${f(h - hh * 0.1)}" width="2" height="${f(hh * 0.1 + 2)}"/>`;
  };
  return wrap(h, `<g fill="#fff">${dots}</g><circle cx="330" cy="50" r="20" fill="#F2E9D4" opacity=".92"/><circle cx="338" cy="44" r="18.5" fill="#16203a"/><g fill="#090e19">${pine(252, 66)}${pine(294, 92)}${pine(338, 60)}${pine(372, 82)}</g>`);
}

function sheep(x: number, y: number, w: number): string {
  const wool = [[34, 40, 17], [50, 30, 18], [68, 32, 17], [80, 44, 15], [70, 56, 16], [50, 58, 17], [34, 54, 14], [57, 44, 22]].map((c) => `<circle cx="${c[0]}" cy="${c[1]}" r="${c[2]}"/>`).join('');
  return `<g transform="translate(${f(x - w / 2)} ${f(y - w * 0.88)}) scale(${(w / 100).toFixed(3)})"><circle cx="54" cy="44" r="78" fill="url(#cpvGlow)"/>`
    + `<g stroke="#c9795c" stroke-width="6.5" stroke-linecap="round"><path d="M40 66V85M52 68V85M66 68V85M78 62V85"/></g><g fill="#ffe0c2">${wool}</g>`
    + '<path d="M32 22C22 20 12 27 8 38c-3 8 2 14 9 14 10 0 19-8 21-18 1-6-1-11-6-12z" fill="#f0b48f"/><path d="M31 23c-3-10 12-15 19-6 6 8 0 19-9 18-7-1-8-10-2-11 4-.5 5 4 2 5" fill="none" stroke="#b8402e" stroke-width="5.5" stroke-linecap="round"/><circle cx="20" cy="35" r="2.8" fill="#4a1a14"/></g>';
}

function spring(h: number, isSheepYear: boolean): string {
  const rnd = random(11);
  let dots = '';
  for (let i = 0; i < 30; i++) dots += `<circle cx="${f(rnd() * 390)}" cy="${f(rnd() * (h - 70))}" r="${f(0.5 + rnd() * 0.9)}" opacity="${(0.15 + rnd() * 0.4).toFixed(2)}"/>`;
  const lantern = (x: number, len: number, r: number) => {
    const cy = len + r * 0.86;
    return `<circle cx="${x}" cy="${f(cy)}" r="${f(r * 2.5)}" fill="url(#cpvGlow)"/><path d="M${x} 0V${len}" stroke="#ffe8dc" stroke-opacity=".28"/>`
      + `<ellipse cx="${x}" cy="${f(cy)}" rx="${r}" ry="${f(r * 0.84)}" fill="#d9402f"/><ellipse cx="${x}" cy="${f(cy + r * 0.1)}" rx="${f(r * 0.62)}" ry="${f(r * 0.56)}" fill="url(#cpvLit)"/>`
      + `<g fill="#6e2a22"><rect x="${f(x - r * 0.36)}" y="${f(len - 1.5)}" width="${f(r * 0.72)}" height="3.4" rx="1"/><rect x="${f(x - r * 0.36)}" y="${f(cy + r * 0.84 - 1.8)}" width="${f(r * 0.72)}" height="3.4" rx="1"/></g>`
      + `<path d="M${x} ${f(cy + r * 0.84 + 1.6)}v${f(r * 0.8)}" stroke="#d9402f"/>`;
  };
  const house = (x: number, y: number, w: number, lit: number[]) => {
    const a = w / 2;
    return `<path d="M${f(x - a)} ${f(y - 7)}Q${f(x - a * 0.78)} ${f(y - 2)} ${f(x - a * 0.52)} ${f(y - w * 0.2)}H${f(x + a * 0.52)}Q${f(x + a * 0.78)} ${f(y - 2)} ${f(x + a)} ${f(y - 7)}Q${f(x + a * 0.86)} ${f(y + 3)} ${f(x + a * 0.7)} ${f(y + 3)}H${f(x - a * 0.7)}Q${f(x - a * 0.86)} ${f(y + 3)} ${f(x - a)} ${f(y - 7)}Z"/>`
      + `<rect x="${f(x - a * 0.62)}" y="${f(y + 2)}" width="${f(a * 1.24)}" height="${f(h - y)}"/>`
      + lit.map((k) => `<rect x="${f(x + k * a - 3.5)}" y="${f(y + 11)}" width="7" height="9" rx="1" fill="#f3b27a" opacity=".62"/>`).join('');
  };
  return wrap(h, '<defs><radialGradient id="cpvGlow"><stop offset="0" stop-color="#ff7a5c" stop-opacity=".3"/><stop offset="1" stop-color="#ff7a5c" stop-opacity="0"/></radialGradient><radialGradient id="cpvLit"><stop offset="0" stop-color="#ffd2a6" stop-opacity=".85"/><stop offset="1" stop-color="#ffd2a6" stop-opacity="0"/></radialGradient></defs>'
    + `<g fill="#fff">${dots}</g><g fill="#24110f">${house(214, h - 20, 84, [])}${house(352, h - 44, 96, [])}</g><g fill="#120a0b">${house(280, h - 32, 104, [-0.3, 0.3])}${house(374, h - 22, 82, [-0.2])}</g>`
    + (isSheepYear ? (h > 160 ? sheep(357, h - 62, 26) : '') + sheep(272, h - 52, 42) + sheep(302, h - 52, 21) : '')
    + lantern(352, Math.round(h * 0.16), 17) + lantern(306, Math.round(h * 0.07), 12) + lantern(262, Math.round(h * 0.13), 9));
}

/** 农历年的干支和生肖：按结束时间所在的年份算（2027 → 丁未羊年） */
export function zodiac(endAt: number): { animal: string; text: string } {
  const y = new Date((endAt || Date.now() / 1000) * 1000).getFullYear() - 4;
  const animal = '鼠牛虎兔龙蛇马羊猴鸡狗猪'.charAt(y % 12);
  return { animal, text: `${'甲乙丙丁戊己庚辛壬癸'.charAt(y % 10)}${'子丑寅卯辰巳午未申酉戌亥'.charAt(y % 12)}${animal}年` };
}

export function sceneSvg(theme: Theme, h: number, endAt: number): string {
  return theme === 'spring' ? spring(h, zodiac(endAt).animal === '羊') : winter(h);
}
