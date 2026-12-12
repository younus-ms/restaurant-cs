<?php
/**
 * فهم الكلام المبرمج (بدون نموذج). نفس منطق نسخة Node.
 * يمكن لعقدة "فهم الرسالة" أن تستعين بالنموذج اللغوي عند الحاجة.
 */
if (!defined('ABSPATH')) exit;

function matam_num_words() {
    static $m = null;
    if ($m === null) {
        $m = array();
        $src = array('واحد'=>1,'واحده'=>1,'اتنين'=>2,'اثنين'=>2,'تنين'=>2,'ثلاثه'=>3,'تلاته'=>3,'تلات'=>3,'ثلاث'=>3,'اربعه'=>4,'اربع'=>4,'خمسه'=>5,'خمس'=>5,'سته'=>6,'ست'=>6,'سبعه'=>7,'سبع'=>7,'ثمانيه'=>8,'تمانيه'=>8,'تسعه'=>9,'تسع'=>9,'عشره'=>10,'عشر'=>10);
        foreach ($src as $w => $n) $m[matam_norm($w)] = $n;
    }
    return $m;
}
function matam_tok_number($t) {
    $nw = matam_num_words();
    if (preg_match('/^\d{1,2}$/', $t)) return (int)$t;
    if (isset($nw[$t])) return $nw[$t];
    if (mb_substr($t, 0, 1) === 'و') {
        $r = mb_substr($t, 1);
        if (isset($nw[$r])) return $nw[$r];
        if (preg_match('/^\d{1,2}$/', $r)) return (int)$r;
    }
    return null;
}
function matam_cands($t) {
    $out = array($t);
    if (mb_substr($t, 0, 1) === 'و' && mb_strlen($t) > 2) $out[] = mb_substr($t, 1);
    foreach ($out as $x) if (mb_substr($x, 0, 2) === 'ال' && mb_strlen($x) > 3) $out[] = mb_substr($x, 2);
    return $out;
}
function matam_alias_tokens($s) {
    $out = array();
    foreach (array_filter(explode(' ', matam_norm($s)), 'strlen') as $t) $out[] = (mb_substr($t, 0, 2) === 'ال' && mb_strlen($t) > 3) ? mb_substr($t, 2) : $t;
    return $out;
}
function matam_split_tokens($text) { return array_values(array_filter(explode(' ', matam_norm($text)), 'strlen')); }

/** يرجع قائمة: [ ['ids'=>[..], 'qty'=>n, 'start'=>i, 'end'=>j], ... ] */
function matam_find_items($text, $menu) {
    $tokens = matam_split_tokens($text);
    $matches = array();
    foreach ($menu as $item) {
        $names = array_merge(array($item['name']), (array)$item['aliases']);
        foreach ($names as $n) {
            $at = matam_alias_tokens($n);
            $L = count($at); if (!$L) continue;
            for ($i = 0; $i + $L <= count($tokens); $i++) {
                $ok = true;
                for ($k = 0; $k < $L; $k++) if (!in_array($at[$k], matam_cands($tokens[$i + $k]), true)) { $ok = false; break; }
                if ($ok) $matches[] = array('item' => $item, 'start' => $i, 'end' => $i + $L, 'len' => $L);
            }
        }
    }
    usort($matches, function ($a, $b) { return ($b['len'] <=> $a['len']) ?: ($a['start'] <=> $b['start']); });
    $chosen = array();
    foreach ($matches as $m) {
        $ov = null;
        foreach ($chosen as $ci => $c) if ($m['start'] < $c['end'] && $m['end'] > $c['start']) { $ov = $ci; break; }
        if ($ov === null) $chosen[] = array('start' => $m['start'], 'end' => $m['end'], 'len' => $m['len'], 'items' => array($m['item']));
        else {
            $c =& $chosen[$ov];
            if ($c['start'] === $m['start'] && $c['end'] === $m['end'] && $c['len'] === $m['len']) {
                $dup = false; foreach ($c['items'] as $it) if ($it['id'] === $m['item']['id']) $dup = true;
                if (!$dup) $c['items'][] = $m['item'];
            }
            unset($c);
        }
    }
    usort($chosen, function ($a, $b) { return $a['start'] <=> $b['start']; });
    foreach ($chosen as &$c) {
        if (count($c['items']) > 1) {
            $span = array();
            for ($i = $c['start']; $i < $c['end']; $i++) { $cc = matam_cands($tokens[$i]); $span[] = end($cc); }
            $spanStr = implode(' ', $span); $exact = array();
            foreach ($c['items'] as $it) if (implode(' ', matam_alias_tokens($it['name'])) === $spanStr) $exact[] = $it;
            if (count($exact) === 1) $c['items'] = $exact;
        }
    }
    unset($c);
    $used = array();
    foreach ($chosen as &$c) {
        $q = null;
        if ($c['start'] > 0 && matam_tok_number($tokens[$c['start'] - 1]) !== null && empty($used[$c['start'] - 1])) { $q = matam_tok_number($tokens[$c['start'] - 1]); $used[$c['start'] - 1] = 1; }
        $c['qty'] = $q;
    }
    unset($c);
    foreach ($chosen as &$c) {
        if ($c['qty'] === null) {
            $j = $c['end'];
            if ($j < count($tokens) && matam_tok_number($tokens[$j]) !== null && empty($used[$j])) {
                $nextIsItem = false; foreach ($chosen as $o) if ($o['start'] === $j + 1) $nextIsItem = true;
                if (!$nextIsItem) { $c['qty'] = matam_tok_number($tokens[$j]); $used[$j] = 1; }
            }
        }
        if ($c['qty'] === null) $c['qty'] = 1;
        $c['qty'] = max(1, min($c['qty'], 20));
        $c['ids'] = array_map(function ($i) { return $i['id']; }, $c['items']);
    }
    unset($c);
    return $chosen;
}

function matam_has_word($t, $words) {
    foreach ($words as $w) if (strpos(' ' . $t . ' ', ' ' . matam_norm($w) . ' ') !== false) return true;
    return false;
}
function matam_has_sub($t, $words) {
    foreach ($words as $w) if (strpos($t, matam_norm($w)) !== false) return true;
    return false;
}
function matam_words_count($t) { return count(array_filter(explode(' ', $t), 'strlen')); }

/** يحلل الرسالة: intent, found, number, without */
function matam_parse($text, $menu) {
    $t = matam_norm($text);
    $found = matam_find_items($text, $menu);
    $r = array('t' => $t, 'intent' => 'unknown', 'found' => $found, 'number' => null, 'without' => '');
    $parts = array_filter(explode(' ', $t), 'strlen');
    if (count($parts) === 1 && preg_match('/^\d{1,3}$/', $parts[0])) $r['number'] = (int)$parts[0];
    $YES = array('نعم','ايوه','ايوا','اه','اها','تمام','اكد','اكيد','موافق','اوكي','ok','okay','صح','ماشي','طبعا','يلا','بالظبط','اعتمد','yes','ايو','ايوة','تأكيد','تاكيد','اؤكد','أكد');
    $NO = array('لا','لأ','لاء','مش','غلط','لا شكرا','no','مش كده','ارفض');
    $complaintW = array('شكوي','شكوى','اشتكي','مشكله','وحش','سيئ','سيء','بارد','ناقص','متاخر','اتاخر','زفت','مش نضيف','مش كويس','استرداد','ارجاع الفلوس');
    $suggestW = array('اقتراح','اقترح','ياريت','يا ريت','لو تضيفوا','لو تضيف','فكره','انصحكم');
    $nf = count($found);
    $removeW = matam_has_sub($t, array('شيل','احذف','امسح','الغي ','استبعد','remove')) && $nf;
    $askIng = matam_has_sub($t, array('مكونات','فيه ايه','فيها ايه','بيتعمل من','محتويات','حساسيه','ingredients')) && $nf;
    $bothFb = matam_has_sub($t, array('شكوي','شكوى','اشتكي')) && matam_has_sub($t, array('اقتراح','اقترح'));
    if (matam_has_word($t, array('موظف','شخص','مدير','بشري','خدمه العملاء','اكلم حد','حد من الفريق','human','مسؤول')) || matam_has_sub($t, array('كلمني موظف','عايز اكلم','عاوز اكلم'))) $r['intent'] = 'human';
    elseif ($bothFb) $r['intent'] = 'feedback_choice';
    elseif (matam_has_sub($t, $complaintW) && !$nf) $r['intent'] = 'complaint';
    elseif (matam_has_sub($t, $suggestW) && !$nf) $r['intent'] = 'suggestion';
    elseif ($askIng) $r['intent'] = 'ingredients';
    elseif ($removeW) $r['intent'] = 'remove';
    elseif (matam_has_word($t, array('الغي','الغاء','الغاء الطلب','كنسل','cancel','اقفل','مش عايز اطلب','سيب')) && !$nf) $r['intent'] = 'cancel';
    elseif (matam_has_sub($t, array('فين طلبي','حاله الطلب','وصل الطلب','الاوردر وصل','اتاخر','فين الاوردر','متابعه الطلب','اوردري فين','الطلب فين'))) $r['intent'] = 'status';
    elseif (matam_has_sub($t, array('نفس الطلب','زي المره','زي اخر مره','كرر','اخر طلب','نفس اوردر','اطلب نفس','نفس طلبي'))) $r['intent'] = 'reorder';
    elseif (matam_has_sub($t, array('عنوان تاني','عنوان اخر','عنوان جديد','عنوان مختلف','مكان تاني','لعنوان تاني','على عنوان','غير العنوان'))) $r['intent'] = 'other_address';
    elseif ($nf) $r['intent'] = 'add';
    elseif (matam_has_sub($t, array('منيو','المنيو','القائمه','قائمه الطعام','عندكم ايه','الاصناف','menu','عايز اشوف'))) $r['intent'] = 'menu';
    elseif (matam_has_sub($t, array('سلتي','السله','طلبي','اللي طلبته','الطلب الحالي','ايه اللي طلبته','اوردري'))) $r['intent'] = 'cart';
    elseif (matam_has_word($t, array('خلاص','كفايه','كده','كدا','انهي','اتمم','كمل','اكمل','ده كل حاجه','تم','نكمل','اتمام الطلب','تاكيد الطلب','اكمل الطلب','هو كده','checkout')) && !matam_has_word($t, array('مش كده','مش كدا'))) $r['intent'] = 'checkout';
    elseif (matam_has_word($t, $NO) && matam_words_count($t) <= 4) $r['intent'] = 'no';
    elseif (matam_has_word($t, $YES) && matam_words_count($t) <= 4) $r['intent'] = 'yes';
    elseif (matam_has_word($t, array('مرحبا','اهلا','السلام عليكم','صباح الخير','مساء الخير','هاي','هلو','hi','hello'))) $r['intent'] = 'greet';
    elseif (matam_has_word($t, array('مساعده','ساعدني','help','ازاي'))) $r['intent'] = 'help';
    if (preg_match('/(?:بدون|من غير|ما فيش|بلا)\s+(\p{L}+(?:\s\p{L}+)?)/u', $t, $m)) $r['without'] = $m[1];
    return $r;
}
