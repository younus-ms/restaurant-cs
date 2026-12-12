<?php if (!defined('ABSPATH')) exit; ?><!doctype html>
<html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<?php wp_head(); ?></head>
<body class="matam-body"><?php while (have_posts()) { the_post(); echo do_shortcode(get_the_content()); } wp_footer(); ?></body></html>
