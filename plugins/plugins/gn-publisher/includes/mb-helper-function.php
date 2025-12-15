<?php


// Exit if accessed directly
if( !defined( 'ABSPATH' ) )
    exit;

/**
 * Helper method to check if user is in the plugins page.
 *
 * @author 
 * @since  1.4.0
 *
 * @return bool
 */
function gnpub_is_plugins_page() {

    if ( function_exists( 'get_current_screen' ) ) {

        $screen = get_current_screen();

        if ( is_object( $screen ) ) {
            if ( $screen->id == 'plugins' || $screen->id == 'plugins-network' ) {
                return true;
            }
        }
    }

    return false;
}

function gnpub_get_current_url() {
 
    $link = "http"; 
      
    if ( isset( $_SERVER['HTTPS'] ) && $_SERVER['HTTPS'] === 'on' ) {
        $link = "https"; 
    } 
  
    $link .= "://"; 

    if ( isset( $_SERVER['HTTP_HOST'] ) ) {
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized	
        $link .= $_SERVER['HTTP_HOST']; 
    }    
    if ( isset( $_SERVER['REQUEST_URI'] ) ) {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized	
        $link .= $_SERVER['REQUEST_URI']; 
    }
          
    return $link;
}

/**
 * display deactivation logic on plugins page
 * 
 * @since 1.4.0
 */


function gnpub_add_deactivation_feedback_modal() {
    
  
    if ( is_admin() && gnpub_is_plugins_page() ) {
        
        $email = '';
        $current_user = wp_get_current_user();

        if ( $current_user instanceof WP_User ) {
            $email = trim( $current_user->user_email );
        } 

        require_once GNPUB_PATH."/templates/deactivate-feedback.php";

    }
    
}

/**
 * send feedback via email
 * 
 * @since 1.4.0
 */
function gnpub_send_feedback() {
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized	
    if ( ! isset( $_POST['gn_security_nonce'] ) ){
        return; 
    }
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized	
    if ( ! wp_verify_nonce( $_POST['gn_security_nonce'], 'gn-pub-nonce' ) ){
        return;  
    } 

    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized	-- sanitization has been done below
    if( isset( $_POST['data'] ) ) {
        //phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- used parse_str here
        parse_str( $_POST['data'], $form );
    }

    $text = '';
    if( isset( $form['gnpub_disable_text'] ) ) {
        $text = implode( "\n\r", $form['gnpub_disable_text'] );
    }

    $headers = array();

    $from = isset( $form['gnpub_disable_from'] ) ? $form['gnpub_disable_from'] : '';
    if( $from ) {
        $headers[] = "From: $from";
        $headers[] = "Reply-To: $from";
    }

    $subject = isset( $form['gnpub_disable_reason'] ) ? $form['gnpub_disable_reason'] : '(no reason given)';

    $subject = $subject.' - GN Publisher';

    if($subject == 'technical - GN Publisher'){

          $text = trim( $text );

          if ( ! empty( $text ) ) {

            $text = 'technical issue description: '.$text;

          }else{

            $text = 'no description: '.$text;
          }
      
    }

    wp_mail( 'team@magazine3.in', $subject, $text, $headers );

    wp_die();

}

add_action( 'wp_ajax_gnpub_send_feedback', 'gnpub_send_feedback' );
 
add_action( 'admin_enqueue_scripts', 'gnpub_enqueue_makebetter_email_js' );

function gnpub_enqueue_makebetter_email_js() {
 
    if ( is_admin() && gnpub_is_plugins_page() ) {

        $min = defined ( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';
        wp_enqueue_script( 'gnpub-make-better-js', GNPUB_URL . "/assets/js/make-better-admin{$min}.js", array( 'jquery' ), GNPUB_VERSION, true );
        wp_enqueue_style( 'gnpub-make-better-css', GNPUB_URL . "/assets/css/make-better-admin{$min}.css", false, GNPUB_VERSION );
        wp_localize_script( 'gnpub-make-better-js', 'gn_pub_script_vars', array(
            'nonce' => wp_create_nonce( 'gn-pub-nonce' ),
        )
        );
        
    }
    
}

add_filter('admin_footer', 'gnpub_add_deactivation_feedback_modal');


function gn_send_query_message() {   
		    
    if ( ! isset( $_POST['gn_security_nonce'] ) ) {
       return; 
    }
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized		
    if ( ! wp_verify_nonce( $_POST['gn_security_nonce'], 'gn-admin-nonce' ) ) {
       return;  
    }   
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- data is sanitized with custom sanitized function based on WordPress core
    $message        = isset( $_POST['message'] ) ?  gn_sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : ''; 
    $email          = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
                            
    if ( function_exists( 'wp_get_current_user' ) ) {

        $user           = wp_get_current_user();

        $message = '<p>'.esc_html( $message ).'</p><br><br>'.'Query from GN Publisher plugin support tab';
        
        $user_data  = $user->data;        
        $user_email = $user_data->user_email;     
        
        if($email){
            $user_email = $email;
        }            
        //php mailer variables        
        $sendto    = 'team@magazine3.in';
        $subject   = "GN Publisher Query";
        
        $headers[] = 'Content-Type: text/html; charset=UTF-8';
        $headers[] = 'From: '. esc_attr( $user_email );
        $headers[] = 'Reply-To: ' . esc_attr( $user_email );
        // Load WP components, no themes.   

        $sent = wp_mail( $sendto, $subject, $message, $headers ); 

        if ( $sent ) {

             wp_send_json( array( 'status'=>'t' ) );  

        }else{

             wp_send_json( array( 'status' => 'f' ) );

        }
        
    }
                    
    wp_die();           
}

// This function is just replica of original sanitize_textarea_field WordPress function to provide backward compatibility
function gn_sanitize_textarea_field( $str ) {

if ( is_object( $str ) || is_array( $str ) ) {
    return '';
}

$str = (string) $str;

$filtered = wp_check_invalid_utf8( $str );

if ( strpos( $filtered, '<' ) !== false ) {
    $filtered = wp_pre_kses_less_than( $filtered );
    // This will strip extra whitespace for us.
    $filtered = wp_strip_all_tags( $filtered, false );

    // Use HTML entities in a special case to make sure no later
    // newline stripping stage could lead to a functional tag.
    $filtered = str_replace( "<\n", "&lt;\n", $filtered );
}

$filtered = trim( $filtered );

$found = false;
while ( preg_match( '/%[a-f0-9]{2}/i', $filtered, $match ) ) {
    $filtered = str_replace( $match[0], '', $filtered );
    $found    = true;
}

if ( $found ) {
    // Strip out the whitespace that may now exist after removing the octets.
    $filtered = trim( preg_replace( '/ +/', ' ', $filtered ) );
}

return $filtered;
}

//Function to expand html tags form allowed html tags in wordpress    
function gnpub_expanded_allowed_tags() {
        
    $my_allowed = wp_kses_allowed_html( 'post' );
    // form fields - input
    $my_allowed['input']  = array(
            'class'        => array(),
            'id'           => array(),
            'name'         => array(),
            'data-type'    => array(),
            'value'        => array(),
            'type'         => array(),
            'style'        => array(),
            'placeholder'  => array(),
            'maxlength'    => array(),
            'checked'      => array(),
            'readonly'     => array(),
            'disabled'     => array(),
            'width'        => array(),  
            'data-id'      => array(),
            'checked'      => array(),
            'step'         => array(),
            'min'          => array(),
            'max'          => array()
    );
    $my_allowed['hidden']  = array(                    
            'id'           => array(),
            'name'         => array(),
            'value'        => array(),
            'type'         => array(), 
            'data-id'         => array(), 
    );
    //number
    $my_allowed['number'] = array(
            'class'        => array(),
            'id'           => array(),
            'name'         => array(),
            'value'        => array(),
            'type'         => array(),
            'style'        => array(),                    
            'width'        => array(),
            'min'          => array(),
            'max'          => array(),                    
    );
    $my_allowed['script'] = array(
            'class'        => array(),
            'type'         => array(),
            'id'           => array(),
            'src'          => array(),
            'async'        => array(),
    );
    //textarea
     $my_allowed['textarea'] = array(
            'class' => array(),
            'id'    => array(),
            'name'  => array(),
            'value' => array(),
            'type'  => array(),
            'style'  => array(),
            'rows'  => array(),                                                            
    );              
    // select
    $my_allowed['select'] = array(
            'class'    => array(),
            'multiple' => array(),
            'id'       => array(),
            'name'     => array(),
            'value'    => array(),
            'type'     => array(), 
            'data-type'=> array(),                    
    );
    // checkbox
    $my_allowed['checkbox'] = array(
            'class'  => array(),
            'id'     => array(),
            'name'   => array(),
            'value'  => array(),
            'type'   => array(),  
            'disabled'=> array(),  
    );
    //  options
    $my_allowed['option'] = array(
            'selected' => array(),
            'value'    => array(),
            'disabled' => array(),
            'id'       => array(),
    );                       
    // style
    $my_allowed['style'] = array(
            'types' => array(),
    );
    $my_allowed['a'] = array(
            'href'           => array(),
            'target'         => array(),
            'add-on'         => array(),
            'license-status' => array(),
            'class'          => array(),
            'data-id'        => array()
    );
    $my_allowed['p'] = array(                        
            'add-on' => array(),                        
            'class'  => array(),
    );
    return $my_allowed;
}


/* * BFCM Banner Integration
 * Loads assets from assets/css and assets/js
 */
add_action('admin_enqueue_scripts', 'gn_publisher_enqueue_bfcm_assets');

function gn_publisher_enqueue_bfcm_assets($hook) { 
 
    if ( $hook !== 'settings_page_gn-publisher-settings') {
        return;
    }

    // 2. define settings
    $expiry_date_str = '2025-12-25 23:59:59'; 
    $offer_link      = 'https://gnpublisher.com/bfcm-25/';

    // 3. Expiry Check (Server Side)    
    if ( current_time('timestamp') > strtotime($expiry_date_str) ) {
        return; 
    }

    // 4. Register & Enqueue CSS  
    wp_enqueue_style(
        'gnpub-bfcm-style', 
        GNPUB_URL. '/assets/css/bfcm-style.css', 
        array(), 
        GNPUB_VERSION
    );

    // 5. Register & Enqueue JS
    wp_enqueue_script(
        'gnpub-bfcm-script', 
        GNPUB_URL. '/assets/js/bfcm-script.js', 
        array('jquery'), // jQuery dependency
        GNPUB_VERSION, 
        true 
    );

    // 6. Data Pass (PHP to JS)
    wp_localize_script('gnpub-bfcm-script', 'bfcmData', array(
        'targetDate' => $expiry_date_str,
        'offerLink'  => $offer_link
    ));
}