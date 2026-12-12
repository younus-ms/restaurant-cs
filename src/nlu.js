'use strict';
// Scripted Arabic NLU. Deterministic, no model needed.
// Swap-point: src/llm.js can replace or back this up (see docs).
const { norm } = require('./util');

const NUM_WORDS = {};
[['واحد', 1], ['واحده', 1], ['اتنين', 2], ['اثنين', 2], ['تنين', 2], ['ثلاثه', 3], ['تلاته', 3], ['تلات', 3], ['ثلاث', 3],
  ['اربعه', 4], ['اربع', 4], ['خمسه', 5], ['خمس', 5], ['سته', 6], ['ست', 6], ['سبعه', 7], ['سبع', 7],
  ['ثمانيه', 8], ['تمانيه', 8], ['تسعه', 9], ['تسع', 9], ['عشره', 10], ['عشر', 10]]
  .forEach(([w, n]) => { NUM_WORDS[norm(w)] = n; });

function tokNumber(t) {
  if (/^\d{1,2}$/.test(t)) return parseInt(t, 10);
  if (NUM_WORDS[t] != null) return NUM_WORDS[t];
  if (t.startsWith('و') && NUM_WORDS[t.slice(1)] != null) return NUM_WORDS[t.slice(1)];
  if (/^و\d{1,2}$/.test(t)) return parseInt(t.slice(1), 10);
  return null;
}
function cands(t) {
  const out = [t];
  if (t.startsWith('و') && t.length > 2) out.push(t.slice(1));
  const rest = out.slice();
  for (const x of rest) if (x.startsWith('ال') && x.length > 3) out.push(x.slice(2));
  return out;
}
function aliasTokens(s) {
  return norm(s).split(' ').filter(Boolean).map((t) => (t.startsWith('ال') && t.length > 3 ? t.slice(2) : t));
}

// Find menu items mentioned in text. Returns {found:[{item|options,qty,span}], tokens}
function findItems(text, menu) {
  const tokens = norm(text).split(' ').filter(Boolean);
  const matches = [];
  for (const item of menu) {
    const names = [item.name, ...(item.aliases || [])];
    for (const n of names) {
      const at = aliasTokens(n);
      if (!at.length) continue;
      for (let i = 0; i + at.length <= tokens.length; i++) {
        let ok = true;
        for (let k = 0; k < at.length; k++) if (!cands(tokens[i + k]).includes(at[k])) { ok = false; break; }
        if (ok) matches.push({ item, start: i, end: i + at.length, len: at.length });
      }
    }
  }
  // Greedy: longest first, then earliest; drop overlaps.
  matches.sort((a, b) => b.len - a.len || a.start - b.start);
  const chosen = [];
  for (const m of matches) {
    const overlap = chosen.find((c) => m.start < c.end && m.end > c.start);
    if (!overlap) chosen.push({ start: m.start, end: m.end, len: m.len, items: [m.item] });
    else if (overlap.start === m.start && overlap.end === m.end && overlap.len === m.len && !overlap.items.includes(m.item)) overlap.items.push(m.item);
  }
  chosen.sort((a, b) => a.start - b.start);
  // A shorter match fully equal-span ties become ambiguity; if an exact full-name match exists among ties, prefer it.
  for (const c of chosen) {
    if (c.items.length > 1) {
      const exact = c.items.filter((it) => aliasTokens(it.name).join(' ') === tokens.slice(c.start, c.end).map((t) => cands(t).slice(-1)[0]).join(' '));
      if (exact.length === 1) c.items = exact;
    }
  }
  // Quantities.
  const used = new Set();
  for (const c of chosen) {
    let q = null;
    if (c.start > 0 && tokNumber(tokens[c.start - 1]) != null && !used.has(c.start - 1)) { q = tokNumber(tokens[c.start - 1]); used.add(c.start - 1); }
    c.qty = q;
  }
  for (const c of chosen) {
    if (c.qty == null) {
      const j = c.end;
      if (j < tokens.length && tokNumber(tokens[j]) != null && !used.has(j)) {
        const nextIsItem = chosen.some((o) => o.start === j + 1);
        if (!nextIsItem) { c.qty = tokNumber(tokens[j]); used.add(j); }
      }
    }
    if (c.qty == null) c.qty = 1;
    c.qty = Math.max(1, Math.min(c.qty, 20));
  }
  return { found: chosen, tokens };
}

const has = (t, words) => words.some((w) => (` ${t} `).includes(` ${norm(w)} `));
const starts = (t, words) => words.some((w) => t.includes(norm(w)));

const YES = ['نعم', 'ايوه', 'ايوا', 'اه', 'اها', 'تمام', 'اكد', 'اكيد', 'موافق', 'اوكي', 'ok', 'okay', 'صح', 'ماشي', 'طبعا', 'يلا', 'بالظبط', 'اعتمد', 'yes', 'ايو', 'ايوة', 'اه صح', 'تأكيد', 'تاكيد', 'اؤكد', 'أكد'];
const NO = ['لا', 'لأ', 'لاء', 'مش', 'غلط', 'لا شكرا', 'no', 'مش كده', 'ارفض'];

function parse(text, menu) {
  const t = norm(text);
  const { found } = findItems(text, menu);
  const r = { raw: text, t, intent: 'unknown', found, number: null };
  const nums = t.split(' ').filter((x) => /^\d{1,3}$/.test(x));
  if (nums.length === 1 && t.split(' ').length === 1) r.number = parseInt(nums[0], 10);

  const removeW = starts(t, ['شيل', 'احذف', 'امسح', 'الغي ', 'استبعد', 'remove']) && found.length;
  const askIngredients = starts(t, ['مكونات', 'فيه ايه', 'فيها ايه', 'بيتعمل من', 'محتويات', 'حساسيه', 'ingredients']) && found.length;
  const bothFb = starts(t, ['شكوي', 'شكوى', 'اشتكي']) && starts(t, ['اقتراح', 'اقترح']);
  const complaintW = ['شكوي', 'شكوى', 'اشتكي', 'مشكله', 'وحش', 'سيئ', 'سيء', 'بارد', 'ناقص', 'متاخر', 'اتاخر', 'زفت', 'مش نضيف', 'مش كويس', 'استرداد', 'ارجاع الفلوس'];
  const suggestW = ['اقتراح', 'اقترح', 'ياريت', 'يا ريت', 'لو تضيفوا', 'لو تضيف', 'فكره', 'انصحكم'];
  if (has(t, ['موظف', 'شخص', 'مدير', 'بشري', 'خدمه العملاء', 'اكلم حد', 'حد من الفريق', 'human', 'مسؤول']) || starts(t, ['كلمني موظف', 'عايز اكلم', 'عاوز اكلم'])) r.intent = 'human';
  else if (bothFb) r.intent = 'feedback_choice';
  else if (starts(t, complaintW) && !found.length) r.intent = 'complaint';
  else if (starts(t, suggestW) && !found.length) r.intent = 'suggestion';
  else if (askIngredients) r.intent = 'ingredients';
  else if (removeW) r.intent = 'remove';
  else if (has(t, ['الغي', 'الغاء', 'الغاء الطلب', 'كنسل', 'cancel', 'اقفل', 'مش عايز اطلب', 'سيب']) && !found.length) r.intent = 'cancel';
  else if (starts(t, ['فين طلبي', 'حاله الطلب', 'وصل الطلب', 'الاوردر وصل', 'اتاخر', 'فين الاوردر', 'متابعه الطلب', 'اوردري فين', 'الطلب فين'])) r.intent = 'status';
  else if (starts(t, ['نفس الطلب', 'زي المره', 'زي اخر مره', 'كرر', 'اخر طلب', 'نفس اوردر', 'اطلب نفس', 'نفس طلبي'])) r.intent = 'reorder';
  else if (starts(t, ['عنوان تاني', 'عنوان اخر', 'عنوان جديد', 'عنوان مختلف', 'مكان تاني', 'مكان تاني', 'لعنوان تاني', 'على عنوان', 'غير العنوان', 'غيّر العنوان'.toString()])) r.intent = 'other_address';
  else if (found.length) r.intent = 'add';
  else if (starts(t, ['منيو', 'المنيو', 'القائمه', 'قائمه الطعام', 'عندكم ايه', 'الاصناف', 'menu', 'عايز اشوف']) ) r.intent = 'menu';
  else if (starts(t, ['سلتي', 'السله', 'طلبي', 'اللي طلبته', 'الطلب الحالي', 'ايه اللي طلبته', 'اوردري'])) r.intent = 'cart';
  else if (has(t, ['خلاص', 'كفايه', 'كده', 'كدا', 'انهي', 'اتمم', 'كمل', 'اكمل', 'ده كل حاجه', 'تم', 'نكمل', 'اتمام الطلب', 'تاكيد الطلب', 'اكمل الطلب', 'هو كده', 'checkout']) && !has(t, ['مش كده', 'مش كدا'])) r.intent = 'checkout';
  else if (has(t, NO) && t.split(' ').length <= 4) r.intent = 'no';
  else if (has(t, YES) && t.split(' ').length <= 4) r.intent = 'yes';
  else if (has(t, ['مرحبا', 'اهلا', 'السلام عليكم', 'صباح الخير', 'مساء الخير', 'هاي', 'هلو', 'hi', 'hello'])) r.intent = 'greet';
  else if (has(t, ['مساعده', 'ساعدني', 'help', 'ازاي'])) r.intent = 'help';
  // "بدون / من غير X" notes
  const nm = t.match(/(?:بدون|من غير|ما فيش|بلا)\s+([\p{L}]+(?:\s[\p{L}]+)?)/u);
  if (nm) r.without = nm[1];
  return r;
}

module.exports = { parse, findItems, tokNumber };
