<?php
/**
 * Plugin Name: مساعد المطاعم الذكي (Matam AI)
 * Description: نظام خدمة عملاء لمجموعة مطاعم: يتعرف على العميل برقمه، يأخذ الطلب بالمحادثة، يؤكد العنوان المحفوظ أو يقبل عنوانًا آخر. نموذج لغوي مفتوح المصدر محلي + محرر مراحل مرئي (RPA) شبيه بـ n8n. بيانات تجريبية فقط.
 * Version: 1.0.0
 * Requires PHP: 7.4
 * Text Domain: matam-ai
 */
if (!defined('ABSPATH')) exit;

define('MATAM_VER', '1.0.0');
define('MATAM_DIR', plugin_dir_path(__FILE__));
define('MATAM_URL', plugin_dir_url(__FILE__));

require_once MATAM_DIR . 'includes/db.php';
require_once MATAM_DIR . 'includes/nlu.php';
require_once MATAM_DIR . 'includes/llm.php';
require_once MATAM_DIR . 'includes/engine.php';
require_once MATAM_DIR . 'includes/rest.php';

function matam_activate() {
    matam_install_schema();
    add_role('matam_restaurant', 'مطعم (مساعد المطاعم)', array('read' => true, 'matam_panel' => true));
    $admin = get_role('administrator'); if ($admin) $admin->add_cap('matam_panel');
    if (get_option('matam_settings') === false) add_option('matam_settings', matam_default_settings(), '', false);
    if (matam_seed_demo()) {
        $creds = array();
        foreach (matam_restaurants() as $r) { list($uid, $login, $pw) = matam_new_rest_user($r['id'], $r['name']); if ($uid) $creds[] = array('name' => $r['name'], 'login' => $login, 'password' => $pw); }
        update_option('matam_first_run', $creds, false);
    }
    matam_ensure_chat_page();
    if (!wp_next_scheduled('matam_daily_purge')) wp_schedule_event(time() + 3600, 'daily', 'matam_daily_purge');
}
register_activation_hook(__FILE__, 'matam_activate');
register_deactivation_hook(__FILE__, function () { wp_clear_scheduled_hook('matam_daily_purge'); });
add_action('matam_daily_purge', 'matam_purge_old_conversations');

function matam_ensure_chat_page() {
    $id = (int)get_option('matam_chat_page');
    if ($id && get_post($id) && get_post_status($id) !== 'trash') return $id;
    $id = wp_insert_post(array('post_title' => 'مساعد الطلبات', 'post_name' => 'matam-chat', 'post_status' => 'publish', 'post_type' => 'page', 'post_content' => '[matam_chat]'));
    if ($id && !is_wp_error($id)) update_option('matam_chat_page', $id);
    return $id;
}

/* ---------- واجهة المحادثة (شورت كود) ---------- */
add_shortcode('matam_chat', function () {
    wp_enqueue_style('matam-app', MATAM_URL . 'assets/app.css', array(), MATAM_VER);
    wp_enqueue_script('matam-chat', MATAM_URL . 'assets/chat.js', array(), MATAM_VER, true);
    wp_localize_script('matam-chat', 'MATAM', array('root' => esc_url_raw(rest_url('matam/v1/')), 'admin' => admin_url('admin.php?page=matam-ai')));
    ob_start(); ?>
<div class="matam-wrap" dir="rtl" lang="ar">
<div id="start" class="card start">
  <h2 id="gname">مساعد الطلبات</h2>
  <p>نسخة تجريبية. في التشغيل الحقيقي يأتي رقم العميل من قناة الواتساب أو الاتصال، ولا يكتبه العميل.</p>
  <label>اختر عميلًا تجريبيًا أو اكتب رقمًا جديدًا</label>
  <div class="row"><select id="demo"></select></div>
  <div class="row"><input id="phone" inputmode="tel" placeholder="01000000001" dir="ltr" style="width:200px"> <button class="btn" id="go" type="button">ابدأ المحادثة</button></div>
  <div id="serr" class="err"></div>
  <p class="note">كل الأسماء والأرقام والعناوين هنا وهمية.</p>
</div>
<div id="chat" class="chat-wrap" hidden>
  <div class="chat-head"><span id="ch">مساعد الطلبات</span><small id="cp"></small></div>
  <div class="msgs" id="msgs"></div>
  <div class="chips" id="chips"></div>
  <form class="chat-in" id="form"><input id="txt" autocomplete="off" placeholder="اكتب رسالتك…"><button class="btn">إرسال</button></form>
</div>
</div>
<?php return ob_get_clean();
});
// صفحة المحادثة بدون قالب الموقع (تجربة تطبيق كاملة)
add_filter('template_include', function ($t) {
    if (is_page() && has_shortcode((string)get_post_field('post_content', get_queried_object_id()), 'matam_chat')) { return MATAM_DIR . 'includes/chat-template.php'; }
    return $t;
});

add_action('wp_enqueue_scripts', function () {
    if (is_page() && has_shortcode((string)get_post_field('post_content', get_queried_object_id()), 'matam_chat')) {
        wp_enqueue_style('matam-app', MATAM_URL . 'assets/app.css', array(), MATAM_VER);
        wp_enqueue_script('matam-chat', MATAM_URL . 'assets/chat.js', array(), MATAM_VER, true);
        wp_localize_script('matam-chat', 'MATAM', array('root' => esc_url_raw(rest_url('matam/v1/'))));
    }
});

/* ---------- لوحة التحكم ---------- */
add_action('admin_menu', function () {
    add_menu_page('مساعد المطاعم', 'مساعد المطاعم', 'matam_panel', 'matam-ai', function () {
        echo '<div id="matam-app" dir="rtl" lang="ar"></div><noscript>يلزم تفعيل جافاسكريبت.</noscript>';
    }, 'dashicons-format-chat', 3);
});
add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook !== 'toplevel_page_matam-ai') return;
    wp_enqueue_style('matam-app', MATAM_URL . 'assets/app.css', array(), MATAM_VER);
    wp_enqueue_script('matam-flow', MATAM_URL . 'assets/flow-editor.js', array(), MATAM_VER, true);
    wp_enqueue_script('matam-admin', MATAM_URL . 'assets/admin.js', array('matam-flow'), MATAM_VER, true);
    $chat = (int)get_option('matam_chat_page');
    wp_localize_script('matam-admin', 'MATAM', array('root' => esc_url_raw(rest_url('matam/v1/')), 'nonce' => wp_create_nonce('wp_rest'), 'chat' => $chat ? get_permalink($chat) : '', 'first' => current_user_can('manage_options') ? get_option('matam_first_run', array()) : array()));
});
// مستخدم المطعم: يدخل مباشرة للوحته ولا يرى باقي لوحة ووردبريس
add_filter('login_redirect', function ($to, $req, $user) {
    if ($user && !is_wp_error($user) && in_array('matam_restaurant', (array)$user->roles, true)) return admin_url('admin.php?page=matam-ai');
    return $to;
}, 10, 3);
add_action('admin_init', function () {
    $u = wp_get_current_user();
    if ($u && in_array('matam_restaurant', (array)$u->roles, true) && !wp_doing_ajax() && !defined('REST_REQUEST')) {
        global $pagenow; $pg = isset($_GET['page']) ? $_GET['page'] : '';
        if ($pagenow !== 'admin-post.php' && !($pagenow === 'admin.php' && $pg === 'matam-ai')) { wp_safe_redirect(admin_url('admin.php?page=matam-ai')); exit; }
    }
});
add_filter('show_admin_bar', function ($show) { $u = wp_get_current_user(); return ($u && in_array('matam_restaurant', (array)$u->roles, true)) ? false : $show; });
add_action('admin_head', function () {
    $u = wp_get_current_user();
    if ($u && in_array('matam_restaurant', (array)$u->roles, true)) echo '<style>#adminmenumain,#wpadminbar,#wpfooter{display:none!important}#wpcontent{margin-right:0!important;margin-left:0!important;padding:0!important}html.wp-toolbar{padding-top:0!important}</style>';
});
// جدول بيانات حساسة: لا نكشف أسماء المستخدمين عبر REST الافتراضي
add_filter('rest_endpoints', function ($e) { if (!current_user_can('list_users')) { unset($e['/wp/v2/users'], $e['/wp/v2/users/(?P<id>[\d]+)']); } return $e; });
