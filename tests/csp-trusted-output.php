<?php
if (!function_exists('zen_csp_hash')) { require_once __DIR__ . '/../modules/zen-csp.php'; }
function check_csp($condition) { if (!$condition) { throw new RuntimeException('CSP self-check failed'); } }
$GLOBALS['zen_csp_active'] = true;
$GLOBALS['zen_csp_hashes'] = array();
$tag = wp_get_inline_script_tag('window.example = "</script>";', array('id'=>'test'));
$p = new WP_HTML_Tag_Processor($tag);$p->next_tag('SCRIPT');
check_csp(isset($GLOBALS['zen_csp_hashes'][zen_csp_hash($p->get_modifiable_text())]));
if (!class_exists('Antispam_Bee', false)) { class Antispam_Bee {} }
$bee='document.getElementById("comment").setAttribute( "id", "a'.str_repeat('b',31).'" );document.getElementById("g'.str_repeat('c',9).'").setAttribute( "id", "comment" );';
check_csp(zen_csp_legacy_trusted($bee));
check_csp(!zen_csp_legacy_trusted($bee.'alert(1);'));
check_csp(!zen_csp_legacy_trusted('window.attacker=true;'));
check_csp(zen_csp_hash("x\r\ny")===zen_csp_hash("x\ny"));
echo "CSP trusted output self-check complete\n";
