/* Garage – kleine Helfer, ohne Bibliotheken */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

  // Sheets (Bottom-Sheet / Dialog)
  function openSheet(id) {
    const s = document.getElementById('sheet-' + id);
    if (!s) return;
    s.hidden = false;
    document.body.style.overflow = 'hidden';
    // Vorausgewähltes Fahrzeug in der Leiste sichtbar machen
    $('.seg-scroll .seg-btn.on', s)?.scrollIntoView({ block: 'nearest', inline: 'center' });
  }
  function closeSheets() {
    $$('.sheet').forEach(s => (s.hidden = true));
    document.body.style.overflow = '';
  }
  document.addEventListener('click', e => {
    const opener = e.target.closest('[data-sheet]');
    if (opener) { e.preventDefault(); openSheet(opener.dataset.sheet); return; }
    if (e.target.closest('[data-close]')) { e.preventDefault(); closeSheets(); return; }
    const row = e.target.closest('tr[data-href]');
    if (row && !e.target.closest('a,button,input')) location.href = row.dataset.href;
    const copy = e.target.closest('[data-copy]');
    if (copy) {
      navigator.clipboard?.writeText(copy.dataset.copy).then(() => { copy.classList.add('on'); setTimeout(() => copy.classList.remove('on'), 1200); });
    }
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeSheets(); closeMenus(); } });

  // Mini-Menüs in Listen (details.li-menu): nur eins offen, Klick daneben schließt
  function closeMenus(except) { $$('details.li-menu[open]').forEach(d => d !== except && (d.open = false)); }
  document.addEventListener('click', e => closeMenus(e.target.closest('details.li-menu')));

  // Schnell-Eintrag: Fahrzeugauswahl setzt Ziel-Links
  const qa = $('#qa-vehicles');
  function updateQa() {
    const on = $('.seg-btn.on', qa);
    if (!on) return;
    const vid = on.dataset.vid, motor = on.dataset.motor === '1', bike = on.dataset.bike === '1';
    $$('.qa-item').forEach(a => {
      a.href = a.dataset.href.replace('__V__', vid);
      // Fahrrad: „Service“ statt „Tanken“, damit das Raster vollständig bleibt
      if (a.hasAttribute('data-bike-only')) a.hidden = !bike;
      a.hidden = a.hasAttribute('data-motor-only') ? bike : a.hidden;
      a.classList.toggle('disabled', a.hasAttribute('data-motor-only') && !motor);
    });
  }
  if (qa) {
    qa.addEventListener('click', e => {
      const b = e.target.closest('.seg-btn'); if (!b) return;
      $$('.seg-btn', qa).forEach(x => x.classList.toggle('on', x === b));
      updateQa();
    });
    updateQa();
  }

  // Filterleisten: Auswahl sofort anwenden
  $$('.filters select').forEach(s => s.addEventListener('change', () => s.form.submit()));

  // Löschen bestätigen
  document.addEventListener('submit', e => {
    const f = e.target.closest('form[data-confirm]');
    if (f && !confirm(f.dataset.confirm)) e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]:not([data-keep])');
    if (btn && !e.defaultPrevented) setTimeout(() => (btn.disabled = true), 0);
  });

  // Toasts ausblenden
  $$('.toast').forEach((t, i) => setTimeout(() => { t.classList.add('out'); setTimeout(() => t.remove(), 400); }, 3800 + i * 400));

  // Topbar-Trennlinie beim Scrollen
  const onScroll = () => document.body.classList.toggle('scrolled', window.scrollY > 4);
  window.addEventListener('scroll', onScroll, { passive: true }); onScroll();

  // Theme sofort umschalten (Einstellungen)
  $$('input[name="theme"]').forEach(r => r.addEventListener('change', () => { document.documentElement.dataset.theme = r.value; }));

  // Tankformular: Gesamtpreis / Literpreis gegenseitig berechnen
  const parse = v => { v = (v || '').trim().replace(/\s|€/g, ''); if (v.includes(',')) v = v.replace(/\./g, '').replace(',', '.'); const n = parseFloat(v); return isNaN(n) ? null : n; };
  const fmt = (n, d) => n.toFixed(d).replace('.', ',');
  const fuelForm = $('form[data-fuel]');
  if (fuelForm) {
    const q = $('[name="quantity"]', fuelForm), t = $('[name="total"]', fuelForm), p = $('[name="ppu"]', fuelForm);
    let last = 'total';
    t.addEventListener('input', () => (last = 'total'));
    p.addEventListener('input', () => (last = 'ppu'));
    const calc = () => {
      const qq = parse(q.value), tt = parse(t.value), pp = parse(p.value);
      if (!qq) return;
      if (last === 'ppu' && pp) t.value = fmt(qq * pp, 2);
      else if (tt) p.value = fmt(tt / qq, 3);
    };
    [q, t, p].forEach(el => el.addEventListener('change', calc));
  }

  // Frist-Vorlagen: Titel & Intervall vorbelegen
  const kind = $('#reminder-kind');
  if (kind) {
    kind.addEventListener('change', () => {
      const o = kind.selectedOptions[0];
      const title = $('[name="title"]'), im = $('[name="interval_months"]'), ik = $('[name="interval_km"]');
      if (title && (!title.value || title.dataset.auto === '1')) { title.value = o.textContent; title.dataset.auto = '1'; }
      if (im && o.dataset.months !== undefined && !im.value) im.value = o.dataset.months;
      if (ik && o.dataset.km !== undefined && !ik.value) ik.value = o.dataset.km;
    });
    $('[name="title"]')?.addEventListener('input', e => (e.target.dataset.auto = '0'));
  }

  // Teile-Kategorie: Laufleistung vorschlagen
  const pc = $('#part-cat');
  if (pc) pc.addEventListener('change', () => {
    const l = $('[name="limit_km"]'); const km = pc.selectedOptions[0].dataset.km;
    if (l && !l.value && km) l.value = km;
  });

  // Serviceheft: Arbeiten passend zur Art zeigen, Felder je nach Status
  const sk = $('#svc-kind');
  if (sk) {
    const form = sk.closest('form'), next = $('#svc-next');
    const upd = () => {
      $$('[data-tasks]', form).forEach(f => {
        const on = f.dataset.tasks === sk.value;
        f.hidden = !on;
        $$('input', f).forEach(i => (i.disabled = !on));
      });
      const st = ($('[name="status"]:checked', form) || {}).value;
      $$('[data-when]', form).forEach(el => (el.hidden = el.dataset.when !== st));
      const shop = $('[name="done_by"]:checked', form);
      const ws = $('[name="workshop"]', form).closest('.field');
      if (ws) ws.hidden = shop && shop.value === 'selbst';
    };
    sk.addEventListener('change', () => {
      if (next && !next.dataset.touched) next.value = sk.selectedOptions[0].dataset.months || '0';
      upd();
    });
    next?.addEventListener('change', () => (next.dataset.touched = '1'));
    form.addEventListener('change', upd);
    upd();
  }

  // Fahrzeugformular: nur die Felder des gewählten Typs zeigen, Platzhalter & Beschriftungen anpassen
  const vt = $('#vehicle-type');
  if (vt) {
    const form = vt.closest('form');
    const json = s => { try { return JSON.parse(s); } catch (e) { return {}; } };
    const upd = () => {
      const t = vt.value;
      $$('[data-types]', form).forEach(el => {
        const on = el.dataset.types.split(' ').includes(t);
        el.hidden = !on;
        $$('input, select, textarea', el).forEach(i => (i.disabled = !on));
      });
      $$('[data-ph]', form).forEach(i => { const m = json(i.dataset.ph); if (m[t]) i.placeholder = m[t]; });
      $$('[data-lbl]', form).forEach(l => { const m = json(l.dataset.lbl); if (m[t]) l.textContent = m[t]; });
    };
    vt.addEventListener('change', upd); upd();
    // Tankinhalt in l bzw. kWh je nach Antrieb
    const ft = $('#fuel-type'), suf = $('[name="tank_l"]', form)?.parentElement.querySelector('.suffix');
    if (ft && suf) ft.addEventListener('change', () => (suf.textContent = ft.value === 'elektro' ? 'kWh' : 'l'));
  }

  // Formular sofort absenden (z. B. Design-Auswahl)
  $$('[data-autosubmit]').forEach(i => i.addEventListener('change', () => i.form.submit()));

  // Kilometer: Kilometerstand oder Fahrt erfassen
  $$('[data-odo-mode]').forEach(r => r.addEventListener('change', () => {
    $('#m-trip').hidden = r.value !== 'trip';
    $('#m-km').hidden = r.value === 'trip';
  }));

  // Kostenformular: „Wiederholen bis“ nur bei Wiederholung, Aufteilen in Positionen
  if ($('.js-repeat-until')) (()=>{const s=document.querySelector('select[name=repeat_months]'),u=document.querySelector('.js-repeat-until');const f=()=>{u.hidden=s.value==='0'};s.addEventListener('change',f);f();})();
  if ($('.js-items')) (()=>{
    const $ = q => document.querySelector(q), list = $('.items'), box = $('.js-items'), split = $('.js-split'), cat = $('.js-cat'),
      amount = $('input[name=amount]'), amountLabel = amount.closest('.field').querySelector('.label'), title = $('input[name=title]');
    const parse = v => { v = v.replace(/[\s€]/g, ''); if (v.includes(',')) v = v.replace(/\./g, '').replace(',', '.'); return parseFloat(v) || 0; };
    const add = (it = {}) => {
      list.append($('#item-tpl').content.cloneNode(true));
      const row = list.lastElementChild;
      if (it.category) row.querySelector('select').value = it.category;
      if (it.title) row.querySelector('input[name="items[title][]"]').value = it.title;
      if (it.amount) row.querySelector('input[name="items[amount][]"]').value = it.amount;
      return row;
    };
    const sync = () => {
      const on = list.children.length > 0;
      box.hidden = !on; split.hidden = on; cat.hidden = on;
      amount.readOnly = on; amountLabel.textContent = on ? 'Gesamtbetrag' : 'Betrag';
      if (on) amount.value = [...list.querySelectorAll('input[name="items[amount][]"]')].reduce((s, i) => s + parse(i.value), 0).toFixed(2).replace('.', ',');
    };
    split.querySelector('button').addEventListener('click', () => {
      const c = document.querySelector('input[name=category]:checked');
      add({category: c && c.value, title: title.value, amount: amount.value});
      add().querySelector('input[name="items[title][]"]').focus();
      title.value = '';
      sync();
    });
    $('.js-add-item').addEventListener('click', () => { add().querySelector('select').focus(); sync(); });
    list.addEventListener('input', sync);
    list.addEventListener('click', e => { const b = e.target.closest('.js-del-item'); if (b) { b.closest('.item-row').remove(); sync(); } });
    sync();
  })();

  // Service Worker für App-Installation & schnellen Start
  if ('serviceWorker' in navigator && location.protocol === 'https:') {
    navigator.serviceWorker.register((document.querySelector('link[rel=manifest]')?.href || '').replace('manifest.webmanifest', 'sw.js')).catch(() => {});
  }
})();
