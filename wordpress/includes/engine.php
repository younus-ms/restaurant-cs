<?php
/**
 * محرك مراحل خدمة العملاء (RPA): خريطة عقد قابلة للتعديل من الواجهة المرئية.
 * كل مرحلة = عقدة (نوع + إعدادات + مخارج). المحرك ينفذ العقد بالتتابع ويتوقف عند عقد الانتظار.
 * كل الحقائق (أسعار، عناوين، إجماليات) تأتي من قاعدة البيانات، والنموذج اللغوي يفهم فقط.
 */
if (!defined('ABSPATH')) exit;

const MATAM_WAIT = '__wait__';

function matam_status_ar() { return array('new' => 'تم استلام الطلب', 'preparing' => 'قيد التحضير', 'out' => 'خرج للتوصيل', 'delivered' => 'تم التسليم', 'cancelled' => 'ملغي'); }

/* ================== تعريف أنواع العقد (للمحرر المرئي) ================== */
function matam_node_types() {
    $t = function ($label, $group, $ports, $params = array(), $desc = '', $wait = false) { return array('label' => $label, 'group' => $group, 'ports' => $ports, 'params' => $params, 'desc' => $desc, 'wait' => $wait); };
    $p = function ($key, $label, $kind = 'text', $def = '', $opts = null) { $a = array('key' => $key, 'label' => $label, 'kind' => $kind, 'default' => $def); if ($opts) $a['options'] = $opts; return $a; };
    return array(
        'start' => $t('بداية المحادثة', 'تحكم', array('next')),
        'identify_customer' => $t('التعرف على العميل (بالرقم)', 'تحكم', array('known', 'unknown'), array(), 'يبحث عن رقم العميل في قاعدة العملاء.'),
        'send_message' => $t('إرسال رسالة', 'تحكم', array('next'), array($p('text', 'نص الرسالة', 'textarea', ''), $p('chips', 'أزرار سريعة (مفصولة بفاصلة)'))),
        'wait_input' => $t('انتظار رد العميل', 'تحكم', array('next'), array($p('text', 'رسالة قبل الانتظار (اختياري)', 'textarea')), '', true),
        'ask' => $t('سؤال العميل وحفظ الإجابة', 'تحكم', array('next'), array($p('text', 'السؤال', 'textarea'), $p('var', 'اسم المتغير', 'text', 'answer'), $p('min_len', 'أقل عدد حروف', 'number', 2), $p('retry_text', 'رسالة عند الإجابة القصيرة', 'text', 'اكتب إجابة أوضح من فضلك.'), $p('chips', 'أزرار سريعة')), '', true),
        'understand' => $t('فهم الرسالة (نية + أصناف)', 'تحكم', array('next'), array(), 'يحلل آخر رسالة بالقواعد، ويستعين بالنموذج اللغوي حسب الإعدادات.'),
        'switch' => $t('تفريع حسب قيمة', 'تحكم', array('dynamic'), array($p('var', 'المتغير', 'text', 'intent'), $p('cases', 'القيم (مفصولة بفاصلة)', 'textarea')), 'كل قيمة لها مخرج، وهناك مخرج default.'),
        'condition' => $t('شرط', 'تحكم', array('true', 'false'), array($p('var', 'المتغير'), $p('op', 'العملية', 'select', 'not_empty', array('not_empty', 'empty', 'equals', 'contains')), $p('value', 'القيمة'))),
        'set_var' => $t('ضبط متغير', 'تحكم', array('next'), array($p('key', 'الاسم'), $p('value', 'القيمة (تدعم {{متغير}})'))),
        'end' => $t('نهاية', 'تحكم', array()),
        'menu_show' => $t('عرض المنيو', 'المنيو والسلة', array('next'), array($p('chips', 'أزرار سريعة', 'text', 'خلاص'))),
        'ingredients_show' => $t('عرض مكونات صنف', 'المنيو والسلة', array('next')),
        'cart_add' => $t('إضافة للسلة', 'المنيو والسلة', array('added', 'clarify', 'none'), array($p('suffix', 'نص بعد السلة', 'text', 'حاجة تانية؟ أو اكتب «خلاص» لإتمام الطلب.')), 'يضيف الأصناف التي فهمها، ويسأل لو الاسم ينطبق على أكثر من صنف.'),
        'clarify_resolve' => $t('اختيار صنف عند اللبس', 'المنيو والسلة', array('done', 'cancel'), array(), '', true),
        'cart_remove' => $t('حذف من السلة', 'المنيو والسلة', array('next')),
        'cart_show' => $t('عرض السلة', 'المنيو والسلة', array('next'), array($p('prefix', 'نص قبل السلة'), $p('suffix', 'نص بعد السلة'))),
        'cart_clear' => $t('تفريغ السلة', 'المنيو والسلة', array('next'), array($p('text', 'رسالة', 'text', 'تمام، ألغيت الطلب الحالي. لو عايز تبدأ من جديد اكتب «المنيو».'))),
        'cart_check' => $t('هل السلة فيها أصناف؟', 'المنيو والسلة', array('yes', 'no')),
        'reorder' => $t('تكرار الطلب السابق', 'المنيو والسلة', array('next', 'none')),
        'status_show' => $t('حالة الطلبات', 'المنيو والسلة', array('next')),
        'address_choose' => $t('اختيار عنوان محفوظ', 'العنوان والدفع', array('chosen', 'new', 'no_saved'), array(), 'يعرض العناوين المحفوظة ويؤكد واحدًا، أو يقبل عنوانًا آخر.', true),
        'address_capture' => $t('استلام عنوان جديد', 'العنوان والدفع', array('ok', 'need_area', 'cancel'), array($p('text', 'نص الطلب', 'textarea', 'اكتب عنوان التوصيل بالتفصيل (الشارع، رقم العمارة، الدور، الشقة، وأي علامة مميزة).')), '', true),
        'area_resolve' => $t('تحديد المنطقة', 'العنوان والدفع', array('ok', 'cancel'), array(), '', true),
        'branch_resolve' => $t('تحديد الفرع حسب المنطقة', 'العنوان والدفع', array('ok', 'no_branch')),
        'payment_choose' => $t('اختيار طريقة الدفع', 'العنوان والدفع', array('ok'), array(), '', true),
        'order_confirm' => $t('ملخص الطلب والتأكيد', 'العنوان والدفع', array('yes', 'edit', 'cancel', 'new_address'), array(), '', true),
        'order_create' => $t('إنشاء الطلب (طلب لكل مطعم)', 'العنوان والدفع', array('next')),
        'post_save_offer' => $t('عرض حفظ البيانات (بموافقة العميل)', 'العنوان والدفع', array('next'), array(), '', true),
        'cancel_order' => $t('إلغاء طلب', 'العنوان والدفع', array('next'), array(), '', true),
        'feedback_collect' => $t('شكوى / اقتراح', 'الشكاوى والموظف', array('done', 'cancel'), array($p('type', 'النوع', 'select', 'auto', array('auto', 'complaint', 'suggestion'))), 'يسجل في صندوق الشكاوى والاقتراحات.', true),
        'human_handoff' => $t('تحويل لموظف خدمة العملاء', 'الشكاوى والموظف', array('next'), array($p('text', 'رسالة التحويل', 'textarea', 'تمام، حولت المحادثة لموظف خدمة العملاء (رقم المتابعة F{{fid}}). هيرد عليك هنا في أقرب وقت. ولو عايز ترجع للمساعد الآلي اكتب «رجوع للبوت».'))),
        'llm_answer' => $t('إجابة من النموذج اللغوي', 'ذكاء وأتمتة', array('answered', 'none'), array($p('extra', 'تعليمات إضافية للنموذج', 'textarea')), 'يجيب بالاعتماد على المنيو فقط. لو النموذج غير مفعّل يخرج من none.'),
        'http_request' => $t('طلب HTTP (Webhook)', 'ذكاء وأتمتة', array('next', 'error'), array($p('url', 'الرابط'), $p('method', 'الطريقة', 'select', 'POST', array('POST', 'GET')), $p('body', 'المحتوى JSON (يدعم {{متغير}})', 'textarea', '{"phone":"{{phone}}","order":"{{last_order_no}}"}')), 'لا يعمل إلا للمضيفين المسموحين في الإعدادات.'),
        'email_notify' => $t('إرسال بريد للإدارة', 'ذكاء وأتمتة', array('next'), array($p('subject', 'العنوان', 'text', 'تنبيه من المساعد'), $p('body', 'النص', 'textarea', 'عميل {{phone}}: {{input}}')), 'يرسل للبريد المضبوط في الإعدادات عبر wp_mail.'),
    );
}

function matam_node_ports($def, $types) {
    $ty = isset($types[$def['type']]) ? $types[$def['type']] : null;
    if (!$ty) return array();
    if ($ty['ports'] === array('dynamic')) {
        $cases = array_values(array_filter(array_map('trim', explode(',', isset($def['params']['cases']) ? $def['params']['cases'] : ''))));
        $cases[] = 'default';
        return array_values(array_unique($cases));
    }
    return $ty['ports'];
}

/* ================== الخريطة الافتراضية ================== */
function matam_default_flow() {
    $N = array();
    $n = function ($id, $type, $params = array(), $out = array()) use (&$N) { $N[$id] = array('type' => $type, 'params' => $params, 'out' => $out); };
    $chipsMain = 'المنيو,شكوى أو اقتراح,كلمني موظف';
    $n('start', 'start', array(), array('next' => 'identify'));
    $n('identify', 'identify_customer', array(), array('known' => 'greet_known', 'unknown' => 'ask_name'));
    $n('greet_known', 'send_message', array('text' => 'أهلاً {{customer_first}} 👋 معاك مساعد {{group_name}}. تحب تطلب إيه النهاردة؟', 'chips' => 'المنيو,نفس طلبي السابق,شكوى أو اقتراح,كلمني موظف'), array('next' => 'wait_main'));
    $n('ask_name', 'ask', array('text' => 'أهلاً بيك في {{group_name}} 👋 مش لاقيين رقمك مسجل عندنا. اسمك إيه؟', 'var' => 'guest_name', 'min_len' => 2, 'retry_text' => 'اكتب اسمك من فضلك (حروف فقط).'), array('next' => 'greet_guest'));
    $n('greet_guest', 'send_message', array('text' => 'أهلاً يا {{guest_name}} 👋 تحب تطلب إيه؟ اكتب «المنيو» لو عايز تشوف الأصناف.', 'chips' => $chipsMain), array('next' => 'wait_main'));
    $n('wait_main', 'wait_input', array(), array('next' => 'understand'));
    $n('understand', 'understand', array(), array('next' => 'route'));
    $n('route', 'switch', array('var' => 'intent', 'cases' => 'greet,help,menu,ingredients,cart,status,reorder,cancel,remove,add,checkout,yes,other_address,human,complaint,suggestion,feedback_choice'), array(
        'greet' => 'msg_greet', 'help' => 'msg_help', 'menu' => 'menu', 'ingredients' => 'ingredients', 'cart' => 'cart_show', 'status' => 'status',
        'reorder' => 'reorder', 'cancel' => 'cancel_order', 'remove' => 'cart_remove', 'add' => 'cart_add', 'checkout' => 'has_cart', 'yes' => 'has_cart',
        'other_address' => 'has_cart_addr', 'human' => 'handoff', 'complaint' => 'feedback', 'suggestion' => 'feedback', 'feedback_choice' => 'feedback', 'default' => 'ai'));
    $n('msg_greet', 'send_message', array('text' => 'أهلاً بيك 👋 تحب تطلب إيه؟', 'chips' => 'المنيو'), array('next' => 'wait_main'));
    $n('msg_help', 'send_message', array('text' => 'تقدر تكتب اسم الأكل والكمية (مثال: «2 تشيز برجر وبطاطس»)، أو «المنيو»، أو «مكونات الكباب». لما تخلص اكتب «خلاص». ولو عايز حد من الفريق اكتب «موظف».', 'chips' => 'المنيو'), array('next' => 'wait_main'));
    $n('menu', 'menu_show', array('chips' => 'خلاص'), array('next' => 'wait_main'));
    $n('ingredients', 'ingredients_show', array(), array('next' => 'wait_main'));
    $n('cart_show', 'cart_show', array(), array('next' => 'wait_main'));
    $n('status', 'status_show', array(), array('next' => 'wait_main'));
    $n('reorder', 'reorder', array(), array('next' => 'wait_main', 'none' => 'wait_main'));
    $n('cancel_order', 'cancel_order', array(), array('next' => 'wait_main'));
    $n('cart_remove', 'cart_remove', array(), array('next' => 'wait_main'));
    $n('cart_add', 'cart_add', array(), array('added' => 'wait_main', 'clarify' => 'clarify', 'none' => 'msg_noitem'));
    $n('clarify', 'clarify_resolve', array(), array('done' => 'wait_main', 'cancel' => 'wait_main'));
    $n('msg_noitem', 'send_message', array('text' => 'معنديش الصنف ده. اكتب «المنيو» لتشوف الأصناف.', 'chips' => 'المنيو'), array('next' => 'wait_main'));
    $n('has_cart', 'cart_check', array(), array('yes' => 'addr_choose', 'no' => 'msg_empty'));
    $n('has_cart_addr', 'cart_check', array(), array('yes' => 'addr_capture', 'no' => 'msg_empty'));
    $n('msg_empty', 'send_message', array('text' => 'السلة فاضية. اكتب «المنيو» عشان تختار.', 'chips' => 'المنيو'), array('next' => 'wait_main'));
    $n('addr_choose', 'address_choose', array(), array('chosen' => 'branch', 'new' => 'addr_capture', 'no_saved' => 'addr_capture'));
    $n('addr_capture', 'address_capture', array(), array('ok' => 'branch', 'need_area' => 'area', 'cancel' => 'wait_main'));
    $n('area', 'area_resolve', array(), array('ok' => 'branch', 'cancel' => 'wait_main'));
    $n('branch', 'branch_resolve', array(), array('ok' => 'pay', 'no_branch' => 'area'));
    $n('pay', 'payment_choose', array(), array('ok' => 'confirm'));
    $n('confirm', 'order_confirm', array(), array('yes' => 'create', 'edit' => 'msg_edit', 'cancel' => 'clear_all', 'new_address' => 'addr_capture'));
    $n('msg_edit', 'send_message', array('text' => 'تمام، قولي تعدل إيه أو اطلب حاجة تانية. ولما تخلص اكتب «خلاص».', 'chips' => 'المنيو,السلة,خلاص'), array('next' => 'wait_main'));
    $n('clear_all', 'cart_clear', array('text' => 'تمام، ألغيت الطلب. نورتنا 🌿'), array('next' => 'wait_main'));
    $n('create', 'order_create', array(), array('next' => 'save_offer'));
    $n('save_offer', 'post_save_offer', array(), array('next' => 'wait_main'));
    $n('feedback', 'feedback_collect', array('type' => 'auto'), array('done' => 'wait_main', 'cancel' => 'wait_main'));
    $n('handoff', 'human_handoff', array(), array('next' => 'wait_main'));
    $n('ai', 'llm_answer', array(), array('answered' => 'wait_main', 'none' => 'msg_unknown'));
    $n('msg_unknown', 'send_message', array('text' => 'مفهمتش قصدك 🙏 اكتب اسم الصنف أو «المنيو». لو عايز موظف اكتب «موظف».', 'chips' => 'المنيو'), array('next' => 'wait_main'));
    // تخطيط تلقائي حسب العمق
    $depth = array('start' => 0); $q = array('start');
    while ($q) { $id = array_shift($q); foreach ($N[$id]['out'] as $to) if (isset($N[$to]) && !isset($depth[$to])) { $depth[$to] = $depth[$id] + 1; $q[] = $to; } }
    $rows = array();
    foreach ($N as $id => &$d) { $dp = isset($depth[$id]) ? $depth[$id] : 0; $rows[$dp] = isset($rows[$dp]) ? $rows[$dp] + 1 : 0; $d['x'] = 40 + $dp * 250; $d['y'] = 30 + $rows[$dp] * 96; }
    unset($d);
    return array('start' => 'start', 'home' => 'wait_main', 'globals' => array('human' => 'handoff'), 'nodes' => $N);
}

function matam_get_flow() {
    $f = get_option('matam_flow');
    if (!is_array($f) || empty($f['nodes'])) { $f = matam_default_flow(); }
    return $f;
}

/** تحقق من الخريطة قبل الحفظ. يرجع [flow منظف, أخطاء] */
function matam_validate_flow($in) {
    $types = matam_node_types(); $errs = array();
    if (!is_array($in) || empty($in['nodes']) || !is_array($in['nodes'])) return array(null, array('الخريطة فارغة'));
    if (count($in['nodes']) > 150) return array(null, array('عدد العقد كبير جدًا (الحد 150)'));
    $nodes = array();
    foreach ($in['nodes'] as $id => $d) {
        $id = (string)$id;
        if (!preg_match('/^[A-Za-z0-9_\-]{1,40}$/', $id)) { $errs[] = 'معرّف عقدة غير صالح'; continue; }
        if (!is_array($d) || !isset($d['type']) || !isset($types[$d['type']])) { $errs[] = "نوع غير معروف في العقدة $id"; continue; }
        $params = array();
        foreach ($types[$d['type']]['params'] as $pp) {
            $val = isset($d['params'][$pp['key']]) ? $d['params'][$pp['key']] : $pp['default'];
            $params[$pp['key']] = mb_substr(is_scalar($val) ? (string)$val : '', 0, 1500);
        }
        $nodes[$id] = array('type' => $d['type'], 'params' => $params, 'out' => array(), 'x' => (int)(isset($d['x']) ? $d['x'] : 0), 'y' => (int)(isset($d['y']) ? $d['y'] : 0));
        $nodes[$id]['_out'] = isset($d['out']) && is_array($d['out']) ? $d['out'] : array();
    }
    foreach ($nodes as $id => &$d) {
        $ports = matam_node_ports($d, $types);
        foreach ($ports as $pt) { $to = isset($d['_out'][$pt]) ? (string)$d['_out'][$pt] : ''; if ($to !== '') { if (isset($nodes[$to])) $d['out'][$pt] = $to; else $errs[] = "مخرج $pt في $id يشير لعقدة محذوفة"; } }
        unset($d['_out']);
    }
    unset($d);
    $start = isset($in['start']) ? (string)$in['start'] : 'start';
    if (!isset($nodes[$start]) || $nodes[$start]['type'] !== 'start') {
        $start = null; foreach ($nodes as $id => $d) if ($d['type'] === 'start') { $start = $id; break; }
        if (!$start) $errs[] = 'لازم توجد عقدة «بداية المحادثة»';
    }
    $home = isset($in['home']) && isset($nodes[$in['home']]) ? $in['home'] : null;
    if (!$home) { foreach ($nodes as $id => $d) if ($d['type'] === 'wait_input') { $home = $id; break; } }
    if (!$home) $errs[] = 'لازم توجد عقدة «انتظار رد العميل» واحدة على الأقل';
    $hum = isset($in['globals']['human']) && isset($nodes[$in['globals']['human']]) ? $in['globals']['human'] : null;
    if (!$hum) { foreach ($nodes as $id => $d) if ($d['type'] === 'human_handoff') { $hum = $id; break; } }
    if ($errs) return array(null, $errs);
    return array(array('start' => $start, 'home' => $home, 'globals' => array('human' => $hum), 'nodes' => $nodes), array());
}

/* ================== أدوات السلة والنصوص ================== */
function matam_live_menu() { return matam_menu(0, true); }
function matam_rname($id) { static $c = array(); if (!isset($c[$id])) { $r = matam_restaurant($id); $c[$id] = $r ? $r['name'] : ''; } return $c[$id]; }
function matam_first_name($n) { $p = explode(' ', trim((string)$n)); return $p[0]; }

function matam_cart_groups($cart) {
    $groups = array();
    foreach ($cart as $line) {
        $it = matam_item($line['id']); if (!$it) continue;
        $rid = $it['restaurant_id'];
        if (!isset($groups[$rid])) $groups[$rid] = array('restaurant' => matam_restaurant($rid), 'lines' => array(), 'sub' => 0);
        $groups[$rid]['lines'][] = array('it' => $it, 'qty' => $line['qty'], 'notes' => isset($line['notes']) ? $line['notes'] : array());
        $groups[$rid]['sub'] += $it['price'] * $line['qty'];
    }
    return array_values($groups);
}
function matam_line_text($l) { return '• ' . $l['qty'] . ' × ' . $l['it']['name'] . ' = ' . matam_money($l['it']['price'] * $l['qty']) . ($l['notes'] ? ' (' . implode('، ', $l['notes']) . ')' : ''); }
function matam_cart_text($cart) {
    $gs = matam_cart_groups($cart);
    if (!$gs) return 'السلة فاضية دلوقتي.';
    $o = array();
    foreach ($gs as $g) $o[] = '🍽️ ' . $g['restaurant']['name'] . "\n" . implode("\n", array_map('matam_line_text', $g['lines'])) . "\nالإجمالي: " . matam_money($g['sub']);
    return implode("\n\n", $o);
}
function matam_add_to_cart(&$cart, $id, $qty) {
    foreach ($cart as &$l) if ($l['id'] === $id && empty($l['notes'])) { $l['qty'] = min(50, $l['qty'] + $qty); return; }
    unset($l);
    $cart[] = array('id' => $id, 'qty' => $qty, 'notes' => array());
}
function matam_menu_text() {
    $out = array(); $live = array_filter(matam_live_menu(), function ($m) { return $m['available']; });
    foreach (matam_restaurants(true) as $r) {
        $items = array_filter($live, function ($m) use ($r) { return $m['restaurant_id'] === $r['id']; });
        if (!$items) continue;
        $out[] = '🍽️ ' . $r['name'] . "\n" . implode("\n", array_map(function ($m) { return '• ' . $m['name'] . ' — ' . matam_money($m['price']); }, $items));
    }
    return $out ? implode("\n\n", $out) : 'المنيو غير متاح حاليًا.';
}
function matam_addr_line($a) { return ($a['label'] ? $a['label'] . ': ' : '') . $a['text'] . ($a['area'] ? ' — ' . $a['area'] : ''); }

/* ================== المحرك ================== */
class Matam_Engine {
    public $conv; public $v; public $out = array(); public $input = ''; public $flow; public $types;
    function __construct($conv) { $this->conv = $conv; $this->v = matam_unjson($conv['vars']); $this->flow = matam_get_flow(); $this->types = matam_node_types();
        foreach ($this->flow['nodes'] as &$nd) { if (!isset($this->types[$nd['type']])) continue; if (!isset($nd['params']) || !is_array($nd['params'])) $nd['params'] = array(); if (!isset($nd['out']) || !is_array($nd['out'])) $nd['out'] = array();
            foreach ($this->types[$nd['type']]['params'] as $pp) if (!isset($nd['params'][$pp['key']])) $nd['params'][$pp['key']] = $pp['default']; }
        unset($nd); }

    function say($text, $chips = array()) { $this->out[] = array('text' => (string)$text, 'chips' => array_values($chips)); }
    function chips($s) { return array_values(array_filter(array_map('trim', explode(',', (string)$s)))); }

    function tpl($s) {
        $v = $this->v; $c = $this->conv;
        $cust = $c['customer_id'] ? matam_customer($c['customer_id']) : null;
        $vars = array_merge(array(
            'group_name' => matam_setting('group_name'), 'phone' => $c['phone'], 'input' => $this->input,
            'customer_first' => $cust ? matam_first_name($cust['name']) : (isset($v['guest_name']) ? matam_first_name($v['guest_name']) : ''),
            'cart_text' => matam_cart_text(isset($v['cart']) ? $v['cart'] : array()), 'cart_count' => count(isset($v['cart']) ? $v['cart'] : array()),
            'menu_text' => strpos((string)$s, '{{menu_text}}') !== false ? matam_menu_text() : '',
        ), array_filter($v, 'is_scalar'));
        return preg_replace_callback('/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/', function ($m) use ($vars) { return isset($vars[$m[1]]) ? (string)$vars[$m[1]] : ''; }, (string)$s);
    }

    function run($text) {
        global $wpdb;
        $this->input = mb_substr((string)$text, 0, 600);
        $cur = $this->conv['node']; $phase = 'resume';
        if ($cur === '' || !isset($this->flow['nodes'][$cur])) { $cur = $this->flow['start']; $phase = 'enter'; }
        $this->v['n'] = null;
        if ($phase === 'resume' && $cur !== $this->flow['home'] && !empty($this->flow['globals']['human'])) {
            $n = matam_parse($this->input, matam_live_menu());
            if ($n['intent'] === 'human') { $cur = $this->flow['globals']['human']; $phase = 'enter'; }
        }
        $steps = 0; $id = $cur;
        while (true) {
            if (++$steps > 80) { $this->say('حصلت مشكلة عندي. اكتب «موظف» ونحولك لحد من الفريق.'); $id = $this->flow['home']; break; }
            $def = isset($this->flow['nodes'][$id]) ? $this->flow['nodes'][$id] : null;
            if (!$def) { $id = $this->flow['home']; break; }
            $m = 'n_' . $def['type'];
            $port = method_exists($this, $m) ? $this->$m($def['params'], $phase, $id) : 'next';
            if ($port === MATAM_WAIT) break;
            $next = isset($def['out'][$port]) ? $def['out'][$port] : null;
            if (!$next) { $id = $this->flow['home']; break; }
            $id = $next; $phase = 'enter';
        }
        $this->conv['node'] = $id;
        $this->save();
        return $this->out;
    }

    function save() {
        global $wpdb; $t = matam_t('conversations');
        $v = $this->v; unset($v['n']);
        $wpdb->update($t, array('node' => $this->conv['node'], 'vars' => matam_json($v), 'customer_id' => (int)$this->conv['customer_id'], 'handoff' => (int)$this->conv['handoff'], 'updated_at' => time()), array('id' => $this->conv['id']));
    }

    /* ---- تحكم ---- */
    function n_start($p, $ph) { return 'next'; }
    function n_end($p, $ph) { return 'end'; }
    function n_identify_customer($p, $ph) {
        $c = $this->conv['phone'] !== '' ? matam_customer_by_phone($this->conv['phone']) : null;
        if ($c) { $this->conv['customer_id'] = $c['id']; return 'known'; }
        return 'unknown';
    }
    function n_send_message($p, $ph) { $this->say($this->tpl($p['text']), $this->chips($p['chips'])); return 'next'; }
    function n_wait_input($p, $ph) {
        if ($ph === 'enter') { if (!empty($p['text'])) $this->say($this->tpl($p['text'])); return MATAM_WAIT; }
        return 'next';
    }
    function n_ask($p, $ph) {
        if ($ph === 'enter') { $this->say($this->tpl($p['text']), $this->chips(isset($p['chips']) ? $p['chips'] : '')); return MATAM_WAIT; }
        $val = trim($this->input);
        if (mb_strlen($val) < (int)$p['min_len'] || preg_match('/\d{5,}/', $val)) { $this->say($p['retry_text']); return MATAM_WAIT; }
        $key = preg_replace('/[^A-Za-z0-9_]/', '', $p['var']) ?: 'answer';
        $this->v[$key] = mb_substr($val, 0, 80);
        return 'next';
    }
    function n_understand($p, $ph) {
        $menu = matam_live_menu();
        $n = matam_parse($this->input, $menu);
        $mode = matam_setting('llm_mode');
        if (matam_llm_enabled() && ($mode === 'first' || ($n['intent'] === 'unknown' && !$n['found']))) {
            $o = matam_llm_extract($this->input, $menu, $this->conv['node']);
            if ($o && empty($o['error'])) {
                if ($o['intent'] !== 'unknown') $n['intent'] = $o['intent'];
                if ($o['items'] && !$n['found']) {
                    foreach ($o['items'] as $i) { $it = matam_item($i['id']); if ($it) $n['found'][] = array('items' => array($it), 'ids' => array($it['id']), 'qty' => $i['qty']); }
                    if ($n['found'] && $n['intent'] === 'unknown') $n['intent'] = 'add';
                }
                if ($o['without'] && !$n['without']) $n['without'] = matam_norm($o['without']);
                $n['via_llm'] = 1;
            }
        }
        $this->v['n'] = $n; $this->v['intent'] = $n['intent'];
        return 'next';
    }
    function n_switch($p, $ph) {
        $val = isset($this->v[$p['var']]) && is_scalar($this->v[$p['var']]) ? (string)$this->v[$p['var']] : '';
        $cases = array_map('trim', explode(',', $p['cases']));
        return in_array($val, $cases, true) && $val !== '' ? $val : 'default';
    }
    function n_condition($p, $ph) {
        $val = isset($this->v[$p['var']]) && is_scalar($this->v[$p['var']]) ? (string)$this->v[$p['var']] : '';
        $ok = false;
        switch ($p['op']) { case 'empty': $ok = $val === ''; break; case 'equals': $ok = $val === $this->tpl($p['value']); break; case 'contains': $ok = $p['value'] !== '' && mb_strpos($val, $this->tpl($p['value'])) !== false; break; default: $ok = $val !== ''; }
        return $ok ? 'true' : 'false';
    }
    function n_set_var($p, $ph) { $k = preg_replace('/[^A-Za-z0-9_]/', '', $p['key']); if ($k !== '' && $k !== 'n' && $k !== 'cart') $this->v[$k] = $this->tpl($p['value']); return 'next'; }

    /* ---- منيو وسلة ---- */
    function n_menu_show($p, $ph) { $this->say(matam_menu_text(), $this->chips($p['chips'])); return 'next'; }
    function n_ingredients_show($p, $ph) {
        $n = $this->v['n']; $shown = false;
        if ($n) foreach ($n['found'] as $c) {
            $it = is_array($c['items'][0]) ? $c['items'][0] : matam_item($c['ids'][0]);
            $this->say('مكونات ' . $it['name'] . ' (' . matam_rname($it['restaurant_id']) . '): ' . ($it['ingredients'] ? implode('، ', $it['ingredients']) : 'غير مسجلة') . ".\nالسعر: " . matam_money($it['price']) . ".\nللحساسية الغذائية اسأل المطعم مباشرة، المكونات المسجلة هنا قد لا تشمل كل شيء.");
            $shown = true;
        }
        if (!$shown) $this->say('اكتب اسم الصنف اللي عايز تعرف مكوناته.', array('المنيو'));
        return 'next';
    }
    function apply_without($without, $item_id) {
        if (!$without) return null;
        $cart =& $this->v['cart']; $line = null;
        for ($i = count($cart) - 1; $i >= 0; $i--) if ($item_id === null || $cart[$i]['id'] === $item_id) { $line =& $cart[$i]; break; }
        if (!$line) return null;
        $it = matam_item($line['id']); $w = matam_norm($without); $found = null;
        foreach ($it['ingredients'] as $ing) foreach (explode(' ', $w) as $pw) {
            if (mb_strlen($pw) < 2) continue;
            foreach (explode(' ', matam_norm($ing)) as $q) if (preg_replace('/^ال/u', '', $q) === preg_replace('/^ال/u', '', $pw)) { $found = $ing; break 3; }
        }
        if (!$found) return $without . ' مش من مكونات ' . $it['name'] . ".\nالمكونات: " . implode('، ', $it['ingredients']) . '.';
        $line['notes'][] = 'بدون ' . $found;
        return 'تمام، ' . $it['name'] . ' بدون ' . $found . ' ✅';
    }
    function n_cart_add($p, $ph) {
        $n = $this->v['n']; if (!$n) return 'none';
        if (!isset($this->v['cart'])) $this->v['cart'] = array();
        $last = null; $pre = array();
        foreach ($n['found'] as $c) {
            if (count($c['ids']) > 1) {
                $this->v['clarify'] = array('options' => $c['ids'], 'qty' => $c['qty'], 'without' => $n['without']);
                $lines = array(); foreach ($c['ids'] as $k => $iid) { $i = matam_item($iid); $lines[] = ($k + 1) . ') ' . $i['name'] . ' (' . matam_rname($i['restaurant_id']) . ') — ' . matam_money($i['price']); }
                foreach ($pre as $m) $this->say($m);
                $this->say("تقصد أنهي واحد؟\n" . implode("\n", $lines), array_map(function ($iid) { $i = matam_item($iid); return $i['name']; }, $c['ids']));
                return 'clarify';
            }
            $it = matam_item($c['ids'][0]);
            if (!$it['available']) { $pre[] = 'للأسف ' . $it['name'] . ' مش متاح حاليًا.'; continue; }
            matam_add_to_cart($this->v['cart'], $it['id'], $c['qty']); $last = $it['id'];
        }
        $wr = $this->apply_without($n['without'], $last);
        foreach ($pre as $m) $this->say($m);
        if ($last !== null || $wr) {
            $this->say(($last !== null ? "تمام، ضفت للسلة ✅\n\n" : '') . ($wr ? $wr . "\n\n" : '') . matam_cart_text($this->v['cart']) . "\n\n" . $this->tpl($p['suffix']), array('المنيو', 'السلة', 'خلاص'));
            return 'added';
        }
        return $pre ? 'added' : 'none';
    }
    function n_clarify_resolve($p, $ph) {
        $cl = isset($this->v['clarify']) ? $this->v['clarify'] : null;
        if (!$cl) return 'cancel';
        if ($ph === 'enter') return MATAM_WAIT;
        $opts = array_values(array_filter(array_map('matam_item', $cl['options'])));
        $n = matam_parse($this->input, $opts); $pick = null;
        if ($n['intent'] === 'cancel') { $this->v['clarify'] = null; return 'cancel'; }
        if ($n['number'] && $n['number'] >= 1 && $n['number'] <= count($opts)) $pick = $opts[$n['number'] - 1];
        else {
            $f = array_values(array_filter(matam_find_items($this->input, $opts), function ($c) { return count($c['items']) === 1; }));
            if (count($f) === 1) $pick = $f[0]['items'][0];
            else { $t = matam_norm($this->input); $hit = array_values(array_filter($opts, function ($o) use ($t) { return strpos(matam_norm($o['name']), $t) !== false || strpos(matam_norm(matam_rname($o['restaurant_id'])), $t) !== false; })); if (count($hit) === 1 && mb_strlen($t) > 1) $pick = $hit[0]; }
        }
        if (!$pick) { $this->say('اختار رقم من القائمة (1، 2 ...).', array_map(function ($o) { return $o['name']; }, $opts)); return MATAM_WAIT; }
        $this->v['clarify'] = null;
        if (!$pick['available']) { $this->say('للأسف ' . $pick['name'] . ' مش متاح حاليًا.'); return 'done'; }
        matam_add_to_cart($this->v['cart'], $pick['id'], $cl['qty']);
        $wr = $this->apply_without($cl['without'], $pick['id']);
        $this->say("تمام، ضفت للسلة ✅\n\n" . ($wr ? $wr . "\n\n" : '') . matam_cart_text($this->v['cart']) . "\n\nحاجة تانية؟ أو اكتب «خلاص».", array('المنيو', 'السلة', 'خلاص'));
        return 'done';
    }
    function n_cart_remove($p, $ph) {
        $n = $this->v['n']; $done = 0;
        if (!isset($this->v['cart'])) $this->v['cart'] = array();
        if ($n) foreach ($n['found'] as $c) { $id = $c['ids'][0]; foreach ($this->v['cart'] as $i => $l) if ($l['id'] === $id) { array_splice($this->v['cart'], $i, 1); $done++; break; } }
        $this->say($done ? "تمام، شيلت الصنف.\n\n" . matam_cart_text($this->v['cart']) : 'الصنف ده مش في السلة.', array('خلاص', 'المنيو'));
        return 'next';
    }
    function n_cart_show($p, $ph) {
        $cart = isset($this->v['cart']) ? $this->v['cart'] : array();
        $this->say(($p['prefix'] ? $this->tpl($p['prefix']) . "\n\n" : '') . matam_cart_text($cart) . ($p['suffix'] ? "\n\n" . $this->tpl($p['suffix']) : ''), $cart ? array('خلاص', 'المنيو') : array('المنيو'));
        return 'next';
    }
    function n_cart_clear($p, $ph) { $this->v['cart'] = array(); $this->say($this->tpl($p['text']), array('المنيو')); return 'next'; }
    function n_cart_check($p, $ph) {
        $cart = isset($this->v['cart']) ? $this->v['cart'] : array();
        $cart = array_values(array_filter($cart, function ($l) { $it = matam_item($l['id']); if (!$it || !$it['available']) return false; $r = matam_restaurant($it['restaurant_id']); return $r && $r['active']; }));
        $this->v['cart'] = $cart;
        return $cart ? 'yes' : 'no';
    }
    function n_reorder($p, $ph) {
        $orders = array_values(array_filter(matam_orders(0, $this->conv['phone'], 30), function ($o) { return $o['status'] !== 'cancelled'; }));
        if (!$orders) { $this->say('مفيش طلب سابق على رقمك. اكتب «المنيو».', array('المنيو')); return 'none'; }
        $g = $orders[0]['group_no']; $skipped = array();
        if (!isset($this->v['cart'])) $this->v['cart'] = array();
        foreach ($orders as $o) if ($o['group_no'] === $g) foreach ($o['items'] as $l) {
            $it = matam_item($l['id']); $r = $it ? matam_restaurant($it['restaurant_id']) : null;
            if ($it && $it['available'] && $r && $r['active']) matam_add_to_cart($this->v['cart'], $it['id'], $l['qty']); else $skipped[] = $l['name'];
        }
        $this->say("تمام، ده طلبك السابق (بالأسعار الحالية):\n\n" . matam_cart_text($this->v['cart']) . ($skipped ? "\n\nمش متاح دلوقتي: " . implode('، ', $skipped) : '') . "\n\nاكتب «خلاص» للتأكيد أو عدّل الطلب.", array('خلاص', 'المنيو'));
        return 'next';
    }
    function n_status_show($p, $ph) {
        $mine = array_reverse(matam_orders(0, $this->conv['phone'], 3)); $st = matam_status_ar();
        $this->say($mine ? implode("\n", array_map(function ($o) use ($st) { return 'طلب #' . $o['no'] . ' من ' . $o['restaurant_name'] . ': ' . (isset($st[$o['status']]) ? $st[$o['status']] : $o['status']); }, $mine)) : 'مفيش طلبات مسجلة على رقمك.');
        return 'next';
    }

    /* ---- العنوان والدفع ---- */
    function n_address_choose($p, $ph) {
        $cust = $this->conv['customer_id'] ? matam_customer($this->conv['customer_id']) : null;
        $addrs = $cust ? $cust['addresses'] : array();
        if ($ph === 'enter') {
            if (!$addrs) return 'no_saved';
            if (count($addrs) === 1) { $this->say("هنوصل الطلب على العنوان المسجل عندنا:\n📍 " . matam_addr_line($addrs[0]) . "\n\nده العنوان الصح؟", array('أيوه، العنوان صح', 'عنوان تاني')); return MATAM_WAIT; }
            $lines = array(); foreach ($addrs as $i => $a) $lines[] = ($i + 1) . ') 📍 ' . matam_addr_line($a) . ($a['is_default'] ? ' (الأساسي)' : '');
            $chips = array(); foreach ($addrs as $i => $a) $chips[] = (string)($i + 1); $chips[] = 'عنوان تاني';
            $this->say("عندنا لحضرتك العناوين دي:\n" . implode("\n", $lines) . "\n\nتوصّل على أنهي عنوان؟ اكتب رقمه، أو «عنوان تاني».", $chips);
            return MATAM_WAIT;
        }
        $n = matam_parse($this->input, matam_live_menu()); $pick = null;
        if ($n['intent'] === 'cancel') return 'new';
        if ($n['intent'] === 'other_address' || preg_match('/(عنوان|مكان)\s*(تاني|اخر|جديد|مختلف)/u', $n['t'])) return 'new';
        if ($n['number'] && $n['number'] >= 1 && $n['number'] <= count($addrs)) $pick = $addrs[$n['number'] - 1];
        elseif (count($addrs) === 1 && ($n['intent'] === 'yes' || strpos($n['t'], 'صح') !== false)) $pick = $addrs[0];
        else {
            $hit = array_values(array_filter($addrs, function ($a) use ($n) { return $a['label'] && strpos($n['t'], matam_norm($a['label'])) !== false; }));
            if (count($hit) === 1) $pick = $hit[0];
            elseif ($n['intent'] === 'yes') { foreach ($addrs as $a) if ($a['is_default']) $pick = $a; if (!$pick && count($addrs) === 1) $pick = $addrs[0]; }
        }
        if (!$pick) {
            if ($n['intent'] === 'no' && count($addrs) === 1) return 'new';
            $chips = array(); foreach ($addrs as $i => $a) $chips[] = (string)($i + 1); $chips[] = 'عنوان تاني';
            $this->say('اكتب رقم العنوان من القائمة، أو «عنوان تاني».', $chips); return MATAM_WAIT;
        }
        $this->v['addr'] = array('label' => $pick['label'], 'text' => $pick['text'], 'area' => $pick['area'], 'source' => 'saved');
        return 'chosen';
    }
    function n_address_capture($p, $ph) {
        if ($ph === 'enter') { $this->say($this->tpl($p['text'])); return MATAM_WAIT; }
        $t = trim($this->input); $nt = matam_norm($t);
        if ($nt === 'الغاء' || $nt === 'الغي') { $this->say('تمام، رجعنا للطلب. اكتب «خلاص» لما تكون جاهز.', array('خلاص')); return 'cancel'; }
        if (mb_strlen($t) < 8) { $this->say('العنوان قصير. اكتب الشارع ورقم العمارة والدور والشقة على الأقل.'); return MATAM_WAIT; }
        $area = matam_detect_area($t);
        $this->v['addr'] = array('label' => '', 'text' => mb_substr($t, 0, 200), 'area' => $area, 'source' => 'new');
        return $area ? 'ok' : 'need_area';
    }
    function n_area_resolve($p, $ph) {
        $areas = matam_all_areas();
        if ($ph === 'enter') { $this->say('في أنهي منطقة العنوان ده؟', $areas); return MATAM_WAIT; }
        $area = matam_detect_area($this->input);
        if (!$area) { $this->say("للأسف مبنوصلش للمنطقة دي دلوقتي. المناطق المتاحة:\n" . implode('، ', $areas) . "\n\nاختار منطقة من دي، أو اكتب «موظف».", $areas); return MATAM_WAIT; }
        $this->v['addr']['area'] = $area;
        return 'ok';
    }
    function n_branch_resolve($p, $ph) {
        $b = matam_branch_for_area(isset($this->v['addr']['area']) ? $this->v['addr']['area'] : '');
        if (!$b) { $this->v['addr']['area'] = ''; $this->say('مبنوصلش للمنطقة دي دلوقتي. اختار منطقة من المتاحة:' . "\n" . implode('، ', matam_all_areas())); return 'no_branch'; }
        $this->v['branch_id'] = $b['id'];
        return 'ok';
    }
    function n_payment_choose($p, $ph) {
        $pm = (array)matam_setting('payment_methods');
        if ($ph === 'enter') {
            if (count($pm) > 1) { $this->say('هتدفع إزاي؟', $pm); return MATAM_WAIT; }
            $this->v['payment'] = $pm ? $pm[0] : 'كاش'; return 'ok';
        }
        $t = matam_norm($this->input); $n = (int)$t; $pick = null;
        if ($n >= 1 && $n <= count($pm)) $pick = $pm[$n - 1];
        else foreach ($pm as $x) { $nx = matam_norm($x); if ($t !== '' && (strpos($nx, $t) !== false || strpos($t, $nx) !== false || (strpos($t, 'كاش') !== false && strpos($x, 'كاش') !== false) || (strpos($t, 'فيزا') !== false && strpos($x, 'فيزا') !== false))) { $pick = $x; break; } }
        if (!$pick) { $this->say('اختار طريقة الدفع:', $pm); return MATAM_WAIT; }
        $this->v['payment'] = $pick; return 'ok';
    }
    function totals() {
        $branch = null; foreach (matam_branches() as $b) if ($b['id'] === (int)$this->v['branch_id']) $branch = $b;
        $gs = matam_cart_groups($this->v['cart']); $grand = 0;
        foreach ($gs as &$g) { $g['fee'] = $branch['fee']; $g['total'] = $g['sub'] + $branch['fee']; $grand += $g['total']; }
        return array('branch' => $branch, 'groups' => $gs, 'grand' => $grand);
    }
    function n_order_confirm($p, $ph) {
        if ($ph === 'enter') {
            $tt = $this->totals(); $body = array();
            foreach ($tt['groups'] as $g) $body[] = '🍽️ ' . $g['restaurant']['name'] . "\n" . implode("\n", array_map('matam_line_text', $g['lines'])) . "\nتوصيل: " . matam_money($g['fee']) . '  |  إجمالي: ' . matam_money($g['total']);
            $split = count($tt['groups']) > 1 ? "\n\n(الطلب هيتقسم لطلب منفصل من كل مطعم، ولكل طلب رسوم توصيل.)" : '';
            $a = $this->v['addr'];
            $this->say("ملخص طلبك:\n\n" . implode("\n\n", $body) . $split . "\n\n💰 الإجمالي الكلي: " . matam_money($tt['grand']) . "\n📍 العنوان: " . $a['text'] . ($a['area'] ? ' — ' . $a['area'] : '') . "\n💳 الدفع: " . (isset($this->v['payment']) ? $this->v['payment'] : 'كاش') . "\n🕒 الوقت المتوقع: حوالي " . $tt['branch']['eta'] . ' دقيقة (' . $tt['branch']['name'] . ")\n\nأأكد الطلب؟", array('أيوه، أكد الطلب', 'تعديل', 'إلغاء'));
            return MATAM_WAIT;
        }
        $n = matam_parse($this->input, matam_live_menu());
        if ($n['intent'] === 'cancel' || $n['t'] === 'الغاء') return 'cancel';
        if ($n['intent'] === 'yes' || $n['intent'] === 'checkout') return 'yes';
        if ($n['intent'] === 'no' || preg_match('/تعديل|عدل/u', $n['t'])) return 'edit';
        if ($n['intent'] === 'other_address') return 'new_address';
        $this->say('أأكد الطلب؟ اكتب «أيوه» للتأكيد أو «تعديل» أو «إلغاء».', array('أيوه، أكد الطلب', 'تعديل', 'إلغاء'));
        return MATAM_WAIT;
    }
    function n_order_create($p, $ph) {
        global $wpdb; $t = matam_t('orders');
        $tt = $this->totals(); $cust = $this->conv['customer_id'] ? matam_customer($this->conv['customer_id']) : null;
        $name = $cust ? $cust['name'] : (isset($this->v['guest_name']) ? $this->v['guest_name'] : 'عميل');
        $a = $this->v['addr']; $made = array(); $group = 0;
        foreach ($tt['groups'] as $g) {
            $wpdb->insert($t, array('no' => matam_next_order_no(), 'group_no' => $group, 'restaurant_id' => $g['restaurant']['id'], 'restaurant_name' => $g['restaurant']['name'], 'branch_id' => $tt['branch']['id'], 'branch_name' => $tt['branch']['name'],
                'phone' => $this->conv['phone'], 'customer_id' => (int)$this->conv['customer_id'], 'name' => $name,
                'items' => matam_json(array_map(function ($l) { return array('id' => $l['it']['id'], 'name' => $l['it']['name'], 'qty' => $l['qty'], 'price' => $l['it']['price'], 'notes' => $l['notes']); }, $g['lines'])),
                'subtotal' => $g['sub'], 'fee' => $g['fee'], 'total' => $g['total'], 'address_text' => $a['text'], 'address_area' => $a['area'], 'address_label' => $a['label'], 'address_source' => $a['source'],
                'payment' => isset($this->v['payment']) ? $this->v['payment'] : 'كاش', 'status' => 'new', 'created_at' => time(), 'history' => matam_json(array(array('status' => 'new', 'at' => time())))));
            $no = (int)$wpdb->insert_id;
            if (!$group) { $group = $no; $wpdb->update($t, array('group_no' => $group), array('no' => $no)); }
            else $wpdb->update($t, array('group_no' => $group), array('no' => $no));
            $made[] = $no;
        }
        $this->v['last_order_no'] = $made ? $made[0] : '';
        $nums = implode('، ', array_map(function ($x) { return '#' . $x; }, $made));
        $this->say("تم تأكيد طلبك ✅ رقم $nums\nهيوصل خلال حوالي " . $tt['branch']['eta'] . ' دقيقة على: ' . $a['text'] . "\nشكرًا ليك 🌿");
        $cand = null;
        if ($cust) { $dup = false; foreach ($cust['addresses'] as $x) if (matam_norm($x['text']) === matam_norm($a['text'])) $dup = true; if ($a['source'] === 'new' && !$dup) $cand = 'address'; }
        else $cand = 'customer';
        $this->v['last'] = array('addr' => $a, 'guest_name' => isset($this->v['guest_name']) ? $this->v['guest_name'] : '');
        $this->v['save'] = $cand; $this->v['cart'] = array();
        return 'next';
    }
    function n_post_save_offer($p, $ph) {
        $cand = isset($this->v['save']) ? $this->v['save'] : null;
        if ($ph === 'enter') {
            if (!$cand) return 'next';
            $this->say($cand === 'address' ? 'تحب أحفظ العنوان ده على حسابك للمرات الجاية؟' : 'تحب نحفظ اسمك وعنوانك عشان المرة الجاية نتعرف عليك وتطلب أسرع؟ (تقدر تطلب حذف بياناتك في أي وقت)', array('أيوه، احفظ', 'لا شكرا'));
            return MATAM_WAIT;
        }
        global $wpdb; $this->v['save'] = null;
        $n = matam_parse($this->input, matam_live_menu());
        if ($n['intent'] !== 'yes') { $this->say('تمام، مش هنحفظ حاجة. بالهنا 🌿', array('المنيو')); return 'next'; }
        $last = $this->v['last'];
        if ($cand === 'address') {
            $c = matam_customer($this->conv['customer_id']);
            $wpdb->insert(matam_t('addresses'), array('customer_id' => $c['id'], 'label' => 'عنوان جديد', 'text' => $last['addr']['text'], 'area' => $last['addr']['area'], 'is_default' => $c['addresses'] ? 0 : 1));
            $this->say('اتحفظ العنوان ✅', array('المنيو')); return 'next';
        }
        $wpdb->insert(matam_t('customers'), array('phone' => $this->conv['phone'], 'name' => $last['guest_name'] ?: 'عميل', 'created_at' => time()));
        $cid = (int)$wpdb->insert_id;
        $wpdb->insert(matam_t('addresses'), array('customer_id' => $cid, 'label' => 'البيت', 'text' => $last['addr']['text'], 'area' => $last['addr']['area'], 'is_default' => 1));
        $this->conv['customer_id'] = $cid;
        $this->say('اتحفظت بياناتك ✅ المرة الجاية هنتعرف عليك برقمك.', array('المنيو'));
        return 'next';
    }
    function n_cancel_order($p, $ph) {
        if ($ph === 'enter') {
            if (!empty($this->v['cart'])) { $this->v['cart'] = array(); $this->say('تمام، ألغيت الطلب الحالي. لو عايز تبدأ من جديد اكتب «المنيو».', array('المنيو')); return 'next'; }
            $open = array_values(array_filter(matam_orders(0, $this->conv['phone'], 10), function ($o) { return $o['status'] === 'new'; }));
            if ($open) { $this->v['cancel_no'] = $open[0]['no']; $this->say('عايز تلغي طلب #' . $open[0]['no'] . '؟', array('أيوه، ألغيه', 'لا')); return MATAM_WAIT; }
            $this->say('مفيش طلب حالي عشان نلغيه. لو الطلب خرج للتوصيل اكتب «موظف».'); return 'next';
        }
        global $wpdb; $n = matam_parse($this->input, matam_live_menu());
        if ($n['intent'] !== 'yes') { $this->say('تمام، الطلب مستمر.'); return 'next'; }
        $o = matam_order((int)$this->v['cancel_no']);
        if (!$o || $o['phone'] !== $this->conv['phone'] || $o['status'] !== 'new') { $this->say('الطلب ده اتجهز بالفعل ومينفعش يتلغى من هنا. اكتب «موظف».'); return 'next'; }
        $h = $o['history']; $h[] = array('status' => 'cancelled', 'at' => time());
        $wpdb->update(matam_t('orders'), array('status' => 'cancelled', 'history' => matam_json($h)), array('no' => $o['no']));
        $this->say('تم إلغاء طلب #' . $o['no'] . ' ✅'); return 'next';
    }

    /* ---- شكاوى وموظف ---- */
    function n_feedback_collect($p, $ph) {
        $type = $p['type'];
        if ($ph === 'enter') {
            $n = $this->v['n']; $intent = $n ? $n['intent'] : '';
            if ($type === 'auto') { if ($intent === 'complaint') $type = 'complaint'; elseif ($intent === 'suggestion') $type = 'suggestion'; else { $this->v['fb_type'] = ''; $this->say('تحب تكتب شكوى ولا اقتراح؟', array('شكوى', 'اقتراح')); return MATAM_WAIT; } }
            $this->v['fb_type'] = $type;
            if (count(array_filter(explode(' ', matam_norm($this->input)))) >= 4) return $this->fb_save();
            $this->say($type === 'complaint' ? 'آسفين على أي إزعاج 🙏 احكيلي إيه المشكلة بالتفصيل (ولو عن طلب معين اكتب رقمه).' : 'يسعدنا نسمع اقتراحك 🌿 اكتبه لنا.', array('كلمني موظف', 'إلغاء'));
            return MATAM_WAIT;
        }
        $t = matam_norm($this->input);
        if (empty($this->v['fb_type'])) {
            if (preg_match('/شكو|اشتك/u', $t)) $this->v['fb_type'] = 'complaint'; elseif (preg_match('/اقتراح|اقترح/u', $t)) $this->v['fb_type'] = 'suggestion';
            else { $this->say('تمام، رجعنا للطلب. اكتب «المنيو» لما تحب.', array('المنيو')); return 'cancel'; }
            $this->say($this->v['fb_type'] === 'complaint' ? 'آسفين على أي إزعاج 🙏 احكيلي إيه المشكلة بالتفصيل.' : 'يسعدنا نسمع اقتراحك 🌿 اكتبه لنا.', array('إلغاء'));
            return MATAM_WAIT;
        }
        if ($t === 'الغاء' || $t === 'الغي') { $this->say('تمام، ملغي. اكتب «المنيو» لما تحب تطلب.', array('المنيو')); return 'cancel'; }
        return $this->fb_save();
    }
    function fb_save() {
        $type = $this->v['fb_type'] ?: 'complaint';
        $id = matam_add_feedback($type, $this->conv, $this->input);
        $this->v['fb_type'] = '';
        $this->say($type === 'complaint' ? "سجلت شكوتك برقم F$id وهتتراجع من فريق خدمة العملاء 🙏\nلو عايز حد يكلمك دلوقتي، اختار «كلمني موظف»." : "شكرًا على اقتراحك 🌿 سجلناه برقم F$id وهنوصله للإدارة.", $type === 'complaint' ? array('كلمني موظف', 'كفاية كده') : array('المنيو', 'كلمني موظف'));
        return 'done';
    }
    function n_human_handoff($p, $ph) {
        $id = matam_add_feedback('handoff', $this->conv, 'طلب العميل التحدث مع موظف');
        $this->conv['handoff'] = 1; $this->v['fid'] = $id;
        $this->say($this->tpl($p['text']));
        return 'next';
    }

    /* ---- ذكاء وأتمتة ---- */
    function n_llm_answer($p, $ph) {
        $a = matam_llm_answer($this->input, matam_live_menu(), $p['extra']);
        if (!$a) return 'none';
        $this->say($a, array('المنيو', 'كلمني موظف')); return 'answered';
    }
    function n_http_request($p, $ph) {
        $url = $this->tpl($p['url']); $host = parse_url($url, PHP_URL_HOST);
        $allowed = array_filter(array_map('trim', explode(',', strtolower((string)matam_setting('webhook_hosts')))));
        if (!$host || !in_array(strtolower($host), $allowed, true) || !preg_match('#^https?://#', $url)) return 'error';
        $args = array('timeout' => 8, 'method' => $p['method'] === 'GET' ? 'GET' : 'POST', 'headers' => array('Content-Type' => 'application/json'), 'reject_unsafe_urls' => false);
        if ($args['method'] === 'POST') $args['body'] = $this->tpl($p['body']);
        $r = wp_remote_request($url, $args);
        if (is_wp_error($r) || wp_remote_retrieve_response_code($r) >= 400) return 'error';
        $this->v['http_status'] = wp_remote_retrieve_response_code($r);
        return 'next';
    }
    function n_email_notify($p, $ph) {
        $to = matam_setting('notify_email');
        if (is_email($to)) wp_mail($to, wp_strip_all_tags($this->tpl($p['subject'])), wp_strip_all_tags($this->tpl($p['body'])));
        return 'next';
    }
}

/* ================== واجهة المحادثة ================== */
function matam_log_msg($cid, $role, $text) {
    global $wpdb; $wpdb->insert(matam_t('messages'), array('conversation_id' => $cid, 'role' => $role, 'text' => mb_substr((string)$text, 0, 2000), 'created_at' => time()));
    return (int)$wpdb->insert_id;
}
function matam_conv_by_session($session) {
    global $wpdb; $t = matam_t('conversations');
    $c = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE session=%s", $session), ARRAY_A);
    if ($c) { $c['id'] = (int)$c['id']; $c['customer_id'] = (int)$c['customer_id']; $c['handoff'] = (int)$c['handoff']; }
    return $c;
}
function matam_chat_start($phone) {
    global $wpdb; $t = matam_t('conversations');
    $phone = matam_norm_phone($phone);
    $session = wp_generate_password(32, false, false);
    $wpdb->insert($t, array('session' => $session, 'phone' => $phone, 'customer_id' => 0, 'node' => '', 'vars' => '{}', 'handoff' => 0, 'created_at' => time(), 'updated_at' => time()));
    $conv = matam_conv_by_session($session);
    $e = new Matam_Engine($conv);
    $out = $e->run('');
    foreach ($out as $m) matam_log_msg($conv['id'], 'bot', $m['text']);
    return array('session' => $session, 'replies' => $out, 'known' => $e->conv['customer_id'] > 0);
}
function matam_chat_message($session, $text) {
    $conv = matam_conv_by_session($session);
    if (!$conv) return new WP_Error('matam_session', 'الجلسة غير موجودة', array('status' => 404));
    $text = mb_substr(trim((string)$text), 0, 600);
    if ($text === '') return array('replies' => array());
    matam_log_msg($conv['id'], 'user', $text);
    global $wpdb;
    if ($conv['handoff']) {
        $n = matam_norm($text);
        if (preg_match('/^(ارجع|رجوع|رجعني|كمل)?\s*(لل)?بوت/u', $n)) {
            $wpdb->update(matam_t('conversations'), array('handoff' => 0, 'updated_at' => time()), array('id' => $conv['id']));
            $out = array(array('text' => 'رجعنا للمساعد الآلي 👋 تحب تطلب إيه؟', 'chips' => array('المنيو', 'شكوى أو اقتراح', 'كلمني موظف')));
        } else $out = array(array('text' => 'رسالتك وصلت للموظف وهيرد عليك هنا في أقرب وقت. لو عايز ترجع للمساعد الآلي اكتب «رجوع للبوت».', 'chips' => array()));
    } else {
        $e = new Matam_Engine($conv);
        try { $out = $e->run($text); } catch (Throwable $x) { $out = array(array('text' => 'حصلت مشكلة عندي. اكتب «موظف» ونحولك لحد من الفريق.', 'chips' => array())); }
    }
    foreach ($out as $m) matam_log_msg($conv['id'], 'bot', $m['text']);
    return array('replies' => $out);
}
