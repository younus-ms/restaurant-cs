<?php
/**
 * اختبارات الإضافة. التشغيل (من مجلد ووردبريس):
 *   php wp-content/plugins/matam-ai/tests/run-tests.php /path/to/wordpress
 * تحذف بيانات الإضافة وتعيد زرع البيانات التجريبية، فلا تشغلها على موقع حقيقي.
 */
$wproot = isset($argv[1]) ? rtrim($argv[1], "/") : getcwd();
$_SERVER['HTTP_HOST'] = 'localhost'; $_SERVER['REQUEST_URI'] = '/'; $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require $wproot . '/wp-load.php';
global $wpdb;
$pass = 0; $fail = 0;
function ok($c, $msg) { global $pass, $fail; if ($c) { $pass++; echo "  ok   $msg\n"; } else { $fail++; echo "  FAIL $msg\n"; } }
function like($txt, $re, $msg) { ok(preg_match('/' . $re . '/u', $txt) === 1, $msg . '  [' . $re . ']'); }
function fresh() { delete_option('matam_flow'); update_option('matam_settings', matam_default_settings()); matam_seed_demo(true); }
class Chat {
    public $session; public $first; public $known;
    function __construct($phone) { $r = matam_chat_start($phone); $this->session = $r['session']; $this->first = implode("\n", array_map(function ($m) { return $m['text']; }, $r['replies'])); $this->known = $r['known']; }
    function say($t) { $r = matam_chat_message($this->session, $t); return implode("\n", array_map(function ($m) { return $m['text']; }, $r['replies'])); }
    function conv() { return matam_conv_by_session($this->session); }
}
function orders() { return array_reverse(matam_orders(0, '', 500)); }
function fbs() { global $wpdb; return $wpdb->get_results('SELECT * FROM ' . matam_t('feedback') . ' ORDER BY id', ARRAY_A); }
function item_by_name($n) { foreach (matam_menu() as $m) if ($m['name'] === $n) return $m; }
function order_flow($c, $addrPick = '1', $pay = 'كاش') { $c->say('خلاص'); $c->say($addrPick); $c->say($pay); return $c->say('أيوه، أكد الطلب'); }

echo "== المحادثة ==\n";
fresh(); $c = new Chat('01000000001'); like($c->first, 'سامي', 'عميل مسجل يُعرف باسمه من رقمه');
fresh(); $c = new Chat('01099999999'); like($c->first, 'اسمك', 'رقم جديد يسأل عن الاسم'); like($c->say('نور'), 'نور', 'يرحب بالاسم');
fresh(); $c = new Chat('01000000001');
$r = $c->say('عايز 2 تشيز برجر وبطاطس'); like($r, '2 × تشيز برجر = 190', 'كمية وسعر'); like($r, '1 × بطاطس', 'صنف ثاني');
$r = $c->say('خلاص'); like($r, 'شارع 9', 'يعرض العنوان المحفوظ'); like($r, 'الشغل', 'يعرض العنوان الثاني');
$r = $c->say('1'); like($r, 'هتدفع', 'يسأل عن الدفع'); $r = $c->say('كاش'); like($r, 'ملخص طلبك', 'ملخص'); like($r, 'شارع 9', 'العنوان المختار في الملخص');
$r = $c->say('أيوه، أكد الطلب'); like($r, 'تم تأكيد طلبك', 'تأكيد');
$o = orders(); ok(count($o) === 1, 'طلب واحد'); ok($o[0]['restaurant_name'] === 'برجر ستيشن' && $o[0]['subtotal'] == 225 && $o[0]['fee'] == 25 && $o[0]['total'] == 250, 'الإجماليات من قاعدة البيانات');
ok($o[0]['branch_name'] === 'فرع المعادي' && $o[0]['address_source'] === 'saved' && $o[0]['no'] == 1001, 'الفرع ومصدر العنوان ورقم الطلب');
fresh(); $c = new Chat('01000000002'); $c->say('واحد كباب'); $r = $c->say('خلاص'); like($r, 'مصطفى النحاس', 'عنوان وحيد'); like($c->say('أيوه العنوان صح'), 'هتدفع', 'نعم تؤكد العنوان');
fresh(); $c = new Chat('01000000002'); $c->say('مارجريتا'); $c->say('خلاص'); like($c->say('عنوان تاني'), 'اكتب عنوان', 'يقبل عنوانًا آخر');
$r = $c->say('شارع الهرم، عمارة 20، الدور 2'); like($r, 'هتدفع', 'منطقة الهرم معروفة'); $r = $c->say('فيزا'); like($r, 'الهرم', 'العنوان الجديد في الملخص'); like($r, 'فرع الجيزة', 'فرع الجيزة');
$r = $c->say('أيوه'); like($r, 'تم تأكيد', 'تأكيد'); like($r, 'أحفظ العنوان', 'يعرض الحفظ');
$cu = matam_customer_by_phone('01000000002'); ok(count($cu['addresses']) === 1, 'لا يحفظ بدون موافقة'); $c->say('أيوه، احفظ'); $cu = matam_customer_by_phone('01000000002'); ok(count($cu['addresses']) === 2, 'يحفظ بعد الموافقة');
$o = orders(); ok($o[0]['address_source'] === 'new', 'الطلب سُجل بعنوان جديد');
fresh(); $c = new Chat('01000000003'); $c->say('بيبسي'); $c->say('خلاص'); like($c->say('شارع البحر، عمارة 3'), 'أنهي منطقة', 'يسأل عن المنطقة'); like($c->say('الإسكندرية'), 'مبنوصلش', 'يرفض منطقة خارج التغطية');
fresh(); $c = new Chat('01011112222'); $c->say('منى'); $c->say('عايز فراخ مشوية'); $c->say('خلاص'); $c->say('شارع 10 الدقي عمارة 5 شقة 3'); $c->say('كاش'); like($c->say('أيوه'), 'نحفظ اسمك', 'يعرض الحفظ للضيف');
$c->say('لا شكرا'); ok(!matam_customer_by_phone('01011112222'), 'لا يحفظ العميل بدون موافقة');
fresh(); $c = new Chat('01011113333'); $c->say('علي'); $c->say('بطاطس'); $c->say('خلاص'); $c->say('شارع 10 الدقي عمارة 5 شقة 3'); $c->say('كاش'); $c->say('أيوه'); $c->say('أيوه، احفظ');
ok((bool)matam_customer_by_phone('01011113333'), 'يحفظ بعد الموافقة'); $c2 = new Chat('01011113333'); like($c2->first, 'علي', 'يتعرف عليه في المرة التالية');
fresh(); $c = new Chat('01000000001'); like($c->say('إيه مكونات الكباب'), 'لحم ضأن مفروم', 'المكونات'); like($c->say('تشيز برجر بدون بصل'), 'بدون بصل', 'ملاحظة بدون'); like($c->say('دبل برجر بدون ثوم'), 'مش من مكونات', 'يرفض مكونًا غير موجود');
fresh(); $c = new Chat('01000000001'); like($c->say('عايز بيتزا'), 'تقصد أنهي', 'سؤال توضيحي'); like($c->say('2'), 'بيبروني', 'اختيار برقم');
fresh(); global $wpdb; $it = item_by_name('تشيز برجر'); $wpdb->update(matam_t('menu'), array('price' => 100), array('id' => $it['id'])); $bt = item_by_name('بطاطس'); $wpdb->update(matam_t('menu'), array('available' => 0), array('id' => $bt['id']));
$c = new Chat('01000000001'); like($c->say('تشيز برجر'), '100', 'تعديل السعر يسري فورًا'); like($c->say('بطاطس'), 'مش متاح', 'صنف موقوف');
fresh(); $c = new Chat('01000000001'); $c->say('تشيز برجر وكباب'); $c->say('خلاص'); $c->say('1'); $c->say('كاش'); $r = $c->say('أيوه'); $o = orders(); ok(count($o) === 2 && $o[0]['restaurant_id'] != $o[1]['restaurant_id'], 'طلب منفصل لكل مطعم'); like($r, '#', 'أرقام الطلبات');
fresh(); $c = new Chat('01000000001'); $c->say('بطاطس'); order_flow($c); like($c->say('عندي شكوى'), 'احكيلي', 'يطلب تفاصيل الشكوى'); $r = $c->say('الأكل وصل بارد ومتأخر ساعة'); like($r, 'F\d+', 'رقم الشكوى'); like($r, 'كلمني موظف', 'يعرض التحويل');
$f = fbs(); ok($f[0]['type'] === 'complaint' && $f[0]['order_no'] == 1001, 'الشكوى مرتبطة بآخر طلب');
fresh(); $c = new Chat('01000000001'); $c->say('عندي اقتراح'); $c->say('ياريت تضيفوا وجبة عائلية للمنيو'); $f = fbs(); ok($f && $f[0]['type'] === 'suggestion', 'الاقتراح محفوظ');
fresh(); $c = new Chat('01000000001'); $r = $c->say('كلمني موظف'); like($r, 'موظف خدمة العملاء', 'تحويل لموظف'); ok($c->conv()['handoff'] === 1, 'المحادثة محوّلة'); $f = fbs(); ok($f[0]['type'] === 'handoff', 'تذكرة تحويل');
$r = $c->say('عايز برجر'); like($r, 'وصلت للموظف', 'البوت صامت'); ok(count(orders()) === 0, 'لا طلبات أثناء التحويل'); $r = $c->say('رجوع للبوت'); like($r, 'رجعنا', 'الرجوع للبوت'); ok($c->conv()['handoff'] === 0, 'عاد للبوت');
fresh(); $c = new Chat('01000000002'); $c->say('كباب'); $c->say('خلاص'); $c->say('العنوان غلط'); ok(count(fbs()) === 0, '«غلط» ليست شكوى');
fresh(); $c = new Chat('01000000001'); $c->say('بطاطس'); order_flow($c); like($c->say('فين طلبي'), 'تم استلام الطلب', 'حالة الطلب'); $c->say('الغي الطلب'); $c->say('أيوه، ألغيه'); $o = orders(); ok($o[0]['status'] === 'cancelled', 'إلغاء طلب جديد');
fresh(); $c = new Chat('01000000001'); $c->say('2 بطاطس'); order_flow($c); like($c->say('نفس طلبي السابق'), '2 × بطاطس', 'تكرار الطلب السابق');
fresh(); $c = new Chat('01000000001'); like($c->say('ممكن عصير'), 'مفهمتش', 'رد افتراضي بدون نموذج');

echo "== محرر المراحل (RPA) ==\n";
fresh(); $flow = matam_get_flow(); list($v, $e) = matam_validate_flow($flow); ok($v && !$e, 'الخريطة الافتراضية صالحة'); ok(count($flow['nodes']) >= 35, 'عدد المراحل ' . count($flow['nodes']));
// تعديل مرحلة: رسالة الترحيب
$f2 = $flow; $f2['nodes']['greet_known']['params']['text'] = 'يا أهلا {{customer_first}} من مطعمنا التجريبي'; list($v, $e) = matam_validate_flow($f2); update_option('matam_flow', $v);
$c = new Chat('01000000001'); like($c->first, 'يا أهلا سامي من مطعمنا', 'تعديل نص مرحلة يسري على المحادثة');
// إضافة مرحلة: بعد تأكيد الطلب أرسل رسالة شكر مخصصة
$f3 = matam_get_flow(); $f3['nodes']['thanks'] = array('type' => 'send_message', 'params' => array('text' => 'شكرًا من فريق المطعم، رقم طلبك {{last_order_no}}', 'chips' => ''), 'out' => array('next' => 'save_offer'), 'x' => 0, 'y' => 0);
$f3['nodes']['create']['out']['next'] = 'thanks'; list($v, $e) = matam_validate_flow($f3); ok($v && !$e, 'إضافة مرحلة جديدة صالحة'); update_option('matam_flow', $v);
$c = new Chat('01000000001'); $c->say('بطاطس'); $r = order_flow($c); like($r, 'شكرًا من فريق المطعم، رقم طلبك 1001', 'مرحلة مضافة تعمل ومعها متغيرات الطلب');
// حذف مرحلة: احذف مرحلة اختيار الدفع، فيتوصل المخرج بملخص الطلب مباشرة
$f4 = matam_get_flow(); unset($f4['nodes']['pay']); foreach ($f4['nodes'] as $k => &$n) foreach ($n['out'] as $p => $to) if ($to === 'pay') $n['out'][$p] = 'confirm'; unset($n);
list($v, $e) = matam_validate_flow($f4); ok($v && !$e, 'حذف مرحلة الدفع صالح'); update_option('matam_flow', $v);
$c = new Chat('01000000001'); $c->say('بطاطس'); $c->say('خلاص'); $r = $c->say('1'); like($r, 'ملخص طلبك', 'بعد حذف مرحلة الدفع يصل للملخص مباشرة'); ok(!preg_match('/هتدفع/u', $r), 'لا يسأل عن الدفع');
// تعديل ترتيب: تفريع جديد (switch) حسب كلمة
$f5 = matam_get_flow(); $f5['nodes']['route']['params']['cases'] .= ',menu'; list($v, $e) = matam_validate_flow($f5); ok((bool)$v, 'تفريع بعدة قيم صالح');
// خريطة فاسدة تُرفض
list($v, $e) = matam_validate_flow(array('nodes' => array('x' => array('type' => 'evil', 'params' => array())))); ok(!$v && $e, 'نوع عقدة غير معروف يُرفض');
list($v, $e) = matam_validate_flow(array('nodes' => array('start' => array('type' => 'start', 'out' => array('next' => 'ghost'))))); ok(!$v, 'رابط لعقدة غير موجودة أو بدون انتظار يُرفض');
// HTTP node محجوب افتراضيًا
fresh(); $f6 = matam_get_flow(); $f6['nodes']['hook'] = array('type' => 'http_request', 'params' => array('url' => 'http://169.254.169.254/x', 'method' => 'GET', 'body' => ''), 'out' => array('next' => 'msg_ok', 'error' => 'msg_blocked'), 'x' => 0, 'y' => 0);
$f6['nodes']['msg_ok'] = array('type' => 'send_message', 'params' => array('text' => 'SENT', 'chips' => ''), 'out' => array('next' => 'wait_main'), 'x' => 0, 'y' => 0);
$f6['nodes']['msg_blocked'] = array('type' => 'send_message', 'params' => array('text' => 'BLOCKED', 'chips' => ''), 'out' => array('next' => 'wait_main'), 'x' => 0, 'y' => 0);
$f6['nodes']['msg_help']['out']['next'] = 'hook'; list($v, $e) = matam_validate_flow($f6); ok((bool)$v, 'عقدة HTTP صالحة'); update_option('matam_flow', $v);
$c = new Chat('01000000001'); like($c->say('مساعدة'), 'BLOCKED', 'عقدة HTTP ممنوعة لأي مضيف غير مسموح (حماية SSRF)');
fresh();

echo "== النموذج اللغوي (محاكاة) ==\n";
$GLOBALS['llm_mode'] = 'ok'; $GLOBALS['llm_calls'] = 0;
add_filter('pre_http_request', function ($pre, $args, $url) {
    if (strpos($url, '127.0.0.1:11434') === false) return $pre;
    $GLOBALS['llm_calls']++;
    if ($GLOBALS['llm_mode'] === 'down') return new WP_Error('http_request_failed', 'connection refused');
    $body = json_decode($args['body'], true); $sys = $body['messages'][0]['content'];
    if (strpos($sys, 'intent extractor') !== false) {
        $it = item_by_name('فراخ مشوية'); $ghost = 99999;
        $out = array('intent' => 'add', 'items' => array(array('id' => $it['id'], 'qty' => 2), array('id' => $ghost, 'qty' => 1)), 'without' => '');
    } else $out = 'عندنا مشويات وبرجر وبيتزا.';
    return array('headers' => array(), 'response' => array('code' => 200, 'message' => 'OK'), 'body' => json_encode(array('choices' => array(array('message' => array('content' => is_array($out) ? json_encode($out, JSON_UNESCAPED_UNICODE) : $out))))), 'cookies' => array(), 'filename' => null);
}, 10, 3);
$s = matam_settings(); $s['llm_enabled'] = 1; update_option('matam_settings', $s);
$c = new Chat('01000000001'); $r = $c->say('عايز حاجة على الغدا مع طاجن'); // لا تفهمها القواعد
like($r, '2 × فراخ مشوية', 'النموذج يستخرج الصنف ويُتحقق منه من قاعدة البيانات'); ok(!preg_match('/99999/', $r), 'معرّف مختلق من النموذج يُتجاهل');
$GLOBALS['llm_mode'] = 'down'; $c = new Chat('01000000001'); $r = $c->say('عايز حاجة على الغدا مع طاجن'); like($r, 'مفهمتش', 'لو النموذج متوقف يرجع للقواعد بدون خطأ');
$t = matam_llm_test(); ok($t['ok'] === false, 'اختبار الاتصال يفشل بوضوح عند التوقف');
$GLOBALS['llm_mode'] = 'ok'; $t = matam_llm_test(); ok($t['ok'] === true, 'اختبار الاتصال ينجح');
fresh();

echo "== REST: عزل المطاعم والصلاحيات ==\n";
function rest($method, $path, $body = null, $user = 0) { wp_set_current_user($user); $q = array(); if (strpos($path, '?') !== false) { list($path, $qs) = explode('?', $path, 2); parse_str($qs, $q); } $r = new WP_REST_Request($method, '/matam/v1' . $path); foreach ($q as $qk => $qv) $r->set_param($qk, $qv); if ($body !== null) { $r->set_header('content-type', 'application/json'); $r->set_body(json_encode($body)); } $res = rest_do_request($r); return array($res->get_status(), $res->get_data()); }
$admin = get_user_by('login', 'admin')->ID; fresh();
$rest_users = array(); foreach (matam_restaurants() as $r) { list($uid, $login, $pw) = matam_new_rest_user($r['id'], $r['name']); $rest_users[$r['id']] = $uid; }
$ids = array_keys($rest_users); $u1 = $rest_users[$ids[0]]; $u2 = $rest_users[$ids[1]]; $r1 = $ids[0]; $r2 = $ids[1];
list($s, $d) = rest('GET', '/menu', null, 0); ok($s === 401 || $s === 403, 'بدون تسجيل دخول: ممنوع (' . $s . ')');
list($s, $d) = rest('GET', '/stats', null, $u1); ok($s === 403, 'مستخدم مطعم لا يصل لإحصائيات المدير');
list($s, $d) = rest('GET', '/menu', null, $u1); ok($s === 200 && count($d['menu']) === 5 && !array_filter($d['menu'], function ($m) use ($r1) { return $m['restaurantId'] !== $r1; }), 'المطعم يرى قائمته فقط');
list($s, $d) = rest('GET', '/menu?restaurantId=' . $r2, null, $u1); ok(!array_filter($d['menu'], function ($m) use ($r1) { return $m['restaurantId'] !== $r1; }), 'تجاهل طلب قائمة مطعم آخر');
$other = matam_menu($r2)[0]; list($s, $d) = rest('PUT', '/menu/' . $other['id'], array('price' => 1), $u1); ok($s === 404, 'لا يعدّل صنف مطعم آخر'); list($s, $d) = rest('DELETE', '/menu/' . $other['id'], null, $u1); ok($s === 404 && matam_item($other['id']), 'لا يحذف صنف مطعم آخر');
list($s, $d) = rest('POST', '/menu', array('name' => 'صنف جديد', 'price' => 55, 'category' => 'اختبار', 'ingredients' => "مكون أ\nمكون ب", 'restaurantId' => $r2), $u1); ok($s === 200 && $d['item']['restaurantId'] === $r1 && $d['item']['ingredients'] === array('مكون أ', 'مكون ب'), 'إضافة صنف بمكونات تُسجل على مطعمه هو');
$nid = $d['item']['id']; list($s, $d) = rest('PUT', '/menu/' . $nid, array('price' => 60, 'ingredients' => 'س، ص'), $u1); ok($s === 200 && $d['item']['price'] == 60 && count($d['item']['ingredients']) === 2, 'تعديل السعر والمكونات'); 
list($s, $d) = rest('POST', '/menu', array('name' => '', 'price' => 5), $u1); ok($s === 400, 'اسم فارغ يُرفض'); list($s, $d) = rest('POST', '/menu', array('name' => 'س', 'price' => -3), $u1); ok($s === 400, 'سعر سالب يُرفض');
$c = new Chat('01000000001'); like($c->say('صنف جديد'), '60', 'البوت يقرأ الصنف المضاف والسعر الجديد'); like($c->say('إيه مكونات صنف جديد'), 'س', 'مكونات الصنف المعدّل');
list($s, $d) = rest('DELETE', '/menu/' . $nid, null, $u1); ok($s === 200, 'حذف صنفه');
// الطلبات والشكاوى
fresh(); $rest_users = array(); foreach (matam_restaurants() as $r) { list($uid) = matam_new_rest_user($r['id'], $r['name']); $rest_users[$r['id']] = $uid; } $ids = array_keys($rest_users); $r1 = $ids[0]; $r2 = $ids[1]; $u1 = $rest_users[$r1]; $u2 = $rest_users[$r2];
$c = new Chat('01000000001'); $c->say('تشيز برجر وكباب'); $c->say('خلاص'); $c->say('1'); $c->say('كاش'); $c->say('أيوه'); $c->say('عندي شكوى'); $c->say('البرجر وصل بارد ومتأخر');
list($s, $d) = rest('GET', '/orders', null, $u1); ok(count($d['orders']) === 1 && $d['orders'][0]['restaurantId'] === $r1, 'المطعم يرى طلباته فقط'); ok(strpos($d['orders'][0]['phone'], '****') !== false, 'رقم العميل مخفي جزئيًا عند المطعم');
list($s, $d) = rest('GET', '/orders', null, $admin); ok(count($d['orders']) === 2 && strpos($d['orders'][0]['phone'], '****') === false, 'المدير يرى كل الطلبات برقم كامل');
$ono2 = null; foreach ($d['orders'] as $o) if ($o['restaurantId'] === $r2) $ono2 = $o['no'];
list($s, $d) = rest('PATCH', '/orders/' . $ono2, array('status' => 'preparing'), $u1); ok($s === 404, 'لا يغير حالة طلب مطعم آخر');
list($s, $d) = rest('PATCH', '/orders/' . $ono2, array('status' => 'preparing'), $u2); ok($s === 200 && $d['order']['status'] === 'preparing', 'يغير حالة طلبه');
list($s, $d) = rest('GET', '/feedback', null, $u1); ok(count($d['feedback']) === 1 && $d['feedback'][0]['type'] === 'complaint', 'الشكوى تصل للمطعم صاحب الطلب'); 
list($s, $d) = rest('GET', '/feedback', null, $u2); ok(count($d['feedback']) === 0, 'المطعم الآخر لا يراها');
// تحويل لموظف لا يظهر للمطعم
$c->say('كلمني موظف'); list($s, $d) = rest('GET', '/feedback', null, $u1); ok(!array_filter($d['feedback'], function ($f) { return $f['type'] === 'handoff'; }), 'تذاكر الموظف لا تظهر للمطعم'); list($s, $d) = rest('GET', '/feedback', null, $admin); ok((bool)array_filter($d['feedback'], function ($f) { return $f['type'] === 'handoff'; }), 'المدير يراها');
list($s, $d) = rest('GET', '/conversations', null, $u1); ok($s === 403, 'المحادثات للمدير فقط'); list($s, $d) = rest('GET', '/customers', null, $u1); ok($s === 403, 'العملاء للمدير فقط'); list($s, $d) = rest('PUT', '/flow', array('flow' => matam_get_flow()), $u1); ok($s === 403, 'محرر المراحل للمدير فقط'); list($s, $d) = rest('GET', '/settings', null, $u1); ok($s === 403, 'الإعدادات للمدير فقط');
list($s, $d) = rest('GET', '/conversations', null, $admin); $cid = $d['conversations'][0]['id']; list($s, $d) = rest('POST', '/conversations/' . $cid . '/reply', array('text' => 'أهلا، أنا موظف الخدمة'), $admin); ok($s === 200, 'رد الموظف');
$p = matam_chat_message($c->session, 'ok'); list($s, $d) = rest('GET', '/chat/poll?session=' . $c->session, null, 0); 
$rq = new WP_REST_Request('GET', '/matam/v1/chat/poll'); $rq->set_param('session', $c->session); $rq->set_param('after', 0); $res = rest_do_request($rq); ok(in_array('أهلا، أنا موظف الخدمة', $res->get_data()['staff'], true), 'رد الموظف يصل للعميل عبر poll');
// تصدير ومحو
list($s, $d) = rest('GET', '/customers', null, $admin); $cust = $d['customers'][0]; list($s, $d) = rest('GET', '/customers/' . $cust['id'] . '/export', null, $admin); ok($s === 200 && count($d['orders']) === 2, 'تصدير بيانات عميل');
list($s, $d) = rest('DELETE', '/customers/' . $cust['id'], null, $admin); ok($s === 200 && !matam_customer_by_phone($cust['phone']), 'محو العميل');
$o = matam_orders(0, '', 5); ok($o && $o[0]['name'] === 'عميل محذوف' && $o[0]['address_text'] === '(محذوف)', 'إخفاء هوية العميل في الطلبات'); ok(!fbs(), 'حذف شكاوى العميل');
// إنشاء مطعم + حساب
list($s, $d) = rest('POST', '/restaurants', array('name' => 'مطعم جديد'), $admin); ok($s === 200 && strlen($d['password']) >= 12 && $d['login'], 'إنشاء مطعم وحساب بكلمة مرور عشوائية تظهر مرة واحدة'); $nu = get_user_by('login', $d['login']); ok($nu && in_array('matam_restaurant', $nu->roles), 'دور مطعم'); 
list($s, $d2) = rest('GET', '/me', null, $nu->ID); ok($s === 200 && $d2['role'] === 'restaurant', 'me لمستخدم المطعم'); list($s, $d2) = rest('GET', '/menu', null, $nu->ID); ok(count($d2['menu']) === 0, 'قائمة المطعم الجديد فارغة');
// حفظ الخريطة عبر REST
list($s, $d) = rest('GET', '/flow', null, $admin); ok($s === 200 && isset($d['types']['send_message']), 'قراءة الخريطة وأنواع العقد'); $fl = $d['flow']; $fl['nodes']['msg_greet']['params']['text'] = 'هلا من REST'; list($s, $d) = rest('PUT', '/flow', array('flow' => $fl), $admin); ok($s === 200, 'حفظ الخريطة'); $c = new Chat('01000000002'); like($c->say('مرحبا'), 'هلا من REST', 'الخريطة المحفوظة تعمل');
list($s, $d) = rest('POST', '/flow/reset', null, $admin); ok($s === 200 && !get_option('matam_flow'), 'استرجاع الافتراضي');
// الإعدادات
list($s, $d) = rest('PUT', '/settings', array('llm' => array('url' => 'file:///etc/passwd')), $admin); ok($s === 400, 'رابط نموذج غير http يُرفض');
list($s, $d) = rest('PUT', '/settings', array('groupName' => 'اسم جديد', 'paymentMethods' => 'كاش، فيزا'), $admin); ok($s === 200 && $d['groupName'] === 'اسم جديد' && count($d['paymentMethods']) === 2, 'حفظ الإعدادات');
// حقن
$c = new Chat('01000000001'); $r = $c->say('<script>alert(1)</script> تشيز برجر'); ok(true, 'رسالة بها وسوم لا تكسر المحرك'); list($s, $d) = rest('GET', '/menu', null, $admin); ok(strpos(json_encode($d), '<script>') === false, 'لا تخزين لوسوم');
$rq = new WP_REST_Request('POST', '/matam/v1/chat/message'); $rq->set_header('content-type', 'application/json'); $rq->set_body(json_encode(array('session' => "x' OR 1=1 --", 'text' => 'hi'))); $res = rest_do_request($rq); ok($res->get_status() === 404, 'جلسة غير صالحة (حقن SQL) تُرفض بأمان');
fresh();
echo "\nالنتيجة: نجح {$pass} وفشل {$fail}\n";
exit($fail ? 1 : 0);
