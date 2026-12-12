<?php
/**
 * قاعدة البيانات: جداول الإضافة ودوال مساعدة.
 * كل البيانات الافتراضية وهمية.
 */
if (!defined('ABSPATH')) exit;

function matam_t($name) { global $wpdb; return $wpdb->prefix . 'matam_' . $name; }

function matam_install_schema() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $c = $wpdb->get_charset_collate();
    $t = 'matam_t';
    $sql = array();
    $sql[] = "CREATE TABLE {$t('restaurants')} (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, name varchar(100) NOT NULL, description varchar(200) NOT NULL DEFAULT '', active tinyint(1) NOT NULL DEFAULT 1, PRIMARY KEY  (id)) $c;";
    $sql[] = "CREATE TABLE {$t('menu')} (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, restaurant_id bigint(20) unsigned NOT NULL, category varchar(60) NOT NULL DEFAULT '', name varchar(120) NOT NULL, price decimal(10,2) NOT NULL DEFAULT 0, ingredients longtext, aliases longtext, available tinyint(1) NOT NULL DEFAULT 1, PRIMARY KEY  (id), KEY restaurant_id (restaurant_id)) $c;";
    $sql[] = "CREATE TABLE {$t('branches')} (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, name varchar(100) NOT NULL, areas longtext, fee decimal(10,2) NOT NULL DEFAULT 0, eta int(11) NOT NULL DEFAULT 40, PRIMARY KEY  (id)) $c;";
    $sql[] = "CREATE TABLE {$t('customers')} (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, phone varchar(20) NOT NULL, name varchar(100) NOT NULL, created_at bigint(20) NOT NULL DEFAULT 0, PRIMARY KEY  (id), UNIQUE KEY phone (phone)) $c;";
    $sql[] = "CREATE TABLE {$t('addresses')} (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, customer_id bigint(20) unsigned NOT NULL, label varchar(40) NOT NULL DEFAULT '', text varchar(255) NOT NULL, area varchar(60) NOT NULL DEFAULT '', is_default tinyint(1) NOT NULL DEFAULT 0, PRIMARY KEY  (id), KEY customer_id (customer_id)) $c;";
    $sql[] = "CREATE TABLE {$t('orders')} (no bigint(20) unsigned NOT NULL AUTO_INCREMENT, group_no bigint(20) unsigned NOT NULL DEFAULT 0, restaurant_id bigint(20) unsigned NOT NULL, restaurant_name varchar(100) NOT NULL DEFAULT '', branch_id bigint(20) unsigned NOT NULL DEFAULT 0, branch_name varchar(100) NOT NULL DEFAULT '', phone varchar(30) NOT NULL DEFAULT '', customer_id bigint(20) unsigned NOT NULL DEFAULT 0, name varchar(100) NOT NULL DEFAULT '', items longtext, subtotal decimal(10,2) NOT NULL DEFAULT 0, fee decimal(10,2) NOT NULL DEFAULT 0, total decimal(10,2) NOT NULL DEFAULT 0, address_text varchar(255) NOT NULL DEFAULT '', address_area varchar(60) NOT NULL DEFAULT '', address_label varchar(40) NOT NULL DEFAULT '', address_source varchar(10) NOT NULL DEFAULT '', payment varchar(60) NOT NULL DEFAULT '', status varchar(20) NOT NULL DEFAULT 'new', created_at bigint(20) NOT NULL DEFAULT 0, history longtext, PRIMARY KEY  (no), KEY restaurant_id (restaurant_id), KEY phone (phone)) $c;";
    $sql[] = "CREATE TABLE {$t('feedback')} (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, type varchar(20) NOT NULL, phone varchar(30) NOT NULL DEFAULT '', customer_id bigint(20) unsigned NOT NULL DEFAULT 0, order_no bigint(20) unsigned NOT NULL DEFAULT 0, restaurant_id bigint(20) unsigned NOT NULL DEFAULT 0, conversation_id bigint(20) unsigned NOT NULL DEFAULT 0, text text, status varchar(20) NOT NULL DEFAULT 'open', created_at bigint(20) NOT NULL DEFAULT 0, PRIMARY KEY  (id), KEY restaurant_id (restaurant_id)) $c;";
    $sql[] = "CREATE TABLE {$t('conversations')} (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, session varchar(64) NOT NULL, phone varchar(30) NOT NULL DEFAULT '', customer_id bigint(20) unsigned NOT NULL DEFAULT 0, node varchar(64) NOT NULL DEFAULT '', vars longtext, handoff tinyint(1) NOT NULL DEFAULT 0, created_at bigint(20) NOT NULL DEFAULT 0, updated_at bigint(20) NOT NULL DEFAULT 0, PRIMARY KEY  (id), UNIQUE KEY session (session), KEY phone (phone)) $c;";
    $sql[] = "CREATE TABLE {$t('messages')} (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, conversation_id bigint(20) unsigned NOT NULL, role varchar(10) NOT NULL, text text, created_at bigint(20) NOT NULL DEFAULT 0, PRIMARY KEY  (id), KEY conversation_id (conversation_id)) $c;";
    foreach ($sql as $s) dbDelta($s);
}

function matam_default_settings() {
    return array(
        'group_name' => 'مطاعم الندى (تجريبي)',
        'currency' => 'ج.م',
        'payment_methods' => array('كاش عند الاستلام', 'فيزا عند الاستلام'),
        'retention_days' => 30,
        'demo_mode' => 1,
        'llm_enabled' => 0,
        'llm_mode' => 'fallback',      // fallback | first
        'llm_base_url' => 'http://127.0.0.1:11434/v1',
        'llm_model' => 'qwen2.5:7b',
        'llm_api_key' => '',
        'llm_timeout' => 25,
        'webhook_hosts' => '',          // مضيفون مسموح بها لعقدة HTTP (فارغ = ممنوع)
        'notify_email' => '',
    );
}
function matam_settings() {
    $s = get_option('matam_settings', array());
    return array_merge(matam_default_settings(), is_array($s) ? $s : array());
}
function matam_setting($k) { $s = matam_settings(); return isset($s[$k]) ? $s[$k] : null; }

function matam_json($v) { return wp_json_encode($v, JSON_UNESCAPED_UNICODE); }
function matam_unjson($s, $d = array()) { $v = json_decode((string)$s, true); return is_array($v) ? $v : $d; }

function matam_now() { return time(); }

/* ---------- نصوص عربية: تطبيع ---------- */
function matam_norm($s) {
    $s = (string)$s;
    $s = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $s);
    $s = preg_replace('/[أإآٱ]/u', 'ا', $s);
    $s = str_replace(array('ى', 'ة'), array('ي', 'ه'), $s);
    $s = strtr($s, array('٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9','۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9'));
    $s = mb_strtolower($s, 'UTF-8');
    $s = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $s);
    $s = preg_replace('/\s+/u', ' ', $s);
    return trim($s);
}
function matam_norm_phone($p) {
    $d = preg_replace('/\D/', '', matam_norm($p));
    if (strpos($d, '0020') === 0) $d = substr($d, 4);
    elseif (strpos($d, '20') === 0 && strlen($d) === 12) $d = substr($d, 2);
    if (preg_match('/^1\d{9}$/', $d)) $d = '0' . $d;
    return $d;
}
function matam_mask_phone($p) { return strlen($p) >= 7 ? substr($p, 0, 3) . '****' . substr($p, -3) : '***'; }
function matam_money($n) {
    $n = round((float)$n, 2);
    $t = rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    return $t . ' ' . matam_setting('currency');
}

/* ---------- وصول للبيانات ---------- */
function matam_restaurants($only_active = false) {
    global $wpdb; $t = matam_t('restaurants');
    $rows = $wpdb->get_results("SELECT * FROM $t " . ($only_active ? 'WHERE active=1 ' : '') . 'ORDER BY id', ARRAY_A);
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['active'] = (int)$r['active']; }
    return $rows;
}
function matam_restaurant($id) {
    global $wpdb; $t = matam_t('restaurants');
    $r = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d", $id), ARRAY_A);
    if ($r) { $r['id'] = (int)$r['id']; $r['active'] = (int)$r['active']; }
    return $r;
}
function matam_item_row($r) {
    $r['id'] = (int)$r['id']; $r['restaurant_id'] = (int)$r['restaurant_id'];
    $r['price'] = (float)$r['price']; $r['available'] = (int)$r['available'];
    $r['ingredients'] = matam_unjson($r['ingredients']); $r['aliases'] = matam_unjson($r['aliases']);
    return $r;
}
function matam_menu($restaurant_id = 0, $live_only = false) {
    global $wpdb; $m = matam_t('menu'); $r = matam_t('restaurants');
    $where = array('1=1');
    if ($restaurant_id) $where[] = $wpdb->prepare('m.restaurant_id=%d', $restaurant_id);
    if ($live_only) $where[] = 'r.active=1';
    $rows = $wpdb->get_results("SELECT m.* FROM $m m JOIN $r r ON r.id=m.restaurant_id WHERE " . implode(' AND ', $where) . ' ORDER BY m.restaurant_id, m.id', ARRAY_A);
    return array_map('matam_item_row', $rows);
}
function matam_item($id) {
    global $wpdb; $m = matam_t('menu');
    $r = $wpdb->get_row($wpdb->prepare("SELECT * FROM $m WHERE id=%d", $id), ARRAY_A);
    return $r ? matam_item_row($r) : null;
}
function matam_branches() {
    global $wpdb; $t = matam_t('branches');
    $rows = $wpdb->get_results("SELECT * FROM $t ORDER BY id", ARRAY_A);
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['areas'] = matam_unjson($r['areas']); $r['fee'] = (float)$r['fee']; $r['eta'] = (int)$r['eta']; }
    return $rows;
}
function matam_all_areas() { $a = array(); foreach (matam_branches() as $b) foreach ($b['areas'] as $x) $a[] = $x; return $a; }
function matam_branch_for_area($area) {
    $n = matam_norm($area); if ($n === '') return null;
    foreach (matam_branches() as $b) foreach ($b['areas'] as $a) { $na = matam_norm($a); if ($na === $n || strpos($n, $na) !== false) return $b; }
    return null;
}
function matam_detect_area($text) {
    $n = matam_norm($text);
    foreach (matam_branches() as $b) foreach ($b['areas'] as $a) if ($n !== '' && strpos($n, matam_norm($a)) !== false) return $a;
    return '';
}
function matam_customer_by_phone($phone) {
    global $wpdb; $t = matam_t('customers');
    $c = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE phone=%s", $phone), ARRAY_A);
    if ($c) { $c['id'] = (int)$c['id']; $c['addresses'] = matam_addresses($c['id']); }
    return $c;
}
function matam_customer($id) {
    global $wpdb; $t = matam_t('customers');
    $c = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d", $id), ARRAY_A);
    if ($c) { $c['id'] = (int)$c['id']; $c['addresses'] = matam_addresses($c['id']); }
    return $c;
}
function matam_addresses($cid) {
    global $wpdb; $t = matam_t('addresses');
    $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE customer_id=%d ORDER BY id", $cid), ARRAY_A);
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['is_default'] = (int)$r['is_default']; }
    return $rows;
}
function matam_replace_addresses($cid, $list) {
    global $wpdb; $t = matam_t('addresses');
    $wpdb->delete($t, array('customer_id' => $cid));
    $n = 0;
    foreach ((array)$list as $a) {
        $text = mb_substr(sanitize_text_field(isset($a['text']) ? $a['text'] : ''), 0, 200);
        if ($text === '' || $n >= 10) continue;
        $wpdb->insert($t, array('customer_id' => $cid, 'label' => mb_substr(sanitize_text_field(isset($a['label']) ? $a['label'] : ''), 0, 30), 'text' => $text,
            'area' => mb_substr(sanitize_text_field(isset($a['area']) ? $a['area'] : ''), 0, 40), 'is_default' => !empty($a['is_default']) ? 1 : 0));
        $n++;
    }
}
function matam_order_row($o) {
    foreach (array('no','group_no','restaurant_id','branch_id','customer_id','created_at') as $k) $o[$k] = (int)$o[$k];
    foreach (array('subtotal','fee','total') as $k) $o[$k] = (float)$o[$k];
    $o['items'] = matam_unjson($o['items']); $o['history'] = matam_unjson($o['history']);
    $o['address'] = array('text' => $o['address_text'], 'area' => $o['address_area'], 'label' => $o['address_label']);
    return $o;
}
function matam_orders($restaurant_id = 0, $phone = '', $limit = 200) {
    global $wpdb; $t = matam_t('orders'); $w = array('1=1');
    if ($restaurant_id) $w[] = $wpdb->prepare('restaurant_id=%d', $restaurant_id);
    if ($phone !== '') $w[] = $wpdb->prepare('phone=%s', $phone);
    $rows = $wpdb->get_results("SELECT * FROM $t WHERE " . implode(' AND ', $w) . ' ORDER BY no DESC LIMIT ' . (int)$limit, ARRAY_A);
    return array_map('matam_order_row', $rows);
}
function matam_order($no) {
    global $wpdb; $t = matam_t('orders');
    $r = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE no=%d", $no), ARRAY_A);
    return $r ? matam_order_row($r) : null;
}
function matam_next_order_no() {
    global $wpdb; $t = matam_t('orders');
    $max = (int)$wpdb->get_var("SELECT MAX(no) FROM $t");
    return max(1001, $max + 1);
}
function matam_add_feedback($type, $conv, $text) {
    global $wpdb; $t = matam_t('feedback');
    $orders = matam_orders(0, $conv['phone'], 10);
    $o = ($orders && $orders[0]['created_at'] >= time() - 7 * 86400) ? $orders[0] : null;
    if ($o) { // لو الشكوى تذكر رقم طلب أو اسم مطعم أو صنف، اربطها بالطلب المقصود
        $nt = matam_norm($text); $hit = null;
        foreach ($orders as $x) {
            if ($x['created_at'] < time() - 7 * 86400) continue;
            if (preg_match('/(^|\s)' . $x['no'] . '(\s|$)/', $nt) || strpos($nt, matam_norm($x['restaurant_name'])) !== false) { $hit = $x; break; }
            foreach ($x['items'] as $l) { $w = matam_norm(isset($l['name']) ? $l['name'] : ''); if ($w === '') continue; $m = strpos($nt, $w) !== false; foreach (explode(' ', $w) as $word) if (mb_strlen($word) > 3 && strpos($nt, $word) !== false) $m = true; if ($m) { $hit = $x; break 2; } }
        }
        if ($hit) $o = $hit;
    }
    $wpdb->insert($t, array('type' => $type, 'phone' => $conv['phone'], 'customer_id' => (int)$conv['customer_id'], 'order_no' => $o ? $o['no'] : 0,
        'restaurant_id' => $o ? $o['restaurant_id'] : 0, 'conversation_id' => (int)$conv['id'], 'text' => mb_substr(sanitize_textarea_field($text), 0, 600), 'status' => 'open', 'created_at' => time()));
    return (int)$wpdb->insert_id;
}
function matam_purge_old_conversations() {
    global $wpdb; $days = (int)matam_setting('retention_days'); if ($days <= 0) return 0;
    $cut = time() - $days * 86400; $c = matam_t('conversations'); $m = matam_t('messages');
    $ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM $c WHERE updated_at < %d", $cut));
    foreach ($ids as $id) { $wpdb->delete($m, array('conversation_id' => $id)); $wpdb->delete($c, array('id' => $id)); }
    return count($ids);
}

/* ---------- بيانات تجريبية (وهمية بالكامل) ---------- */
function matam_seed_demo($force = false) {
    global $wpdb;
    if (!$force && matam_restaurants()) return false;
    foreach (array('restaurants','menu','branches','customers','addresses','orders','feedback','conversations','messages') as $n) $wpdb->query('DELETE FROM ' . matam_t($n));
    $rs = array(array('برجر ستيشن', 'برجر وساندويتشات'), array('مشويات الفيروز', 'مشويات وأطباق شرقية'), array('بيتزا ديلي', 'بيتزا ومكرونة'));
    $ids = array();
    foreach ($rs as $r) { $wpdb->insert(matam_t('restaurants'), array('name' => $r[0], 'description' => $r[1], 'active' => 1)); $ids[] = (int)$wpdb->insert_id; }
    $m = function ($ri, $cat, $name, $price, $ing, $al = array()) use ($ids, $wpdb) {
        $wpdb->insert(matam_t('menu'), array('restaurant_id' => $ids[$ri], 'category' => $cat, 'name' => $name, 'price' => $price, 'ingredients' => matam_json($ing), 'aliases' => matam_json($al), 'available' => 1));
    };
    $m(0, 'برجر', 'تشيز برجر', 95, array('لحم بقري','جبنة شيدر','خس','طماطم','بصل','صوص خاص','عيش بريوش'), array('تشيز','برجر جبنة','برجر'));
    $m(0, 'برجر', 'دبل برجر', 130, array('لحمتين بقري','جبنة شيدر','مخلل','بصل','صوص خاص','عيش بريوش'), array('دبل','برجر'));
    $m(0, 'برجر', 'تشيكن برجر', 85, array('صدر دجاج مقرمش','خس','مايونيز','مخلل','عيش بريوش'), array('تشيكن','برجر فراخ','برجر'));
    $m(0, 'جانبية', 'بطاطس', 35, array('بطاطس','ملح'), array('بطاطس مقلية'));
    $m(0, 'مشروبات', 'بيبسي', 20, array('مشروب غازي'), array('بيبسي علبه'));
    $m(1, 'مشويات', 'كباب نص كيلو', 280, array('لحم ضأن مفروم','بقدونس','بصل','بهارات','عيش','طحينة','سلطة'), array('كباب','كباب نص'));
    $m(1, 'مشويات', 'كفتة نص كيلو', 240, array('لحم بقري مفروم','بقدونس','بصل','بهارات','عيش','طحينة','سلطة'), array('كفته','كفتة'));
    $m(1, 'مشويات', 'فراخ مشوية', 150, array('فراخ','بهارات','ثوم','عيش','ثومية'), array('فرخه','فراخ','دجاج مشوي'));
    $m(1, 'سلطات', 'سلطة بلدي', 30, array('خيار','طماطم','بصل','خس','عصير ليمون'), array('سلطه','سلطة'));
    $m(1, 'مقبلات', 'حمص بالطحينة', 40, array('حمص','طحينة','ليمون','زيت زيتون'), array('حمص'));
    $m(2, 'بيتزا', 'مارجريتا وسط', 120, array('عجينة','صلصة طماطم','جبنة موزاريلا','ريحان'), array('مارجريتا','بيتزا'));
    $m(2, 'بيتزا', 'بيبروني وسط', 150, array('عجينة','صلصة طماطم','جبنة موزاريلا','بيبروني'), array('بيبروني','بيتزا'));
    $m(2, 'بيتزا', 'سوبريم كبير', 210, array('عجينة','صلصة طماطم','جبنة موزاريلا','بيبروني','فلفل رومي','زيتون','مشروم','بصل'), array('سوبريم','بيتزا'));
    $m(2, 'مكرونة', 'مكرونة ألفريدو', 110, array('مكرونة بنا','صوص كريمة','صدر دجاج','جبنة بارميزان','مشروم'), array('الفريدو','مكرونة'));
    $m(2, 'مشروبات', 'عصير برتقال', 40, array('برتقال طازج'), array('برتقال'));
    $b = array(array('فرع المعادي', array('المعادي','دجلة','زهراء المعادي'), 25, 40), array('فرع مدينة نصر', array('مدينة نصر','مصر الجديدة','التجمع'), 30, 45), array('فرع الجيزة', array('الدقي','المهندسين','الجيزة','الهرم'), 25, 40));
    foreach ($b as $x) $wpdb->insert(matam_t('branches'), array('name' => $x[0], 'areas' => matam_json($x[1]), 'fee' => $x[2], 'eta' => $x[3]));
    $cs = array(
        array('01000000001', 'سامي حسن', array(array('label' => 'البيت', 'text' => 'شارع 9، عمارة 12، الدور 3، شقة 7', 'area' => 'المعادي', 'is_default' => 1), array('label' => 'الشغل', 'text' => 'برج الأمل، شارع التحرير، الدور 5', 'area' => 'الدقي'))),
        array('01000000002', 'منى علي', array(array('label' => 'البيت', 'text' => 'شارع مصطفى النحاس، عمارة 4، شقة 15', 'area' => 'مدينة نصر', 'is_default' => 1))),
        array('01000000003', 'كريم محمود', array()),
    );
    foreach ($cs as $c) {
        $wpdb->insert(matam_t('customers'), array('phone' => $c[0], 'name' => $c[1], 'created_at' => time()));
        matam_replace_addresses((int)$wpdb->insert_id, $c[2]);
    }
    return true;
}
