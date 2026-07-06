<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CUGU_Login {

    public function __construct() {
        /* Shortcode */
        add_shortcode( 'cugu_login', [ $this, 'render_login' ] );

        /* AJAX — login */
        add_action( 'wp_ajax_nopriv_cugu_login', [ $this, 'handle_login' ] );
        add_action( 'wp_ajax_cugu_login',        [ $this, 'handle_login_already' ] );

        /* Redirect logged-in CUI members away from the login page */
        add_action( 'template_redirect', [ $this, 'redirect_logged_in_from_login_page' ] );

        /* My Page menu injection */
        /* Menu injection removed — use Nav Menu Roles plugin with org_owner role instead */
    }

    /* ══════════════════════════════════════════════════════════
       REDIRECT LOGGED-IN MEMBERS AWAY FROM LOGIN PAGE
    ══════════════════════════════════════════════════════════ */
    public function redirect_logged_in_from_login_page() {
        if ( ! is_user_logged_in() ) return;
        if ( current_user_can( 'manage_options' ) ) return; /* WP admins go wherever WP sends them */
        if ( ! is_page() ) return;

        global $post;
        if ( ! $post || ! has_shortcode( $post->post_content, 'cugu_login' ) ) return;

        $user_id  = get_current_user_id();
        $org_type = get_user_meta( $user_id, 'cugu_org_type', true );

        /* No org_type = social login user mid-onboarding; let the other
           template_redirect handle the redirect to Complete Profile. */
        if ( ! $org_type ) return;

        $redirect = cugu_get_redirect_for_user( $user_id );
        wp_safe_redirect( $redirect );
        exit;
    }

    /* ══════════════════════════════════════════════════════════
       [cugu_login] SHORTCODE
    ══════════════════════════════════════════════════════════ */
    public function render_login() {

        /* Already logged in */
        if ( is_user_logged_in() ) {
            $user_id  = get_current_user_id();
            $org_type = get_user_meta( $user_id, 'cugu_org_type', true );

            if ( ! $org_type ) {
                /* Not a CUI member (e.g. WP admin) — show name and logout */
                $user      = wp_get_current_user();
                $is_admin  = current_user_can( 'manage_options' );
                $dest_url  = $is_admin ? admin_url() : home_url();
                $dest_label= $is_admin ? 'Go to Dashboard →' : 'Go to Home →';
                return '<div class="cugu-form-wrap cugu-already-in">'
                    . '<div class="cugu-form-logo">🌿</div>'
                    . '<h3>Hi, ' . esc_html( $user->display_name ) . '!</h3>'
                    . ( $is_admin ? '<p class="cugu-already-in-sub">You are logged in as a site administrator.</p>' : '' )
                    . '<p style="margin-top:24px"><a href="' . esc_url( $dest_url ) . '" class="cugu-btn cugu-btn-primary">' . $dest_label . '</a></p>'
                    . '<p style="margin-top:14px"><a href="' . esc_url( wp_logout_url( get_permalink() ) ) . '" class="cugu-muted-link">Log out</a></p>'
                    . '</div>';
            }

            $user     = wp_get_current_user();
            $name     = $org_type === 'Individual'
                ? $user->display_name
                : get_user_meta( $user_id, 'cugu_org_name', true );

            $is_individual = $org_type === 'Individual';
            if ( $is_individual ) {
                $dest_url   = get_permalink( get_user_meta( $user_id, 'cugu_page_id', true ) );
                $dest_label = 'Go to My Page →';
            } else {
                $my_orgs = get_option( 'cugu_my_orgs_page_id' );
                $dest_url   = $my_orgs ? get_permalink( $my_orgs ) : '';
                $dest_label = 'Go to My Orgs →';
            }

            $html  = '<div class="cugu-form-wrap cugu-already-in">';
            $html .= '<div class="cugu-form-logo">🌿</div>';
            $html .= '<h3>Welcome back, ' . esc_html( $name ) . '!</h3>';
            $html .= '<p class="cugu-already-in-sub">You are logged in as a The CleanUp GreenUp Alliance India member.</p>';
            if ( $dest_url ) {
                $html .= '<p style="margin-top:24px"><a href="' . esc_url( $dest_url )
                       . '" class="cugu-btn cugu-btn-primary">' . $dest_label . '</a></p>';
            }
            $html .= '<p style="margin-top:14px"><a href="'
                   . esc_url( wp_logout_url( get_permalink() ) )
                   . '" class="cugu-muted-link">Log out</a></p>';
            $html .= '</div>';
            return $html;
        }

        /* Not logged in — render the form */
        ob_start();
        include CUGU_PLUGIN_DIR . 'templates/login.php';
        return ob_get_clean();
    }

    /* ══════════════════════════════════════════════════════════
       AJAX: LOGIN
    ══════════════════════════════════════════════════════════ */
    public function handle_login() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );

        $email    = sanitize_email( $_POST['email']    ?? '' );
        $password = $_POST['password'] ?? '';
        $remember = ! empty( $_POST['remember'] );

        if ( empty( $email ) || empty( $password ) ) {
            wp_send_json_error( [ 'message' => 'Please enter your email address and password.' ] );
        }

        if ( ! CUGU_Recaptcha::verify( $_POST['recaptcha_token'] ?? '', 'login' ) ) {
            wp_send_json_error( [ 'message' => 'Security check failed. Please refresh the page and try again.' ] );
        }

        /* Look up user by email */
        $user = get_user_by( 'email', $email );

        if ( ! $user ) {
            /* Don't reveal whether email exists or not — keep message generic */
            wp_send_json_error( [ 'message' => 'The email address or password is incorrect.' ] );
        }

        $result = wp_signon( [
            'user_login'    => $user->user_login,
            'user_password' => $password,
            'remember'      => $remember,
        ], is_ssl() );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( [ 'message' => 'The email address or password is incorrect.' ] );
        }

        /* Determine redirect — all members now have a page */
        $redirect = cugu_get_redirect_for_user( $result->ID );

        cugu_log( 'login', $result->ID, 'User logged in' );

        wp_send_json_success( [
            'message'  => 'Logged in successfully!',
            'redirect' => $redirect,
        ] );
    }

    /* Already logged in — just redirect */
    public function handle_login_already() {
        $user_id  = get_current_user_id();
        $redirect = cugu_get_redirect_for_user( $user_id );
        wp_send_json_success( [ 'redirect' => $redirect ] );
    }

    /* ══════════════════════════════════════════════════════════
       MY PAGE — DYNAMIC MENU INJECTION
    ══════════════════════════════════════════════════════════ */
}
