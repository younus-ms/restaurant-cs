<?php
/** واجهة REST: matam/v1. المصادقة بكوكي ووردبريس + X-WP-Nonce. */
if (!defined('ABSPATH')) exit;

function matam_role() {
    if (!is_user_logged_in()) return null;
    if (current_user_can('manage_options')) return array('role' => 'owner', 'rid' => 0);
    $u = wp_get_current_user();
    if (in_array('matam_restaurant', (array)$u->roles, true)) {
        $rid = (int)get_user_meta($u->ID, 'matam_restaurant_id', true);
        $r = $rid ? matam_restaurant($rid) : null;
        if ($r && $r['active']) return array('role' => 'restaurant', 'rid' => $rid);
    }
    return null;
}
function matam_perm_any() { return matam_role() !== null; }
function matam_perm_owner() { $r = matam_role(); return $r && $r['role'] === 'owner'; }
function matam_err($msg, $code = 400) { return new WP_REST_Response(array('error' => $msg), $code); }
function matam_arr($v) { if (is_string($v)) $v = preg_split('/[\n,،]+/u', $v); return array_values(array_filter(array_map(function ($x) { return mb_substr(trim(sanitize_text_field($x)), 0, 80); }, (array)$v), 'strlen')); }

function matam_menu_view($m) { return array('id' => $m['id'], 'restaurantId' => $m['restaurant_id'], 'category' => $m['category'], 'name' => $m['name'], 'price' => $m['price'], 'ingredients' => $m['ingredients'], 'aliases' => $m['aliases'], 'available' => (bool)$m['available']); }
function matam_order_view($o, $role) {
    return array('no' => $o['no'], 'groupNo' => $o['group_no'], 'restaurantId' => $o['restaurant_id'], 'restaurantName' => $o['restaurant_name'], 'branchName' => $o['branch_name'],
        'phone' => $role === 'restaurant' ? matam_mask_phone($o['phone']) : $o['phone'], 'name' => $o['name'], 'items' => $o['items'], 'subtotal' => $o['subtotal'], 'fee' => $o['fee'], 'total' => $o['total'],
        'address' => $o['address'], 'addressSource' => $o['address_source'], 'payment' => $o['payment'], 'status' => $o['status'], 'createdAt' => $o['created_at'] * 1000);
}
function matam_fb_view($f, $role) {
    return array('id' => (int)$f['id'], 'type' => $f['type'], 'phone' => $role === 'restaurant' ? matam_mask_phone($f['phone']) : $f['phone'], 'orderNo' => (int)$f['order_no'] ?: null,
        'restaurantId' => (int)$f['restaurant_id'], 'text' => $f['text'], 'status' => $f['status'], 'createdAt' => (int)$f['created_at'] * 1000);
}
function matam_cust_view($c) {
    return array('id' => $c['id'], 'phone' => $c['phone'], 'name' => $c['name'], 'addresses' => array_map(function ($a) { return array('id' => $a['id'], 'label' => $a['label'], 'text' => $a['text'], 'area' => $a['area'], 'isDefault' => (bool)$a['is_default']); }, $c['addresses']));
}
function matam_clean_item($b, $partial) {
    $o = array();
    if (!$partial || isset($b['name'])) { $o['name'] = mb_substr(trim(sanitize_text_field(isset($b['name']) ? $b['name'] : '')), 0, 80); if ($o['name'] === '') return array(null, 'الاسم مطلوب'); }
    if (!$partial || isset($b['price'])) { $p = isset($b['price']) ? $b['price'] : ''; if (!is_numeric($p) || $p < 0 || $p > 100000) return array(null, 'سعر غير صحيح'); $o['price'] = (float)$p; }
    if (!$partial || isset($b['category'])) $o['category'] = mb_substr(trim(sanitize_text_field(isset($b['category']) && $b['category'] !== '' ? $b['category'] : 'عام')), 0, 40);
    if (!$partial || isset($b['ingredients'])) $o['ingredients'] = matam_json(matam_arr(isset($b['ingredients']) ? $b['ingredients'] : array()));
    if (!$partial || isset($b['aliases'])) $o['aliases'] = matam_json(matam_arr(isset($b['aliases']) ? $b['aliases'] : array()));
    if (isset($b['available'])) $o['available'] = $b['available'] ? 1 : 0;
    return array($o, null);
}
function matam_scope_rid($req) {
    $r = matam_role();
    if ($r['role'] === 'restaurant') return $r['rid'];
    $b = $req->get_json_params();
    return (int)($req->get_param('restaurantId') ?: (is_array($b) && isset($b['restaurantId']) ? $b['restaurantId'] : 0));
}
function matam_new_rest_user($rid, $name) {
    $pw = wp_generate_password(14, false);
    $login = 'rest' . $rid . '_' . substr(md5(uniqid('', true)), 0, 4);
    $uid = wp_insert_user(array('user_login' => $login, 'user_pass' => $pw, 'display_name' => $name, 'role' => 'matam_restaurant'));
    if (is_wp_error($uid)) return array(null, null, null);
    update_user_meta($uid, 'matam_restaurant_id', $rid);
    return array($uid, $login, $pw);
}
function matam_rest_user_for($rid) {
    $u = get_users(array('meta_key' => 'matam_restaurant_id', 'meta_value' => $rid, 'number' => 1, 'role' => 'matam_restaurant'));
    return $u ? $u[0] : null;
}
function matam_settings_view() {
    $s = matam_settings();
    return array('groupName' => $s['group_name'], 'currency' => $s['currency'], 'paymentMethods' => $s['payment_methods'], 'retentionDays' => (int)$s['retention_days'], 'demoMode' => (bool)$s['demo_mode'],
        'webhookHosts' => $s['webhook_hosts'], 'notifyEmail' => $s['notify_email'],
        'llm' => array('enabled' => (bool)$s['llm_enabled'], 'mode' => $s['llm_mode'], 'url' => $s['llm_base_url'], 'model' => $s['llm_model'], 'hasKey' => $s['llm_api_key'] !== ''));
}

add_action('rest_api_init', function () {
    $ns = 'matam/v1';
    $reg = function ($path, $methods, $cb, $perm) use ($ns) { register_rest_route($ns, $path, array('methods' => $methods, 'callback' => $cb, 'permission_callback' => $perm)); };
    $pub = '__return_true';

    /* ---------- محادثة (عامة) ---------- */
    $reg('/chat/demo-phones', 'GET', function () {
        if (!matam_setting('demo_mode')) return array('phones' => array());
        global $wpdb; $rows = $wpdb->get_results('SELECT phone,name FROM ' . matam_t('customers') . ' ORDER BY id LIMIT 20', ARRAY_A);
        return array('group' => matam_setting('group_name'), 'phones' => $rows);
    }, $pub);
    $reg('/chat/start', 'POST', function ($req) {
        $b = $req->get_json_params(); $phone = matam_norm_phone(isset($b['phone']) ? $b['phone'] : '');
        if (!preg_match('/^01\d{9}$/', $phone)) return matam_err('رقم الموبايل غير صحيح (مثال 01000000001)');
        $ip = md5(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : ''); $k = 'matam_rl_' . $ip; $n = (int)get_transient($k);
        if ($n > 60) return matam_err('كتير، استنى شوية', 429);
        set_transient($k, $n + 1, 300);
        $r = matam_chat_start($phone); $r['group'] = matam_setting('group_name');
        return $r;
    }, $pub);
    $reg('/chat/message', 'POST', function ($req) {
        $b = $req->get_json_params(); $s = isset($b['session']) ? (string)$b['session'] : '';
        $k = 'matam_rm_' . md5($s); $n = (int)get_transient($k);
        if ($n >= 30) return matam_err('كتير، استنى شوية', 429);
        set_transient($k, $n + 1, 60);
        $r = matam_chat_message($s, isset($b['text']) ? $b['text'] : '');
        if (is_wp_error($r)) return matam_err('session', 404);
        $c = matam_conv_by_session($s); global $wpdb;
        $r['handoff'] = (bool)$c['handoff'];
        $r['n'] = (int)$wpdb->get_var($wpdb->prepare('SELECT MAX(id) FROM ' . matam_t('messages') . ' WHERE conversation_id=%d', $c['id']));
        return $r;
    }, $pub);
    $reg('/chat/poll', 'GET', function ($req) {
        global $wpdb; $c = matam_conv_by_session((string)$req->get_param('session'));
        if (!$c) return matam_err('session', 404);
        $after = (int)$req->get_param('after');
        $rows = $wpdb->get_results($wpdb->prepare('SELECT id,role,text FROM ' . matam_t('messages') . ' WHERE conversation_id=%d AND id>%d ORDER BY id', $c['id'], $after), ARRAY_A);
        $staff = array(); $n = $after;
        foreach ($rows as $r) { $n = max($n, (int)$r['id']); if ($r['role'] === 'staff') $staff[] = $r['text']; }
        return array('staff' => $staff, 'n' => $n);
    }, $pub);

    /* ---------- أي مستخدم لوحة (مدير أو مطعم) ---------- */
    $reg('/me', 'GET', function () {
        $r = matam_role(); $rest = $r['rid'] ? matam_restaurant($r['rid']) : null;
        return array('role' => $r['role'], 'restaurant' => $rest ? array('id' => $rest['id'], 'name' => $rest['name']) : null, 'group' => matam_setting('group_name'), 'currency' => matam_setting('currency'));
    }, 'matam_perm_any');

    $reg('/menu', 'GET', function ($req) {
        $rid = matam_scope_rid($req);
        return array('menu' => array_map('matam_menu_view', matam_menu($rid)));
    }, 'matam_perm_any');
    $reg('/menu', 'POST', function ($req) {
        global $wpdb; $rid = matam_scope_rid($req); if (!$rid || !matam_restaurant($rid)) return matam_err('اختر المطعم');
        list($o, $e) = matam_clean_item($req->get_json_params() ?: array(), false); if ($e) return matam_err($e);
        $o['restaurant_id'] = $rid; if (!isset($o['available'])) $o['available'] = 1;
        $wpdb->insert(matam_t('menu'), $o);
        return array('item' => matam_menu_view(matam_item((int)$wpdb->insert_id)));
    }, 'matam_perm_any');
    $reg('/menu/(?P<id>\d+)', 'PUT,PATCH,DELETE', function ($req) {
        global $wpdb; $r = matam_role(); $it = matam_item((int)$req['id']);
        if (!$it || ($r['role'] === 'restaurant' && $it['restaurant_id'] !== $r['rid'])) return matam_err('not found', 404);
        if ($req->get_method() === 'DELETE') { $wpdb->delete(matam_t('menu'), array('id' => $it['id'])); return array('ok' => true); }
        list($o, $e) = matam_clean_item($req->get_json_params() ?: array(), true); if ($e) return matam_err($e);
        if ($o) $wpdb->update(matam_t('menu'), $o, array('id' => $it['id']));
        return array('item' => matam_menu_view(matam_item($it['id'])));
    }, 'matam_perm_any');

    $reg('/orders', 'GET', function ($req) {
        $r = matam_role(); $rid = $r['role'] === 'restaurant' ? $r['rid'] : (int)$req->get_param('restaurantId');
        return array('orders' => array_map(function ($o) use ($r) { return matam_order_view($o, $r['role']); }, matam_orders($rid, '', 200)));
    }, 'matam_perm_any');
    $reg('/orders/(?P<no>\d+)', 'PATCH,PUT', function ($req) {
        global $wpdb; $r = matam_role(); $o = matam_order((int)$req['no']);
        if (!$o || ($r['role'] === 'restaurant' && $o['restaurant_id'] !== $r['rid'])) return matam_err('not found', 404);
        $b = $req->get_json_params(); $st = isset($b['status']) ? $b['status'] : '';
        if (!in_array($st, array('new', 'preparing', 'out', 'delivered', 'cancelled'), true)) return matam_err('status');
        $h = $o['history']; $h[] = array('status' => $st, 'at' => time());
        $wpdb->update(matam_t('orders'), array('status' => $st, 'history' => matam_json($h)), array('no' => $o['no']));
        return array('order' => matam_order_view(matam_order($o['no']), $r['role']));
    }, 'matam_perm_any');

    $reg('/feedback', 'GET', function () {
        global $wpdb; $r = matam_role(); $t = matam_t('feedback');
        $rows = $r['role'] === 'restaurant'
            ? $wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE restaurant_id=%d AND type<>'handoff' ORDER BY id DESC LIMIT 200", $r['rid']), ARRAY_A)
            : $wpdb->get_results("SELECT * FROM $t ORDER BY id DESC LIMIT 200", ARRAY_A);
        return array('feedback' => array_map(function ($f) use ($r) { return matam_fb_view($f, $r['role']); }, $rows));
    }, 'matam_perm_any');
    $reg('/feedback/(?P<id>\d+)', 'PATCH,PUT', function ($req) {
        global $wpdb; $r = matam_role(); $t = matam_t('feedback');
        $f = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d", (int)$req['id']), ARRAY_A);
        if (!$f || ($r['role'] === 'restaurant' && (int)$f['restaurant_id'] !== $r['rid'])) return matam_err('not found', 404);
        $b = $req->get_json_params(); $st = isset($b['status']) ? $b['status'] : '';
        if (!in_array($st, array('open', 'in_progress', 'resolved'), true)) return matam_err('status');
        $wpdb->update($t, array('status' => $st), array('id' => $f['id']));
        return array('ok' => true);
    }, 'matam_perm_any');
    $reg('/restaurant', 'PUT', function ($req) {
        $r = matam_role(); if ($r['role'] !== 'restaurant') return matam_err('not found', 404);
        $b = $req->get_json_params(); $u = wp_get_current_user();
        if (!empty($b['newPassword'])) {
            if (!wp_check_password(isset($b['oldPassword']) ? $b['oldPassword'] : '', $u->user_pass, $u->ID)) return matam_err('كلمة المرور الحالية غير صحيحة');
            if (strlen($b['newPassword']) < 8) return matam_err('كلمة المرور 8 أحرف على الأقل');
            wp_set_password($b['newPassword'], $u->ID);
        }
        return array('ok' => true);
    }, 'matam_perm_any');

    /* ---------- للمدير فقط ---------- */
    $O = 'matam_perm_owner';
    $reg('/stats', 'GET', function () {
        global $wpdb; $o = matam_t('orders'); $today = strtotime('today');
        return array(
            'ordersToday' => (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $o WHERE created_at>=%d AND status<>'cancelled'", $today)),
            'revenueToday' => (float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(total),0) FROM $o WHERE created_at>=%d AND status<>'cancelled'", $today)),
            'customers' => (int)$wpdb->get_var('SELECT COUNT(*) FROM ' . matam_t('customers')),
            'openOrders' => (int)$wpdb->get_var("SELECT COUNT(*) FROM $o WHERE status IN ('new','preparing','out')"),
            'handoffs' => (int)$wpdb->get_var('SELECT COUNT(*) FROM ' . matam_t('conversations') . ' WHERE handoff=1'),
            'openFeedback' => (int)$wpdb->get_var('SELECT COUNT(*) FROM ' . matam_t('feedback') . " WHERE status='open'"));
    }, $O);
    $reg('/restaurants', 'GET', function () {
        return array('restaurants' => array_map(function ($r) { $u = matam_rest_user_for($r['id']); return array('id' => $r['id'], 'name' => $r['name'], 'desc' => $r['description'], 'active' => (bool)$r['active'], 'login' => $u ? $u->user_login : ''); }, matam_restaurants()));
    }, $O);
    $reg('/restaurants', 'POST', function ($req) {
        global $wpdb; $b = $req->get_json_params(); $name = mb_substr(trim(sanitize_text_field(isset($b['name']) ? $b['name'] : '')), 0, 60);
        if ($name === '') return matam_err('الاسم مطلوب');
        $wpdb->insert(matam_t('restaurants'), array('name' => $name, 'description' => '', 'active' => 1)); $rid = (int)$wpdb->insert_id;
        list($uid, $login, $pw) = matam_new_rest_user($rid, $name);
        if (!$uid) return matam_err('تعذر إنشاء حساب المطعم', 500);
        return array('restaurant' => array('id' => $rid, 'name' => $name), 'login' => $login, 'password' => $pw, 'note' => 'احفظ اسم الدخول وكلمة المرور الآن، لن تظهر مرة أخرى');
    }, $O);
    $reg('/restaurants/(?P<id>\d+)', 'PUT', function ($req) {
        global $wpdb; $r = matam_restaurant((int)$req['id']); if (!$r) return matam_err('not found', 404);
        $b = $req->get_json_params(); $u = array();
        if (!empty($b['name'])) $u['name'] = mb_substr(sanitize_text_field($b['name']), 0, 60);
        if (isset($b['active'])) $u['active'] = $b['active'] ? 1 : 0;
        if ($u) $wpdb->update(matam_t('restaurants'), $u, array('id' => $r['id']));
        return array('ok' => true);
    }, $O);
    $reg('/restaurants/(?P<id>\d+)/reset-password', 'POST', function ($req) {
        $r = matam_restaurant((int)$req['id']); if (!$r) return matam_err('not found', 404);
        $u = matam_rest_user_for($r['id']);
        if (!$u) { list($uid, $login, $pw) = matam_new_rest_user($r['id'], $r['name']); return array('login' => $login, 'password' => $pw, 'note' => 'تظهر مرة واحدة'); }
        $pw = wp_generate_password(14, false); wp_set_password($pw, $u->ID);
        return array('login' => $u->user_login, 'password' => $pw, 'note' => 'كلمة مرور جديدة، تظهر مرة واحدة');
    }, $O);

    $reg('/customers', 'GET', function () {
        global $wpdb; $ids = $wpdb->get_col('SELECT id FROM ' . matam_t('customers') . ' ORDER BY id');
        return array('customers' => array_map(function ($id) { return matam_cust_view(matam_customer((int)$id)); }, $ids));
    }, $O);
    $reg('/customers', 'POST', function ($req) {
        global $wpdb; $b = $req->get_json_params(); $phone = matam_norm_phone(isset($b['phone']) ? $b['phone'] : '');
        if (!preg_match('/^01\d{9}$/', $phone)) return matam_err('رقم غير صحيح');
        if (matam_customer_by_phone($phone)) return matam_err('الرقم مسجل بالفعل', 409);
        $name = mb_substr(trim(sanitize_text_field(isset($b['name']) ? $b['name'] : '')), 0, 60); if ($name === '') return matam_err('الاسم مطلوب');
        $wpdb->insert(matam_t('customers'), array('phone' => $phone, 'name' => $name, 'created_at' => time())); $id = (int)$wpdb->insert_id;
        matam_replace_addresses($id, isset($b['addresses']) ? matam_addr_in($b['addresses']) : array());
        return array('customer' => matam_cust_view(matam_customer($id)));
    }, $O);
    $reg('/customers/(?P<id>\d+)', 'PUT,DELETE', function ($req) {
        global $wpdb; $c = matam_customer((int)$req['id']); if (!$c) return matam_err('not found', 404);
        if ($req->get_method() === 'DELETE') { // حق المحو: حذف العميل وإخفاء هويته من الطلبات وحذف محادثاته
            $o = matam_t('orders'); $cv = matam_t('conversations'); $m = matam_t('messages');
            $wpdb->update($o, array('phone' => matam_mask_phone($c['phone']), 'name' => 'عميل محذوف', 'customer_id' => 0, 'address_text' => '(محذوف)', 'address_label' => ''), array('phone' => $c['phone']));
            foreach ($wpdb->get_col($wpdb->prepare("SELECT id FROM $cv WHERE phone=%s", $c['phone'])) as $cid) $wpdb->delete($m, array('conversation_id' => $cid));
            $wpdb->delete($cv, array('phone' => $c['phone']));
            $wpdb->delete(matam_t('feedback'), array('phone' => $c['phone']));
            $wpdb->delete(matam_t('addresses'), array('customer_id' => $c['id'])); $wpdb->delete(matam_t('customers'), array('id' => $c['id']));
            return array('ok' => true);
        }
        $b = $req->get_json_params(); $u = array();
        if (isset($b['name'])) { $n = mb_substr(trim(sanitize_text_field($b['name'])), 0, 60); if ($n !== '') $u['name'] = $n; }
        if (isset($b['phone'])) { $ph = matam_norm_phone($b['phone']); if (!preg_match('/^01\d{9}$/', $ph)) return matam_err('رقم غير صحيح'); $ex = matam_customer_by_phone($ph); if ($ex && $ex['id'] !== $c['id']) return matam_err('الرقم مسجل بالفعل', 409); $u['phone'] = $ph; }
        if ($u) $wpdb->update(matam_t('customers'), $u, array('id' => $c['id']));
        if (isset($b['addresses'])) matam_replace_addresses($c['id'], matam_addr_in($b['addresses']));
        return array('customer' => matam_cust_view(matam_customer($c['id'])));
    }, $O);
    $reg('/customers/(?P<id>\d+)/export', 'GET', function ($req) {
        $c = matam_customer((int)$req['id']); if (!$c) return matam_err('not found', 404);
        global $wpdb; $cv = matam_t('conversations');
        $convs = $wpdb->get_results($wpdb->prepare("SELECT id,created_at FROM $cv WHERE phone=%s", $c['phone']), ARRAY_A);
        return array('customer' => matam_cust_view($c), 'orders' => matam_orders(0, $c['phone'], 500), 'conversations' => $convs);
    }, $O);

    $reg('/conversations', 'GET', function () {
        global $wpdb; $cv = matam_t('conversations'); $m = matam_t('messages');
        $rows = $wpdb->get_results("SELECT * FROM $cv ORDER BY updated_at DESC LIMIT 100", ARRAY_A); $out = array();
        foreach ($rows as $c) { $last = $wpdb->get_var($wpdb->prepare("SELECT text FROM $m WHERE conversation_id=%d ORDER BY id DESC LIMIT 1", $c['id']));
            $out[] = array('id' => (int)$c['id'], 'phone' => $c['phone'], 'handoff' => (bool)$c['handoff'], 'updatedAt' => (int)$c['updated_at'] * 1000, 'last' => (string)$last); }
        return array('conversations' => $out);
    }, $O);
    $reg('/conversations/(?P<id>\d+)', 'GET,DELETE', function ($req) {
        global $wpdb; $cv = matam_t('conversations'); $m = matam_t('messages');
        $c = $wpdb->get_row($wpdb->prepare("SELECT * FROM $cv WHERE id=%d", (int)$req['id']), ARRAY_A); if (!$c) return matam_err('not found', 404);
        if ($req->get_method() === 'DELETE') { $wpdb->delete($m, array('conversation_id' => $c['id'])); $wpdb->delete($cv, array('id' => $c['id'])); return array('ok' => true); }
        $msgs = $wpdb->get_results($wpdb->prepare("SELECT role,text,created_at FROM $m WHERE conversation_id=%d ORDER BY id", $c['id']), ARRAY_A);
        return array('conversation' => array('id' => (int)$c['id'], 'phone' => $c['phone'], 'handoff' => (bool)$c['handoff'], 'messages' => $msgs));
    }, $O);
    $reg('/conversations/(?P<id>\d+)/reply', 'POST', function ($req) {
        global $wpdb; $cv = matam_t('conversations'); $b = $req->get_json_params(); $t = mb_substr(trim((string)(isset($b['text']) ? $b['text'] : '')), 0, 500);
        $c = $wpdb->get_row($wpdb->prepare("SELECT id FROM $cv WHERE id=%d", (int)$req['id']), ARRAY_A); if (!$c) return matam_err('not found', 404);
        if ($t === '') return matam_err('empty');
        matam_log_msg((int)$c['id'], 'staff', $t); $wpdb->update($cv, array('updated_at' => time()), array('id' => $c['id']));
        return array('ok' => true);
    }, $O);

    $reg('/branches', 'GET', function () { return array('branches' => array_map(function ($b) { return array('id' => $b['id'], 'name' => $b['name'], 'areas' => $b['areas'], 'fee' => $b['fee'], 'etaMinutes' => $b['eta']); }, matam_branches())); }, $O);
    $reg('/branches', 'PUT', function ($req) {
        global $wpdb; $b = $req->get_json_params(); $t = matam_t('branches'); $n = 0;
        $wpdb->query("DELETE FROM $t");
        foreach (array_slice((array)(isset($b['branches']) ? $b['branches'] : array()), 0, 30) as $x) {
            $name = mb_substr(sanitize_text_field(isset($x['name']) ? $x['name'] : ''), 0, 50); $areas = matam_arr(isset($x['areas']) ? $x['areas'] : array());
            if ($name === '' || !$areas) continue;
            $wpdb->insert($t, array('name' => $name, 'areas' => matam_json($areas), 'fee' => max(0, (float)(isset($x['fee']) ? $x['fee'] : 0)), 'eta' => max(5, (int)(isset($x['etaMinutes']) ? $x['etaMinutes'] : 40)))); $n++;
        }
        return array('count' => $n);
    }, $O);

    $reg('/settings', 'GET', function () { return matam_settings_view(); }, $O);
    $reg('/settings', 'PUT', function ($req) {
        $b = $req->get_json_params(); $s = matam_settings();
        if (isset($b['groupName']) && trim($b['groupName']) !== '') $s['group_name'] = mb_substr(sanitize_text_field($b['groupName']), 0, 60);
        if (isset($b['currency']) && trim($b['currency']) !== '') $s['currency'] = mb_substr(sanitize_text_field($b['currency']), 0, 10);
        if (isset($b['paymentMethods'])) $s['payment_methods'] = array_slice(matam_arr($b['paymentMethods']), 0, 6);
        if (isset($b['retentionDays'])) $s['retention_days'] = max(0, min(3650, (int)$b['retentionDays']));
        if (isset($b['demoMode'])) $s['demo_mode'] = $b['demoMode'] ? 1 : 0;
        if (isset($b['webhookHosts'])) $s['webhook_hosts'] = mb_substr(sanitize_text_field($b['webhookHosts']), 0, 300);
        if (isset($b['notifyEmail'])) { if ($b['notifyEmail'] !== '' && !is_email($b['notifyEmail'])) return matam_err('بريد غير صحيح'); $s['notify_email'] = $b['notifyEmail']; }
        if (!empty($b['llm']) && is_array($b['llm'])) {
            $l = $b['llm'];
            if (isset($l['enabled'])) $s['llm_enabled'] = $l['enabled'] ? 1 : 0;
            if (isset($l['mode']) && in_array($l['mode'], array('fallback', 'first'), true)) $s['llm_mode'] = $l['mode'];
            if (!empty($l['url'])) { if (!preg_match('#^https?://#', $l['url'])) return matam_err('URL غير صحيح'); $s['llm_base_url'] = esc_url_raw(mb_substr($l['url'], 0, 200)); }
            if (!empty($l['model'])) $s['llm_model'] = mb_substr(sanitize_text_field($l['model']), 0, 80);
            if (isset($l['apiKey']) && $l['apiKey'] !== '') $s['llm_api_key'] = mb_substr(sanitize_text_field($l['apiKey']), 0, 200);
        }
        update_option('matam_settings', $s, false);
        return matam_settings_view();
    }, $O);
    $reg('/llm/test', 'POST', function () { return matam_llm_test(); }, $O);

    /* ---------- محرر المراحل (RPA) ---------- */
    $reg('/flow', 'GET', function () { return array('flow' => matam_get_flow(), 'types' => matam_node_types(), 'custom' => (bool)get_option('matam_flow')); }, $O);
    $reg('/flow', 'PUT', function ($req) {
        $b = $req->get_json_params(); list($f, $errs) = matam_validate_flow(isset($b['flow']) ? $b['flow'] : null);
        if (!$f) return matam_err(implode('، ', $errs));
        update_option('matam_flow', $f, false);
        return array('ok' => true, 'flow' => $f);
    }, $O);
    $reg('/flow/reset', 'POST', function () { delete_option('matam_flow'); return array('ok' => true, 'flow' => matam_get_flow()); }, $O);
});

function matam_addr_in($list) {
    $out = array(); foreach ((array)$list as $a) if (is_array($a)) $out[] = array('label' => isset($a['label']) ? $a['label'] : '', 'text' => isset($a['text']) ? $a['text'] : '', 'area' => isset($a['area']) ? $a['area'] : '', 'is_default' => !empty($a['isDefault']));
    return $out;
}
