'use strict';
const test = require('node:test');
const assert = require('node:assert');
const { setup, chat } = require('./helpers');

test('returning customer is recognised and greeted by name', async () => {
  const db = setup(); const c = await chat(db, '01000000001');
  assert.match(c.first, /سامي/);
});

test('unknown number asks for the name first', async () => {
  const db = setup(); const c = await chat(db, '01099999999');
  assert.match(c.first, /اسمك/);
  assert.match(await c.say('نور'), /نور/);
});

test('order with saved address: choose by number, confirm, order stored per restaurant', async () => {
  const db = setup(); const c = await chat(db, '01000000001');
  let r = await c.say('عايز 2 تشيز برجر وبطاطس');
  assert.match(r, /2 × تشيز برجر = 190/); assert.match(r, /1 × بطاطس/);
  r = await c.say('خلاص');
  assert.match(r, /شارع 9/); assert.match(r, /الشغل/);          // lists both saved addresses
  r = await c.say('1');
  assert.match(r, /هتدفع/);
  r = await c.say('كاش');
  assert.match(r, /ملخص طلبك/); assert.match(r, /شارع 9/);
  assert.match(r, /190/);
  r = await c.say('أيوه، أكد الطلب');
  assert.match(r, /تم تأكيد طلبك/);
  assert.equal(db.data.orders.length, 1);
  const o = db.data.orders[0];
  assert.equal(o.restaurantName, 'برجر ستيشن'); assert.equal(o.subtotal, 225); assert.equal(o.fee, 25); assert.equal(o.total, 250);
  assert.equal(o.branchName, 'فرع المعادي'); assert.equal(o.addressSource, 'saved');
});

test('single saved address: yes confirms it', async () => {
  const db = setup(); const c = await chat(db, '01000000002');
  await c.say('واحد كباب'); 
  let r = await c.say('خلاص'); assert.match(r, /مصطفى النحاس/);
  r = await c.say('أيوه العنوان صح'); assert.match(r, /هتدفع/);
});

test('different address for this order, then offer to save', async () => {
  const db = setup(); const c = await chat(db, '01000000002');
  await c.say('مارجريتا');
  let r = await c.say('خلاص');
  r = await c.say('عنوان تاني');
  assert.match(r, /اكتب عنوان/);
  r = await c.say('شارع الهرم، عمارة 20، الدور 2');          // area "الهرم" found -> Giza branch
  assert.match(r, /هتدفع/);
  r = await c.say('فيزا');
  assert.match(r, /الهرم/); assert.match(r, /فرع الجيزة/);
  r = await c.say('أيوه');
  assert.match(r, /تم تأكيد/); assert.match(r, /أحفظ العنوان/);
  assert.equal(db.data.orders[0].addressSource, 'new');
  assert.equal(db.data.customers.find((x) => x.phone === '01000000002').addresses.length, 1); // not saved yet
  r = await c.say('أيوه، احفظ');
  assert.equal(db.data.customers.find((x) => x.phone === '01000000002').addresses.length, 2);
});

test('address outside delivery areas is refused', async () => {
  const db = setup(); const c = await chat(db, '01000000003');
  await c.say('بيبسي'); await c.say('خلاص');
  let r = await c.say('شارع البحر، عمارة 3');
  assert.match(r, /أي منطقة|أنهي منطقة/);
  r = await c.say('الإسكندرية');
  assert.match(r, /مبنوصلش/);
});

test('guest checkout, optional consent to save', async () => {
  const db = setup(); const c = await chat(db, '01011112222');
  await c.say('منى'); await c.say('عايز فراخ مشوية');
  await c.say('خلاص');
  await c.say('شارع 10 الدقي عمارة 5 شقة 3');
  await c.say('كاش');
  let r = await c.say('أيوه'); assert.match(r, /نحفظ اسمك/);
  assert.equal(db.customerByPhone('01011112222'), undefined);
  await c.say('لا شكرا');
  assert.equal(db.customerByPhone('01011112222'), undefined);       // privacy default: nothing saved without yes
});

test('guest saves with consent', async () => {
  const db = setup(); const c = await chat(db, '01011113333');
  await c.say('علي'); await c.say('بطاطس'); await c.say('خلاص');
  await c.say('شارع 10 الدقي عمارة 5 شقة 3'); await c.say('كاش'); await c.say('أيوه');
  await c.say('أيوه، احفظ');
  assert.ok(db.customerByPhone('01011113333'));
  const c2 = await chat(db, '01011113333'); assert.match(c2.first, /علي/);
});

test('ingredients answer and without-note validation', async () => {
  const db = setup(); const c = await chat(db, '01000000001');
  assert.match(await c.say('إيه مكونات الكباب'), /لحم ضأن مفروم/);
  let r = await c.say('تشيز برجر بدون بصل'); assert.match(r, /بدون بصل/);
  r = await c.say('دبل برجر بدون ثوم'); assert.match(r, /مش من مكونات/);
});

test('ambiguous item triggers a clarifying question', async () => {
  const db = setup(); const c = await chat(db, '01000000001');
  let r = await c.say('عايز بيتزا');
  assert.match(r, /تقصد أنهي/);
  r = await c.say('2'); assert.match(r, /بيبروني/);
});

test('menu edit by restaurant changes price the bot charges and removes unavailable item', async () => {
  const db = setup(); db.menuItem(1).price = 100; db.menuItem(4).available = false;
  const c = await chat(db, '01000000001');
  assert.match(await c.say('تشيز برجر'), /100/);
  assert.match(await c.say('بطاطس'), /مش متاح/);
});

test('multi-restaurant cart is split into one order per restaurant', async () => {
  const db = setup(); const c = await chat(db, '01000000001');
  await c.say('تشيز برجر وكباب'); await c.say('خلاص'); await c.say('1'); await c.say('كاش');
  const r = await c.say('أيوه');
  assert.equal(db.data.orders.length, 2); assert.match(r, /#/);
  assert.notEqual(db.data.orders[0].restaurantId, db.data.orders[1].restaurantId);
});

test('complaint is saved with the last order and escalation is offered', async () => {
  const db = setup(); const c = await chat(db, '01000000001');
  await c.say('بطاطس'); await c.say('خلاص'); await c.say('1'); await c.say('كاش'); await c.say('أيوه');
  let r = await c.say('عندي شكوى');
  assert.match(r, /احكيلي/);
  r = await c.say('الأكل وصل بارد ومتأخر ساعة');
  assert.match(r, /F1/); assert.match(r, /كلمني موظف/);
  assert.equal(db.data.feedback[0].type, 'complaint'); assert.equal(db.data.feedback[0].orderNo, 1001);
});

test('suggestion is saved', async () => {
  const db = setup(); const c = await chat(db, '01000000001');
  await c.say('عندي اقتراح');
  await c.say('ياريت تضيفوا وجبة عائلية للمنيو');
  assert.equal(db.data.feedback[0].type, 'suggestion');
});

test('human escalation creates a ticket, silences the bot, and can return to bot', async () => {
  const db = setup(); const c = await chat(db, '01000000001');
  let r = await c.say('كلمني موظف');
  assert.match(r, /موظف خدمة العملاء/); assert.equal(c.conv.handoff, true);
  assert.equal(db.data.feedback[0].type, 'handoff');
  r = await c.say('عايز برجر'); assert.match(r, /وصلت للموظف/); assert.equal(db.data.orders.length, 0);
  r = await c.say('رجوع للبوت'); assert.match(r, /رجعنا/); assert.equal(c.conv.handoff, false);
});

test('"غلط" during address confirmation is not a complaint', async () => {
  const db = setup(); const c = await chat(db, '01000000002');
  await c.say('كباب'); await c.say('خلاص');
  await c.say('العنوان غلط');
  assert.equal(db.data.feedback.length, 0);
});

test('order status and cancel of a new order', async () => {
  const db = setup(); const c = await chat(db, '01000000001');
  await c.say('بطاطس'); await c.say('خلاص'); await c.say('1'); await c.say('كاش'); await c.say('أيوه');
  assert.match(await c.say('فين طلبي'), /تم استلام الطلب/);
  await c.say('الغي الطلب'); await c.say('أيوه، ألغيه');
  assert.equal(db.data.orders[0].status, 'cancelled');
});

test('reorder previous order', async () => {
  const db = setup(); const c = await chat(db, '01000000001');
  await c.say('2 بطاطس'); await c.say('خلاص'); await c.say('1'); await c.say('كاش'); await c.say('أيوه');
  const r = await c.say('نفس طلبي السابق'); assert.match(r, /2 × بطاطس/);
});
