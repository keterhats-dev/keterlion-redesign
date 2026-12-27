/* Home page (23950): "new collections" section, version A, in place of the sunglasses (27.12.2026).
   Run in the Elementor editor of page 23950 (staging first, then live). Touches only the new section c0115ec and the page CSS.
   The sunglasses section 6df6315 stays in the page and is hidden by one CSS rule. To bring it back, delete that rule.
   Usage: await KLCOLLECTIONS()  -> then check the preview and save with $e.run('document/save/update') */
window.KLCOLLECTIONS = async function () {
  const NEW = 'c0115ec', SUN = '6df6315';
  const doc = elementor.documents.getCurrent();
  if (+doc.id !== 23950) throw new Error('wrong page ' + doc.id);
  const kids = doc.container.children;
  const prev = kids.find(c => c.id === NEW);
  if (prev) $e.run('document/elements/delete', { container: prev, force: true });
  const at = doc.container.children.findIndex(c => c.id === SUN);
  if (at < 0) throw new Error('no sunglasses section');

  // 1. a copy of the sunglasses section, with new ids everywhere (the local style names contain the id)
  const src = JSON.parse(JSON.stringify(doc.container.children[at].model.toJSON({ remove: ['default'] })));
  const ids = [];
  (function walk(e) { ids.push(e.id); (e.elements || []).forEach(walk); })(src);
  let s = JSON.stringify(src);
  ids.forEach((id, i) => { s = s.split(id).join(id === SUN ? NEW : 'c0' + (0x10000 + i * 257).toString(16)); });
  const text = [['חדש באתר', 'חדש בביגוד'], ['משקפי שמש', 'קולקציות חדשות'], ['15 דגמים · פלסטיק ומתכת · ₪100 לזוג', 'חולצות מודפסות · ₪149 לחולצה · 3 ב-₪399']];
  for (const [a, b] of text) { if (!s.includes(a)) throw new Error('text not found: ' + a); s = s.split(a).join(b); }
  const sec = JSON.parse(s);
  let grid; // the box that held the 4 sunglasses
  (function clean(e) { if ((e.elements || []).some(c => c.widgetType === 'woocommerce-products')) grid = e; e.elements = (e.elements || []).filter(c => !['e-button', 'woocommerce-products'].includes(c.widgetType)); e.elements.forEach(clean); })(sec);
  if (!grid) throw new Error('no product grid');
  let block; (function f(e) { if (e.elType === 'e-div-block') block = e.id; e.elements.forEach(f); })(sec);

  // 2. the two collections
  const base = 'https://keterlion.com/wp-content/uploads/2026/12/kl-tee-';
  const img = (f, alt, sizes) => '<img src="' + base + f + '-600x600.jpg" srcset="' + [300, 600, 768].map(w => base + f + '-' + w + 'x' + w + '.jpg ' + w + 'w').join(', ') + ', ' + base + f + '.jpg 1200w" sizes="' + sizes + '" width="600" height="600" loading="lazy" decoding="async" alt="' + alt + '">';
  const col = (slug, name, line, big, small) => '<a class="klcol" href="https://keterlion.com/product-category/collections/' + slug + '/"><span class="klcol-bar"><span><h3>' + name + '</h3><span class="klcol-sub">' + line + '</span></span><span class="klcol-arr" aria-hidden="true">←</span></span>'
    + img(big[0], big[1], '(max-width:767px) 92vw, 46vw') + '<span class="klcol-trio">' + small.map(x => img(x[0], x[1], '(max-width:767px) 30vw, 15vw')).join('') + '</span></a>';
  const html = '<div class="klcols">'
    + col('coins', 'מטבעות', 'בהשראת מטבעות ארץ ישראליים עתיקים', ['coin-palm-brown-back', 'חולצה חומה עם הדפס מטבע עץ תמר'], [['coin-goblet-beige-back', 'חולצה בז׳ עם הדפס מטבע גביע'], ['coin-lyre-blue-back', 'חולצה כחולה עם הדפס מטבע נבל'], ['coin-palm-lavender-back', 'חולצה סגולה עם הדפס מטבע עץ תמר']])
    + col('birds', 'ציפורים', 'בהשראת בולי הציפורים של ישראל', ['bird-owl-black-back', 'חולצה שחורה עם הדפס ינשוף'], [['bird-stilt-skyblue-back', 'חולצה תכלת עם הדפס תמירון'], ['bird-lapwing-green-back', 'חולצה ירוקה עם הדפס סיקסק'], ['bird-bee-eater-beige-back', 'חולצה בז׳ עם הדפס שרקרק']])
    + '</div>';
  grid.elements = [{ id: 'c0117a1', elType: 'widget', widgetType: 'html', settings: { html, _title: 'מטבעות וציפורים' }, elements: [] }];
  $e.run('document/elements/create', { container: doc.container, model: sec, options: { at, clone: false } });

  // 3. page CSS
  const S = 'selector ';
  const css = '\n\n/* new collections on the home page (27.12.2026): section ' + NEW + ' in place of the sunglasses */\n'
    + '/* sunglasses hidden for the winter. To bring them back, delete the next line */\n' + S + '[data-id="' + SUN + '"]{display:none !important}\n'
    + S + '[data-id="c0117a1"]{width:100%}\n'
    + S + '[data-id="' + block + '"],' + S + '[data-id="' + grid.id + '"]{padding-inline:0 !important}\n'
    + S + '.klcols{display:grid;grid-template-columns:1fr 1fr;font-family:Heebo,sans-serif}\n'
    + S + '.klcol{display:block;color:#171717 !important;text-decoration:none !important;padding-inline-end:32px;min-width:0}\n'
    + S + '.klcol + .klcol{padding-inline:32px 0;border-inline-start:1px solid #DDD3BD}\n'
    + S + '.klcol:focus-visible{outline:2px solid #AE8E42;outline-offset:3px}\n'
    + S + '.klcol img{display:block;width:100%;height:auto;aspect-ratio:1;border-radius:0}\n'
    + S + '.klcol-bar{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:14px}\n'
    + S + '.klcol h3{font:500 30px/1.1 Heebo,sans-serif;color:#171717;margin:0}\n'
    + S + '.klcol-sub{display:block;margin-top:4px;font-size:15px;line-height:1.5;color:#6B6B69}\n'
    + S + '.klcol-arr{flex:none;width:48px;height:48px;border-radius:4px;background:#171717;color:#fff;display:grid;place-items:center;font-size:22px}\n'
    + S + '.klcol-trio{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-top:10px}\n'
    + '@media (max-width:767px){\n  ' + S + '.elementor-element-' + NEW + '{padding-top:28px !important;padding-bottom:30px !important}\n  ' + S + '.elementor-element-' + NEW + ' > *{gap:16px !important}\n  '
    + S + '.klcols{display:block}\n  ' + S + '.klcol{padding:0}\n  ' + S + '.klcol + .klcol{padding:24px 0 0;margin-top:24px;border:0;border-top:1px solid #DDD3BD}\n  ' + S + '.klcol h3{font-size:26px}\n}\n';
  const old = (doc.container.settings.get('custom_css') || '').split('\n\n/* new collections on the home page')[0]; // our block is always the last one
  $e.run('document/elements/settings', { container: doc.container, settings: { custom_css: old + css }, options: { external: true } });
  return { at, order: doc.container.children.map(c => c.id), cssBefore: old.length, cssAfter: old.length + css.length };
};
