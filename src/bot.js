'use strict';
// Conversation engine. All facts (menu, prices, addresses, totals) come from the
// database. The optional LLM (llm.js) only helps understand the customer's words.
const { parse, findItems } = require('./nlu');
const { norm, money } = require('./util');
const llm = require('./llm');

const STATUS_AR = { new: 'تم استلام الطلب', preparing: 'قيد التحضير', out: 'خرج للتوصيل', delivered: 'تم التسليم', cancelled: 'ملغي' };

const R = (text, chips) => ({ text, chips: chips || [] });
const firstName = (n) => String(n || '').split(' ')[0];
const cur = (db) => db.data.settings.currency;
const M = (db, n) => money(n, cur(db));

function liveMenu(db) {
  const act = new Set(db.data.restaurants.filter((r) => r.active).map((r) => r.id));
  return db.data.menu.filter((m) => act.has(m.restaurantId));
}

// ---------- cart helpers
function cartGroups(db, ctx) {
  const groups = new Map();
  for (const line of ctx.cart) {
    const it = db.menuItem(line.id);
    if (!it) continue;
    if (!groups.has(it.restaurantId)) groups.set(it.restaurantId, { restaurant: db.restaurant(it.restaurantId), lines: [], sub: 0 });
    const g = groups.get(it.restaurantId);
    g.lines.push({ it, qty: line.qty, notes: line.notes || [] });
    g.sub += it.price * line.qty;
  }
  return [...groups.values()];
}
function lineText(db, l) {
  return `• ${l.qty} × ${l.it.name} = ${M(db, l.it.price * l.qty)}` + (l.notes.length ? ` (${l.notes.join('، ')})` : '');
}
function cartText(db, ctx) {
  const gs = cartGroups(db, ctx);
  if (!gs.length) return 'السلة فاضية دلوقتي.';
  return gs.map((g) => `🍽️ ${g.restaurant.name}\n` + g.lines.map((l) => lineText(db, l)).join('\n') + `\nالإجمالي: ${M(db, g.sub)}`).join('\n\n');
}
function addToCart(ctx, id, qty, note) {
  const key = (n) => (n || []).join('|');
  const notes = note ? [note] : [];
  const ex = ctx.cart.find((l) => l.id === id && key(l.notes) === key(notes));
  if (ex) ex.qty = Math.min(50, ex.qty + qty);
  else ctx.cart.push({ id, qty, notes });
}

// ---------- menu / info text
function menuText(db) {
  const live = liveMenu(db).filter((m) => m.available);
  const out = [];
  for (const r of db.data.restaurants.filter((x) => x.active)) {
    const items = live.filter((m) => m.restaurantId === r.id);
    if (!items.length) continue;
    out.push(`🍽️ ${r.name}\n` + items.map((m) => `• ${m.name} — ${M(db, m.price)}`).join('\n'));
  }
  return out.join('\n\n') || 'المنيو غير متاح حاليًا.';
}
function ingredientsText(db, it) {
  return `مكونات ${it.name} (${db.restaurant(it.restaurantId).name}): ${it.ingredients.join('، ') || 'غير مسجلة'}.\nالسعر: ${M(db, it.price)}.\nللحساسية الغذائية اسأل المطعم مباشرة، المكونات المسجلة هنا قد لا تشمل كل شيء.`;
}

// ---------- addresses
function addrLine(a) { return `${a.label ? a.label + ': ' : ''}${a.text}${a.area ? ' — ' + a.area : ''}`; }
function detectArea(db, text) {
  const t = norm(text);
  for (const b of db.data.branches) for (const a of b.areas) if (t.includes(norm(a))) return a;
  return '';
}
function allAreas(db) { return db.data.branches.flatMap((b) => b.areas); }

// ---------- conversation lifecycle
function newConversation(db, session, phone) {
  const customer = db.customerByPhone(phone);
  const conv = {
    id: db.nextId('conversation'), session, phone, customerId: customer ? customer.id : null,
    state: 'ordering', ctx: { cart: [] }, messages: [], handoff: false, createdAt: Date.now(), updatedAt: Date.now(),
  };
  db.data.conversations.push(conv);
  return conv;
}
function log(conv, role, text) { conv.messages.push({ role, text, at: Date.now() }); conv.updatedAt = Date.now(); }

function start(db, conv) {
  const c = conv.customerId ? db.data.customers.find((x) => x.id === conv.customerId) : null;
  const g = db.data.settings.groupName;
  let rs;
  if (c) {
    const last = db.data.orders.filter((o) => o.phone === conv.phone && o.status !== 'cancelled').slice(-1)[0];
    rs = R(`أهلاً ${firstName(c.name)} 👋 معاك مساعد ${g}. تحب تطلب إيه النهاردة؟`, (last ? ['المنيو', 'نفس طلبي السابق'] : ['المنيو']).concat(['شكوى أو اقتراح', 'كلمني موظف']));
  } else {
    conv.state = 'guest_name';
    rs = R(`أهلاً بيك في ${g} 👋 مش لاقيين رقمك مسجل عندنا. اسمك إيه؟`);
  }
  log(conv, 'bot', rs.text);
  return [rs];
}

// ---------- main entry
async function handle(db, conv, text) {
  text = String(text || '').slice(0, 600);
  log(conv, 'user', text);
  if (conv.handoff) {
    if (/^(ارجع|رجوع|رجعني|كمل)?\s*(لل)?بوت/.test(norm(text)) || norm(text) === 'رجوع للبوت') {
      conv.handoff = false; conv.state = 'ordering';
      const rs = R('رجعنا للمساعد الآلي 👋 تحب تطلب إيه؟', ['المنيو', 'شكوى أو اقتراح', 'كلمني موظف']);
      log(conv, 'bot', rs.text); db.save(); return [rs];
    }
    const rs = R('رسالتك وصلت للموظف وهيرد عليك هنا في أقرب وقت. لو عايز ترجع للمساعد الآلي اكتب «رجوع للبوت».');
    log(conv, 'bot', rs.text); db.save();
    return [rs];
  }
  let replies;
  try { replies = await step(db, conv, text); }
  catch (e) { console.error('bot error', e); replies = [R('حصلت مشكلة عندي. اكتب «موظف» ونحولك لحد من الفريق.')]; }
  for (const r of replies) log(conv, 'bot', r.text);
  db.save();
  return replies;
}

async function understand(db, conv, text) {
  const menu = liveMenu(db);
  const n = parse(text, menu);
  const s = db.data.settings;
  const useLlm = s.llm && s.llm.enabled && (s.llm.mode === 'first' || (n.intent === 'unknown' && !n.found.length));
  if (useLlm) {
    const out = await llm.extract(s, menu, text, conv.state);
    if (out && !out.error) {
      if (out.intent && out.intent !== 'unknown') n.intent = out.intent;
      if (out.items && out.items.length && !n.found.length) {
        n.found = out.items.map((i) => ({ items: [db.menuItem(i.id)], qty: i.qty }));
        if (n.intent === 'unknown') n.intent = 'add';
      }
      if (out.without && !n.without) n.without = norm(out.without);
      n.viaLlm = true;
    } else if (out && out.error) n.llmError = out.error;
  }
  return n;
}

async function step(db, conv, text) {
  const ctx = conv.ctx;
  const n = await understand(db, conv, text);
  const st = conv.state;

  // Global intents
  if (n.intent === 'human') return escalate(db, conv, 'طلب العميل التحدث مع موظف');
  if (st === 'feedback_text') return feedbackText(db, conv, n, text);
  if (st === 'feedback_type') return feedbackType(db, conv, n, text);
  if (st === 'ordering' && (n.intent === 'complaint' || n.intent === 'suggestion' || n.intent === 'feedback_choice')) return startFeedback(db, conv, n, text);

  switch (st) {
    case 'guest_name': {
      const name = String(text).trim().slice(0, 40);
      if (name.length < 2 || /\d{5,}/.test(name)) return [R('اكتب اسمك من فضلك (حروف فقط).')];
      ctx.guestName = name;
      conv.state = 'ordering';
      return [R(`أهلاً يا ${firstName(name)} 👋 تحب تطلب إيه؟ اكتب «المنيو» لو عايز تشوف الأصناف.`, ['المنيو', 'شكوى أو اقتراح', 'كلمني موظف'])];
    }
    case 'clarify': return clarify(db, conv, n, text);
    case 'choose_address': return chooseAddress(db, conv, n, text);
    case 'new_address': return newAddress(db, conv, text);
    case 'ask_area': return askArea(db, conv, text);
    case 'payment': return payment(db, conv, text);
    case 'final_confirm': return finalConfirm(db, conv, n);
    case 'post_save': return postSave(db, conv, n);
    case 'cancel_confirm': return cancelConfirm(db, conv, n);
    default: return ordering(db, conv, n, text);
  }
}

// ---------- ordering state
function addFound(db, conv, n) {
  const ctx = conv.ctx;
  const msgs = [];
  let lastAdded = null;
  for (const c of n.found) {
    if (c.items.length > 1) {
      conv.state = 'clarify';
      ctx.clarify = { options: c.items.map((i) => i.id), qty: c.qty, without: n.without };
      msgs.push(R('تقصد أنهي واحد؟\n' + c.items.map((i, k) => `${k + 1}) ${i.name} (${db.restaurant(i.restaurantId).name}) — ${M(db, i.price)}`).join('\n'), c.items.map((i) => i.name)));
      return { msgs, clarifying: true };
    }
    const it = c.items[0];
    if (!it.available) { msgs.push(R(`للأسف ${it.name} مش متاح حاليًا.`)); continue; }
    addToCart(ctx, it.id, c.qty);
    lastAdded = { it, qty: c.qty };
  }
  return { msgs, lastAdded };
}

function applyWithout(db, conv, n, lastAdded) {
  const ctx = conv.ctx;
  if (!n.without) return null;
  const line = lastAdded ? ctx.cart.filter((l) => l.id === lastAdded.it.id).slice(-1)[0] : ctx.cart.slice(-1)[0];
  if (!line) return null;
  const it = db.menuItem(line.id);
  const w = norm(n.without);
  const ing = it.ingredients.find((x) => w.split(' ').some((p) => p.length > 1 && norm(x).split(' ').some((q) => q.replace(/^ال/, '') === p.replace(/^ال/, ''))));
  if (!ing) return R(`${n.without} مش من مكونات ${it.name}.\nالمكونات: ${it.ingredients.join('، ')}.`);
  line.notes = [...(line.notes || []), `بدون ${ing}`];
  return R(`تمام، ${it.name} بدون ${ing} ✅`);
}

async function ordering(db, conv, n, text) {
  const ctx = conv.ctx;
  const chipsNext = ['المنيو', 'السلة', 'خلاص'];
  switch (n.intent) {
    case 'greet': return [R('أهلاً بيك 👋 تحب تطلب إيه؟', ['المنيو'])];
    case 'help': return [R('(لو عايز حد من الفريق اكتب «موظف».) تقدر تكتب اسم الأكل والكمية (مثال: «2 تشيز برجر وبطاطس»)، أو «المنيو»، أو «مكونات الكباب». لما تخلص اكتب «خلاص». ولو عايز حد من الفريق اكتب «موظف».', ['المنيو'])];
    case 'menu': return [R(menuText(db), ['خلاص'])];
    case 'ingredients': return n.found.map((c) => R(ingredientsText(db, c.items[0])));
    case 'cart': return [R(cartText(db, ctx), ctx.cart.length ? ['خلاص', 'المنيو'] : ['المنيو'])];
    case 'status': return [R(statusText(db, conv))];
    case 'reorder': return reorder(db, conv);
    case 'cancel': {
      if (ctx.cart.length) { ctx.cart = []; return [R('تمام، ألغيت الطلب الحالي. لو عايز تبدأ من جديد اكتب «المنيو».', ['المنيو'])]; }
      const open = db.data.orders.filter((o) => o.phone === conv.phone && o.status === 'new');
      if (open.length) {
        conv.state = 'cancel_confirm'; ctx.cancelOrder = open[open.length - 1].no;
        return [R(`عايز تلغي طلب #${ctx.cancelOrder}؟`, ['أيوه، ألغيه', 'لا'])];
      }
      return [R('مفيش طلب حالي عشان نلغيه. لو الطلب خرج للتوصيل اكتب «موظف».')];
    }
    case 'remove': {
      let done = 0;
      for (const c of n.found) {
        const id = c.items[0].id;
        const idx = ctx.cart.findIndex((l) => l.id === id);
        if (idx >= 0) { ctx.cart.splice(idx, 1); done++; }
      }
      return [R(done ? 'تمام، شيلت الصنف.\n\n' + cartText(db, ctx) : 'الصنف ده مش في السلة.', ['خلاص', 'المنيو'])];
    }
    case 'add': {
      const { msgs, lastAdded, clarifying } = addFound(db, conv, n);
      if (clarifying) return msgs;
      const wr = applyWithout(db, conv, n, lastAdded);
      if (lastAdded || wr) {
        const out = [...msgs];
        out.push(R((lastAdded ? 'تمام، ضفت للسلة ✅\n\n' : '') + (wr ? wr.text + '\n\n' : '') + cartText(db, ctx) + '\n\nحاجة تانية؟ أو اكتب «خلاص» لإتمام الطلب.', chipsNext));
        return out;
      }
      return msgs.length ? msgs : [R('معنديش الصنف ده. اكتب «المنيو» لتشوف الأصناف.', ['المنيو'])];
    }
    case 'checkout': return beginCheckout(db, conv);
    case 'other_address':
      if (!ctx.cart.length) return [R('اطلب الأول وبعدين نحدد العنوان. اكتب «المنيو».', ['المنيو'])];
      return beginNewAddress(db, conv);
    case 'yes':
      if (ctx.cart.length) return beginCheckout(db, conv);
      return [R('تحب تطلب إيه؟', ['المنيو'])];
    default: {
      if (n.without) { const wr = applyWithout(db, conv, n, null); if (wr) return [wr]; }
      const extra = n.llmError ? '' : '';
      return [R('مفهمتش قصدك 🙏 اكتب اسم الصنف أو «المنيو». لو عايز موظف اكتب «موظف».' + extra, ['المنيو'])];
    }
  }
}

function statusText(db, conv) {
  const mine = db.data.orders.filter((o) => o.phone === conv.phone).slice(-3);
  if (!mine.length) return 'مفيش طلبات مسجلة على رقمك.';
  return mine.map((o) => `طلب #${o.no} من ${o.restaurantName}: ${STATUS_AR[o.status] || o.status}`).join('\n');
}

function reorder(db, conv) {
  const ctx = conv.ctx;
  const lastNo = db.data.orders.filter((o) => o.phone === conv.phone && o.status !== 'cancelled').slice(-1)[0];
  if (!lastNo) return [R('مفيش طلب سابق على رقمك. اكتب «المنيو».', ['المنيو'])];
  const grp = db.data.orders.filter((o) => o.phone === conv.phone && o.groupNo === lastNo.groupNo);
  const skipped = [];
  for (const o of grp) for (const l of o.items) {
    const it = db.menuItem(l.id);
    if (it && it.available && db.restaurant(it.restaurantId).active) addToCart(ctx, it.id, l.qty); else skipped.push(l.name);
  }
  let t = 'تمام، ده طلبك السابق (بالأسعار الحالية):\n\n' + cartText(db, ctx);
  if (skipped.length) t += `\n\nمش متاح دلوقتي: ${skipped.join('، ')}`;
  return [R(t + '\n\nاكتب «خلاص» للتأكيد أو عدّل الطلب.', ['خلاص', 'المنيو'])];
}

async function clarify(db, conv, n, text) {
  const ctx = conv.ctx; const cl = ctx.clarify;
  if (['cancel'].includes(n.intent)) { conv.state = 'ordering'; ctx.clarify = null; return ordering(db, conv, n, text); }
  const opts = cl.options.map((id) => db.menuItem(id));
  let pick = null;
  if (n.number && n.number >= 1 && n.number <= opts.length) pick = opts[n.number - 1];
  else {
    const f = findItems(text, opts).found.filter((c) => c.items.length === 1);
    if (f.length === 1) pick = f[0].items[0];
    else {
      const t = norm(text);
      const hit = opts.filter((o) => norm(o.name).includes(t) || norm(db.restaurant(o.restaurantId).name).includes(t));
      if (hit.length === 1 && t.length > 1) pick = hit[0];
    }
  }
  if (!pick) return [R('اختار رقم من القائمة (1، 2 ...).', opts.map((o) => o.name))];
  conv.state = 'ordering'; ctx.clarify = null;
  if (!pick.available) return [R(`للأسف ${pick.name} مش متاح حاليًا.`)];
  addToCart(ctx, pick.id, cl.qty);
  const wr = applyWithout(db, conv, { without: cl.without }, { it: pick });
  return [R('تمام، ضفت للسلة ✅\n\n' + (wr ? wr.text + '\n\n' : '') + cartText(db, ctx) + '\n\nحاجة تانية؟ أو اكتب «خلاص».', ['المنيو', 'السلة', 'خلاص'])];
}

// ---------- checkout / address
function beginCheckout(db, conv) {
  const ctx = conv.ctx;
  // drop items that became unavailable
  ctx.cart = ctx.cart.filter((l) => { const it = db.menuItem(l.id); return it && it.available && db.restaurant(it.restaurantId).active; });
  if (!ctx.cart.length) return [R('السلة فاضية. اكتب «المنيو» عشان تختار.', ['المنيو'])];
  const cust = conv.customerId ? db.data.customers.find((c) => c.id === conv.customerId) : null;
  if (cust && cust.addresses.length) {
    conv.state = 'choose_address';
    if (cust.addresses.length === 1) {
      return [R(`هنوصل الطلب على العنوان المسجل عندنا:\n📍 ${addrLine(cust.addresses[0])}\n\nده العنوان الصح؟`, ['أيوه، العنوان صح', 'عنوان تاني'])];
    }
    const def = cust.addresses.find((a) => a.isDefault);
    return [R('عندنا لحضرتك العناوين دي:\n' + cust.addresses.map((a, i) => `${i + 1}) 📍 ${addrLine(a)}${a.isDefault ? ' (الأساسي)' : ''}`).join('\n') +
      '\n\nتوصّل على أنهي عنوان؟ اكتب رقمه، أو «عنوان تاني».', [...cust.addresses.map((a, i) => `${i + 1}`), 'عنوان تاني'])];
  }
  return beginNewAddress(db, conv);
}
function beginNewAddress(db, conv) {
  conv.state = 'new_address';
  return [R('اكتب عنوان التوصيل بالتفصيل (الشارع، رقم العمارة، الدور، الشقة، وأي علامة مميزة).')];
}

async function chooseAddress(db, conv, n, text) {
  const ctx = conv.ctx;
  const cust = db.data.customers.find((c) => c.id === conv.customerId);
  if (n.intent === 'cancel') { conv.state = 'ordering'; return ordering(db, conv, n, text); }
  if (n.intent === 'other_address' || /(عنوان|مكان)\s*(تاني|اخر|جديد|مختلف)/.test(n.t)) return beginNewAddress(db, conv);
  let pick = null;
  if (n.number && n.number >= 1 && n.number <= cust.addresses.length) pick = cust.addresses[n.number - 1];
  else if (cust.addresses.length === 1 && (n.intent === 'yes' || /صح/.test(n.t))) pick = cust.addresses[0];
  else {
    const hit = cust.addresses.filter((a) => a.label && n.t.includes(norm(a.label)));
    if (hit.length === 1) pick = hit[0];
    else if (n.intent === 'yes') pick = cust.addresses.find((a) => a.isDefault) || (cust.addresses.length === 1 ? cust.addresses[0] : null);
  }
  if (!pick) {
    if (n.intent === 'no' && cust.addresses.length === 1) return beginNewAddress(db, conv);
    return [R('اكتب رقم العنوان من القائمة، أو «عنوان تاني».', [...cust.addresses.map((a, i) => `${i + 1}`), 'عنوان تاني'])];
  }
  ctx.addr = { label: pick.label, text: pick.text, area: pick.area, source: 'saved', savedId: pick.id };
  return afterAddress(db, conv);
}

async function newAddress(db, conv, text) {
  const ctx = conv.ctx;
  const t = String(text).trim();
  if (norm(t) === 'الغاء' || norm(t) === 'الغي') { conv.state = 'ordering'; return [R('تمام، رجعنا للطلب. اكتب «خلاص» لما تكون جاهز.', ['خلاص'])]; }
  if (t.length < 8) return [R('العنوان قصير. اكتب الشارع ورقم العمارة والدور والشقة على الأقل.')];
  const area = detectArea(db, t);
  ctx.addr = { label: '', text: t.slice(0, 200), area, source: 'new' };
  if (!area) { conv.state = 'ask_area'; return [R('في أنهي منطقة العنوان ده؟', allAreas(db))]; }
  return afterAddress(db, conv);
}
async function askArea(db, conv, text) {
  const ctx = conv.ctx;
  const area = detectArea(db, text);
  if (!area) return [R('للأسف مبنوصلش للمنطقة دي دلوقتي. المناطق المتاحة:\n' + allAreas(db).join('، ') + '\n\nاختار منطقة من دي، أو اكتب «موظف».', allAreas(db))];
  ctx.addr.area = area;
  return afterAddress(db, conv);
}

function afterAddress(db, conv) {
  const ctx = conv.ctx;
  const branch = db.branchForArea(norm(ctx.addr.area));
  if (!branch) {
    conv.state = 'ask_area'; ctx.addr.area = '';
    return [R('مبنوصلش للمنطقة دي دلوقتي. اختار منطقة من المتاحة:\n' + allAreas(db).join('، '), allAreas(db))];
  }
  ctx.branchId = branch.id;
  const pm = db.data.settings.paymentMethods;
  if (pm.length > 1) { conv.state = 'payment'; return [R('هتدفع إزاي؟', pm)]; }
  ctx.payment = pm[0] || 'كاش';
  return summary(db, conv);
}

async function payment(db, conv, text) {
  const pm = db.data.settings.paymentMethods; const t = norm(text);
  const n = parseInt(t, 10);
  const pick = (n >= 1 && n <= pm.length) ? pm[n - 1] : pm.find((p) => norm(p).includes(t) || t.includes(norm(p)) || (t.includes('كاش') && p.includes('كاش')) || (t.includes('فيزا') && p.includes('فيزا')));
  if (!pick) return [R('اختار طريقة الدفع:', pm)];
  conv.ctx.payment = pick;
  return summary(db, conv);
}

function totals(db, conv) {
  const ctx = conv.ctx; const branch = db.data.branches.find((b) => b.id === ctx.branchId);
  const gs = cartGroups(db, ctx);
  const withFee = gs.map((g) => ({ ...g, fee: branch.fee, total: g.sub + branch.fee }));
  return { branch, groups: withFee, grand: withFee.reduce((s, g) => s + g.total, 0) };
}
function summary(db, conv) {
  const ctx = conv.ctx; const tt = totals(db, conv);
  conv.state = 'final_confirm';
  const body = tt.groups.map((g) => `🍽️ ${g.restaurant.name}\n` + g.lines.map((l) => lineText(db, l)).join('\n') + `\nتوصيل: ${M(db, g.fee)}  |  إجمالي: ${M(db, g.total)}`).join('\n\n');
  const split = tt.groups.length > 1 ? '\n\n(الطلب هيتقسم لطلب منفصل من كل مطعم، ولكل طلب رسوم توصيل.)' : '';
  return [R(`ملخص طلبك:\n\n${body}${split}\n\n💰 الإجمالي الكلي: ${M(db, tt.grand)}\n📍 العنوان: ${ctx.addr.text}${ctx.addr.area ? ' — ' + ctx.addr.area : ''}\n💳 الدفع: ${ctx.payment}\n🕒 الوقت المتوقع: حوالي ${tt.branch.etaMinutes} دقيقة (${tt.branch.name})\n\nأأكد الطلب؟`, ['أيوه، أكد الطلب', 'تعديل', 'إلغاء'])];
}

async function finalConfirm(db, conv, n) {
  const ctx = conv.ctx;
  if (n.intent === 'cancel' || n.t === 'الغاء') { ctx.cart = []; conv.state = 'ordering'; return [R('تمام، ألغيت الطلب. نورتنا 🌿', ['المنيو'])]; }
  if (n.intent === 'yes' || n.intent === 'checkout') return placeOrder(db, conv);
  if (n.intent === 'no' || /تعديل|عدل/.test(n.t)) { conv.state = 'ordering'; return [R('تمام، قولي تعدل إيه أو اطلب حاجة تانية. ولما تخلص اكتب «خلاص».', ['المنيو', 'السلة', 'خلاص'])]; }
  if (n.intent === 'other_address') return beginNewAddress(db, conv);
  return [R('أأكد الطلب؟ اكتب «أيوه» للتأكيد أو «تعديل» أو «إلغاء».', ['أيوه، أكد الطلب', 'تعديل', 'إلغاء'])];
}

function placeOrder(db, conv) {
  const ctx = conv.ctx; const tt = totals(db, conv);
  const cust = conv.customerId ? db.data.customers.find((c) => c.id === conv.customerId) : null;
  const name = cust ? cust.name : (ctx.guestName || 'عميل');
  const groupNo = db.nextId('order');
  const made = [];
  tt.groups.forEach((g, i) => {
    const no = i === 0 ? groupNo : db.nextId('order');
    const o = {
      no, groupNo, restaurantId: g.restaurant.id, restaurantName: g.restaurant.name, branchId: tt.branch.id, branchName: tt.branch.name,
      phone: conv.phone, customerId: conv.customerId, name,
      items: g.lines.map((l) => ({ id: l.it.id, name: l.it.name, qty: l.qty, price: l.it.price, notes: l.notes })),
      subtotal: g.sub, fee: g.fee, total: g.total, address: { text: ctx.addr.text, area: ctx.addr.area, label: ctx.addr.label || '' },
      addressSource: ctx.addr.source, payment: ctx.payment, status: 'new', createdAt: Date.now(), history: [{ status: 'new', at: Date.now() }],
    };
    db.data.orders.push(o); made.push(o);
  });
  const nums = made.map((o) => '#' + o.no).join('، ');
  const out = [R(`تم تأكيد طلبك ✅ رقم ${nums}\nهيوصل خلال حوالي ${tt.branch.etaMinutes} دقيقة على: ${ctx.addr.text}\nشكرًا ليك 🌿`)];
  // offer to save
  let cand = null;
  if (cust) {
    const dup = cust.addresses.some((a) => norm(a.text) === norm(ctx.addr.text));
    if (ctx.addr.source === 'new' && !dup) cand = { type: 'address' };
  } else cand = { type: 'customer' };
  const keep = { addr: ctx.addr, guestName: ctx.guestName };
  conv.ctx = { cart: [], last: keep };
  if (cand) {
    conv.ctx.save = cand;
    conv.state = 'post_save';
    out.push(R(cand.type === 'address' ? 'تحب أحفظ العنوان ده على حسابك للمرات الجاية؟' : 'تحب نحفظ اسمك وعنوانك عشان المرة الجاية نتعرف عليك وتطلب أسرع؟ (تقدر تطلب حذف بياناتك في أي وقت)', ['أيوه، احفظ', 'لا شكرا']));
  } else conv.state = 'ordering';
  return out;
}

async function postSave(db, conv, n) {
  const ctx = conv.ctx; const cand = ctx.save; const last = ctx.last;
  conv.state = 'ordering'; ctx.save = null;
  if (n.intent !== 'yes') return [R('تمام، مش هنحفظ حاجة. بالهنا 🌿', ['المنيو'])];
  if (cand.type === 'address') {
    const c = db.data.customers.find((x) => x.id === conv.customerId);
    c.addresses.push({ id: db.nextId('address'), label: 'عنوان جديد', text: last.addr.text, area: last.addr.area, isDefault: c.addresses.length === 0 });
    return [R('اتحفظ العنوان ✅', ['المنيو'])];
  }
  const c = { id: db.nextId('customer'), phone: conv.phone, name: last.guestName || 'عميل', createdAt: Date.now(),
    addresses: [{ id: db.nextId('address'), label: 'البيت', text: last.addr.text, area: last.addr.area, isDefault: true }] };
  db.data.customers.push(c); conv.customerId = c.id;
  return [R('اتحفظت بياناتك ✅ المرة الجاية هنتعرف عليك برقمك.', ['المنيو'])];
}

async function cancelConfirm(db, conv, n) {
  const ctx = conv.ctx; conv.state = 'ordering';
  if (n.intent !== 'yes') return [R('تمام، الطلب مستمر.')];
  const o = db.data.orders.filter((x) => x.no === ctx.cancelOrder && x.phone === conv.phone)[0];
  if (!o || o.status !== 'new') return [R('الطلب ده اتجهز بالفعل ومينفعش يتلغى من هنا. اكتب «موظف».')];
  o.status = 'cancelled'; o.history.push({ status: 'cancelled', at: Date.now() });
  return [R(`تم إلغاء طلب #${o.no} ✅`)];
}

// ---------- complaints, suggestions, human escalation
function lastOrderOf(db, phone) {
  const cutoff = Date.now() - 7 * 86400000;
  return db.data.orders.filter((o) => o.phone === phone && o.createdAt >= cutoff).slice(-1)[0] || null;
}
function saveFeedback(db, conv, type, text) {
  const o = lastOrderOf(db, conv.phone);
  const f = { id: db.nextId('feedback'), type, phone: conv.phone, customerId: conv.customerId, orderNo: o ? o.no : null, restaurantId: o ? o.restaurantId : null,
    conversationId: conv.id, text: String(text).slice(0, 600), status: 'open', createdAt: Date.now() };
  db.data.feedback.push(f);
  return f;
}
function escalate(db, conv, why) {
  const f = saveFeedback(db, conv, 'handoff', why);
  conv.handoff = true;
  return [R(`تمام، حولت المحادثة لموظف خدمة العملاء (رقم المتابعة F${f.id}). هيرد عليك هنا في أقرب وقت. ولو عايز ترجع للمساعد الآلي اكتب «رجوع للبوت».`)];
}
function startFeedback(db, conv, n, text) {
  if (n.intent === 'feedback_choice') { conv.state = 'feedback_type'; return [R('تحب تكتب شكوى ولا اقتراح؟', ['شكوى', 'اقتراح'])]; }
  const type = n.intent === 'complaint' ? 'complaint' : 'suggestion';
  conv.ctx.fbType = type;
  if (norm(text).split(' ').length >= 4) return saveAndThank(db, conv, text);
  conv.state = 'feedback_text';
  return [R(type === 'complaint' ? 'آسفين على أي إزعاج 🙏 احكيلي إيه المشكلة بالتفصيل (ولو عن طلب معين اكتب رقمه).' : 'يسعدنا نسمع اقتراحك 🌿 اكتبه لنا.', ['كلمني موظف', 'إلغاء'])];
}
async function feedbackType(db, conv, n, text) {
  const t = norm(text);
  if (/شكو|اشتك/.test(t)) return startFeedback(db, conv, { intent: 'complaint' }, '');
  if (/اقتراح|اقترح/.test(t)) return startFeedback(db, conv, { intent: 'suggestion' }, '');
  conv.state = 'ordering';
  return [R('تمام، رجعنا للطلب. اكتب «المنيو» لما تحب.', ['المنيو'])];
}
async function feedbackText(db, conv, n, text) {
  if (n.intent === 'cancel' || norm(text) === 'الغاء') { conv.state = 'ordering'; return [R('تمام، ملغي. اكتب «المنيو» لما تحب تطلب.', ['المنيو'])]; }
  return saveAndThank(db, conv, text);
}
function saveAndThank(db, conv, text) {
  const type = conv.ctx.fbType || 'complaint';
  const f = saveFeedback(db, conv, type, text);
  conv.state = 'ordering'; conv.ctx.fbType = null;
  if (type === 'complaint') return [R(`سجلت شكوتك برقم F${f.id} وهتتراجع من فريق خدمة العملاء 🙏\nلو عايز حد يكلمك دلوقتي، اختار «كلمني موظف».`, ['كلمني موظف', 'كفاية كده'])];
  return [R(`شكرًا على اقتراحك 🌿 سجلناه برقم F${f.id} وهنوصله للإدارة.`, ['المنيو', 'كلمني موظف'])];
}

module.exports = { newConversation, start, handle, log, STATUS_AR, menuText };
