'use strict';
// Optional local-LLM hookup (Ollama). The model ONLY understands the message
// and returns structured JSON. It never writes replies, prices or order totals:
// those always come from the database through bot.js, so the model cannot
// invent a dish, a price or an address.
const http = require('http');
const https = require('https');
const { URL } = require('url');

const INTENTS = ['add', 'remove', 'menu', 'cart', 'checkout', 'cancel', 'status', 'reorder', 'other_address', 'ingredients', 'human', 'yes', 'no', 'greet', 'unknown'];

function postJson(urlStr, body, timeoutMs) {
  return new Promise((resolve, reject) => {
    const u = new URL(urlStr);
    const lib = u.protocol === 'https:' ? https : http;
    const data = Buffer.from(JSON.stringify(body));
    const req = lib.request({ hostname: u.hostname, port: u.port, path: u.pathname, method: 'POST', timeout: timeoutMs,
      headers: { 'content-type': 'application/json', 'content-length': data.length } }, (res) => {
      let buf = '';
      res.on('data', (c) => { buf += c; if (buf.length > 1e6) req.destroy(new Error('too big')); });
      res.on('end', () => { try { resolve(JSON.parse(buf)); } catch (e) { reject(e); } });
    });
    req.on('timeout', () => req.destroy(new Error('timeout')));
    req.on('error', reject);
    req.end(data);
  });
}

async function extract(settings, menu, text, state) {
  const cfg = settings.llm;
  if (!cfg || !cfg.enabled) return null;
  const list = menu.filter((m) => m.available).map((m) => `${m.id}: ${m.name}`).join('\n');
  const system = [
    'You are an intent extractor for a restaurant ordering chatbot. The customer writes Arabic (often Egyptian dialect).',
    'Return ONLY JSON: {"intent": one of ' + JSON.stringify(INTENTS) + ', "items":[{"id":<menu id>,"qty":<int>}], "without": "<ingredient to remove or empty>"}.',
    'Use only ids from the menu below. If the customer names no dish, items must be empty. Never invent ids.',
    'Current conversation state: ' + state,
    'Menu:\n' + list,
  ].join('\n');
  try {
    const res = await postJson(cfg.url.replace(/\/$/, '') + '/api/chat', {
      model: cfg.model, stream: false, format: 'json', options: { temperature: 0 },
      messages: [{ role: 'system', content: system }, { role: 'user', content: String(text).slice(0, 500) }],
    }, cfg.timeoutMs || 20000);
    const out = JSON.parse(res && res.message && res.message.content);
    const ids = new Set(menu.map((m) => m.id));
    const intent = INTENTS.includes(out.intent) ? out.intent : 'unknown';
    const items = (Array.isArray(out.items) ? out.items : [])
      .filter((i) => ids.has(Number(i.id)))
      .map((i) => ({ id: Number(i.id), qty: Math.max(1, Math.min(20, parseInt(i.qty, 10) || 1)) }));
    return { intent, items, without: typeof out.without === 'string' ? out.without.slice(0, 40) : '' };
  } catch (e) {
    return { error: String(e.message || e) };
  }
}

async function ping(settings) {
  const cfg = settings.llm;
  return new Promise((resolve) => {
    try {
      const u = new URL(cfg.url.replace(/\/$/, '') + '/api/tags');
      const lib = u.protocol === 'https:' ? https : http;
      const req = lib.get({ hostname: u.hostname, port: u.port, path: u.pathname, timeout: 3000 }, (res) => {
        let b = ''; res.on('data', (c) => (b += c));
        res.on('end', () => { try { resolve({ ok: true, models: (JSON.parse(b).models || []).map((m) => m.name) }); } catch (e) { resolve({ ok: false, error: 'bad response' }); } });
      });
      req.on('error', (e) => resolve({ ok: false, error: e.message }));
      req.on('timeout', () => { req.destroy(); resolve({ ok: false, error: 'timeout' }); });
    } catch (e) { resolve({ ok: false, error: e.message }); }
  });
}

module.exports = { extract, ping };
