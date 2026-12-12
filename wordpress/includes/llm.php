<?php
/**
 * ربط النموذج اللغوي المفتوح المصدر (محلي).
 * يعمل مع أي خادم متوافق مع OpenAI: Ollama (http://127.0.0.1:11434/v1)، LiteLLM، llama.cpp server، vLLM.
 * النموذج هنا يفهم الرسالة فقط (أو يجيب عن أسئلة عامة عن المنيو). الأسعار والعناوين والإجماليات
 * تأتي دائمًا من قاعدة البيانات، فلا يستطيع النموذج اختلاق صنف أو سعر.
 */
if (!defined('ABSPATH')) exit;

function matam_llm_enabled() { return (bool)matam_setting('llm_enabled'); }

function matam_llm_chat($messages, $json = false) {
    $base = rtrim((string)matam_setting('llm_base_url'), '/');
    if ($base === '' || !preg_match('#^https?://#', $base)) return new WP_Error('matam_llm', 'عنوان النموذج غير صحيح');
    $body = array('model' => matam_setting('llm_model'), 'messages' => $messages, 'temperature' => 0, 'stream' => false);
    if ($json) $body['response_format'] = array('type' => 'json_object');
    $headers = array('Content-Type' => 'application/json');
    $key = (string)matam_setting('llm_api_key');
    if ($key !== '') $headers['Authorization'] = 'Bearer ' . $key;
    $res = wp_remote_post($base . '/chat/completions', array('timeout' => max(3, (int)matam_setting('llm_timeout')), 'headers' => $headers, 'body' => wp_json_encode($body), 'reject_unsafe_urls' => false));
    if (is_wp_error($res)) return $res;
    $code = wp_remote_retrieve_response_code($res);
    $data = json_decode(wp_remote_retrieve_body($res), true);
    if ($code < 200 || $code >= 300 || empty($data['choices'][0]['message']['content'])) return new WP_Error('matam_llm', 'رد غير صالح من خادم النموذج (' . $code . ')');
    return (string)$data['choices'][0]['message']['content'];
}

function matam_llm_test() {
    $r = matam_llm_chat(array(array('role' => 'user', 'content' => 'قل: تمام')));
    if (is_wp_error($r)) return array('ok' => false, 'error' => $r->get_error_message());
    return array('ok' => true, 'sample' => mb_substr($r, 0, 80));
}

$GLOBALS['matam_intents'] = array('add','remove','menu','cart','checkout','cancel','status','reorder','other_address','ingredients','human','complaint','suggestion','yes','no','greet','help','unknown');

/** يستخرج النية والأصناف. يرجع null عند الفشل. */
function matam_llm_extract($text, $menu, $state = '') {
    if (!matam_llm_enabled()) return null;
    $list = array();
    foreach ($menu as $m) if ($m['available']) $list[] = $m['id'] . ': ' . $m['name'];
    $sys = "You are an intent extractor for a restaurant ordering chatbot. The customer writes Arabic (often Egyptian dialect).\n"
        . 'Return ONLY JSON: {"intent": one of ' . wp_json_encode($GLOBALS['matam_intents']) . ', "items":[{"id":<menu id>,"qty":<int>}], "without":"<ingredient to remove or empty>"}.' . "\n"
        . "Use only ids from the menu below. If the customer names no dish, items must be empty. Never invent ids.\n"
        . 'Conversation state: ' . $state . "\nMenu:\n" . implode("\n", $list);
    $r = matam_llm_chat(array(array('role' => 'system', 'content' => $sys), array('role' => 'user', 'content' => mb_substr((string)$text, 0, 500))), true);
    if (is_wp_error($r)) return array('error' => $r->get_error_message());
    $out = json_decode($r, true);
    if (!is_array($out)) return array('error' => 'bad json');
    $ids = array(); foreach ($menu as $m) $ids[$m['id']] = true;
    $intent = (isset($out['intent']) && in_array($out['intent'], $GLOBALS['matam_intents'], true)) ? $out['intent'] : 'unknown';
    $items = array();
    foreach ((array)(isset($out['items']) ? $out['items'] : array()) as $i) {
        if (!is_array($i) || !isset($i['id']) || empty($ids[(int)$i['id']])) continue;
        $items[] = array('id' => (int)$i['id'], 'qty' => max(1, min(20, (int)(isset($i['qty']) ? $i['qty'] : 1))));
    }
    return array('intent' => $intent, 'items' => $items, 'without' => isset($out['without']) && is_string($out['without']) ? mb_substr($out['without'], 0, 40) : '');
}

/** إجابة عامة مقيدة بالمنيو (عقدة llm_answer). */
function matam_llm_answer($text, $menu, $system_extra = '') {
    if (!matam_llm_enabled()) return null;
    $lines = array();
    foreach ($menu as $m) if ($m['available']) $lines[] = '- ' . $m['name'] . ' (' . matam_money($m['price']) . '): ' . implode('، ', $m['ingredients']);
    $sys = "أنت مساعد خدمة عملاء لمطاعم. أجب بالعربية في جملتين على الأكثر. استخدم المنيو التالي فقط ولا تختلق أصنافًا أو أسعارًا أو عروضًا. "
        . "إذا لم تعرف الإجابة قل إنك ستحوّله لموظف واقترح كتابة «موظف». لا تأخذ طلبات بنفسك، العميل يكتب اسم الصنف والكمية.\n" . $system_extra . "\nالمنيو:\n" . implode("\n", $lines);
    $r = matam_llm_chat(array(array('role' => 'system', 'content' => $sys), array('role' => 'user', 'content' => mb_substr((string)$text, 0, 500))));
    if (is_wp_error($r)) return null;
    return mb_substr(trim($r), 0, 600);
}
