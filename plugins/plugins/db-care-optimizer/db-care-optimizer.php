<?php
/**
 * Plugin Name: DB Care Optimizer
 * Description: Огляд/оптимізація таблиць БД WordPress, індекси (з авто-ANALYZE), утиліти для wp_options + WP Media DB Cleaner. Без dry-run.
 * Version:     1.5.0
 * Author:      you
 */

if ( ! defined('ABSPATH') ) exit;

if ( ! class_exists('DBCare_Optimizer') ):

final class DBCare_Optimizer {

    const SLUG  = 'db-care-optimizer';
    const NONCE = 'dbco_nonce';
    const OPT   = 'dbco_settings';
    const CAP   = 'activate_plugins';
    
    const MEDIA_NONCE  = 'wpmdb_cleaner_nonce';
    const MEDIA_OPT    = 'wpmdb_cleaner_settings';
    const MEDIA_JOBOPT = 'wpmdb_job_';
    const MEDIA_LOCK   = 'wpmdb_lock_actions';

    public function __construct() {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_init', [$this, 'maybe_handle_overview_actions']);
        add_action('admin_init', [$this, 'maybe_disable_media_autoload']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), [$this,'row_link']);
        
        add_action('wp_ajax_wpmdb_start_scan', [$this,'ajax_start_scan']);
        add_action('wp_ajax_wpmdb_scan_step',  [$this,'ajax_scan_step']);
        add_action('wp_ajax_wpmdb_start_run',  [$this,'ajax_start_run']);
        add_action('wp_ajax_wpmdb_run_step',   [$this,'ajax_run_step']);
        
        add_action('wp_ajax_dbco_optimize_batch', [$this,'ajax_optimize_batch']);
    }

    private function cap() {
        return apply_filters('dbco_required_cap', self::CAP);
    }

    public function enqueue_assets($hook) {
        if ($hook !== 'tools_page_'.self::SLUG) return;
        
        $tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'overview';
        
        wp_enqueue_script('jquery');
        
        if ($tab === 'overview') {
            wp_add_inline_style('common','.dbco-progress{height:12px;background:#eef;border:1px solid #cde;border-radius:6px;overflow:hidden;margin:10px 0}.dbco-bar{height:12px;background:#2271b1;width:0%;transition:width 0.3s}');
            wp_add_inline_script('jquery','jQuery(function($){$("#dbco-optimize-all").on("click",function(e){e.preventDefault();if(!confirm("УВАГА: Процес може тривати кілька хвилин. Продовжити?")){return;}var $btn=$(this),$prog=$("#dbco-optimize-progress"),$bar=$prog.find(".dbco-bar"),$msg=$prog.find(".dbco-msg");$btn.prop("disabled",true);$prog.show();function step(offset){$.post(ajaxurl,{action:"dbco_optimize_batch",offset:offset,_ajax_nonce:"'.wp_create_nonce('dbco_optimize_batch').'"},function(r){if(!r.success){alert("Помилка: "+r.data);$btn.prop("disabled",false);return;}var d=r.data;$bar.css("width",d.pct+"%");$msg.text(d.msg);if(d.done){$msg.text(d.msg+" — Готово!");$btn.prop("disabled",false);}else{step(d.next_offset);}});}step(0);});});');
        }
        
        if ($tab !== 'media_cleaner') return;

        wp_add_inline_style('common','.wpmdb-box{background:#fff;border:1px solid #ddd;border-radius:8px;padding:16px;margin:14px 0}.wpmdb-kv{display:flex;gap:12px;flex-wrap:wrap}.wpmdb-kv>div{background:#f6f7f7;border:1px solid #e0e0e0;border-radius:6px;padding:8px 10px}.wpmdb-progress{height:12px;background:#eef;border:1px solid #cde;border-radius:6px;overflow:hidden}.wpmdb-bar{height:12px;background:#2271b1;width:0%}.wpmdb-dim{opacity:.6;pointer-events:none}');
        wp_add_inline_script('jquery','jQuery(function($){function ajax(action,data,ok,fail){data.action=action;data._ajax_nonce=WPMDB.nonce;$.post(ajaxurl,data).done(ok).fail(fail||function(x){alert("AJAX error");});}function prog($box,pct,msg){$box.find(".wpmdb-bar").css("width",pct+"%");$box.find(".wpmdb-msg").text(msg||"");}function setLock(lock){if(lock){$(".wpmdb-actions").addClass("wpmdb-dim");}else{$(".wpmdb-actions").removeClass("wpmdb-dim");}}$(document).on("click","#wpmdb-start-scan",function(e){e.preventDefault();var age=$("#wpmdb-age").val(),bs=$("#wpmdb-batch").val();ajax("wpmdb_start_scan",{age:age,batch:bs},function(r){if(!r.success){alert(r.data);return;}$("#wpmdb-scan-progress").show();stepScan(r.data.job);});});function stepScan(job){ajax("wpmdb_scan_step",{job:job},function(r){if(!r.success){alert(r.data);return;}var d=r.data;prog($("#wpmdb-scan-progress"),d.pct,d.msg);if(d.done){updateSummary(d.summary);setLock(false);}else{setTimeout(function(){stepScan(d.job);},400);}});}function updateSummary(s){$("#sumA").text(s.A.posts);$("#sumB_posts").text(s.B.posts);$("#sumB_sizes").text(s.B.sizes);$("#sumC_posts").text(s.C.posts);$("#sumC_sizes").text(s.C.sizes);$("#sumD").text(s.D.posts);$("#wpmdb-scan-progress .wpmdb-msg").text("Аналіз завершено");}$(document).on("click",".wpmdb-run",function(e){e.preventDefault();if($(this).hasClass("wpmdb-dim"))return;var g=$(this).data("g");var bs=$("#wpmdb-batch").val();ajax("wpmdb_start_run",{group:g,batch:bs},function(r){if(!r.success){alert(r.data);return;}$("#wpmdb-run-progress").show();stepRun(r.data.job);setLock(true);});});function stepRun(job){ajax("wpmdb_run_step",{job:job},function(r){if(!r.success){alert(r.data);return;}var d=r.data;prog($("#wpmdb-run-progress"),d.pct,d.msg);if(d.done){$("#wpmdb-run-progress .wpmdb-msg").append(" — Готово");setLock(false);}else{setTimeout(function(){stepRun(d.job);},400);}});}});');
        wp_add_inline_script('jquery','var WPMDB={nonce:"'.esc_js(wp_create_nonce(self::MEDIA_NONCE)).'"};','before');
    }

    public function menu() {
        add_management_page('DB Care Optimizer','DB Care Optimizer',$this->cap(),self::SLUG,[$this,'render']);
    }

    public function row_link($links) {
        $url = admin_url('tools.php?page='.self::SLUG);
        $links[] = '<a href="'.esc_url($url).'">Open</a>';
        return $links;
    }

    public function render() {
        if ( ! current_user_can( $this->cap() ) ) wp_die('Недостатньо прав.');

        $tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'overview';

        echo '<div class="wrap"><h1>DB Care Optimizer</h1>';
        echo '<h2 class="nav-tab-wrapper">';
        $tabs = ['overview'=>'Огляд БД','wp_options'=>'wp_options','indexes'=>'Indexes','media_cleaner'=>'Media Cleaner','about'=>'Про плагін'];
        foreach ($tabs as $t => $title) {
            $class = ($tab === $t) ? ' nav-tab nav-tab-active' : ' nav-tab';
            $href  = esc_url( add_query_arg(['page'=>self::SLUG,'tab'=>$t], admin_url('tools.php')) );
            echo '<a class="'.$class.'" href="'.$href.'">'.$title.'</a>';
        }
        echo '</h2>';

        $this->maybe_save_logging_settings();

        if ($tab === 'overview') {
            $this->render_overview();
        } elseif ($tab === 'wp_options') {
            $this->render_wp_options();
        } elseif ($tab === 'indexes') {
            $this->render_indexes();
        } elseif ($tab === 'media_cleaner') {
            $this->render_media_cleaner();
        } else {
            $this->render_about();
        }

        echo '</div>';
    }

    private function opts() {
        $o = get_option(self::OPT, ['log_dir'=>'','log_file'=>'']);
        if (empty($o['log_dir']))  $o['log_dir']  = '';
        if (empty($o['log_file'])) $o['log_file'] = '';
        return $o;
    }

    private function maybe_save_logging_settings() {
        if ( ! isset($_POST['dbco_save_log']) ) return;
        if ( ! wp_verify_nonce( $_POST['_wpnonce'] ?? '', self::NONCE ) ) return;
        $dir  = isset($_POST['dbco_log_dir'])  ? trim(wp_unslash($_POST['dbco_log_dir']))  : '';
        $file = isset($_POST['dbco_log_file']) ? trim(wp_unslash($_POST['dbco_log_file'])) : '';
        $o = $this->opts();
        $o['log_dir']  = $dir;
        $o['log_file'] = $file;
        update_option(self::OPT, $o, false);
        add_action('admin_notices', function(){
            echo '<div class="notice notice-success is-dismissible"><p>Налаштування логування збережено.</p></div>';
        });
    }

    private function log($msg) {
        $o = $this->opts();
        if ( empty($o['log_dir']) || empty($o['log_file']) ) return;
        $dir  = rtrim($o['log_dir'], '/');
        $file = $dir . '/' . $o['log_file'];
        if ( ! is_dir($dir) || ! is_writable($dir) ) return;
        $line = '['.date('Y-m-d H:i:s').'] '.$msg.PHP_EOL;
        @file_put_contents($file, $line, FILE_APPEND);
    }

    private function logging_status_html() {
        $o = $this->opts();
        $dir  = $o['log_dir'];
        $file = $o['log_file'];
        $full = ($dir && $file) ? trailingslashit($dir).$file : '';
        $status = 'логування вимкнене.';
        if ($dir && $file) {
            if ( is_dir($dir) && is_writable($dir) ) {
                $status = 'логування <span style="color:#46b450">можливе</span>.';
            } else {
                $status = 'теку не знайдено або немає прав на запис.';
            }
        }
        echo '<p><em>Статус: '.$status.'</em></p>';
        if ($full) echo '<p>Повний шлях: <code>'.esc_html($full).'</code></p>';
    }

    public function maybe_handle_overview_actions() {
        if ( ! is_admin() ) return;
        if ( ! isset($_GET['page']) || $_GET['page'] !== self::SLUG ) return;
        if ( ! isset($_GET['tab'])   || $_GET['tab']   !== 'overview' ) return;
        $this->handle_actions_overview();
    }

    private function handle_actions_overview() {
        if ( ! isset($_GET['dbco_action']) ) return;
        if ( ! wp_verify_nonce( $_GET['_wpnonce'] ?? '', self::NONCE ) ) return;
        global $wpdb;
        $act = sanitize_key( $_GET['dbco_action'] );
        $tbl = isset($_GET['table']) ? preg_replace('/[^a-zA-Z0-9_]/','', $_GET['table']) : '';
        $do_analyze = function($table) use ($wpdb){ $wpdb->query( "ANALYZE TABLE `{$table}`" ); $this->log("ANALYZE `{$table}`"); };
        $do_optimize = function($table) use ($wpdb){ $wpdb->query( "OPTIMIZE TABLE `{$table}`" ); $this->log("OPTIMIZE `{$table}`"); };

        if ($act === 'analyze_all' || $act === 'optimize_all') {
            $list = $wpdb->get_col( $wpdb->prepare("SELECT table_name FROM information_schema.tables WHERE table_schema=%s", DB_NAME));
            foreach ($list as $t) { ($act === 'analyze_all') ? $do_analyze($t) : $do_optimize($t); }
            $msg = ($act === 'analyze_all') ? 'ANALYZE для всіх виконано.' : 'OPTIMIZE для всіх виконано.';
            add_action('admin_notices', function() use ($msg){ echo '<div class="notice notice-success is-dismissible"><p>'.$msg.'</p></div>'; });
            return;
        }

        if ($act === 'analyze_table' && $tbl) {
            $do_analyze($tbl);
            add_action('admin_notices', function() use ($tbl){ echo '<div class="notice notice-success is-dismissible"><p>ANALYZE виконано для <code>'.esc_html($tbl).'</code>.</p></div>'; });
        } elseif ($act === 'optimize_table' && $tbl) {
            $do_optimize($tbl);
            add_action('admin_notices', function() use ($tbl){ echo '<div class="notice notice-success is-dismissible"><p>OPTIMIZE виконано для <code>'.esc_html($tbl).'</code>.</p></div>'; });
        }
    }

    private function render_overview() {
        global $wpdb;
        echo '<div class="notice inline"><p><strong>Пояснення:</strong> ANALYZE — перерахунок статистики індексів (краще планування запитів). OPTIMIZE — дефрагментація / зменшення таблиці (звільнення <code>data_free</code>).</p></div>';
        echo '<h2>Налаштування логування</h2>';
        $o = $this->opts();
        echo '<form method="post" style="margin-bottom:18px;">';
        wp_nonce_field( self::NONCE );
        echo '<table class="form-table"><tbody>';
        echo '<tr><th scope="row">Тека для логів</th><td><input type="text" class="regular-text" name="dbco_log_dir" value="'.esc_attr($o['log_dir']).'" placeholder="/var/www/ВАШ_КОРІНЬ/logs/">';
        if ($o['log_dir']) {
            if (is_dir($o['log_dir']) && is_writable($o['log_dir'])) {
                echo ' <span style="color:#46b450">існує · запис дозволено</span>';
            } else {
                echo ' <span style="color:#d63638">не існує · запис заборонено</span>';
            }
        }
        echo '</td></tr>';
        echo '<tr><th scope="row">Назва файлу</th><td><input type="text" class="regular-text" name="dbco_log_file" value="'.esc_attr($o['log_file']).'" placeholder="db-care.log"></td></tr>';
        echo '</tbody></table>';
        echo '<p><button type="submit" class="button button-primary" name="dbco_save_log" value="1">Зберегти</button></p>';
        echo '</form>';
        $this->logging_status_html();

        $an_url = wp_nonce_url( add_query_arg( ['dbco_action'=>'analyze_all'] ), self::NONCE );
        $op_url = wp_nonce_url( add_query_arg( ['dbco_action'=>'optimize_all'] ), self::NONCE );
        echo '<p><a href="'.esc_url($an_url).'" class="button button-primary">ANALYZE всі</a> <a href="'.esc_url($op_url).'" class="button">OPTIMIZE всі</a></p>';

        $sort = $_GET['sort'] ?? 'name';
        $order= strtolower($_GET['order'] ?? 'asc');
        $order= ($order==='desc') ? 'desc' : 'asc';

        $rows = $wpdb->get_results( $wpdb->prepare("SELECT table_name AS name, engine AS engine, table_rows AS rows_cnt, (data_length+index_length) AS size_b, data_free AS free_b FROM information_schema.tables WHERE table_schema = %s", DB_NAME), ARRAY_A );
        if (!$rows) $rows = [];

        foreach ($rows as &$r){ $r['size_mb'] = round(((float)$r['size_b'])/1024/1024, 2); $r['free_mb'] = round(((float)$r['free_b'])/1024/1024, 2); } unset($r);

        usort($rows, function($a,$b) use($sort,$order){
            if ($sort==='rows') { $cmp = ((int)$a['rows_cnt'] <=> (int)$b['rows_cnt']); }
            elseif ($sort==='size') { $cmp = ((int)$a['size_b'] <=> (int)$b['size_b']); }
            else { $cmp = strnatcasecmp($a['name'], $b['name']); }
            return ($order==='asc') ? $cmp : -$cmp;
        });

        $sum_rows = 0; $sum_size_b = 0; $sum_free_b = 0;
        foreach ($rows as $r){ $sum_rows += (int)$r['rows_cnt']; $sum_size_b+= (int)$r['size_b']; $sum_free_b+= (int)$r['free_b']; }
        $sum_size_mb = round($sum_size_b/1024/1024, 2);
        $sum_free_mb = round($sum_free_b/1024/1024, 2);

        $sort_link = function($label,$key) use($sort,$order){
            $next = ($sort===$key && $order==='asc') ? 'desc' : 'asc';
            $url  = add_query_arg(['tab'=>'overview','sort'=>$key,'order'=>$next]);
            echo '<a href="'.esc_url($url).'">'.esc_html($label).'</a>';
        };

        echo '<table class="widefat striped"><thead><tr><th>Таблиця</th><th>Engine</th><th style="width:110px">'; $sort_link('Рядків','rows'); echo '</th><th style="width:110px">'; $sort_link('Розмір','size'); echo '</th><th style="width:110px">Вільно</th><th style="width:210px">Дії</th></tr></thead><tbody>';

        foreach ($rows as $t) {
            $tname = esc_html($t['name']);
            $an_t  = wp_nonce_url( add_query_arg( ['dbco_action'=>'analyze_table','table'=>$t['name']] ), self::NONCE );
            $op_t  = wp_nonce_url( add_query_arg( ['dbco_action'=>'optimize_table','table'=>$t['name']] ), self::NONCE );
            echo '<tr><td><code>'.$tname.'</code></td><td>'.esc_html($t['engine']).'</td><td>'.number_format_i18n( (int)$t['rows_cnt'] ).'</td><td>'.number_format_i18n( (float)$t['size_mb'], 2 ).' МБ</td><td>'.number_format_i18n( (float)$t['free_mb'], 2 ).' МБ</td><td><a class="button" href="'.esc_url($an_t).'">Analyze</a> <a class="button" href="'.esc_url($op_t).'">Optimize</a></td></tr>';
        }

        echo '</tbody><tfoot><tr><th colspan="2" style="text-align:right">Підсумок:</th><th>'.number_format_i18n($sum_rows).'</th><th>'.number_format_i18n($sum_size_mb, 2).' МБ</th><th>'.number_format_i18n($sum_free_mb, 2).' МБ</th><th></th></tr></tfoot></table>';
    }

    private function render_wp_options() {
        global $wpdb;

        if ( isset($_POST['dbco_clear_trans']) && wp_verify_nonce($_POST['_wpnonce'] ?? '', self::NONCE) ) {
            $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_%' AND option_value < UNIX_TIMESTAMP()" );
            $wpdb->query( "DELETE o FROM {$wpdb->options} o LEFT JOIN {$wpdb->options} t ON o.option_name = REPLACE(t.option_name,'_transient_timeout_','_transient_') WHERE t.option_id IS NULL AND o.option_name LIKE '_transient_%'" );
            $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_site_transient_timeout_%' AND option_value < UNIX_TIMESTAMP()" );
            $wpdb->query( "DELETE o FROM {$wpdb->options} o LEFT JOIN {$wpdb->options} t ON o.option_name = REPLACE(t.option_name,'_site_transient_timeout_','_site_transient_') WHERE t.option_id IS NULL AND o.option_name LIKE '_site_transient_%'" );
            add_action('admin_notices', function(){ echo '<div class="notice notice-success is-dismissible"><p>Прострочені transients очищено.</p></div>'; });
        }

        if ( isset($_POST['dbco_set_noautoload']) && wp_verify_nonce($_POST['_wpnonce'] ?? '', self::NONCE) ) {
            $list = isset($_POST['dbco_noautoload_list']) ? wp_unslash($_POST['dbco_noautoload_list']) : '';
            $names = array_filter( array_map('trim', preg_split('~[\r\n]+~', $list) ) );
            if ($names) {
                $in = implode("','", array_map('esc_sql', $names));
                $wpdb->query("UPDATE {$wpdb->options} SET autoload='no' WHERE option_name IN ('{$in}')");
                add_action('admin_notices', function() use ($names){ echo '<div class="notice notice-success is-dismissible"><p>Параметри ('.count($names).') переведено в <code>autoload=no</code>.</p></div>'; });
            }
        }

        echo '<div class="notice inline"><p>Тут можна: аналізувати <code>autoload</code>, бачити великі опції, чистити прострочені transients, і переводити обрані <code>option_name</code> у <code>autoload=no</code>. Після значних змін бажано запустити <strong>ANALYZE</strong> для <code>wp_options</code> у вкладці «Огляд БД».</p></div>';
        echo '<p><form method="post" style="display:inline-block;margin-right:8px;">';
        wp_nonce_field( self::NONCE );
        echo '<button type="submit" class="button" name="dbco_clear_trans" value="1">Очистити прострочені transients</button></form></p>';
        echo '<h3>Перевести у autoload=NO</h3><form method="post">';
        wp_nonce_field( self::NONCE );
        echo '<p>Вкажіть <code>option_name</code> по одному в рядок. Не чіпайте критичні: <code>siteurl</code>, <code>home</code>, <code>active_plugins</code>, <code>cron</code>, <code>rewrite_rules</code> тощо.</p>';
        echo '<textarea name="dbco_noautoload_list" rows="6" class="large-text code" placeholder="yoast_indexables&#10;wf_logins&#10;..."></textarea>';
        echo '<p><button type="submit" class="button button-primary" name="dbco_set_noautoload" value="1">Застосувати (autoload=NO)</button></p></form>';

        $rows = $wpdb->get_results("SELECT CASE WHEN option_name LIKE 'rewrite_rules' THEN 'rewrite_rules' WHEN option_name LIKE 'wp_%' THEN 'wp_%' WHEN option_name LIKE 'yoast_%' THEN 'yoast_%' WHEN option_name LIKE 'litespeed_%' THEN 'litespeed_%' WHEN option_name LIKE 'wfls_%' OR option_name LIKE 'wf_%' THEN 'wordfence_%' ELSE LEFT(option_name, LOCATE('_', option_name)) END AS prefix, ROUND(SUM(OCTET_LENGTH(option_value))/1024/1024,2) AS mb FROM {$wpdb->options} WHERE autoload='yes' GROUP BY prefix ORDER BY mb DESC LIMIT 200");
        $total = $wpdb->get_var("SELECT ROUND(SUM(OCTET_LENGTH(option_value))/1024/1024,2) FROM {$wpdb->options} WHERE autoload='yes'");

        echo '<h3>Результати сканування</h3><p>Autoload: <strong>'.number_format_i18n((float)$total,2).' MB</strong> (реком. 1—2 MB)</p>';
        echo '<table class="widefat striped"><thead><tr><th>Префікс</th><th style="width:140px">MB</th></tr></thead><tbody>';
        foreach ($rows as $r) { echo '<tr><td><code>'.esc_html($r->prefix ?: '(інше)').'</code></td><td>'.number_format_i18n((float)$r->mb,2).'</td></tr>'; }
        echo '</tbody></table>';
    }

    private function render_indexes() {
        global $wpdb;

        if ( isset($_POST['dbco_apply_index'], $_POST['dbco_table']) && wp_verify_nonce($_POST['_wpnonce'] ?? '', self::NONCE) ) {
            $table = preg_replace('/[^a-zA-Z0-9_]/','', $_POST['dbco_table']);
            $sqls  = isset($_POST['dbco_sql']) && is_array($_POST['dbco_sql']) ? array_map('wp_kses_post', $_POST['dbco_sql']) : [];
            $executed = [];
            foreach ($sqls as $raw) {
                $raw = trim($raw);
                if ($raw) { $wpdb->query( $raw ); $executed[] = $raw; $this->log("INDEX APPLIED on {$table}: {$raw}"); }
            }
            $wpdb->query( "ANALYZE TABLE `{$table}`" );
            $this->log("ANALYZE `{$table}` (after index changes)");
            add_action('admin_notices', function() use ($table, $executed){
                echo '<div class="notice notice-success is-dismissible"><p>Зміни індексів застосовано для <code>'.esc_html($table).'</code>. Запущено ANALYZE. ';
                echo $executed ? 'Виконано: <code>'.esc_html( implode('; ', $executed) ).'</code>' : 'Нема чого застосовувати.';
                echo '</p></div>';
            });
        }

        echo '<div class="notice inline"><p>Після додавання/зміни індексів плагін <strong>автоматично</strong> виконує <code>ANALYZE TABLE</code> для перерахунку статистики.</p></div>';

        $prefix = $wpdb->prefix;
        $rules = [
            "{$prefix}postmeta" => ["CREATE INDEX post_id ON `{$prefix}postmeta` (post_id)","CREATE INDEX postid_metakey ON `{$prefix}postmeta` (post_id, meta_key(191))"],
            "{$prefix}term_relationships" => ["CREATE INDEX object_tax ON `{$prefix}term_relationships` (object_id, term_taxonomy_id)"],
            "{$prefix}term_taxonomy" => ["CREATE INDEX taxid ON `{$prefix}term_taxonomy` (taxonomy, term_id)"],
            "{$prefix}options" => ["CREATE INDEX option_name ON `{$prefix}options` (option_name)","CREATE INDEX autoload ON `{$prefix}options` (autoload)"],
        ];

        foreach ($rules as $table => $need_sqls) {
            $existing = $wpdb->get_results( "SHOW INDEX FROM `{$table}`" );
            $have = [];
            foreach ($existing as $ex) $have[ $ex->Key_name ][] = $ex;

            $missing = [];
            foreach ($need_sqls as $createSql) {
                if (preg_match('~CREATE\s+INDEX\s+`?([a-z0-9_]+)`?\s+ON~i', $createSql, $m)) {
                    $k = $m[1];
                    if (empty($have[$k])) $missing[] = $createSql;
                }
            }

            echo '<div class="postbox"><h2 class="hndle"><span>Таблиця: <code>'.esc_html($table).'</code></span></h2><div class="inside">';

            if ($missing) {
                echo '<p><span class="dashicons dashicons-warning" style="color:#d63638"></span> Потрібні індекси відсутні. Будуть застосовані:</p>';
                echo '<form method="post">';
                wp_nonce_field( self::NONCE );
                echo '<input type="hidden" name="dbco_table" value="'.esc_attr($table).'">';
                foreach ($missing as $sql) {
                    echo '<p><code>'.esc_html($sql).'</code></p>';
                    echo '<input type="hidden" name="dbco_sql[]" value="'.esc_attr($sql).'">';
                }
                echo '<p><button class="button button-primary" name="dbco_apply_index" value="1">Застосувати (+ ANALYZE)</button></p></form>';
            } else {
                echo '<p><span class="dashicons dashicons-yes-alt" style="color:#46b450"></span> Все гаразд: потрібні ключі присутні, нічого додавати.</p>';
            }

            if ($existing) {
                echo '<details><summary>Поточні ключі</summary><pre style="white-space:pre-wrap;">';
                $byName = [];
                foreach ($existing as $ix) $byName[$ix->Key_name][] = $ix->Column_name.( $ix->Sub_part ? "({$ix->Sub_part})" : "" );
                foreach ($byName as $k => $cols) echo esc_html($k.': '.implode(', ', $cols))."\n";
                echo '</pre></details>';
            }
            echo '</div></div>';
        }
    }

    private function render_media_cleaner() {
        if (!current_user_can($this->cap())) return;
        $settings = $this->get_media_settings();
        $locked = (bool) get_transient(self::MEDIA_LOCK);
        ?>
        <div class="wpmdb-box">
            <h2>Аналіз медіатеки</h2>
            <p>Підхід <b>summary-first</b>: спочатку рахуємо <em>скільки</em> буде змінено, потім виконуємо пакетами з прогресом. Пост-контент не чіпається. <br><b>Страхівка D:</b> вкладення, які є <code>featured image</code> у будь-якому пості, <u>не видаляються</u>, навіть якщо unattached.</p>
            <div class="wpmdb-kv">
                <div><label>Поріг «старих» безприв'язних (днів): <input id="wpmdb-age" type="number" min="0" value="<?php echo esc_attr($settings['age_threshold']); ?>" style="width:90px"></label></div>
                <div><label>Розмір пакета: <input id="wpmdb-batch" type="number" min="100" value="<?php echo esc_attr($settings['batch_size']); ?>" style="width:90px"></label></div>
                <div><a href="#" id="wpmdb-start-scan" class="button button-primary">Запустити аналіз</a></div>
            </div>
            <div id="wpmdb-scan-progress" style="display:none;margin-top:10px">
                <div class="wpmdb-progress"><div class="wpmdb-bar"></div></div>
                <p class="wpmdb-msg" style="margin:.5em 0 0"></p>
            </div>
            <div style="margin-top:10px">
                <ul style="list-style:disc;padding-left:18px">
                    <li>A) Missing original — <b id="sumA">0</b> вкладень</li>
                    <li>B) Dead sizes — <b id="sumB_posts">0</b> вкладень / <b id="sumB_sizes">0</b> записів у metadata</li>
                    <li>C) Unused sizes — <b id="sumC_posts">0</b> вкладень / <b id="sumC_sizes">0</b> записів у metadata</li>
                    <li>D) Unattached ≥ N днів (із врахуванням «featured»-страхівки) — <b id="sumD">0</b> вкладень</li>
                </ul>
            </div>
        </div>
        <div class="wpmdb-box wpmdb-actions <?php echo $locked?'wpmdb-dim':''; ?>">
            <h2>Виконати очищення</h2>
            <p>Очищення виконується пакетами (batch) із прогресом. <br><b>Примітка:</b> дія D пропускає вкладення, які є featured image.</p>
            <p>
                <a href="#" class="button button-secondary wpmdb-run" data-g="A">Виконати A) Видалити вкладення (missing original)</a>
                <a href="#" class="button button-secondary wpmdb-run" data-g="B">Виконати B) Очистити dead sizes</a>
                <a href="#" class="button button-secondary wpmdb-run" data-g="C">Виконати C) Видалити unused sizes</a>
                <a href="#" class="button wpmdb-run" data-g="D">Виконати D) Видалити unattached ≥ N днів</a>
            </p>
            <div id="wpmdb-run-progress" style="display:none;margin-top:10px">
                <div class="wpmdb-progress"><div class="wpmdb-bar"></div></div>
                <p class="wpmdb-msg" style="margin:.5em 0 0"></p>
            </div>
        </div>
        <?php
    }

    private function get_media_settings(){
        $opt = get_option(self::MEDIA_OPT, []);
        $def = ['age_threshold'=>180,'batch_size'=>400,'disabled_sizes'=>[]];
        $opt['age_threshold'] = isset($opt['age_threshold']) ? max(0,intval($opt['age_threshold'])) : $def['age_threshold'];
        $opt['batch_size'] = isset($opt['batch_size']) ? max(100,intval($opt['batch_size'])) : $def['batch_size'];
        $opt['disabled_sizes']= isset($opt['disabled_sizes']) && is_array($opt['disabled_sizes']) ? array_values(array_filter(array_map('sanitize_text_field',$opt['disabled_sizes']))) : [];
        return wp_parse_args($opt,$def);
    }

    public function maybe_disable_media_autoload(){
        global $wpdb; $like = self::MEDIA_JOBOPT.'%';
        $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET autoload='no' WHERE option_name LIKE %s", $like));
    }

    private function new_job($type, $args=[]){
        $job = ['id'=>wp_generate_uuid4(),'type'=>$type,'group'=>$args['group']??'','age'=>isset($args['age'])?max(0,intval($args['age'])):0,'batch'=>isset($args['batch'])?max(100,intval($args['batch'])):400,'page'=>1,'done'=>0,'total'=>0,'summary'=>['A'=>['posts'=>0],'B'=>['posts'=>0,'sizes'=>0],'C'=>['posts'=>0,'sizes'=>0],'D'=>['posts'=>0]]];
        add_option(self::MEDIA_JOBOPT.$job['id'], $job, '', 'no');
        return $job;
    }
    private function get_job($id){ return get_option(self::MEDIA_JOBOPT.$id, null); }
    private function save_job($job){ update_option(self::MEDIA_JOBOPT.$job['id'], $job, false); }
    private function del_job($id){ delete_option(self::MEDIA_JOBOPT.$id); }

    private function is_featured_attachment(int $att_id): bool {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key='_thumbnail_id' AND meta_value=%d LIMIT 1", $att_id));
    }

    public function ajax_start_scan(){
        $this->check_media_cap_nonce();
        $age=intval($_POST['age']??180);
        $batch=intval($_POST['batch']??400);
        $job=$this->new_job('scan',['age'=>$age,'batch'=>$batch]);
        wp_send_json_success(['job'=>$job['id']]);
    }

    public function ajax_scan_step(){
        $this->check_media_cap_nonce();
        $id=sanitize_text_field($_POST['job']??'');
        $job=$this->get_job($id);
        if(!$job) wp_send_json_error('job not found');
        list($pct,$msg,$done) = $this->scan_batch($job);
        $this->save_job($job);
        $out = ['job'=>$job['id'],'pct'=>$pct,'msg'=>$msg,'done'=>$done,'summary'=>$job['summary']];
        if($done) $this->del_job($job['id']);
        wp_send_json_success($done? array_merge($out,['done'=>true]) : $out);
    }

    private function scan_batch(&$job){
        $pp = $job['batch'];
        $q = new WP_Query(['post_type'=>'attachment','post_status'=>'inherit','fields'=>'ids','posts_per_page'=>$pp,'paged'=>$job['page'],'orderby'=>'ID','order'=>'ASC']);
        if($job['total']==0) $job['total'] = intval($q->found_posts);
        $reg = function_exists('wp_get_registered_image_subsizes') ? wp_get_registered_image_subsizes() : [];
        $reg_keys = $reg ? array_keys($reg) : $this->fallback_sizes();
        $age_ts = $job['age']>0 ? strtotime('-'.$job['age'].' days') : 0;

        $processed = 0;
        foreach($q->posts as $id){
            $processed++;
            $file = get_attached_file($id,true);
            if(!$file || !file_exists($file)){
                $job['summary']['A']['posts']++;
            } else {
                $meta = wp_get_attachment_metadata($id);
                if($meta && !empty($meta['sizes'])){
                    $base = dirname($file);
                    $hadB=false; $hadC=false;
                    foreach((array)$meta['sizes'] as $name=>$info){
                        $fname = $info['file'] ?? '';
                        $path  = $fname && strpos($fname,'/')===0 ? $fname : ($base? $base.'/'.$fname : '');
                        if(!$fname || !file_exists($path)){ $job['summary']['B']['sizes']++; $hadB=true; }
                        if(!in_array($name,$reg_keys,true)){ $job['summary']['C']['sizes']++; $hadC=true; }
                    }
                    if($hadB) $job['summary']['B']['posts']++;
                    if($hadC) $job['summary']['C']['posts']++;
                }
            }
            if($job['age']>0){
                $p = get_post($id);
                if($p && intval($p->post_parent)===0){
                    if(!$this->is_featured_attachment($id)){
                        if(!$age_ts || strtotime($p->post_date) < $age_ts){ $job['summary']['D']['posts']++; }
                    }
                }
            }
        }

        $job['page']++;
        $job['done'] += $processed;
        $done = ($processed==0);
        $pct = $job['total']? min(100, round($job['done']*100/$job['total'])) : 0;
        $msg = $done? 'Готово' : sprintf('Опрацьовано %d/%d', $job['done'], $job['total']);
        return [$pct,$msg,$done];
    }

    public function ajax_start_run(){
        $this->check_media_cap_nonce();
        $g=sanitize_text_field($_POST['group']??'');
        if(!in_array($g,['A','B','C','D'],true)) wp_send_json_error('bad group');
        $batch=intval($_POST['batch']??400);
        $settings = $this->get_media_settings();
        $job=$this->new_job('run',['group'=>$g,'batch'=>$batch,'age'=>$settings['age_threshold']]);
        set_transient(self::MEDIA_LOCK,1,HOUR_IN_SECONDS);
        wp_send_json_success(['job'=>$job['id']]);
    }

    public function ajax_run_step(){
        $this->check_media_cap_nonce();
        $id=sanitize_text_field($_POST['job']??'');
        $job=$this->get_job($id);
        if(!$job) wp_send_json_error('job not found');
        list($pct,$msg,$done) = $this->run_batch($job);
        $this->save_job($job);
        $out=['job'=>$job['id'],'pct'=>$pct,'msg'=>$msg,'done'=>$done];
        if($done) {
            $this->del_job($job['id']);
            delete_transient(self::MEDIA_LOCK);
        }
        wp_send_json_success($done? array_merge($out,['done'=>true]) : $out);
    }

    private function run_batch(&$job){
        $pp=$job['batch']; $g=$job['group']; $done_now=0; $t0=microtime(true);
        $q = new WP_Query(['post_type'=>'attachment','post_status'=>'inherit','fields'=>'ids','posts_per_page'=>$pp,'paged'=>$job['page'],'orderby'=>'ID','order'=>'ASC']);
        if($job['total']==0) $job['total'] = intval($q->found_posts);
        $reg = function_exists('wp_get_registered_image_subsizes') ? wp_get_registered_image_subsizes() : [];
        $reg_keys = $reg ? array_keys($reg) : $this->fallback_sizes();
        foreach($q->posts as $id){
            $did=false;
            switch($g){
                case 'A':
                    $file=get_attached_file($id,true);
                    if(!$file || !file_exists($file)) { wp_delete_attachment($id,true); $did=true; }
                    break;
                case 'B':
                    $meta=wp_get_attachment_metadata($id); if($meta && !empty($meta['sizes'])){ $base=dirname(get_attached_file($id)); $changed=false; foreach((array)$meta['sizes'] as $name=>$info){ $f=$info['file']??''; $p=$f && strpos($f,'/')===0 ? $f : ($base? $base.'/'.$f : ''); if(!$f || !file_exists($p)){ unset($meta['sizes'][$name]); $changed=true; } } if($changed){ wp_update_attachment_metadata($id,$meta); $did=true; } }
                    break;
                case 'C':
                    $meta=wp_get_attachment_metadata($id); if($meta && !empty($meta['sizes'])){ $base=dirname(get_attached_file($id)); $changed=false; foreach((array)$meta['sizes'] as $name=>$info){ if(!in_array($name,$reg_keys,true)){ $f=$info['file']??''; $p=$f && strpos($f,'/')===0 ? $f : ($base? $base.'/'.$f : ''); if($p && file_exists($p)) @unlink($p); unset($meta['sizes'][$name]); $changed=true; } } if($changed){ wp_update_attachment_metadata($id,$meta); $did=true; } }
                    break;
                case 'D':
                    $p=get_post($id); if($p && intval($p->post_parent)===0){ if(!$this->is_featured_attachment($id)){ if($job['age']>0 && strtotime($p->post_date) < strtotime('-'.$job['age'].' days')){ wp_delete_attachment($id,true); $did=true; }}}
                    break;
            }
            if($did) $done_now++;
            if((microtime(true)-$t0)>6.0) break;
        }
        $job['page']++;
        $job['done'] += count($q->posts);
        $pct = $job['total']? min(100, round($job['done']*100/$job['total'])) : 0;
        $msg = sprintf('Пакет виконано: %d змін · Прогрес %d%%', $done_now, $pct);
        $done = (empty($q->posts));
        return [$pct,$msg,$done];
    }

    private function check_media_cap_nonce(){
        if(!current_user_can($this->cap())) wp_send_json_error('forbidden');
        check_ajax_referer(self::MEDIA_NONCE);
    }

    private function fallback_sizes(){
        return ['thumbnail','medium','large','medium_large','1536x1536','2048x2048'];
    }

    private function render_about() {
        echo '<p>Етап 1 завершено: огляд таблиць, ANALYZE/OPTIMIZE, індекси (із авто-ANALYZE), базові утиліти для <code>wp_options</code>, та інтегрований <strong>Media Cleaner</strong> для очищення медіатеки. Далі можна додавати нові сценарії оптимізації.</p>';
        echo '<p>Якщо потрібні додаткові ключі/логіка — напиши, розширимо.</p>';
    }
}

new DBCare_Optimizer();

endif;