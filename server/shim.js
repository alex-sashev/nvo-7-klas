/* НВО 7. клас – standalone runtime.
   Gives the page the same small API it uses inside Claude (claude.use('db'|'user'|'sample')),
   backed by this site's api.php: parent login, MySQL storage, and Claude API calls on the server. */
(function () {
  'use strict';
  const API = 'api.php';
  let me = null;            // {uid,email,admin}
  let loginWait = null;     // resolves once logged in

  async function call(a, body) {
    let r;
    try {
      r = await fetch(API, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-NVO': '1' }, body: JSON.stringify(Object.assign({ a }, body || {})) });
    } catch (e) { throw { code: 'network', message: 'Няма връзка със сървъра.', srv: true }; }
    let j = null; try { j = await r.json(); } catch (e) {}
    if (!r.ok || !j || j.error) {
      const err = { code: (j && j.error) || 'http_' + r.status, message: (j && j.message) || '', srv: true };
      if (err.code === 'auth') { me = null; askLogin(); }
      if (['daily_limit', 'no_key', 'refusal'].includes(err.code) && err.message) notice(err.message);
      throw err;
    }
    return j;
  }

  /* ---------- small UI: login, account menu, notices, install ---------- */
  const css = `
  .nvo-ov{position:fixed;inset:0;z-index:9999;background:rgba(30,40,60,.55);display:flex;align-items:center;justify-content:center;padding:16px;font-family:Rubik,system-ui,sans-serif}
  .nvo-card{background:#fffdf7;border-radius:18px;max-width:380px;width:100%;padding:22px 20px;box-shadow:0 12px 40px rgba(0,0,0,.25);color:#1f2a44}
  .nvo-card h2{margin:0 0 4px;font-size:22px}.nvo-card p{margin:4px 0 12px;font-size:14px;color:#55607a}
  .nvo-card label{display:block;font-size:13px;margin:10px 0 4px;color:#55607a}
  .nvo-card input{width:100%;box-sizing:border-box;padding:11px 12px;border:1.5px solid #cfd6e6;border-radius:10px;font:inherit;font-size:16px;background:#fff}
  .nvo-card button{font:inherit;cursor:pointer;color:#1f2a44;text-transform:none;letter-spacing:normal;box-shadow:none}.nvo-card input{color:#1f2a44}
  .nvo-card .nvo-main{width:100%;margin-top:16px;padding:12px;border:0;border-radius:12px;background:#2f5bd3;color:#fff;font-weight:600;font-size:16px}
  .nvo-card .nvo-link{background:none;border:0;color:#2f5bd3;padding:6px 0;margin-top:8px;font-size:14px}
  .nvo-err{color:#c0392b;font-size:14px;min-height:18px;margin-top:8px}
  .nvo-tabs{display:flex;gap:6px;margin:10px 0 4px}.nvo-tabs button{flex:1;padding:8px;border-radius:10px;border:1.5px solid #cfd6e6;background:#fff}
  .nvo-card .nvo-tabs button.on{background:#2f5bd3;color:#fff;border-color:#2f5bd3}
  .nvo-acc{position:fixed;left:10px;bottom:10px;z-index:900;border:0;border-radius:999px;padding:7px 12px;background:rgba(255,255,255,.9);box-shadow:0 2px 10px rgba(0,0,0,.15);font:500 13px Rubik,system-ui,sans-serif;color:#1f2a44;cursor:pointer}
  .nvo-note{position:fixed;left:50%;transform:translateX(-50%);top:12px;z-index:10000;background:#1f2a44;color:#fff;padding:10px 16px;border-radius:12px;font:14px Rubik,system-ui,sans-serif;max-width:92vw;box-shadow:0 6px 20px rgba(0,0,0,.25)}
  .nvo-row{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}.nvo-row button{flex:1;min-width:140px;padding:10px;border-radius:10px;border:1.5px solid #cfd6e6;background:#fff}
  .nvo-tbl{width:100%;font-size:13px;border-collapse:collapse;margin-top:8px}.nvo-card .nvo-tbl td,.nvo-card .nvo-tbl th{padding:4px;border-bottom:1px solid #e4e8f1;text-align:left;background:none;color:#1f2a44;font-weight:500}.nvo-card .nvo-tbl th{color:#55607a}
  `;
  function el(h) { const d = document.createElement('div'); d.innerHTML = h.trim(); return d.firstChild; }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }
  function ready(f) { if (document.body) f(); else document.addEventListener('DOMContentLoaded', f); }
  ready(() => { const st = document.createElement('style'); st.textContent = css; document.head.append(st); });

  function notice(t) {
    ready(() => { const n = el('<div class="nvo-note"></div>'); n.textContent = t; document.body.append(n); setTimeout(() => n.remove(), 6000); });
  }

  function askLogin() {
    window.NVO_LOGIN = true;
    if (document.querySelector('.nvo-ov.login')) return;
    ready(() => {
      let mode = 'login';
      const ov = el(`<div class="nvo-ov login"><form class="nvo-card" autocomplete="on">
        <h2>НВО 7. клас</h2><p>Подготовка за НВО по математика и БЕЛ. Родителят влиза тук и добавя децата.</p>
        <div class="nvo-tabs"><button type="button" data-m="login" class="on">Вход</button><button type="button" data-m="reg">Нов профил</button></div>
        <label>Имейл</label><input name="email" type="email" autocomplete="username" required>
        <label>Парола</label><input name="pass" type="password" autocomplete="current-password" minlength="8" required>
        <div class="nvo-reg" hidden><label>Код за покана</label><input name="invite" autocomplete="off"></div>
        <div class="nvo-err"></div>
        <button class="nvo-main" type="submit">Влез</button>
      </form></div>`);
      const f = ov.querySelector('form'), err = ov.querySelector('.nvo-err');
      ov.querySelectorAll('[data-m]').forEach(b => b.onclick = () => {
        mode = b.dataset.m; ov.querySelectorAll('[data-m]').forEach(x => x.classList.toggle('on', x === b));
        ov.querySelector('.nvo-reg').hidden = mode !== 'reg'; f.invite.required = mode === 'reg';
        f.pass.autocomplete = mode === 'reg' ? 'new-password' : 'current-password';
        ov.querySelector('.nvo-main').textContent = mode === 'reg' ? 'Създай профил' : 'Влез'; err.textContent = '';
      });
      f.onsubmit = async e => {
        e.preventDefault(); err.textContent = ''; const btn = ov.querySelector('.nvo-main'); btn.disabled = true;
        try {
          me = await call(mode === 'reg' ? 'register' : 'login', { email: f.email.value, pass: f.pass.value, invite: f.invite.value });
          ov.remove(); window.NVO_LOGIN = false; accButton();
          if (loginWait) { loginWait(me.uid); loginWait = null; } else location.reload();
        } catch (x) { err.textContent = x.message || 'Не се получи. Опитай пак.'; }
        btn.disabled = false;
      };
      document.body.append(ov); setTimeout(() => f.email.focus(), 50);
    });
  }

  /* install (PWA) */
  let installEvt = null;
  window.addEventListener('beforeinstallprompt', e => { e.preventDefault(); installEvt = e; });
  const standalone = () => matchMedia('(display-mode: standalone)').matches || navigator.standalone;
  async function install() {
    if (installEvt) { installEvt.prompt(); await installEvt.userChoice.catch(() => {}); installEvt = null; return; }
    const ios = /iphone|ipad|ipod/i.test(navigator.userAgent);
    notice(ios ? 'На iPhone: бутон „Сподели“ (□↑) → „Добави към началния екран“.' : 'В менюто на браузъра избери „Инсталирай приложението“ / „Add to Home screen“.');
  }
  if ('serviceWorker' in navigator) addEventListener('load', () => navigator.serviceWorker.register('sw.js').catch(() => {}));

  function accButton() {
    ready(() => {
      if (document.querySelector('.nvo-acc') || !me) return;
      const b = el('<button class="nvo-acc" type="button" aria-label="Профил на родителя">👤 Профил</button>');
      b.onclick = accMenu; document.body.append(b);
    });
  }
  function closeOv(ov) { ov.remove(); }
  function accMenu() {
    const ov = el(`<div class="nvo-ov"><div class="nvo-card">
      <h2>Профил</h2><p>${esc(me.email)}</p>
      <div class="nvo-row">${standalone() ? '' : '<button data-x="inst">📲 Инсталирай</button>'}<button data-x="pw">🔑 Смени паролата</button></div>
      <div class="nvo-row">${me.admin ? '<button data-x="adm">⚙️ Сървър</button>' : ''}<button data-x="out">🚪 Изход</button></div>
      <button class="nvo-link" data-x="del" style="color:#c0392b">Изтрий профила и всички данни</button>
      <button class="nvo-link" data-x="close">Затвори</button></div></div>`);
    ov.onclick = async e => {
      const x = e.target.dataset && e.target.dataset.x; if (e.target === ov) return closeOv(ov); if (!x) return;
      if (x === 'close') closeOv(ov);
      if (x === 'inst') { closeOv(ov); install(); }
      if (x === 'out') { await call('logout').catch(() => {}); location.reload(); }
      if (x === 'pw') { closeOv(ov); pwDialog(); }
      if (x === 'adm') { closeOv(ov); adminDialog(); }
      if (x === 'del') {
        const pw = prompt('Това изтрива профила, децата и всички задачи завинаги. Въведи паролата си, за да потвърдиш:');
        if (!pw) return;
        try { await call('delete_account', { pass: pw }); location.reload(); } catch (er) { notice(er.message || 'Не се получи.'); }
      }
    };
    document.body.append(ov);
  }
  function pwDialog() {
    const ov = el(`<div class="nvo-ov"><form class="nvo-card"><h2>Смяна на парола</h2>
      <label>Сегашна парола</label><input name="old" type="password" autocomplete="current-password" required>
      <label>Нова парола (поне 8 знака)</label><input name="pass" type="password" autocomplete="new-password" minlength="8" required>
      <div class="nvo-err"></div><button class="nvo-main">Запази</button><button type="button" class="nvo-link">Отказ</button></form></div>`);
    const f = ov.querySelector('form');
    ov.querySelector('.nvo-link').onclick = () => closeOv(ov);
    f.onsubmit = async e => { e.preventDefault(); try { await call('passwd', { old: f.old.value, pass: f.pass.value }); closeOv(ov); notice('Паролата е сменена.'); } catch (x) { ov.querySelector('.nvo-err').textContent = x.message || 'Не се получи.'; } };
    document.body.append(ov);
  }
  async function adminDialog() {
    let d; try { d = await call('admin_get'); } catch (e) { notice(e.message || 'Няма достъп.'); return; }
    const rows = (d.usage || []).map(r => `<tr><td>${esc(r.email)}</td><td>${r.calls}</td><td>${Math.round((+r.in_tok + +r.out_tok) / 1000)}k</td></tr>`).join('');
    const ov = el(`<div class="nvo-ov"><form class="nvo-card" autocomplete="off"><h2>Сървър</h2>
      <p>${d.has_key ? 'Claude API ключ: въведен (' + esc(d.key_hint) + ')' : '⚠️ Няма Claude API ключ – задачите и проверките няма да работят.'}</p>
      <label>Нов Claude API ключ (sk-ant-…)</label><input name="key" type="password" autocomplete="off" placeholder="${d.has_key ? 'остави празно, за да не се сменя' : 'sk-ant-…'}">
      <label>Код за покана (за нови семейства)</label><input name="invite" value="${esc(d.invite)}">
      <label>Заявки към Claude на семейство на ден</label><input name="daily" type="number" min="1" max="2000" value="${d.daily_ai}">
      <table class="nvo-tbl"><tr><th>Семейство</th><th>Заявки 30 дни</th><th>Токени</th></tr>${rows}</table>
      <div class="nvo-err"></div><button class="nvo-main">Запази</button><button type="button" class="nvo-link">Затвори</button></form></div>`);
    const f = ov.querySelector('form');
    ov.querySelector('.nvo-link').onclick = () => closeOv(ov);
    f.onsubmit = async e => {
      e.preventDefault();
      try { await call('admin_set', { api_key: f.key.value, invite: f.invite.value, daily_ai: +f.daily.value }); f.key.value = ''; closeOv(ov); notice('Запазено.'); }
      catch (x) { ov.querySelector('.nvo-err').textContent = x.message || 'Не се получи.'; }
    };
    document.body.append(ov);
  }

  /* ---------- db: documents and live collections (polling a revision counter) ---------- */
  const subs = new Set();
  let rev = -1, polling = false;
  async function refreshSub(s) {
    try {
      const j = await call('list', { path: s.path, orderBy: s.ob, dir: s.dir, limit: s.lim });
      rev = Math.max(rev, j.rev);
      const key = JSON.stringify(j.docs);
      if (key === s.last || !subs.has(s)) return;
      s.last = key;
      s.cb({ docs: j.docs.map(d => ({ id: d.id, data: () => JSON.parse(JSON.stringify(d.data)) })) });
    } catch (e) { if (s.err && !s.ok) s.err(e); }
    s.ok = true;
  }
  const refreshAll = () => Promise.all([...subs].map(refreshSub));
  async function poll() {
    if (polling) return; polling = true;
    for (;;) {
      await new Promise(r => setTimeout(r, document.hidden ? 30000 : 5000));
      if (!subs.size || !me) continue;
      try { const j = await call('rev'); if (j.rev !== rev) { rev = j.rev; await refreshAll(); } } catch (e) {}
    }
  }
  document.addEventListener('visibilitychange', () => { if (!document.hidden && subs.size) refreshAll(); });
  async function write(a, body) { const j = await call(a, body); setTimeout(refreshAll, 0); return j; }

  function query(path, ob, dir, lim) {
    return {
      orderBy: (f, d) => query(path, f, d || 'asc', lim),
      limit: n => query(path, ob, dir, n),
      onSnapshot(cb, err) {
        const s = { path, ob, dir, lim, cb, err, last: null };
        subs.add(s); refreshSub(s); poll();
        return () => subs.delete(s);
      },
    };
  }
  const db = {
    collection: p => query(p, '', 'asc', 0),
    doc: p => ({
      set: data => write('set', { path: p, data }),
      update: data => write('update', { path: p, data }),
      delete: () => write('del', { path: p }),
    }),
  };

  /* ---------- user ---------- */
  const user = {
    async id() {
      if (me && me.uid) return me.uid;
      try { me = await call('me'); } catch (e) { me = null; }
      if (me && me.uid) { accButton(); return me.uid; }
      return new Promise(res => { loginWait = res; askLogin(); });
    },
  };

  /* ---------- sample: Claude through the server ---------- */
  async function toImage(b) {
    const okType = /^image\/(jpeg|png|webp|gif)$/.test(b.type || '');
    let blob = b;
    if (!okType || b.size > 3.5e6) {
      try {
        const bm = await createImageBitmap(b); const s = Math.min(1, 1600 / Math.max(bm.width, bm.height));
        const c = document.createElement('canvas'); c.width = Math.round(bm.width * s); c.height = Math.round(bm.height * s);
        c.getContext('2d').drawImage(bm, 0, 0, c.width, c.height);
        blob = await new Promise(r => c.toBlob(r, 'image/jpeg', .85));
      } catch (e) { blob = b; }
    }
    const data = await new Promise((res, rej) => { const fr = new FileReader(); fr.onload = () => res(String(fr.result).split(',')[1]); fr.onerror = rej; fr.readAsDataURL(blob); });
    return { media_type: blob.type || 'image/jpeg', data };
  }
  async function sample(messages, opts) {
    const j = await call('ai', { mode: 'chat', kind: 'chat', messages });
    if (opts && opts.onText) try { opts.onText({ text: j.text }); } catch (e) {}
    return { text: j.text };
  }
  sample.json = async (prompt, opts) => {
    const images = [];
    for (const f of (opts && opts.images) || []) images.push(await toImage(f));
    const kind = /^На снимката е страница/.test(prompt) || /помагало.*страница/i.test(prompt.slice(0, 400)) ? 'book' : images.length ? 'check' : 'gen';
    const j = await call('ai', { mode: 'json', prompt, images, kind });
    return j.value;
  };
  sample.limits = async () => ({ images: true });

  const mods = { db, user, sample };
  window.claude = { use: async n => { if (!mods[n]) throw { code: 'unknown_module' }; return mods[n]; } };
})();
