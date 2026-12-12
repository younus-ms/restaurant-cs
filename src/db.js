'use strict';
// Tiny JSON-file database. Zero dependencies. Fine for a demo / small group;
// replace with PostgreSQL/SQLite for production (see docs).
const fs = require('fs');
const path = require('path');
const { seedData } = require('./seed');

class DB {
  constructor(file) {
    this.file = file;
    this.printed = null; // passwords generated on first run (printed once)
    if (file && fs.existsSync(file)) {
      this.data = JSON.parse(fs.readFileSync(file, 'utf8'));
      if (!this.data.feedback) this.data.feedback = [];
    } else {
      const s = seedData();
      this.data = s.data;
      this.printed = s.passwords;
      this.save();
    }
  }
  save() {
    if (!this.file) return;
    fs.mkdirSync(path.dirname(this.file), { recursive: true });
    const tmp = this.file + '.tmp';
    fs.writeFileSync(tmp, JSON.stringify(this.data, null, 1));
    fs.renameSync(tmp, this.file);
  }
  nextId(kind) {
    const seq = this.data.meta.seq;
    seq[kind] = (seq[kind] || 0) + 1;
    return seq[kind];
  }
  // --- lookups
  customerByPhone(phone) { return this.data.customers.find((c) => c.phone === phone && !c.deleted); }
  restaurant(id) { return this.data.restaurants.find((r) => r.id === id); }
  menuItem(id) { return this.data.menu.find((m) => m.id === id); }
  branchForArea(areaNorm) {
    const { norm } = require('./util');
    return this.data.branches.find((b) => b.areas.some((a) => norm(a) === areaNorm || (areaNorm && areaNorm.includes(norm(a)))));
  }
  purgeOldConversations() {
    const days = this.data.settings.retentionDays;
    if (!days) return 0;
    const cutoff = Date.now() - days * 86400000;
    const before = this.data.conversations.length;
    this.data.conversations = this.data.conversations.filter((c) => c.updatedAt >= cutoff);
    if (before !== this.data.conversations.length) this.save();
    return before - this.data.conversations.length;
  }
}
module.exports = { DB };
