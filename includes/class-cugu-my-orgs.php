<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CUGU_My_Orgs {

    public function __construct() {
        add_shortcode( 'cugu_my_orgs', [ $this, 'render' ] );

        add_action( 'wp_ajax_cugu_add_org',           [ $this, 'handle_add_org' ] );
        add_action( 'wp_ajax_cugu_request_transfer',  [ $this, 'handle_request_transfer' ] );

        /* Token-based actions — fire on every page load */
        add_action( 'init', [ $this, 'handle_accept_transfer' ] );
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
                . '<a href="' . esc_url( $login_url ) . '">log in</a> to manage your organisations.</p></div>';
        }

        $user_id = get_current_user_id();
        $orgs    = $this->get_owned_orgs( $user_id );

        ob_start();
        include CUGU_PLUGIN_DIR . 'templates/my-orgs.php';
        return ob_get_clean();
    }

    /* ══════════════════════════════════════════════════════════
       AJAX — add a new organisation
    ══════════════════════════════════════════════════════════ */
    public function handle_add_org() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );

        $user_id = get_current_user_id();
        if ( ! $user_id ) wp_send_json_error( [ 'message' => 'Not logged in.' ] );

        /* Sanitise */
        $org_type      = sanitize_text_field( $_POST['org_type']       ?? '' );
        $org_type_other= sanitize_text_field( $_POST['org_type_other'] ?? '' );
        $org_name      = sanitize_text_field( $_POST['org_name']       ?? '' );
        $location      = sanitize_text_field( $_POST['location']       ?? '' );
        $about         = wp_kses_post(        $_POST['about']          ?? '' );
        $mobile        = sanitize_text_field( $_POST['mobile']         ?? '' );
        $contact_name  = sanitize_text_field( $_POST['contact_name']   ?? '' );
        $contact_email = sanitize_email(      $_POST['contact_email']  ?? '' );
        $contact_phone = sanitize_text_field( $_POST['contact_phone']  ?? '' );

        $valid_areas = array_merge( ...array_values( cugu_areas_of_focus_list() ) );
        $raw_areas   = isset( $_POST['areas_of_focus'] ) && is_array( $_POST['areas_of_focus'] )
                       ? $_POST['areas_of_focus'] : [];
        $areas = array_values( array_filter( $raw_areas,
            fn( $a ) => in_array( $a, $valid_areas, true )
        ) );

        /* Validate */
        $errors = [];
        if ( ! $org_type )  $errors['org_type']  = 'Organisation type is required.';
        if ( ! $org_name )  $errors['org_name']  = 'Organisation name is required.';
        if ( ! $location )  $errors['location']  = 'Location is required.';
        if ( empty( $areas ) ) $errors['areas_of_focus'] = 'Please select at least one area of focus.';
        if ( ! $contact_name )  $errors['contact_name']  = 'Contact name is required.';
        if ( ! $contact_email ) $errors['contact_email'] = 'Contact email is required.';

        if ( ! empty( $errors ) ) {
            wp_send_json_error( [ 'errors' => $errors ] );
        }

        /* Create a WP user account for this org */
        $slug     = sanitize_title( $org_name );
        $username = 'org-' . $slug . '-' . wp_generate_password( 5, false );
        $email    = 'org-' . uniqid() . '@internal.cleanupgreenup.org';
        $password = wp_generate_password( 20 );

        $new_user_id = wp_insert_user( [
            'user_login'   => $username,
            'user_email'   => $email,
            'user_pass'    => wp_generate_password( 20 ),
            'display_name' => $org_name,
            'role'         => 'org_owner',
        ] );

        if ( is_wp_error( $new_user_id ) ) {
            wp_send_json_error( [ 'message' => 'Could not create org account: ' . $new_user_id->get_error_message() ] );
        }

        /* Set all org meta on the new account */
        $org_meta = [
            'cugu_org_type'        => $org_type,
            'cugu_org_type_other'  => $org_type_other,
            'cugu_org_name'        => $org_name,
            'cugu_location'        => $location,
            'cugu_about'           => $about,
            'cugu_mobile'          => $mobile,
            'cugu_contact_name'    => $contact_name,
            'cugu_contact_email'   => $contact_email,
            'cugu_contact_phone'   => $contact_phone,
            'cugu_areas_of_focus'  => $areas,
            'cugu_website_link'    => '',
            'cugu_membership_link' => '',
            'cugu_facebook_link'   => '',
            'cugu_instagram_link'  => '',
            'cugu_whatsapp_link'   => '',
            'cugu_linkedin_link'   => '',
            'cugu_donation_link'   => '',
            'cugu_other_links'     => '',
            'cugu_upload_guides'   => 0,
            'cugu_status'          => 'active',
            'cugu_managed_by'      => $user_id,
        ];
        foreach ( $org_meta as $key => $val ) {
            update_user_meta( $new_user_id, $key, $val );
        }

        /* Create the org's WordPress page */
        $page_id = wp_insert_post( [
            'post_title'   => $org_name,
            'post_content' => '[cugu_org_page]',
            'post_status'  => 'publish',
            'post_type'    => 'page',
            'post_author'  => $new_user_id,
        ] );

        if ( is_wp_error( $page_id ) ) {
            wp_send_json_error( [ 'message' => 'Could not create org page.' ] );
        }

        update_user_meta( $new_user_id, 'cugu_page_id', $page_id );

        /* Register location and org taxonomy terms */
        if ( $location ) {
            wp_set_object_terms( $page_id, $location, 'cugu_location' );
        }
        if ( $org_name ) {
            wp_set_object_terms( $page_id, $org_name, 'cugu_organisation' );
        }

        /* Handle logo upload if present */
        if ( ! empty( $_FILES['logo']['name'] ) ) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
            $logo_id = media_handle_upload( 'logo', $page_id );
            if ( ! is_wp_error( $logo_id ) ) {
                update_user_meta( $new_user_id, 'cugu_logo', $logo_id );
            }
        }

        cugu_log( 'org_added', $user_id, "Added org '{$org_name}' (user #{$new_user_id}) managed by user #{$user_id}" );

        do_action( 'cugu_org_created_by_admin', $new_user_id, $user_id );

        wp_send_json_success( [
            'message'  => "Organisation '{$org_name}' created successfully!",
            'org_name' => $org_name,
            'page_url' => get_permalink( $page_id ),
            'reload'   => true,
        ] );
    }

    /* ══════════════════════════════════════════════════════════
       AJAX — request ownership transfer
    ══════════════════════════════════════════════════════════ */
    public function handle_request_transfer() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );

        $user_id    = get_current_user_id();
        $org_uid    = absint( $_POST['org_user_id'] ?? 0 );
        $target_email = sanitize_email( $_POST['transfer_email'] ?? '' );

        if ( ! $user_id || ! $org_uid ) wp_send_json_error( [ 'message' => 'Invalid request.' ] );

        /* Verify current user owns this org */
        if ( ! cugu_user_owns_org( $user_id, $org_uid ) ) {
            wp_send_json_error( [ 'message' => 'Access denied.' ] );
        }

        /* Find target WP user by email */
        $target = get_user_by( 'email', $target_email );
        if ( ! $target ) {
            wp_send_json_error( [ 'message' => 'No The CleanUp GreenUp Alliance India member found with that email address.' ] );
        }
        if ( $target->ID === $user_id ) {
            wp_send_json_error( [ 'message' => 'You cannot transfer an org to yourself.' ] );
        }
        $target_type = get_user_meta( $target->ID, 'cugu_org_type', true );
        if ( ! $target_type ) {
            wp_send_json_error( [ 'message' => 'That email does not belong to a registered The CleanUp GreenUp Alliance India member.' ] );
        }

        /* Generate and store token */
        $token = wp_generate_password( 32, false );
        set_transient(
            'cugu_transfer_' . $token,
            [ 'org_user_id' => $org_uid, 'from_user_id' => $user_id, 'to_user_id' => $target->ID ],
            7 * DAY_IN_SECONDS
        );

        /* Send approval email */
        $org_name  = get_user_meta( $org_uid, 'cugu_org_name', true );
        $from_name = get_user_meta( $user_id, 'cugu_org_name', true ) ?: get_userdata( $user_id )->display_name;
        $accept_url = add_query_arg( 'cugu_accept_transfer', $token, home_url( '/' ) );

        $subject = "Request to transfer ownership of '{$org_name}' — The CleanUp GreenUp Alliance India";
        $body    = "Hi {$target->display_name},\n\n"
            . "{$from_name} has requested to transfer ownership of the organisation \"{$org_name}\" to you on The CleanUp GreenUp Alliance India.\n\n"
            . "To accept this transfer, click the link below:\n\n"
            . $accept_url . "\n\n"
            . "This link expires in 7 days. If you did not expect this request, you can safely ignore this email.\n\n"
            . "— The CleanUp GreenUp Alliance India";

        wp_mail( $target->user_email, $subject, $body );

        cugu_log( 'transfer_requested', $user_id, "Transfer of org #{$org_uid} ({$org_name}) requested to user #{$target->ID}" );

        wp_send_json_success( [ 'message' => "Transfer request sent to {$target->display_name} ({$target_email}). They will receive an email with a link to accept." ] );
    }

    /* ══════════════════════════════════════════════════════════
       INIT — accept transfer via link
    ══════════════════════════════════════════════════════════ */
    public function handle_accept_transfer() {
        $token = sanitize_text_field( $_GET['cugu_accept_transfer'] ?? '' );
        if ( ! $token ) return;
        if ( ! is_user_logged_in() ) {
            /* Save token in session and redirect to login */
            wp_safe_redirect( wp_login_url( add_query_arg( 'cugu_accept_transfer', $token, home_url( '/' ) ) ) );
            exit;
        }

        $data = get_transient( 'cugu_transfer_' . $token );
        if ( ! $data ) {
            wp_die( '<p>This transfer link has expired or is invalid. Please ask the org owner to send a new request.</p>' );
        }

        $user_id    = get_current_user_id();
        $org_uid    = (int) $data['org_user_id'];
        $to_user_id = (int) $data['to_user_id'];

        if ( $user_id !== $to_user_id ) {
            wp_die( '<p>This transfer link was sent to a different account. Please log in with the correct account and try again.</p>' );
        }

        /* Execute transfer */
        update_user_meta( $org_uid, 'cugu_managed_by', $user_id );
        delete_transient( 'cugu_transfer_' . $token );

        /* Ensure receiving user has org_owner role */
        $receiver = new WP_User( $user_id );
        if ( ! in_array( 'org_owner', (array) $receiver->roles, true ) ) {
            $receiver->add_role( 'org_owner' );
        }

        $org_name = get_user_meta( $org_uid, 'cugu_org_name', true );
        cugu_log( 'transfer_accepted', $user_id, "Ownership of org #{$org_uid} ({$org_name}) transferred to user #{$user_id}" );

        /* Redirect to My Orgs page */
        $my_orgs_page = get_option( 'cugu_my_orgs_page_id' );
        $redirect     = $my_orgs_page ? get_permalink( $my_orgs_page ) : home_url( '/' );
        wp_safe_redirect( add_query_arg( 'transfer_success', urlencode( $org_name ), $redirect ) );
        exit;
    }

    /* ══════════════════════════════════════════════════════════
       DATA HELPERS
    ══════════════════════════════════════════════════════════ */

    /* Returns all org WP user objects owned by $user_id */
    public function get_owned_orgs( $user_id ) {
        $orgs = [];

        /* 1. The user themselves if they are an org type */
        $own_type = get_user_meta( $user_id, 'cugu_org_type', true );
        if ( $own_type && $own_type !== 'Individual' ) {
            $orgs[] = get_userdata( $user_id );
        }

        /* 2. All org accounts explicitly managed by this user */
        $managed = get_users( [
            'meta_key'   => 'cugu_managed_by',
            'meta_value' => $user_id,
            'exclude'    => [ $user_id ], /* don't double-count */
        ] );
        $orgs = array_merge( $orgs, $managed );

        return $orgs;
    }

    /* Convenience: get meta array for a given org user */
    public function get_org_meta( $org_user_id ) {
        $page_obj = new CUGU_Page();
        return $page_obj->get_member_meta( $org_user_id );
    }
}
