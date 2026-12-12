'use strict';
const crypto = require('crypto');

// Arabic normalisation used for all matching.
function norm(s) {
  return String(s == null ? '' : s)
    .replace(/[\u064B-\u065F\u0670\u0640]/g, '')
    .replace(/[أإآٱ]/g, 'ا')
    .replace(/ى/g, 'ي')
    .replace(/ة/g, 'ه')
    .replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d))
    .replace(/[۰-۹]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d))
    .toLowerCase()
    .replace(/[^\p{L}\p{N}\s]/gu, ' ')
    .replace(/\s+/g, ' ')
    .trim();
}

// Egyptian mobile numbers -> 01XXXXXXXXX. Anything else: digits only.
function normPhone(p) {
  let d = norm(p).replace(/\D/g, '');
  if (d.startsWith('0020')) d = d.slice(4);
  else if (d.startsWith('20') && d.length === 12) d = d.slice(2);
  if (/^1\d{9}$/.test(d)) d = '0' + d;
  return d;
}

function maskPhone(p) {
  const d = String(p || '');
  return d.length >= 7 ? d.slice(0, 3) + '****' + d.slice(-3) : '***';
}

function hashPassword(pw, salt) {
  salt = salt || crypto.randomBytes(16).toString('hex');
  const h = crypto.scryptSync(String(pw), salt, 32).toString('hex');
  return salt + ':' + h;
}
function checkPassword(pw, stored) {
  if (!stored || !stored.includes(':')) return false;
  const [salt, h] = stored.split(':');
  const x = crypto.scryptSync(String(pw), salt, 32);
  const y = Buffer.from(h, 'hex');
  return x.length === y.length && crypto.timingSafeEqual(x, y);
}
function randomPassword() {
  const chars = 'abcdefghjkmnpqrstuvwxyz23456789';
  let s = '';
  const b = crypto.randomBytes(10);
  for (const x of b) s += chars[x % chars.length];
  return s;
}
function token() { return crypto.randomBytes(24).toString('hex'); }

function money(n, cur) { return (Math.round(n * 100) / 100).toString().replace(/\.0+$/, '') + ' ' + (cur || 'ج.م'); }

module.exports = { norm, normPhone, maskPhone, hashPassword, checkPassword, randomPassword, token, money };
