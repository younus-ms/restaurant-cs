'use strict';
const test = require('node:test');
const assert = require('node:assert');
const http = require('node:http');
const { DB } = require('../src/db');
const { createServer } = require('../src/server');

function boot(db) {
  return new Promise((res) => { const s = createServer(db).listen(0, '127.0.0.1', () => res({ s, base: 'http://127.0.0.1:' + s.address().port })); });
}
async function call(base, path, method, body, cookie) {
  const r = await fetch(base + path, { method: method || 'GET', headers: Object.assign(body || method ? { 'content-type': 'application/json' } : {}, cookie ? { cookie } : {}), body: body ? JSON.stringify(body) : (method && method !== 'GET' ? '{}' : undefined) });
  const d = await r.json().catch(() => ({}));
  return { status: r.status, d, cookie: (r.headers.get('set-cookie') || '').split(';')[0] };
}

test('restaurant panels are isolated; menu/ingredients/price editable per restaurant', async () => {
  const db = new DB(null); const { s, base } = await boot(db);
  try {
    assert.equal((await call(base, '/api/menu')).status, 401);
    const bad = await call(base, '/api/login', 'POST', { role: 'owner', password: 'wrong' }); assert.equal(bad.status, 401);
    const pw = db.printed.restaurants.burger;
    const l = await call(base, '/api/login', 'POST', { role: 'restaurant', restaurantId: 1, password: pw }); assert.equal(l.status, 200);
    const ck = l.cookie;
    // sees only own menu
    const menu = (await call(base, '/api/menu', 'GET', null, ck)).d.menu; assert.ok(menu.length && menu.every((m) => m.restaurantId === 1));
    // add item with ingredients and price
    const add = await call(base, '/api/menu', 'POST', { name: 'برجر مشروم', price: 110, ingredients: 'لحم\nمشروم\nجبنة سويسرية', restaurantId: 2 }, ck);
    assert.equal(add.d.item.restaurantId, 1);                                  // body restaurantId ignored
    assert.deepEqual(add.d.item.ingredients, ['لحم', 'مشروم', 'جبنة سويسرية']);
    // edit price + ingredients
    const up = await call(base, '/api/menu/' + add.d.item.id, 'PUT', { price: 120, ingredients: ['لحم', 'مشروم'] }, ck);
    assert.equal(up.d.item.price, 120); assert.equal(up.d.item.ingredients.length, 2);
    // cannot touch another restaurant's item
    const other = db.data.menu.find((m) => m.restaurantId === 2);
    assert.equal((await call(base, '/api/menu/' + other.id, 'PUT', { price: 1 }, ck)).status, 404);
    assert.equal((await call(base, '/api/menu/' + other.id, 'DELETE', null, ck)).status, 404);
    assert.equal((await call(base, '/api/customers', 'GET', null, ck)).status, 403);
    assert.equal((await call(base, '/api/settings', 'GET', null, ck)).status, 403);
    assert.equal((await call(base, '/api/menu', 'POST', { name: 'x', price: -5 }, ck)).status, 400);
    // bot uses the new item and price immediately
    const st = await call(base, '/api/chat/start', 'POST', { phone: '01000000001' });
    const m = await call(base, '/api/chat/message', 'POST', { session: st.d.session, text: 'برجر مشروم' });
    assert.match(m.d.replies[0].text, /120/);
    // restaurant sees only its own orders, phone masked
    await call(base, '/api/chat/message', 'POST', { session: st.d.session, text: 'خلاص' });
    await call(base, '/api/chat/message', 'POST', { session: st.d.session, text: '1' });
    await call(base, '/api/chat/message', 'POST', { session: st.d.session, text: 'كاش' });
    await call(base, '/api/chat/message', 'POST', { session: st.d.session, text: 'أيوه' });
    const o1 = (await call(base, '/api/orders', 'GET', null, ck)).d.orders; assert.equal(o1.length, 1); assert.match(o1[0].phone, /\*\*\*\*/);
    const l2 = await call(base, '/api/login', 'POST', { role: 'restaurant', restaurantId: 2, password: db.printed.restaurants.grill });
    assert.equal((await call(base, '/api/orders', 'GET', null, l2.cookie)).d.orders.length, 0);
    // owner sees everything, full phone
    const lo = await call(base, '/api/login', 'POST', { role: 'owner', password: db.printed.owner });
    const oo = (await call(base, '/api/orders', 'GET', null, lo.cookie)).d.orders; assert.equal(oo[0].phone, '01000000001');
    assert.equal((await call(base, '/api/me', 'GET', null, lo.cookie)).d.role, 'owner');
  } finally { s.close(); }
});

test('complaint visible to the right restaurant only; owner manages handoff and replies', async () => {
  const db = new DB(null); const { s, base } = await boot(db);
  try {
    const st = await call(base, '/api/chat/start', 'POST', { phone: '01000000001' });
    const say = (t) => call(base, '/api/chat/message', 'POST', { session: st.d.session, text: t });
    for (const t of ['بطاطس', 'خلاص', '1', 'كاش', 'أيوه', 'عندي شكوى', 'الأكل وصل بارد وناقص صنف']) await say(t);
    const lo = (await call(base, '/api/login', 'POST', { role: 'owner', password: db.printed.owner })).cookie;
    const r1 = await call(base, '/api/login', 'POST', { role: 'restaurant', restaurantId: 1, password: db.printed.restaurants.burger });
    const r2 = await call(base, '/api/login', 'POST', { role: 'restaurant', restaurantId: 2, password: db.printed.restaurants.grill });
    assert.equal((await call(base, '/api/feedback', 'GET', null, r1.cookie)).d.feedback.length, 1);
    assert.equal((await call(base, '/api/feedback', 'GET', null, r2.cookie)).d.feedback.length, 0);
    await say('كلمني موظف');
    const fb = (await call(base, '/api/feedback', 'GET', null, lo)).d.feedback; assert.equal(fb.length, 2);
    assert.equal((await call(base, '/api/feedback', 'GET', null, r1.cookie)).d.feedback.length, 1); // handoff tickets are owner-only
    const conv = (await call(base, '/api/conversations', 'GET', null, lo)).d.conversations[0]; assert.equal(conv.handoff, true);
    await call(base, '/api/conversations/' + conv.id + '/reply', 'POST', { text: 'أهلاً، معاك أحمد من خدمة العملاء' }, lo);
    const poll = await call(base, '/api/chat/poll?session=' + st.d.session + '&after=0');
    assert.match(poll.d.staff[0], /أحمد/);
  } finally { s.close(); }
});

test('customer export and erasure', async () => {
  const db = new DB(null); const { s, base } = await boot(db);
  try {
    const lo = (await call(base, '/api/login', 'POST', { role: 'owner', password: db.printed.owner })).cookie;
    const ex = await call(base, '/api/customers/1/export', 'GET', null, lo); assert.equal(ex.d.customer.name, 'سامي حسن');
    assert.equal((await call(base, '/api/customers/1', 'DELETE', null, lo)).status, 200);
    assert.equal((await call(base, '/api/customers', 'GET', null, lo)).d.customers.find((c) => c.id === 1), undefined);
  } finally { s.close(); }
});

test('LLM hook: model output is validated; bot falls back when model is down', async () => {
  const fake = http.createServer((req, res) => {
    let b = ''; req.on('data', (c) => (b += c)); req.on('end', () => {
      if (req.url === '/api/tags') { res.end(JSON.stringify({ models: [{ name: 'x' }] })); return; }
      const user = JSON.parse(b).messages[1].content;
      const out = /جوعان/.test(user) ? { intent: 'add', items: [{ id: 4, qty: 2 }, { id: 9999, qty: 1 }], without: '' } : { intent: 'unknown', items: [] };
      res.setHeader('content-type', 'application/json'); res.end(JSON.stringify({ message: { content: JSON.stringify(out) } }));
    });
  });
  await new Promise((r) => fake.listen(0, '127.0.0.1', r));
  const db = new DB(null); const { s, base } = await boot(db);
  try {
    db.data.settings.llm = { enabled: true, mode: 'fallback', url: 'http://127.0.0.1:' + fake.address().port, model: 'x', timeoutMs: 3000 };
    const st = await call(base, '/api/chat/start', 'POST', { phone: '01000000001' });
    const m = await call(base, '/api/chat/message', 'POST', { session: st.d.session, text: 'انا جوعان اوي' });
    assert.match(m.d.replies[0].text, /2 × بطاطس/); assert.doesNotMatch(m.d.replies[0].text, /9999/);
    db.data.settings.llm.url = 'http://127.0.0.1:1';
    const m2 = await call(base, '/api/chat/message', 'POST', { session: st.d.session, text: 'انا جوعان اوي' });
    assert.match(m2.d.replies[0].text, /مفهمتش/);
    const lo = (await call(base, '/api/login', 'POST', { role: 'owner', password: db.printed.owner })).cookie;
    db.data.settings.llm.url = 'http://127.0.0.1:' + fake.address().port;
    const pg = await call(base, '/api/llm/test', 'POST', {}, lo); assert.equal(pg.d.ok, true);
  } finally { s.close(); fake.close(); }
});

test('static files and path traversal', async () => {
  const db = new DB(null); const { s, base } = await boot(db);
  try {
    assert.equal((await fetch(base + '/')).status, 200); assert.equal((await fetch(base + '/admin')).status, 200);
    assert.equal((await fetch(base + '/..%2fsrc%2fseed.js')).status, 404);
    assert.equal((await fetch(base + '/../package.json')).status, 404);
  } finally { s.close(); }
});
