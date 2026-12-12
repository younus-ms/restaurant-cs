'use strict';
const { DB } = require('../src/db');
const bot = require('../src/bot');
function setup() { return new DB(null); }
async function chat(db, phone) {
  const conv = bot.newConversation(db, 's' + Math.random(), phone);
  const first = bot.start(db, conv);
  const say = async (t) => (await bot.handle(db, conv, t)).map((r) => r.text).join('\n---\n');
  return { conv, first: first.map((r) => r.text).join('\n'), say };
}
module.exports = { setup, chat };
