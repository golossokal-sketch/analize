<?php
/**
 * Plugin Name: Telegram Auto Publish Advanced
 * Description: Автоматично публікує нові пости у Telegram канал із розширеними налаштуваннями.
 * Version: 1.0
 * Author: Ваше Ім'я
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

add_action('admin_menu', 'telegram_advanced_settings_page');
function telegram_advanced_settings_page() {
    add_options_page(
        'Telegram Налаштування',
        'Telegram Налаштування',
        'manage_options',
        'telegram-advanced-settings',
        'telegram_advanced_settings_page_html'
    );
}

// Додавання посилання на налаштування
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'telegram_auto_publish_add_settings_link');
function telegram_auto_publish_add_settings_link($links) {
    $settings_link = '<a href="options-general.php?page=telegram-advanced-settings">' . __('Settings') . '</a>';
    array_unshift($links, $settings_link);
    return $links;
}

function telegram_advanced_settings_page_html() {
    if (!current_user_can('manage_options')) return;
    if (isset($_POST['submit'])) {
        check_admin_referer('telegram_advanced_settings_action', 'telegram_advanced_settings_nonce');

        update_option('telegram_bot_token', sanitize_text_field($_POST['telegram_bot_token']));
        update_option('telegram_channel_id', sanitize_text_field($_POST['telegram_channel_id']));
        update_option('telegram_permalink_replacements', sanitize_text_field($_POST['telegram_permalink_replacements']));
        update_option('telegram_content_replacements', sanitize_text_field($_POST['telegram_content_replacements']));
        update_option('telegram_max_length', intval($_POST['telegram_max_length']));
        update_option('telegram_text_limit_marker', sanitize_text_field($_POST['telegram_text_limit_marker']));

        echo '<div id="setting-error-settings_updated" class="updated settings-error notice is-dismissible"><p><strong>Налаштування збережено.</strong></p></div>';
    }

    $bot_token = esc_attr(get_option('telegram_bot_token', ''));
    $channel_id = esc_attr(get_option('telegram_channel_id', ''));
    $permalink_replacements = esc_attr(get_option('telegram_permalink_replacements', ''));
    $content_replacements = esc_attr(get_option('telegram_content_replacements', ''));
    $max_length = esc_attr(get_option('telegram_max_length', 500));
    $text_limit_marker = esc_attr(get_option('telegram_text_limit_marker', ''));
    ?>
    <div class="wrap">
        <h1>Telegram Налаштування</h1>
        <form method="post" action="">
            <?php
            wp_nonce_field('telegram_advanced_settings_action', 'telegram_advanced_settings_nonce');
            ?>
            <table class="form-table">
                <tr valign="top">
                    <th scope="row">Telegram Bot Token:</th>
                    <td><input type="text" name="telegram_bot_token" value="<?php echo $bot_token; ?>" class="regular-text" /></td>
                </tr>
                <tr valign="top">
                    <th scope="row">Telegram Channel ID:</th>
                    <td><input type="text" name="telegram_channel_id" value="<?php echo $channel_id; ?>" class="regular-text" /></td>
                </tr>
                <tr valign="top">
                    <th scope="row">Заміни в URL:</th>
                    <td><input type="text" name="telegram_permalink_replacements" value="<?php echo $permalink_replacements; ?>" class="regular-text" /></td>
                </tr>
                <tr valign="top">
                    <th scope="row">Заміни в контенті:</th>
                    <td><input type="text" name="telegram_content_replacements" value="<?php echo $content_replacements; ?>" class="regular-text" /></td>
                </tr>
                <tr valign="top">
                    <th scope="row">Максимальна кількість символів:</th>
                    <td><input type="number" name="telegram_max_length" value="<?php echo $max_length; ?>" class="small-text" /></td>
                </tr>
                <tr valign="top">
                    <th scope="row">Маркер обмеження тексту:</th>
                    <td><input type="text" name="telegram_text_limit_marker" value="<?php echo $text_limit_marker; ?>" class="regular-text" /></td>
                </tr>
            </table>
            <?php submit_button('Зберегти зміни'); ?>
        </form>
    </div>
    <?php
}

add_action('add_meta_boxes', 'telegram_publish_meta_box_add');
function telegram_publish_meta_box_add() {
    add_meta_box('telegram-publish', 'Telegram Publish', 'telegram_publish_meta_box_cb', ['post', 'page'], 'side', 'high');
}

function telegram_publish_meta_box_cb($post) {
    $value = get_post_meta($post->ID, '_telegram_publish', true);
    wp_nonce_field('telegram_publish_meta_box', 'telegram_publish_meta_box_nonce');
    echo '<label for="telegram_publish_field">';
    echo '<input type="checkbox" name="telegram_publish_field" id="telegram_publish_field"' . checked($value, 'yes', false) . '/>';
    echo ' Відправити у Telegram</label> ';
}

//add_action('save_post', 'telegram_publish_meta_box_save'); // Змінено з publish_post на save_post
//function telegram_publish_meta_box_save($post_id) {
//    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
//    if (!current_user_can('edit_post', $post_id)) return;
//    $should_publish = isset($_POST['telegram_publish_field']) ? 'yes' : 'no';
//    update_post_meta($post_id, '_telegram_publish', $should_publish);

//}

add_action('publish_post', 'telegram_publish_meta_box_save2'); // Змінено з publish_post на save_post
function telegram_publish_meta_box_save2($post_id) {
    $should_publish = get_post_meta($post_id, '_telegram_publish', true);
    if ($should_publish !== 'yes') return; // Відправка тільки якщо метабокс вибрано
    send_to_telegram($post_id);
}

add_action('save_post', 'telegram_publish_meta_box_save');
function telegram_publish_meta_box_save($post_id) {
    if (!isset($_POST['telegram_publish_meta_box_nonce']) ||
        !wp_verify_nonce($_POST['telegram_publish_meta_box_nonce'], 'telegram_publish_meta_box') ||
        (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) ||
        !current_user_can('edit_post', $post_id)) {
        return;
    }

    $is_publish = isset($_POST['telegram_publish_field']) ? 'yes' : 'no';
    update_post_meta($post_id, '_telegram_publish', $is_publish);

    if ($is_publish === 'yes' && get_post_status($post_id) === 'publish') {
        // Відправлення у Telegram
        send_to_telegram($post_id);
    }
}


function send_to_telegram($post_id) {
    $is_already_sent = get_post_meta($post_id, '_telegram_already_sent', true);
    if ('yes' === $is_already_sent) {
        // Пост уже був відправлений, не відправляємо знову
        return;
    }
    
    $post = get_post($post_id);
    if (!$post) return;
    $title = strip_tags(get_the_title($post_id));
    $permalink = get_permalink($post_id);

    $permalink_replacements = explode(',', get_option('telegram_permalink_replacements', ''));
    foreach ($permalink_replacements as $replacement) {
        $permalink = str_replace(trim($replacement), '', $permalink);
    }

    $content = apply_filters('the_content', $post->post_content);
    $content = wp_strip_all_tags($content, true);
    $content_replacements = explode(',', get_option('telegram_content_replacements', ''));
    foreach ($content_replacements as $replacement) {
        $content = str_replace(trim($replacement), '', $content);
    }

    $text_limit_marker = get_option('telegram_text_limit_marker', '');
        if (!empty($text_limit_marker) && ($pos = strpos($content, $text_limit_marker)) !== false) {
            $content = substr($content, 0, $pos);
        }

    $max_length = (int)get_option('telegram_max_length',);
    if (mb_strlen($title) + mb_strlen($permalink) + 10 < $max_length) {
        $content = mb_substr($content, 0, $max_length - mb_strlen($title) - mb_strlen($permalink) - 10 - 3) . '...';
    }

    $message = "<b>{$title}</b>\n<i>{$content}</i>\n{$permalink}";

    $telegramToken = get_option('telegram_bot_token');
    $chatID = get_option('telegram_channel_id');
    if (!$telegramToken || !$chatID) {
        return;
    }

    $url = "https://api.telegram.org/bot{$telegramToken}/sendMessage?chat_id={$chatID}&text=" . urlencode($message) . "&parse_mode=HTML";
    wp_remote_get($url);
    // Якщо відправлення пройшло успішно, оновлюємо метадані поста
    if (wp_remote_retrieve_response_code($response) == 200) {
        update_post_meta($post_id, '_telegram_published', 'yes');
    }
}
?>