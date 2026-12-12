'use strict';
const http = require('http');
const fs = require('fs');
const path = require('path');
const crypto = require('crypto');
const { DB } = require('./db');
const bot = require('./bot');
const llm = require('./llm');
const { norm, normPhone, maskPhone, hashPassword, checkPassword, randomPassword, token } = require('./util');

const PUBLIC = path.join(__dirname, '..', 'public');
const MIME = { '.html': 'text/html; charset=utf-8', '.js': 'text/javascript; charset=utf-8', '.css': 'text/css; charset=utf-8', '.svg': 'image/svg+xml', '.json': 'application/json' };

function createServer(db) {
  const sessions = new Map(); // admin token -> {role, restaurantId, exp}
  const fails = new Map(); // ip -> [timestamps]
  const chatRate = new Map();

  const send = (res, code, obj, headers) => {
    const body = typeof obj === 'string' ? obj : JSON.stringify(obj);
    res.writeHead(code, Object.assign({
      'content-type': typeof obj === 'string' ? 'text/plain; charset=utf-8' : 'application/json; charset=utf-8',
      'x-content-type-options': 'nosniff', 'cache-control': 'no-store',
    }, headers || {}));
    res.end(body);
  };
  const readBody = (req) => new Promise((resolve, reject) => {
    let b = '';
    req.on('data', (c) => { b += c; if (b.length > 100000) { reject(new Error('too large')); req.destroy(); } });
    req.on('end', () => { try { resolve(b ? JSON.parse(b) : {}); } catch (e) { reject(new Error('bad json')); } });
  });
  const cookie = (req, name) => {
    const m = String(req.headers.cookie || '').match(new RegExp('(?:^|; )' + name + '=([^;]+)'));
    return m ? m[1] : null;
  };
  const auth = (req) => {
    const t = cookie(req, 'sid'); const s = t && sessions.get(t);
    if (!s || s.exp < Date.now()) return null;
    return s;
  };
  const arr = (v) => (Array.isArray(v) ? v : String(v || '').split(/[\n,،]/)).map((x) => String(x).trim()).filter(Boolean).slice(0, 40).map((x) => x.slice(0, 60));

  function menuView(m) { return { id: m.id, restaurantId: m.restaurantId, category: m.category, name: m.name, price: m.price, ingredients: m.ingredients, aliases: m.aliases, available: m.available }; }
  function orderView(o, role) {
    const x = Object.assign({}, o);
    if (role === 'restaurant') x.phone = maskPhone(o.phone);
    return x;
  }
  function customerView(c) { return { id: c.id, phone: c.phone, name: c.name, addresses: c.addresses, createdAt: c.createdAt }; }

  function rid(s, q, body) {
    if (s.role === 'restaurant') return s.restaurantId;
    const v = parseInt((q && q.get('restaurantId')) || (body && body.restaurantId), 10);
    return db.restaurant(v) ? v : null;
  }
  const ownerOnly = (s, res) => { if (s.role !== 'owner') { send(res, 403, { error: 'owner only' }); return false; } return true; };

  async function api(req, res, url) {
    const p = url.pathname; const q = url.searchParams; const method = req.method;
    const ip = req.socket.remoteAddress;

    // ---------- public chat
    if (p === '/api/chat/demo-phones' && method === 'GET') {
      if (!db.data.settings.demoMode) return send(res, 200, { phones: [] });
      return send(res, 200, { group: db.data.settings.groupName, phones: db.data.customers.filter((c) => !c.deleted).map((c) => ({ phone: c.phone, name: c.name })) });
    }
    if (p === '/api/chat/start' && method === 'POST') {
      const b = await readBody(req);
      const phone = normPhone(b.phone);
      if (!/^01\d{9}$/.test(phone)) return send(res, 400, { error: 'رقم الموبايل غير صحيح (مثال 01000000001)' });
      const session = token();
      const conv = bot.newConversation(db, session, phone);
      const replies = bot.start(db, conv); db.save();
      return send(res, 200, { session, replies, group: db.data.settings.groupName });
    }
    if (p === '/api/chat/message' && method === 'POST') {
      const b = await readBody(req);
      const conv = db.data.conversations.find((c) => c.session === b.session && b.session);
      if (!conv) return send(res, 404, { error: 'session' });
      const now = Date.now(); const arrv = (chatRate.get(conv.session) || []).filter((t) => now - t < 60000);
      if (arrv.length >= 30) return send(res, 429, { error: 'كتير، استنى شوية' });
      arrv.push(now); chatRate.set(conv.session, arrv);
      const replies = await bot.handle(db, conv, b.text);
      return send(res, 200, { replies, handoff: conv.handoff, n: conv.messages.length });
    }
    if (p === '/api/chat/poll' && method === 'GET') {
      const conv = db.data.conversations.find((c) => c.session === q.get('session') && q.get('session'));
      if (!conv) return send(res, 404, { error: 'session' });
      const after = parseInt(q.get('after') || '0', 10);
      return send(res, 200, { staff: conv.messages.slice(after).filter((m) => m.role === 'staff').map((m) => m.text), n: conv.messages.length });
    }

    // ---------- admin auth
    if (p === '/api/login' && method === 'POST') {
      const b = await readBody(req);
      const now = Date.now(); const f = (fails.get(ip) || []).filter((t) => now - t < 600000);
      if (f.length >= 5) return send(res, 429, { error: 'محاولات كتير. جرّب بعد 10 دقايق.' });
      let sess = null;
      if (b.role === 'owner' && checkPassword(b.password, db.data.settings.ownerPasswordHash)) sess = { role: 'owner' };
      else if (b.role === 'restaurant') {
        const r = db.restaurant(parseInt(b.restaurantId, 10));
        if (r && r.active && checkPassword(b.password, r.passwordHash)) sess = { role: 'restaurant', restaurantId: r.id };
      }
      if (!sess) { f.push(now); fails.set(ip, f); return send(res, 401, { error: 'بيانات الدخول غير صحيحة' }); }
      const t = token(); sess.exp = now + 8 * 3600000; sessions.set(t, sess);
      return send(res, 200, { ok: true, role: sess.role }, { 'set-cookie': `sid=${t}; HttpOnly; SameSite=Strict; Path=/; Max-Age=28800` });
    }
    if (p === '/api/restaurants-public' && method === 'GET') {
      return send(res, 200, { restaurants: db.data.restaurants.filter((r) => r.active).map((r) => ({ id: r.id, name: r.name })) });
    }
    const s = auth(req);
    if (!s) return send(res, 401, { error: 'auth' });
    if (method !== 'GET' && !String(req.headers['content-type'] || '').startsWith('application/json')) return send(res, 415, { error: 'json only' });

    if (p === '/api/logout' && method === 'POST') { sessions.delete(cookie(req, 'sid')); return send(res, 200, { ok: true }, { 'set-cookie': 'sid=; Max-Age=0; Path=/' }); }
    if (p === '/api/me') {
      const r = s.role === 'restaurant' ? db.restaurant(s.restaurantId) : null;
      return send(res, 200, { role: s.role, restaurant: r ? { id: r.id, name: r.name } : null, group: db.data.settings.groupName, currency: db.data.settings.currency });
    }

    // ---------- menu (restaurant-scoped)
    if (p === '/api/menu' && method === 'GET') {
      const id = rid(s, q);
      const list = db.data.menu.filter((m) => (s.role === 'restaurant' ? m.restaurantId === id : (id ? m.restaurantId === id : true)));
      return send(res, 200, { menu: list.map(menuView) });
    }
    const validateItem = (b, partial) => {
      const o = {};
      if (!partial || b.name !== undefined) { o.name = String(b.name || '').trim().slice(0, 80); if (!o.name) return { error: 'الاسم مطلوب' }; }
      if (!partial || b.price !== undefined) { o.price = Number(b.price); if (!isFinite(o.price) || o.price < 0 || o.price > 100000) return { error: 'سعر غير صحيح' }; }
      if (b.category !== undefined || !partial) o.category = String(b.category || 'عام').trim().slice(0, 40);
      if (b.ingredients !== undefined || !partial) o.ingredients = arr(b.ingredients);
      if (b.aliases !== undefined || !partial) o.aliases = arr(b.aliases);
      if (b.available !== undefined) o.available = !!b.available;
      return { o };
    };
    if (p === '/api/menu' && method === 'POST') {
      const b = await readBody(req); const id = rid(s, q, b);
      if (!id) return send(res, 400, { error: 'اختر المطعم' });
      const v = validateItem(b, false); if (v.error) return send(res, 400, v);
      const item = Object.assign({ id: db.nextId('menu'), restaurantId: id, available: true }, v.o);
      db.data.menu.push(item); db.save();
      return send(res, 200, { item: menuView(item) });
    }
    let m = p.match(/^\/api\/menu\/(\d+)$/);
    if (m) {
      const item = db.menuItem(parseInt(m[1], 10));
      if (!item || (s.role === 'restaurant' && item.restaurantId !== s.restaurantId)) return send(res, 404, { error: 'not found' });
      if (method === 'PUT') {
        const b = await readBody(req); const v = validateItem(b, true); if (v.error) return send(res, 400, v);
        Object.assign(item, v.o); db.save(); return send(res, 200, { item: menuView(item) });
      }
      if (method === 'DELETE') { db.data.menu = db.data.menu.filter((x) => x !== item); db.save(); return send(res, 200, { ok: true }); }
    }

    // ---------- orders (scoped)
    if (p === '/api/orders' && method === 'GET') {
      let list = db.data.orders;
      if (s.role === 'restaurant') list = list.filter((o) => o.restaurantId === s.restaurantId);
      else if (q.get('restaurantId')) list = list.filter((o) => o.restaurantId === parseInt(q.get('restaurantId'), 10));
      return send(res, 200, { orders: list.slice(-200).reverse().map((o) => orderView(o, s.role)) });
    }
    m = p.match(/^\/api\/orders\/(\d+)$/);
    if (m && method === 'PATCH') {
      const o = db.data.orders.find((x) => x.no === parseInt(m[1], 10));
      if (!o || (s.role === 'restaurant' && o.restaurantId !== s.restaurantId)) return send(res, 404, { error: 'not found' });
      const b = await readBody(req);
      if (!['new', 'preparing', 'out', 'delivered', 'cancelled'].includes(b.status)) return send(res, 400, { error: 'status' });
      o.status = b.status; o.history.push({ status: b.status, at: Date.now() }); db.save();
      return send(res, 200, { order: orderView(o, s.role) });
    }
    if (p === '/api/restaurant' && method === 'PUT' && s.role === 'restaurant') {
      const b = await readBody(req); const r = db.restaurant(s.restaurantId);
      if (b.desc !== undefined) r.desc = String(b.desc).slice(0, 120);
      if (b.newPassword) {
        if (!checkPassword(b.oldPassword, r.passwordHash)) return send(res, 400, { error: 'كلمة المرور الحالية غير صحيحة' });
        if (String(b.newPassword).length < 8) return send(res, 400, { error: 'كلمة المرور 8 أحرف على الأقل' });
        r.passwordHash = hashPassword(b.newPassword);
      }
      db.save(); return send(res, 200, { ok: true });
    }

    // ---------- feedback (owner: all; restaurant: only items about its own orders, phone hidden)
    if (p === '/api/feedback' && method === 'GET') {
      let list = db.data.feedback;
      if (s.role === 'restaurant') list = list.filter((f) => f.restaurantId === s.restaurantId && f.type !== 'handoff').map((f) => Object.assign({}, f, { phone: maskPhone(f.phone) }));
      return send(res, 200, { feedback: list.slice(-200).reverse() });
    }
    m = p.match(/^\/api\/feedback\/(\d+)$/);
    if (m && method === 'PATCH') {
      const f = db.data.feedback.find((x) => x.id === parseInt(m[1], 10));
      if (!f || (s.role === 'restaurant' && f.restaurantId !== s.restaurantId)) return send(res, 404, { error: 'not found' });
      const b = await readBody(req);
      if (!['open', 'in_progress', 'resolved'].includes(b.status)) return send(res, 400, { error: 'status' });
      f.status = b.status; db.save(); return send(res, 200, { ok: true });
    }

    // ---------- owner only below
    if (!ownerOnly(s, res)) return;

    if (p === '/api/stats') {
      const today = new Date(); today.setHours(0, 0, 0, 0);
      const o = db.data.orders.filter((x) => x.createdAt >= today.getTime() && x.status !== 'cancelled');
      return send(res, 200, { ordersToday: o.length, revenueToday: o.reduce((a, x) => a + x.total, 0), customers: db.data.customers.filter((c) => !c.deleted).length, openOrders: db.data.orders.filter((x) => ['new', 'preparing', 'out'].includes(x.status)).length, handoffs: db.data.conversations.filter((c) => c.handoff).length, openFeedback: db.data.feedback.filter((f) => f.status === 'open').length });
    }
    if (p === '/api/restaurants') {
      if (method === 'GET') return send(res, 200, { restaurants: db.data.restaurants.map((r) => ({ id: r.id, name: r.name, desc: r.desc, active: r.active })) });
      if (method === 'POST') {
        const b = await readBody(req); const name = String(b.name || '').trim().slice(0, 60);
        if (!name) return send(res, 400, { error: 'الاسم مطلوب' });
        const pw = randomPassword();
        const r = { id: db.nextId('restaurant'), name, slug: 'r' + Date.now(), desc: String(b.desc || '').slice(0, 120), active: true, passwordHash: hashPassword(pw) };
        db.data.restaurants.push(r); db.save();
        return send(res, 200, { restaurant: { id: r.id, name: r.name }, password: pw, note: 'احفظ كلمة المرور الآن، لن تظهر مرة أخرى' });
      }
    }
    m = p.match(/^\/api\/restaurants\/(\d+)(\/reset-password)?$/);
    if (m) {
      const r = db.restaurant(parseInt(m[1], 10)); if (!r) return send(res, 404, { error: 'not found' });
      if (m[2] && method === 'POST') { const pw = randomPassword(); r.passwordHash = hashPassword(pw); db.save(); return send(res, 200, { password: pw, note: 'كلمة مرور جديدة، تظهر مرة واحدة' }); }
      if (method === 'PUT') { const b = await readBody(req); if (b.name) r.name = String(b.name).slice(0, 60); if (b.desc !== undefined) r.desc = String(b.desc).slice(0, 120); if (b.active !== undefined) r.active = !!b.active; db.save(); return send(res, 200, { ok: true }); }
    }

    // customers
    if (p === '/api/customers' && method === 'GET') return send(res, 200, { customers: db.data.customers.filter((c) => !c.deleted).map(customerView) });
    const cleanAddresses = (list) => (Array.isArray(list) ? list : []).slice(0, 10).map((a, i) => ({
      id: a.id || db.nextId('address'), label: String(a.label || '').slice(0, 30), text: String(a.text || '').slice(0, 200), area: String(a.area || '').slice(0, 40), isDefault: !!a.isDefault,
    })).filter((a) => a.text);
    if (p === '/api/customers' && method === 'POST') {
      const b = await readBody(req); const phone = normPhone(b.phone);
      if (!/^01\d{9}$/.test(phone)) return send(res, 400, { error: 'رقم غير صحيح' });
      if (db.customerByPhone(phone)) return send(res, 409, { error: 'الرقم مسجل بالفعل' });
      const name = String(b.name || '').trim().slice(0, 60); if (!name) return send(res, 400, { error: 'الاسم مطلوب' });
      const c = { id: db.nextId('customer'), phone, name, addresses: cleanAddresses(b.addresses), createdAt: Date.now() };
      db.data.customers.push(c); db.save(); return send(res, 200, { customer: customerView(c) });
    }
    m = p.match(/^\/api\/customers\/(\d+)(\/export)?$/);
    if (m) {
      const c = db.data.customers.find((x) => x.id === parseInt(m[1], 10) && !x.deleted); if (!c) return send(res, 404, { error: 'not found' });
      if (m[2]) return send(res, 200, { customer: customerView(c), orders: db.data.orders.filter((o) => o.phone === c.phone), conversations: db.data.conversations.filter((v) => v.phone === c.phone) });
      if (method === 'PUT') {
        const b = await readBody(req);
        if (b.name !== undefined) c.name = String(b.name).trim().slice(0, 60) || c.name;
        if (b.phone !== undefined) { const ph = normPhone(b.phone); if (!/^01\d{9}$/.test(ph)) return send(res, 400, { error: 'رقم غير صحيح' }); if (ph !== c.phone && db.customerByPhone(ph)) return send(res, 409, { error: 'الرقم مسجل بالفعل' }); c.phone = ph; }
        if (b.addresses !== undefined) c.addresses = cleanAddresses(b.addresses);
        db.save(); return send(res, 200, { customer: customerView(c) });
      }
      if (method === 'DELETE') {
        // Right to erasure: remove the customer, anonymise their orders, delete their chats.
        db.data.customers = db.data.customers.filter((x) => x !== c);
        for (const o of db.data.orders) if (o.phone === c.phone) { o.phone = maskPhone(o.phone); o.name = 'عميل محذوف'; o.customerId = null; o.address = { text: '(محذوف)', area: o.address.area, label: '' }; }
        db.data.conversations = db.data.conversations.filter((v) => v.phone !== c.phone);
        db.save(); return send(res, 200, { ok: true });
      }
    }

    // conversations
    if (p === '/api/conversations' && method === 'GET') {
      return send(res, 200, { conversations: db.data.conversations.slice(-100).reverse().map((c) => ({ id: c.id, phone: c.phone, customerId: c.customerId, handoff: c.handoff, updatedAt: c.updatedAt, count: c.messages.length, last: (c.messages.slice(-1)[0] || {}).text || '' })) });
    }
    m = p.match(/^\/api\/conversations\/(\d+)(\/reply)?$/);
    if (m) {
      const c = db.data.conversations.find((x) => x.id === parseInt(m[1], 10)); if (!c) return send(res, 404, { error: 'not found' });
      if (m[2] && method === 'POST') { const b = await readBody(req); const t = String(b.text || '').slice(0, 500); if (!t) return send(res, 400, { error: 'empty' }); bot.log(c, 'staff', t); db.save(); return send(res, 200, { ok: true }); }
      if (method === 'GET') return send(res, 200, { conversation: { id: c.id, phone: c.phone, handoff: c.handoff, messages: c.messages } });
      if (method === 'DELETE') { db.data.conversations = db.data.conversations.filter((x) => x !== c); db.save(); return send(res, 200, { ok: true }); }
    }

    // branches + settings
    if (p === '/api/branches') {
      if (method === 'GET') return send(res, 200, { branches: db.data.branches });
      if (method === 'PUT') {
        const b = await readBody(req);
        db.data.branches = (b.branches || []).slice(0, 30).map((x, i) => ({ id: x.id || db.nextId('branch'), name: String(x.name || '').slice(0, 50), areas: arr(x.areas), fee: Math.max(0, Number(x.fee) || 0), etaMinutes: Math.max(5, parseInt(x.etaMinutes, 10) || 40) })).filter((x) => x.name && x.areas.length);
        db.save(); return send(res, 200, { branches: db.data.branches });
      }
    }
    if (p === '/api/settings') {
      const st = db.data.settings;
      const view = () => ({ groupName: st.groupName, currency: st.currency, paymentMethods: st.paymentMethods, retentionDays: st.retentionDays, demoMode: st.demoMode, llm: st.llm });
      if (method === 'GET') return send(res, 200, view());
      if (method === 'PUT') {
        const b = await readBody(req);
        if (b.groupName !== undefined) st.groupName = String(b.groupName).slice(0, 60) || st.groupName;
        if (b.currency !== undefined) st.currency = String(b.currency).slice(0, 10) || st.currency;
        if (b.paymentMethods !== undefined) st.paymentMethods = arr(b.paymentMethods).slice(0, 6);
        if (b.retentionDays !== undefined) st.retentionDays = Math.max(0, Math.min(3650, parseInt(b.retentionDays, 10) || 0));
        if (b.demoMode !== undefined) st.demoMode = !!b.demoMode;
        if (b.llm) {
          const l = st.llm;
          if (b.llm.enabled !== undefined) l.enabled = !!b.llm.enabled;
          if (['fallback', 'first'].includes(b.llm.mode)) l.mode = b.llm.mode;
          if (b.llm.url) { if (!/^https?:\/\//.test(b.llm.url)) return send(res, 400, { error: 'URL غير صحيح' }); l.url = String(b.llm.url).slice(0, 200); }
          if (b.llm.model) l.model = String(b.llm.model).slice(0, 80);
        }
        if (b.newOwnerPassword) {
          if (!checkPassword(b.oldOwnerPassword, st.ownerPasswordHash)) return send(res, 400, { error: 'كلمة المرور الحالية غير صحيحة' });
          if (String(b.newOwnerPassword).length < 8) return send(res, 400, { error: 'كلمة المرور 8 أحرف على الأقل' });
          st.ownerPasswordHash = hashPassword(b.newOwnerPassword);
        }
        db.save(); return send(res, 200, view());
      }
    }
    if (p === '/api/llm/test' && method === 'POST') return send(res, 200, await llm.ping(db.data.settings));

    return send(res, 404, { error: 'not found' });
  }

  const server = http.createServer(async (req, res) => {
    try {
      const url = new URL(req.url, 'http://x');
      if (url.pathname.startsWith('/api/')) return await api(req, res, url);
      let f = url.pathname === '/' ? '/index.html' : url.pathname === '/admin' ? '/admin.html' : url.pathname;
      const full = path.normalize(path.join(PUBLIC, f));
      if (!full.startsWith(PUBLIC) || !fs.existsSync(full) || fs.statSync(full).isDirectory()) return send(res, 404, 'not found');
      res.writeHead(200, { 'content-type': MIME[path.extname(full)] || 'application/octet-stream', 'x-content-type-options': 'nosniff', 'x-frame-options': 'DENY', 'referrer-policy': 'no-referrer', 'content-security-policy': "default-src 'self'; style-src 'self' 'unsafe-inline'" });
      fs.createReadStream(full).pipe(res);
    } catch (e) {
      if (!res.headersSent) send(res, e.message === 'bad json' || e.message === 'too large' ? 400 : 500, { error: e.message === 'bad json' ? 'bad json' : 'server error' });
      if (!['bad json', 'too large'].includes(e.message)) console.error(e);
    }
  });
  return server;
}

if (require.main === module) {
  const file = process.env.DATA_FILE || path.join(__dirname, '..', 'data', 'db.json');
  const db = new DB(file);
  if (process.argv.includes('--reset-owner-password')) {
    const pw = randomPassword(); db.data.settings.ownerPasswordHash = hashPassword(pw); db.save();
    console.log('كلمة مرور المدير الجديدة:', pw); process.exit(0);
  }
  db.purgeOldConversations();
  const port = parseInt(process.env.PORT || '3100', 10);
  const host = process.env.HOST || '127.0.0.1';
  createServer(db).listen(port, host, () => {
    console.log(`\n✅ النظام شغال: http://${host === '0.0.0.0' ? 'localhost' : host}:${port}   (لوحة التحكم: /admin)`);
    if (db.printed) {
      console.log('\n🔑 كلمات المرور (تظهر هذه المرة فقط، غيّرها من اللوحة):');
      console.log('   مدير المجموعة:', db.printed.owner);
      for (const r of db.data.restaurants) if (db.printed.restaurants[r.slug]) console.log('   مطعم', r.name + ':', db.printed.restaurants[r.slug]);
    }
  });
}
module.exports = { createServer };
