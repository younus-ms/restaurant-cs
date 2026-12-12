/* محرر مراحل خدمة العملاء المرئي (شبيه بواجهة n8n): سحب العقد، توصيل المخارج، تعديل الخصائص، إضافة وحذف أي مرحلة. */
(function () {
  'use strict';
  var COLORS = { 'تحكم': '#57534e', 'المنيو والسلة': '#c2410c', 'العنوان والدفع': '#0369a1', 'الشكاوى والموظف': '#b91c1c', 'ذكاء وأتمتة': '#7e22ce' };
  var NS = 'http://www.w3.org/2000/svg';
  var W = 190;

  function mount(m, api, h, toast, guard) {
    var flow, types, sel = null, dirty = false, drag = null, link = null;
    var canvas, inner, svg, side, status;

    function ports(def) {
      var t = types[def.type]; if (!t) return [];
      if (t.ports.length === 1 && t.ports[0] === 'dynamic') {
        var c = String((def.params && def.params.cases) || '').split(',').map(function (x) { return x.trim(); }).filter(Boolean);
        c.push('default'); return c.filter(function (x, i) { return c.indexOf(x) === i; });
      }
      return t.ports;
    }
    function nid(type) { var i = 1; while (flow.nodes[type + '_' + i]) i++; return type + '_' + i; }
    function setDirty(v) { dirty = v; status.textContent = v ? 'تعديلات غير محفوظة' : 'محفوظ'; status.style.color = v ? '#b91c1c' : '#15803d'; }

    function summary(def) {
      var p = def.params || {};
      var s = p.text || p.url || p.cases || p.subject || p.key || '';
      return String(s).replace(/\s+/g, ' ').slice(0, 40);
    }
    function nodeEl(id) {
      var def = flow.nodes[id], t = types[def.type] || { label: def.type, group: 'تحكم' };
      var col = COLORS[t.group] || '#57534e';
      var el = h('div', { class: 'fe-node' + (sel === id ? ' sel' : ''), 'data-id': id, style: 'left:' + def.x + 'px;top:' + def.y + 'px;direction:ltr' });
      el.append(h('div', { class: 'in fe-in' }));
      el.append(h('div', { class: 'hd', style: 'background:' + col + ';direction:rtl' }, h('span', {}, t.label), t.wait ? h('span', { title: 'ينتظر رد العميل' }, '⏸') : null));
      el.append(h('div', { class: 'bd', dir: 'auto' }, summary(def) || id));
      var pr = h('div', { class: 'ports' });
      ports(def).forEach(function (p) {
        var on = def.out && def.out[p];
        pr.append(h('div', { class: 'fe-port' }, h('span', {}, p), h('span', { class: 'fe-dot' + (on ? ' on' : ''), 'data-port': p, title: 'اسحب من هنا لعقدة أخرى' })));
      });
      el.append(pr);
      el.addEventListener('mousedown', function (e) {
        if (e.target.classList.contains('fe-dot')) {
          var pt = rel(e); link = { from: id, port: e.target.getAttribute('data-port'), x: pt.x, y: pt.y }; e.preventDefault(); e.stopPropagation(); return;
        }
        select(id, true);
        var pt2 = rel(e); drag = { id: id, dx: pt2.x - def.x, dy: pt2.y - def.y }; e.preventDefault();
      });
      return el;
    }
    function rel(e) { var r = inner.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; }
    function dotPos(id, port) {
      var el = inner.querySelector('.fe-node[data-id="' + id + '"]'); if (!el) return null;
      var d = el.querySelector('.fe-dot[data-port="' + port + '"]'); var r = inner.getBoundingClientRect();
      if (!d) return null; var b = d.getBoundingClientRect();
      return { x: b.left - r.left + b.width / 2, y: b.top - r.top + b.height / 2 };
    }
    function inPos(id) { var el = inner.querySelector('.fe-node[data-id="' + id + '"]'); if (!el) return null; var d = flow.nodes[id]; return { x: d.x, y: d.y + 18 }; }
    function path(a, b) { var dx = Math.max(40, Math.abs(b.x - a.x) / 2); return 'M' + a.x + ' ' + a.y + ' C' + (a.x + dx) + ' ' + a.y + ' ' + (b.x - dx) + ' ' + b.y + ' ' + b.x + ' ' + b.y; }
    function drawEdges() {
      while (svg.firstChild) svg.removeChild(svg.firstChild);
      var maxX = 800, maxY = 600;
      Object.keys(flow.nodes).forEach(function (id) {
        var d = flow.nodes[id]; maxX = Math.max(maxX, d.x + W + 80); maxY = Math.max(maxY, d.y + 260);
        ports(d).forEach(function (p) {
          var to = d.out && d.out[p]; if (!to || !flow.nodes[to]) return;
          var a = dotPos(id, p), b = inPos(to); if (!a || !b) return;
          var pa = document.createElementNS(NS, 'path'); pa.setAttribute('d', path(a, b)); pa.setAttribute('class', 'fe-edge');
          var tt = document.createElementNS(NS, 'title'); tt.textContent = 'اضغط لحذف هذا الرابط (' + p + ')'; pa.appendChild(tt);
          pa.addEventListener('click', function () { delete flow.nodes[id].out[p]; setDirty(true); redraw(); });
          svg.appendChild(pa);
        });
      });
      if (link) {
        var a2 = dotPos(link.from, link.port); if (a2) { var pl = document.createElementNS(NS, 'path'); pl.setAttribute('d', path(a2, { x: link.x, y: link.y })); pl.setAttribute('class', 'fe-edge'); pl.setAttribute('style', 'stroke-dasharray:5;pointer-events:none'); svg.appendChild(pl); }
      }
      svg.setAttribute('width', maxX); svg.setAttribute('height', maxY); inner.style.width = maxX + 'px'; inner.style.height = maxY + 'px';
    }
    function redraw() {
      Array.prototype.slice.call(inner.querySelectorAll('.fe-node')).forEach(function (n) { n.remove(); });
      Object.keys(flow.nodes).forEach(function (id) { inner.append(nodeEl(id)); });
      drawEdges(); panel();
    }
    function select(id, soft) {
      sel = id;
      Array.prototype.slice.call(inner.querySelectorAll('.fe-node')).forEach(function (n) { n.classList.toggle('sel', n.getAttribute('data-id') === id); });
      panel();
    }

    function panel() {
      side.innerHTML = '';
      if (!sel || !flow.nodes[sel]) { side.append(h('b', {}, 'خصائص المرحلة'), h('p', { class: 'fe-hint' }, 'اضغط على أي مرحلة لتعديلها. اسحب المرحلة لتحريكها. اسحب من الدائرة الصغيرة على يمين المرحلة إلى مرحلة أخرى لتوصيلهما. اضغط على الخط لحذف الرابط.'),
        h('p', { class: 'fe-hint' }, 'المراحل ذات علامة ⏸ تنتظر رد العميل. أي مخرج غير موصول يعيد العميل لنقطة الانتظار الرئيسية.')); return; }
      var def = flow.nodes[sel], t = types[def.type];
      side.append(h('b', {}, t.label), h('div', { class: 'fe-hint' }, 'المعرّف: ' + sel + (t.desc ? ' | ' + t.desc : '')));
      t.params.forEach(function (pp) {
        var val = def.params[pp.key] !== undefined ? def.params[pp.key] : pp.default, inp;
        if (pp.kind === 'textarea') inp = h('textarea', { rows: 4, dir: 'auto' }, String(val));
        else if (pp.kind === 'select') inp = h('select', {}, pp.options.map(function (o) { return h('option', { value: o, selected: String(val) === o }, o); }));
        else inp = h('input', { value: String(val), type: pp.kind === 'number' ? 'number' : 'text', dir: 'auto' });
        var ev = function () { def.params[pp.key] = inp.value; setDirty(true); if (def.type === 'switch' && pp.key === 'cases') { redrawKeep(); } else refreshNode(sel); };
        inp.addEventListener('input', ev); inp.addEventListener('change', ev);
        side.append(h('label', {}, pp.label), inp);
      });
      var ps = ports(def);
      if (ps.length) {
        side.append(h('label', {}, 'التوصيلات (المخرج ← المرحلة التالية)'));
        ps.forEach(function (p) {
          var s = h('select', {}, h('option', { value: '' }, '— نقطة الانتظار الرئيسية —'), Object.keys(flow.nodes).filter(function (k) { return k !== sel || true; }).map(function (k) { return h('option', { value: k, selected: def.out && def.out[p] === k }, (types[flow.nodes[k].type] || {}).label + ' (' + k + ')'); }));
          s.addEventListener('change', function () { if (!def.out) def.out = {}; if (s.value) def.out[p] = s.value; else delete def.out[p]; setDirty(true); redrawKeep(); });
          side.append(h('div', { class: 'row' }, h('span', { style: 'width:70px;font-size:.85rem' }, p), s));
        });
      }
      if (def.type !== 'start') side.append(h('div', { class: 'row' }, h('button', { class: 'btn red sm', on: { click: function () {
        if (!confirm('حذف هذه المرحلة وكل الروابط الداخلة إليها؟')) return;
        delete flow.nodes[sel];
        Object.keys(flow.nodes).forEach(function (k) { var o = flow.nodes[k].out || {}; Object.keys(o).forEach(function (p) { if (o[p] === sel) delete o[p]; }); });
        if (flow.home === sel) { var w = Object.keys(flow.nodes).filter(function (k) { return flow.nodes[k].type === 'wait_input'; })[0]; flow.home = w || flow.home; }
        sel = null; setDirty(true); redraw();
      } } }, 'حذف المرحلة')));
    }
    function refreshNode(id) { var old = inner.querySelector('.fe-node[data-id="' + id + '"]'); if (!old) return; old.replaceWith(nodeEl(id)); drawEdges(); }
    function redrawKeep() { var s = sel; redraw(); sel = s; select(s); }

    document.addEventListener('mousemove', onMove); document.addEventListener('mouseup', onUp);
    function onMove(e) {
      if (!inner || !inner.isConnected) return;
      if (drag) { var p = rel(e), d = flow.nodes[drag.id]; d.x = Math.max(0, Math.round((p.x - drag.dx) / 10) * 10); d.y = Math.max(0, Math.round((p.y - drag.dy) / 10) * 10);
        var el = inner.querySelector('.fe-node[data-id="' + drag.id + '"]'); el.style.left = d.x + 'px'; el.style.top = d.y + 'px'; setDirty(true); drawEdges(); }
      else if (link) { var q = rel(e); link.x = q.x; link.y = q.y; drawEdges(); }
    }
    function onUp(e) {
      if (!inner || !inner.isConnected) return;
      if (link) {
        var t = e.target.closest ? e.target.closest('.fe-node') : null;
        if (t) { var to = t.getAttribute('data-id'); var d = flow.nodes[link.from]; if (!d.out) d.out = {}; d.out[link.port] = to; setDirty(true); }
        link = null; var s = sel; redraw(); if (s) select(s);
      }
      drag = null;
    }

    function check() {
      var msgs = [], reach = {}, q = [flow.start]; reach[flow.start] = 1;
      while (q.length) { var id = q.shift(), d = flow.nodes[id]; if (!d) continue; Object.keys(d.out || {}).forEach(function (p) { var to = d.out[p]; if (to && !reach[to]) { reach[to] = 1; q.push(to); } }); }
      reach[flow.home] = 1;
      Object.keys(flow.nodes).forEach(function (id) { if (!reach[id] && flow.nodes[id].type !== 'start') msgs.push('مرحلة غير موصولة بالمسار: ' + (types[flow.nodes[id].type] || {}).label + ' (' + id + ')'); });
      Object.keys(flow.nodes).forEach(function (id) { var d = flow.nodes[id]; if (reach[id]) ports(d).forEach(function (p) { if (!(d.out && d.out[p]) && types[d.type].group !== 'تحكم' || (!(d.out && d.out[p]) && d.type === 'switch' && p !== 'default')) msgs.push('مخرج غير موصول: ' + id + ' / ' + p + ' (سيعود العميل لنقطة الانتظار)'); }); });
      return msgs;
    }

    /* ---- شريط الأدوات ---- */
    status = h('span', { style: 'font-weight:700' }, 'محفوظ');
    var addType = h('select', {});
    var load = function () {
      return api('/api/flow').then(function (d) {
        flow = d.flow; types = d.types;
        Object.keys(flow.nodes).forEach(function (k) { var n = flow.nodes[k]; n.out = n.out || {}; n.params = n.params || {}; });
        addType.innerHTML = '';
        var groups = {}; Object.keys(types).forEach(function (k) { if (k === 'start') return; (groups[types[k].group] = groups[types[k].group] || []).push(k); });
        Object.keys(groups).forEach(function (g) { var og = h('optgroup', { label: g }); groups[g].forEach(function (k) { og.append(h('option', { value: k }, types[k].label)); }); addType.append(og); });
        sel = null; redraw(); setDirty(false);
      });
    };
    var fileIn = h('input', { type: 'file', accept: '.json,application/json', hidden: true });
    fileIn.addEventListener('change', function () {
      var f = fileIn.files[0]; if (!f) return; var r = new FileReader();
      r.onload = function () { try { var o = JSON.parse(r.result); if (!o.nodes) throw 0; flow = o.flow || o; Object.keys(flow.nodes).forEach(function (k) { var n = flow.nodes[k]; n.out = n.out || {}; n.params = n.params || {}; n.x = n.x || 0; n.y = n.y || 0; }); sel = null; redraw(); setDirty(true); toast('تم الاستيراد. راجع ثم اضغط حفظ.'); } catch (e) { toast('ملف غير صالح', true); } };
      r.readAsText(f); fileIn.value = '';
    });
    var bar = h('div', { class: 'row' },
      h('button', { class: 'btn', on: { click: guard(function () { return api('/api/flow', 'PUT', { flow: flow }).then(function (r) { flow = r.flow; Object.keys(flow.nodes).forEach(function (k) { flow.nodes[k].out = flow.nodes[k].out || {}; }); redraw(); setDirty(false); toast('تم حفظ المراحل وتفعيلها على المحادثات الجديدة'); }); }) } }, 'حفظ وتفعيل'),
      h('button', { class: 'btn alt', on: { click: guard(function () { var m = check(); alert(m.length ? m.join('\n') : 'لا توجد مشاكل في الخريطة ✅'); }) } }, 'فحص'),
      h('button', { class: 'btn alt', on: { click: guard(function () { var a = h('a', { href: URL.createObjectURL(new Blob([JSON.stringify({ flow: flow }, null, 1)], { type: 'application/json' })), download: 'flow.json' }); a.click(); }) } }, 'تصدير'),
      h('button', { class: 'btn alt', on: { click: function () { fileIn.click(); } } }, 'استيراد'),
      h('button', { class: 'btn red', on: { click: guard(function () { if (!confirm('الرجوع للخريطة الافتراضية؟ سيتم حذف تعديلاتك.')) return Promise.resolve(); return api('/api/flow/reset', 'POST').then(load); }) } }, 'استرجاع الافتراضي'),
      h('span', { class: 'sp' }), status);
    var add = h('div', { class: 'row' }, 'إضافة مرحلة: ', addType, h('button', { class: 'btn sm', on: { click: function () {
      var t = addType.value; if (!t) return; var id = nid(t), params = {};
      types[t].params.forEach(function (pp) { params[pp.key] = pp.default; });
      flow.nodes[id] = { type: t, params: params, out: {}, x: canvas.scrollLeft + 40 + Math.floor(Math.random() * 60), y: canvas.scrollTop + 40 + Math.floor(Math.random() * 60) };
      sel = id; setDirty(true); redraw(); select(id);
    } } }, '+ إضافة'));
    svg = document.createElementNS(NS, 'svg');
    inner = h('div', { style: 'position:relative;min-width:100%;min-height:100%' });
    inner.append(svg);
    canvas = h('div', { class: 'fe-canvas' }, inner);
    side = h('div', { class: 'fe-side' });
    m.append(h('p', { class: 'note' }, 'هذه هي «مراحل خدمة العملاء». كل مرحلة عقدة يمكن إضافتها أو تعديلها أو حذفها أو إعادة توصيلها. التغييرات تسري على المحادثات الجديدة بعد «حفظ وتفعيل».'), bar, add, h('div', { class: 'fe' }, canvas, side), fileIn);
    return load();
  }
  window.MatamFlow = { mount: mount };
})();
