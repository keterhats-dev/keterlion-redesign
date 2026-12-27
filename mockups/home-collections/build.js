/* Home page (23950): "new collections" section, one block, in place of the sunglasses (27.12.2026).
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

  // 2. one block: 4 shirts, coins and birds mixed, then a button for each collection (27.12.2026, "בבלוק אחד לא 2")
  const base = 'https://keterlion.com/wp-content/uploads/2026/12/kl-tee-';
  const img = (f, alt, sizes) => '<img src="' + base + f + '-600x600.jpg" srcset="' + [300, 600, 768].map(w => base + f + '-' + w + 'x' + w + '.jpg ' + w + 'w').join(', ') + ', ' + base + f + '.jpg 1200w" sizes="' + sizes + '" width="600" height="600" loading="lazy" decoding="async" alt="' + alt + '">';
  const tee = (slug, name, alt) => '<a class="klone-tee" href="https://keterlion.com/product/tshirt-' + slug + '/">' + img(slug + '-back', alt, '(max-width:767px) 46vw, 23vw') + '<span>' + name + '</span></a>';
  const btn = (slug, name) => '<a class="klone-btn" href="https://keterlion.com/product-category/collections/' + slug + '/">' + name + ' <span aria-hidden="true">←</span></a>';
  const html = '<div class="klone"><div class="klone-row">'
    + tee('coin-palm-brown', 'עץ תמר', 'חולצה חומה עם הדפס מטבע עץ תמר') + tee('bird-owl-black', 'ינשוף שעיר', 'חולצה שחורה עם הדפס ינשוף')
    + tee('coin-goblet-beige', 'גביע', 'חולצה בז׳ עם הדפס מטבע גביע') + tee('bird-bee-eater-beige', 'שרקרק', 'חולצה בז׳ עם הדפס שרקרק')
    + '</div><div class="klone-btns">' + btn('coins', 'קולקציית מטבעות') + btn('birds', 'קולקציית ציפורים') + '</div></div>';
  grid.elements = [{ id: 'c0117a1', elType: 'widget', widgetType: 'html', settings: { html, _title: 'מטבעות וציפורים' }, elements: [] }];
  $e.run('document/elements/create', { container: doc.container, model: sec, options: { at, clone: false } });

  // 3. page CSS
  const S = 'selector ';
  const css = '\n\n/* new collections on the home page (27.12.2026): section ' + NEW + ' in place of the sunglasses */\n'
    + '/* sunglasses hidden for the winter. To bring them back, delete the next line */\n' + S + '[data-id="' + SUN + '"]{display:none !important}\n'
    + S + '[data-id="c0117a1"]{width:100%}\n'
    + S + '[data-id="' + block + '"],' + S + '[data-id="' + grid.id + '"]{padding-inline:0 !important}\n'
    + S + '.klone{font-family:Heebo,sans-serif}\n'
    + S + '.klone-row{display:grid;grid-template-columns:repeat(4,1fr);gap:20px}\n'
    + S + '.klone a{color:#171717 !important;text-decoration:none !important}\n'
    + S + '.klone a:focus-visible{outline:2px solid #AE8E42;outline-offset:3px}\n'
    + S + '.klone-tee{display:block;min-width:0;text-align:center;font-size:16px;font-weight:500;line-height:1.4}\n'
    + S + '.klone-tee img{display:block;width:100%;height:auto;aspect-ratio:1;border-radius:0;margin-bottom:4px}\n'
    + S + '.klone-btns{display:flex;justify-content:center;gap:12px;margin-top:26px}\n'
    + S + '.klone a.klone-btn{display:flex;align-items:center;justify-content:center;gap:10px;min-width:220px;min-height:48px;padding:0 20px;border-radius:4px;background:#171717;color:#fff !important;font-size:16px;font-weight:500}\n'
    + '@media (max-width:767px){\n  ' + S + '.elementor-element-' + NEW + '{padding-top:28px !important;padding-bottom:30px !important}\n  ' + S + '.elementor-element-' + NEW + ' > *{gap:16px !important}\n  '
    + S + '.klone-row{grid-template-columns:1fr 1fr;gap:14px 10px}\n  ' + S + '.klone-btns{gap:10px;margin-top:20px}\n  ' + S + '.klone a.klone-btn{flex:1;min-width:0;padding:0 8px;gap:6px;font-size:15px}\n}\n';
  const old = (doc.container.settings.get('custom_css') || '').split('\n\n/* new collections on the home page')[0]; // our block is always the last one
  $e.run('document/elements/settings', { container: doc.container, settings: { custom_css: old + css }, options: { external: true } });
  return { at, order: doc.container.children.map(c => c.id), cssBefore: old.length, cssAfter: old.length + css.length };
};
