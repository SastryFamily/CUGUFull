<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CUGU_Form {

    public function __construct() {
        add_shortcode( 'cugu_register', [ $this, 'render_form' ] );
        add_action( 'wp_ajax_nopriv_cugu_register', [ $this, 'handle_submission' ] );
        add_action( 'wp_ajax_cugu_register',        [ $this, 'handle_submission' ] );
    }

    /* ── Shortcode ──────────────────────────────────────────── */
    public function render_form() {
        // If already logged in, show a note
        if ( is_user_logged_in() ) {
            $user_id       = get_current_user_id();
            $org_type      = get_user_meta( $user_id, 'cugu_org_type', true );
            $is_individual = $org_type === 'Individual';

            if ( $is_individual ) {
                $page_id = get_user_meta( $user_id, 'cugu_page_id', true );
                $dest    = $page_id ? get_permalink( $page_id ) : '';
                $label   = 'View your page →';
            } else {
                $my_orgs = get_option( 'cugu_my_orgs_page_id' );
                $dest    = $my_orgs ? get_permalink( $my_orgs ) : '';
                $label   = 'Go to My Orgs →';
            }

            if ( $dest ) {
                return '<div class="cugu-alert cugu-alert-success">You are already registered. '
                    . '<a href="' . esc_url( $dest ) . '">' . $label . '</a></div>';
            }
            return '<div class="cugu-alert cugu-alert-success">You are already registered as a member of The CleanUp GreenUp Alliance India.</div>';
        }
        ob_start();
        include CUGU_PLUGIN_DIR . 'templates/form.php';
        return ob_get_clean();
    }

    /* ── AJAX handler ───────────────────────────────────────── */
    public function handle_submission() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );

        /* reCAPTCHA v3 */
        if ( ! CUGU_Recaptcha::verify( $_POST['recaptcha_token'] ?? '', 'register' ) ) {
            wp_send_json_error( [ 'errors' => [ 'form' => 'Security check failed. Please refresh the page and try again.' ] ] );
        }

        $data   = $this->sanitize_input( $_POST );
        $errors = $this->validate( $data );

        if ( ! empty( $errors ) ) {
            wp_send_json_error( [ 'errors' => $errors ] );
        }

        /* Create WP user */
        $username = sanitize_user( strtolower( str_replace( ' ', '.', $data['email'] ) ) );
        if ( username_exists( $username ) ) {
            $username = $username . '_' . wp_generate_password( 4, false );
        }

        $user_id = wp_create_user( $username, $data['password'], $data['email'] );

        if ( is_wp_error( $user_id ) ) {
            wp_send_json_error( [ 'errors' => [ 'email' => $user_id->get_error_message() ] ] );
        }

        $is_individual = $data['org_type'] === 'Individual';
        $display_name  = $is_individual
            ? trim( $data['first_name'] . ' ' . $data['last_name'] )
            : $data['org_name'];

        wp_update_user( [
            'ID'           => $user_id,
            'display_name' => $display_name,
            'first_name'   => $data['first_name'],
            'last_name'    => $data['last_name'],
            'role'         => $is_individual ? 'subscriber' : 'org_owner',
        ] );

        $meta_map = [
            'cugu_org_type'        => $data['org_type'],
            'cugu_org_type_other'  => $data['org_type_other'],
            'cugu_org_name'        => $data['org_name'],
            'cugu_location'        => $data['location'],
            'cugu_about'           => $data['about'],
            'cugu_contact_name'    => $data['contact_name'],
            'cugu_contact_email'   => $data['contact_email'],
            'cugu_contact_phone'   => $data['contact_phone'],
            'cugu_mobile'          => $data['mobile'],
            'cugu_website_link'    => $data['website_link'],
            'cugu_membership_link' => $data['membership_link'],
            'cugu_facebook_link'   => $data['facebook_link'],
            'cugu_instagram_link'  => $data['instagram_link'],
            'cugu_whatsapp_link'   => $data['whatsapp_link'],
            'cugu_linkedin_link'   => $data['linkedin_link'],
            'cugu_other_links'     => $data['other_links'],
            'cugu_donation_link'   => $data['donation_link'],
            'cugu_areas_of_focus'  => $data['areas_of_focus'],
            'cugu_status'          => 'active',
        ];
        foreach ( $meta_map as $key => $value ) {
            update_user_meta( $user_id, $key, $value );
        }

        /* Handle logo upload (org only) */
        if ( ! $is_individual && ! empty( $_FILES['org_logo']['name'] ) ) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
            $logo_id = media_handle_upload( 'org_logo', 0 );
            if ( ! is_wp_error( $logo_id ) ) {
                update_user_meta( $user_id, 'cugu_logo', $logo_id );
            }
        }

        /* Create page for all member types */
        $page_id = $this->create_member_page( $user_id, $data, $is_individual );
        update_user_meta( $user_id, 'cugu_page_id', $page_id );

        cugu_log( 'registration', $user_id, 'New member registered: ' . $data['email'] );
        do_action( 'cugu_registration_complete', $user_id, $data, $page_id );
        wp_set_auth_cookie( $user_id );

        wp_send_json_success( [
            'message'       => 'Registration successful!',
            'page_url'      => get_permalink( $page_id ),
            'is_individual' => $is_individual,
        ] );
    }

    /* ── Sanitise ───────────────────────────────────────────── */
    private function sanitize_input( $post ) {
        $valid_areas = array_merge( ...array_values( cugu_areas_of_focus_list() ) );
        $raw_areas   = isset( $post['areas_of_focus'] ) && is_array( $post['areas_of_focus'] )
                       ? $post['areas_of_focus'] : [];
        $areas = array_values( array_filter( $raw_areas,
            fn( $a ) => in_array( $a, $valid_areas, true )
        ) );

        return [
            'org_type'          => sanitize_text_field( $post['org_type']          ?? '' ),
            'org_type_other'    => sanitize_text_field( $post['org_type_other']    ?? '' ),
            'org_name'          => sanitize_text_field( $post['org_name']          ?? '' ),
            'first_name'        => sanitize_text_field( $post['first_name']        ?? '' ),
            'last_name'         => sanitize_text_field( $post['last_name']         ?? '' ),
            'location'          => sanitize_text_field( $post['location']          ?? '' ),
            'about'             => wp_kses_post(        $post['about']             ?? '' ),
            'contact_name'      => sanitize_text_field( $post['contact_name']      ?? '' ),
            'contact_email'     => sanitize_email(      $post['contact_email']     ?? '' ),
            'contact_phone'     => sanitize_text_field( $post['contact_phone']     ?? '' ),
            'email'             => sanitize_email(      $post['email']             ?? '' ),
            'password'          => $post['password'] ?? '',
            'mobile'            => sanitize_text_field( $post['mobile']            ?? '' ),
            'website_link'      => esc_url_raw(         $post['website_link']    ?? '' ),
            'membership_link'   => esc_url_raw(         $post['membership_link'] ?? '' ),
            'facebook_link'     => esc_url_raw(         $post['facebook_link']   ?? '' ),
            'instagram_link'    => esc_url_raw(         $post['instagram_link']  ?? '' ),
            'whatsapp_link'     => esc_url_raw(         $post['whatsapp_link']   ?? '' ),
            'linkedin_link'     => esc_url_raw(         $post['linkedin_link']   ?? '' ),
            'other_links'       => sanitize_textarea_field( $post['other_links'] ?? '' ),
            'donation_link'     => esc_url_raw(         $post['donation_link']   ?? '' ),
            'areas_of_focus'    => $areas,
        ];
    }

    /* ── Validate ───────────────────────────────────────────── */
    private function validate( $data ) {
        $errors = [];

        $valid_types = [ 'Individual', 'Informal Volunteer Community', 'Registered NGO',
                         'Social Enterprise', 'CSR Arm', 'Other' ];
        if ( empty( $data['org_type'] ) || ! in_array( $data['org_type'], $valid_types, true ) ) {
            $errors['org_type'] = 'Please select a valid organisation type.';
        }

        if ( $data['org_type'] === 'Other' && empty( $data['org_type_other'] ) ) {
            $errors['org_type_other'] = 'Please specify your organisation type.';
        }

        $is_individual = $data['org_type'] === 'Individual';
        if ( $is_individual ) {
            if ( empty( $data['first_name'] ) ) $errors['first_name'] = 'First name is required.';
            if ( empty( $data['last_name'] ) )  $errors['last_name']  = 'Last name is required.';
        } else {
            if ( empty( $data['org_name'] ) )      $errors['org_name']      = 'Organisation name is required.';
            if ( empty( $data['contact_name'] ) )  $errors['contact_name']  = 'Contact name is required.';
        }

        if ( empty( $data['location'] ) ) $errors['location'] = 'Location is required.';

        if ( empty( $data['email'] ) )        $errors['email'] = 'Email is required.';
        elseif ( ! is_email( $data['email'] ) ) $errors['email'] = 'Please enter a valid email address.';
        elseif ( email_exists( $data['email'] ) ) $errors['email'] = 'This email address is already registered.';

        if ( empty( $data['password'] ) )          $errors['password'] = 'Password is required.';
        elseif ( strlen( $data['password'] ) < 8 ) $errors['password'] = 'Password must be at least 8 characters.';

        if ( empty( $data['mobile'] ) ) $errors['mobile'] = 'Mobile number is required.';

        if ( empty( $data['areas_of_focus'] ) ) $errors['areas_of_focus'] = 'Please select at least one area of focus.';

        return $errors;
    }

    /* ── Create member page (both individuals and orgs) ── */
    private function create_member_page( $user_id, $data, $is_individual ) {
        $title = $is_individual
            ? trim( $data['first_name'] . ' ' . $data['last_name'] )
            : $data['org_name'];

        $page_id = wp_insert_post( [
            'post_title'   => sanitize_text_field( $title ),
            'post_status'  => 'publish',
            'post_type'    => 'page',
            'post_author'  => $user_id,
            'post_content' => '[cugu_org_page]',
        ] );

        return $page_id;
    }
}
