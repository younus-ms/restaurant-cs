<?php
if (!defined('WP_UNINSTALL_PLUGIN')) exit;
global $wpdb;
foreach (array('messages','conversations','feedback','orders','addresses','customers','branches','menu','restaurants') as $t) $wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'matam_' . $t);
foreach (array('matam_settings','matam_flow','matam_first_run','matam_chat_page') as $o) delete_option($o);
foreach (get_users(array('role' => 'matam_restaurant')) as $u) wp_delete_user($u->ID);
remove_role('matam_restaurant');
