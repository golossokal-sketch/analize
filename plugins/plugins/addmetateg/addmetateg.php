<?php 
 /*
 Plugin Name: AddMetateg
 */

// Добавить страницу настроек в меню
function am_register_options_page() {
    add_options_page('Добавить метатеги', 'Добавить метатеги', 'manage_options', 'addmetateg', 'am_options_page');
}
add_action('admin_menu', 'am_register_options_page');

// Добавить ссылку на страницу настроек в списке плагинов
add_filter('plugin_action_links', 'am_plugin_action_links', 10, 2);
function am_plugin_action_links($actions, $plugin_file){
	if(false === strpos($plugin_file, basename(__FILE__)))
	    return $actions;
	$settings_link = '<a href="options-general.php?page='. basename(dirname(__FILE__)).'">Настройки</a>'; 
	array_unshift($actions, $settings_link); 
	return $actions; 
}

// Вывод формы
function am_options_page() {
  
if (isset($_POST['submit'])) {   
   if (function_exists('current_user_can') && !current_user_can('manage_options')) {
	die ('Hacker?');
   }

    if (function_exists ('check_admin_referer')) {
	check_admin_referer('addmetateg_form');
    }

    $am_text = $_POST['am_text'];
    $community_url = $_POST['community_url'];

    update_option('am_text', $am_text);
    echo '<p>Успешно сохранено!</p>';
}
    
?>

<div>
    <h2>Добавить метатеги</h2>
    <form method="post" name="addmetateg">
	 <? 
	    if (function_exists ('wp_nonce_field') ) {
		wp_nonce_field('addmetateg_form'); 
	    }
	    $cur_text = get_option('am_text');
	?>
	<p>Код будет отражен в записях с галочкой внутри тега head.</p>
	<table class="form-table">
	    <tbody>
		<tr valign="top">
		    <th><label for="am_text">Код:</label></th>
		    <td><textarea name="am_text" rows="10" cols="100"><?echo stripslashes_deep($cur_text);?></textarea></td>
		</tr>
	    </tbody>   
	</table>
	<?submit_button();?>
    </form>
</div>
<?}

// Добавление галочки к постам
add_action('admin_init', 'my_extra_fields', 1);

function my_extra_fields() {
add_meta_box('extra_fields', 'Добавить кастомный метатег?', 'extra_fields_box_func', 'post', 'side', 'high');
}

function extra_fields_box_func($post){
?>

<p>
Да:&nbsp; <?php $checkbox = get_post_meta($post->ID, 'addmetateg', 1);?>
<input type="hidden" name="extra[addmetateg]" value="" />
<label><input type="checkbox" name="extra[addmetateg]" value="Y" <?php checked($checkbox, 'Y');?> /></label>
</p>

<input type="hidden" name="extra_fields_nonce" value="<?php echo wp_create_nonce(__FILE__); ?>" />
<?
}
// Активация обновления полей при сохранении
add_action('save_post', 'my_extra_fields_update', 0);
// Сохранение данных при сохранении страницы
function my_extra_fields_update($post_id) {
    if ( !wp_verify_nonce($_POST['extra_fields_nonce'], __FILE__) ) return false; // проверка
    if ( defined('DOING_AUTOSAVE') && DOING_AUTOSAVE  ) return false; // проверка, если это автосохранение
    if ( !current_user_can('edit_post', $post_id) ) return false; // проверка на случай, если пользователь не имеет права редактировать запись
    if( !isset($_POST['extra']) ) return false;
    // Если все ок, то сохраняем или удаляем данные
    $_POST['extra'] = array_map('trim', $_POST['extra']);
    foreach( $_POST['extra'] as $key=>$value ){
    if( empty($value) )
    delete_post_meta($post_id, $key); // удаляем поле, если оно пустое
    update_post_meta($post_id, $key, $value); // обновляем информацию
    }
    return $post_id;
}

// Добавление тега в шапку
function include_am_script() {
    global $post;
    $am_meta = get_post_meta($post->ID, 'addmetateg', true);

    if (is_object($post) && $am_meta == 'Y') { 
        add_action('wp_head', 'am_wp_head'); 
	function am_wp_head(){?><?echo stripslashes_deep(get_option('am_text'));?><?}
    }
}
add_action( 'wp_enqueue_scripts', 'include_am_script' );

?>