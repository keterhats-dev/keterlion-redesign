(async () => {
  const sleep = ms => new Promise(r => setTimeout(r, ms));
  document.querySelectorAll('flashy-popup').forEach(e => e.remove());
  const H = document.body.scrollHeight;
  for (let y = 0; y < H; y += 900) { window.scrollTo(0, y); await sleep(120); }
  window.scrollTo(0, 0); await sleep(400);
  const golds = [[174, 142, 66], [168, 138, 78], [230, 214, 174], [201, 169, 110]];
  const parse = c => { const m = c && c.match(/rgba?\(([\d.]+),\s*([\d.]+),\s*([\d.]+)(?:,\s*([\d.]+))?/); return m ? [+m[1], +m[2], +m[3], m[4] === undefined ? 1 : +m[4]] : null; };
  const gold = c => { const p = parse(c); if (!p || p[3] < 0.2) return false; return golds.some(g => Math.abs(g[0] - p[0]) + Math.abs(g[1] - p[1]) + Math.abs(g[2] - p[2]) < 30); };
  const ctx = el => { const s = el.closest('header, footer, [data-elementor-type], section, .elementor-element'); const h = el.closest('header,.elementor-location-header') ? 'HEADER' : el.closest('footer,.elementor-location-footer') ? 'FOOTER' : 'BODY'; return h; };
  const sig = el => el.tagName.toLowerCase() + (el.id ? '#' + el.id : '') + (typeof el.className === 'string' && el.className.trim() ? '.' + el.className.trim().split(/\s+/).filter(c => !/^elementor-(element|widget)-[0-9a-f]+$/.test(c)).slice(0, 3).join('.') : '');
  const ownText = el => [...el.childNodes].filter(n => n.nodeType === 3).map(n => n.textContent).join('').trim();
  const out = [];
  const vis = el => { const r = el.getBoundingClientRect(); const cs = getComputedStyle(el); return r.width > 0 && r.height > 0 && cs.visibility !== 'hidden' && cs.display !== 'none' && +cs.opacity > 0.05; };
  for (const el of document.querySelectorAll('body *')) {
    if (el.closest('#wpadminbar, script, style, noscript, iframe, flashy-popup, .zakeke-container')) continue;
    if (!vis(el)) continue;
    const cs = getComputedStyle(el); const r = el.getBoundingClientRect();
    const rec = (kind, extra) => out.push({ where: ctx(el), kind, el: sig(el), w: Math.round(r.width), h: Math.round(r.height), y: Math.round(r.top + scrollY), txt: (ownText(el) || el.getAttribute('aria-label') || '').slice(0, 40), ...extra });
    if (gold(cs.backgroundColor)) rec('bg', { area: Math.round(r.width * r.height) });
    const t = ownText(el); if (t && gold(cs.color)) rec('text', { fs: cs.fontSize, len: t.length });
    for (const side of ['Top', 'Right', 'Bottom', 'Left']) if (parseFloat(cs['border' + side + 'Width']) > 0 && cs['border' + side + 'Style'] !== 'none' && gold(cs['border' + side + 'Color'])) { rec('border-' + side.toLowerCase(), { bw: cs['border' + side + 'Width'] }); break; }
    if (cs.textDecorationLine !== 'none' && gold(cs.textDecorationColor)) rec('underline', {});
    if ((el instanceof SVGElement) && (gold(cs.fill) || gold(cs.stroke))) rec('svg', {});
    if (cs.boxShadow !== 'none' && golds.some(() => gold(cs.boxShadow))) rec('shadow', {});
    for (const ps of ['::before', '::after']) { const p = getComputedStyle(el, ps); if (!p || p.content === 'none' || p.content === 'normal' || p.display === 'none') continue; if (gold(p.backgroundColor) || gold(p.color) || gold(p.borderTopColor) && parseFloat(p.borderTopWidth) > 0 || gold(p.borderBottomColor) && parseFloat(p.borderBottomWidth) > 0) rec('pseudo' + ps, { content: p.content.slice(0, 12), pw: p.width, ph: p.height, pbg: gold(p.backgroundColor), pcolor: gold(p.color) }); }
  }
  // group identical signatures
  const g = {};
  for (const o of out) { const k = o.where + '|' + o.kind + '|' + o.el + '|' + o.txt; if (!g[k]) g[k] = { ...o, n: 0 }; g[k].n++; }
  return JSON.stringify({ url: location.pathname, w: innerWidth, H: document.body.scrollHeight, items: Object.values(g).sort((a, b) => a.y - b.y) });
})()
