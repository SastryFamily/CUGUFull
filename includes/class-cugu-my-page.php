<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CUGU_My_Page {

    public function __construct() {
        add_shortcode( 'cugu_my_page', [ $this, 'render' ] );
        add_action( 'wp_ajax_cugu_save_individual_settings', [ $this, 'handle_save_settings' ] );
        add_action( 'wp_ajax_cugu_save_email_pref',          [ $this, 'handle_email_pref' ] );
    }

    /* ══════════════════════════════════════════════════════════
       SHORTCODE
    ══════════════════════════════════════════════════════════ */
    public function render() {
        if ( ! is_user_logged_in() ) {
            $login_url = get_option( 'cugu_login_page_id' )
                ? get_permalink( get_option( 'cugu_login_page_id' ) )
                : wp_login_url( get_permalink() );
            return '<div class="cugu-org-wrap"><p class="cugu-empty">Please '
                . '<a href="' . esc_url( $login_url ) . '">log in</a> to view your page.</p></div>';
        }

        $user_id  = get_current_user_id();
        $org_type = get_user_meta( $user_id, 'cugu_org_type', true );

        /* Redirect org owners to My Orgs */
        if ( $org_type && $org_type !== 'Individual' ) {
            $my_orgs = get_option( 'cugu_my_orgs_page_id' );
            if ( $my_orgs ) {
                wp_safe_redirect( get_permalink( $my_orgs ) );
                exit;
            }
        }

        $user     = get_userdata( $user_id );
        $about    = get_user_meta( $user_id, 'cugu_about',          true );
        $location = get_user_meta( $user_id, 'cugu_location',       true );
        $mobile   = get_user_meta( $user_id, 'cugu_mobile',         true );
        $areas    = get_user_meta( $user_id, 'cugu_areas_of_focus', true );
        $areas    = is_array( $areas ) ? $areas : [];
        $page_id  = get_user_meta( $user_id, 'cugu_page_id',        true );
        $page_url = $page_id ? get_permalink( $page_id ) : '';
        $nonce    = wp_create_nonce( 'cugu_nonce' );

        ob_start();
        include CUGU_PLUGIN_DIR . 'templates/my-page.php';
        return ob_get_clean();
    }

    /* ══════════════════════════════════════════════════════════
       AJAX — save individual settings
    ══════════════════════════════════════════════════════════ */
    public function handle_save_settings() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );
        $user_id = get_current_user_id();
        if ( ! $user_id ) wp_send_json_error( [ 'message' => 'Not logged in.' ] );

        $org_type = get_user_meta( $user_id, 'cugu_org_type', true );
        if ( $org_type !== 'Individual' ) {
            wp_send_json_error( [ 'message' => 'Access denied.' ] );
        }

        $fields = [
            'about'    => [ 'key' => 'cugu_about',    'fn' => 'wp_kses_post' ],
            'location' => [ 'key' => 'cugu_location', 'fn' => 'sanitize_text_field' ],
            'mobile'   => [ 'key' => 'cugu_mobile',   'fn' => 'sanitize_text_field' ],
        ];
        foreach ( $fields as $post_key => $cfg ) {
            if ( isset( $_POST[ $post_key ] ) ) {
                update_user_meta( $user_id, $cfg['key'], call_user_func( $cfg['fn'], $_POST[ $post_key ] ) );
            }
        }

        /* Display name */
        if ( isset( $_POST['display_name'] ) ) {
            $display = sanitize_text_field( $_POST['display_name'] );
            if ( $display ) {
                wp_update_user( [ 'ID' => $user_id, 'display_name' => $display ] );
                /* Update org page title too */
                if ( $page_id = get_user_meta( $user_id, 'cugu_page_id', true ) ) {
                    wp_update_post( [ 'ID' => $page_id, 'post_title' => $display ] );
                }
            }
        }

        wp_send_json_success( [ 'message' => 'Settings saved!' ] );
    }

    public function handle_email_pref() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );
        $user_id   = get_current_user_id();
        if ( ! $user_id ) wp_send_json_error( [ 'message' => 'Not logged in.' ] );

        $target_id = absint( $_POST['org_user_id'] ?? 0 ) ?: $user_id;

        if ( $target_id !== $user_id && ! cugu_user_owns_org( $user_id, $target_id ) ) {
            wp_send_json_error( [ 'message' => 'Access denied.' ] );
        }

        $subscribed = ! empty( $_POST['email_subscribed'] );
        if ( $subscribed ) {
            delete_user_meta( $target_id, 'cugu_email_unsubscribed' );
        } else {
            update_user_meta( $target_id, 'cugu_email_unsubscribed', '1' );
        }

        cugu_log( 'email_pref', $target_id,
            $subscribed ? 'Re-subscribed to notifications' : 'Unsubscribed from notifications' );
        wp_send_json_success( [ 'message' => $subscribed
            ? 'You will receive update notifications.'
            : 'You have unsubscribed from update notifications.' ] );
    }
}
