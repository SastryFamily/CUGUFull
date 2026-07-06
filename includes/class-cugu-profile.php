<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CUGU_Profile {

    public function __construct() {
        add_shortcode( 'cugu_complete_profile', [ $this, 'render' ] );
        add_action( 'wp_ajax_cugu_complete_profile', [ $this, 'handle_submit' ] );

        /* Redirect fully-registered members away from the Complete Profile page */
        add_action( 'template_redirect', [ $this, 'redirect_complete_members' ] );
    }

    /* ══════════════════════════════════════════════════════════
       REDIRECT ALREADY-COMPLETE MEMBERS
       Handles the case where NSL's fixed login redirect sends a
       returning social member to this page even though they have
       already finished onboarding.
    ══════════════════════════════════════════════════════════ */
    public function redirect_complete_members() {
        if ( ! is_user_logged_in() ) return;

        $complete_page = get_option( 'cugu_complete_profile_page_id' );
        if ( ! $complete_page || ! is_page( $complete_page ) ) return;

        $user_id = get_current_user_id();

        /* WP admins should never land on the complete profile page —
           NSL's fixed redirect sends everyone here after login, so we
           must actively redirect admins away rather than just returning. */
        if ( current_user_can( 'manage_options' ) ) {
            wp_safe_redirect( admin_url() );
            exit;
        }

        $org_type = get_user_meta( $user_id, 'cugu_org_type', true );
        if ( ! $org_type ) return; /* Profile genuinely incomplete — show the form */

        $redirect = cugu_get_redirect_for_user( $user_id );
        wp_safe_redirect( $redirect );
        exit;
    }

    /* ══════════════════════════════════════════════════════════
       SHORTCODE
    ══════════════════════════════════════════════════════════ */
    public function render() {
        if ( ! is_user_logged_in() ) {
            return '<div class="cugu-alert cugu-alert-error">Please log in first.</div>';
        }

        $user_id  = get_current_user_id();
        $org_type = get_user_meta( $user_id, 'cugu_org_type', true );

        /* Already completed */
        if ( $org_type ) {
            $page_id = get_user_meta( $user_id, 'cugu_page_id', true );
            $url     = $page_id ? get_permalink( $page_id ) : home_url();
            return '<div class="cugu-alert cugu-alert-success">Your profile is already complete. '
                 . '<a href="' . esc_url( $url ) . '">Go to your page →</a></div>';
        }

        $user = wp_get_current_user();

        ob_start();
        include CUGU_PLUGIN_DIR . 'templates/complete-profile.php';
        return ob_get_clean();
    }

    /* ══════════════════════════════════════════════════════════
       AJAX
    ══════════════════════════════════════════════════════════ */
    public function handle_submit() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );

        if ( ! is_user_logged_in() ) {
            wp_send_json_error( [ 'message' => 'Not logged in.' ] );
        }

        $user_id  = get_current_user_id();
        $org_type = get_user_meta( $user_id, 'cugu_org_type', true );
        if ( $org_type ) {
            wp_send_json_error( [ 'message' => 'Profile already complete.' ] );
        }

        $type     = sanitize_text_field( $_POST['org_type']     ?? '' );
        $location = sanitize_text_field( $_POST['location']     ?? '' );
        $about    = wp_kses_post(        $_POST['about']        ?? '' );
        $mobile   = sanitize_text_field( $_POST['mobile']       ?? '' );

        $valid_areas = array_merge( ...array_values( cugu_areas_of_focus_list() ) );
        $raw_areas   = isset( $_POST['areas_of_focus'] ) && is_array( $_POST['areas_of_focus'] )
                       ? $_POST['areas_of_focus'] : [];
        $areas = array_values( array_filter( $raw_areas,
            fn( $a ) => in_array( $a, $valid_areas, true )
        ) );

        $errors = [];
        if ( ! $type )     $errors['org_type'] = 'Please select your member type.';
        if ( ! $location ) $errors['location']  = 'Location is required.';
        if ( ! $mobile )   $errors['mobile']    = 'Mobile number is required.';
        if ( empty( $areas ) ) $errors['areas_of_focus'] = 'Please select at least one area of focus.';

        $is_ind = $type === 'Individual';

        if ( ! $is_ind ) {
            if ( empty( $_POST['org_name'] ) )      $errors['org_name']      = 'Organisation name is required.';
            if ( empty( $_POST['contact_name'] ) )  $errors['contact_name']  = 'Contact name is required.';
            if ( empty( $_POST['contact_email'] ) ) $errors['contact_email'] = 'Public contact email is required.';
        }

        if ( ! empty( $errors ) ) {
            wp_send_json_error( [ 'errors' => $errors ] );
        }

        $user = wp_get_current_user();

        /* Set core fields */
        $meta = [
            'cugu_org_type'      => $type,
            'cugu_location'      => $location,
            'cugu_about'         => $about,
            'cugu_mobile'        => $mobile,
            'cugu_status'        => 'active',
            'cugu_areas_of_focus'=> $areas,
            'cugu_org_type_other'=> sanitize_text_field( $_POST['org_type_other']  ?? '' ),
            'cugu_org_name'      => sanitize_text_field( $_POST['org_name']        ?? '' ),
            'cugu_contact_name'  => sanitize_text_field( $_POST['contact_name']    ?? '' ),
            'cugu_contact_email' => sanitize_email(      $_POST['contact_email']   ?? '' ),
            'cugu_contact_phone' => sanitize_text_field( $_POST['contact_phone']   ?? '' ),
            'cugu_show_membership'=> ! empty( $_POST['show_membership'] ) ? 1 : 0,
            'cugu_membership_link'=> esc_url_raw( $_POST['membership_link'] ?? '' ),
            'cugu_show_donation' => ! empty( $_POST['show_donation'] ) ? 1 : 0,
            'cugu_donation_link' => esc_url_raw( $_POST['donation_link'] ?? '' ),
            'cugu_upload_guides' => ! empty( $_POST['upload_guides'] ) ? 1 : 0,
        ];

        foreach ( $meta as $key => $val ) {
            update_user_meta( $user_id, $key, $val );
        }

        /* Set role based on member type */
        $user_obj = new WP_User( $user_id );
        $user_obj->set_role( $is_ind ? 'subscriber' : 'org_owner' );

        /* Handle logo */
        if ( ! $is_ind && ! empty( $_FILES['org_logo']['name'] ) ) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
            $logo_id = media_handle_upload( 'org_logo', 0 );
            if ( ! is_wp_error( $logo_id ) ) {
                update_user_meta( $user_id, 'cugu_logo', $logo_id );
            }
        }

        /* Create page for all member types */
        $page_title = $is_ind
            ? $user->display_name
            : get_user_meta( $user_id, 'cugu_org_name', true );

        $page_id = wp_insert_post( [
            'post_title'   => sanitize_text_field( $page_title ),
            'post_status'  => 'publish',
            'post_type'    => 'page',
            'post_author'  => $user_id,
            'post_content' => '[cugu_org_page]',
        ] );

        if ( $page_id && ! is_wp_error( $page_id ) ) {
            update_user_meta( $user_id, 'cugu_page_id', $page_id );
        }

        cugu_log( 'registration', $user_id, 'Social login profile completed: ' . $user->user_email );
        do_action( 'cugu_registration_complete', $user_id, $meta, $page_id );

        wp_send_json_success( [
            'message'       => 'Profile complete! Welcome to The CleanUp GreenUp Alliance India.',
            'page_url'      => get_permalink( $page_id ),
            'is_individual' => $is_ind,
        ] );
    }
}
