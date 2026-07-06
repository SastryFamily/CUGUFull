<?php
/**
 * Plugin Name:  CUGU Alliance Members
 * Plugin URI:   https://cleanupgreenup.org
 * Description:  Member registration, organisation pages, updates, documents and admin dashboard for The CleanUp GreenUp Alliance India.
 * Version:      1.2.20
 * Author:       The CleanUp GreenUp Alliance India
 * License:      GPL2
 * Text Domain:  cugu-members
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'CUGU_VERSION', '1.2.20' );
define( 'CUGU_PLUGIN_DIR',   plugin_dir_path( __FILE__ ) );
define( 'CUGU_PLUGIN_URL',   plugin_dir_url( __FILE__ ) );
define( 'CUGU_ADMIN_EMAIL',  'ssastry1111@gmail.com' );

/* ── Includes ─────────────────────────────────────────────── */
require_once CUGU_PLUGIN_DIR . 'includes/class-cugu-form.php';
require_once CUGU_PLUGIN_DIR . 'includes/class-cugu-page.php';
require_once CUGU_PLUGIN_DIR . 'includes/class-cugu-admin.php';
require_once CUGU_PLUGIN_DIR . 'includes/class-cugu-email.php';
require_once CUGU_PLUGIN_DIR . 'includes/class-cugu-login.php';
require_once CUGU_PLUGIN_DIR . 'includes/class-cugu-directory.php';
require_once CUGU_PLUGIN_DIR . 'includes/class-cugu-recaptcha.php';
require_once CUGU_PLUGIN_DIR . 'includes/class-cugu-profile.php';
require_once CUGU_PLUGIN_DIR . 'includes/class-cugu-messaging.php';
require_once CUGU_PLUGIN_DIR . 'includes/class-cugu-archive.php';
require_once CUGU_PLUGIN_DIR . 'includes/class-cugu-my-orgs.php';
require_once CUGU_PLUGIN_DIR . 'includes/class-cugu-my-page.php';

/* ── Activation / Deactivation ────────────────────────────── */
register_activation_hook( __FILE__, 'cugu_activate' );
function cugu_activate() {
    cugu_create_tables();
    cugu_ensure_member_updates_category();
    /* Register org_owner role — subscriber caps + edit_posts so org
       accounts appear in the WP admin post author dropdown */
    if ( ! get_role( 'org_owner' ) ) {
        $caps = get_role( 'subscriber' )->capabilities;
        $caps['edit_posts'] = true;
        add_role( 'org_owner', 'Org Owner', $caps );
    } else {
        get_role( 'org_owner' )->add_cap( 'edit_posts' );
    }
    /* Schedule daily archiving job */
    if ( ! wp_next_scheduled( 'cugu_run_archiving' ) ) {
        wp_schedule_event( time(), 'daily', 'cugu_run_archiving' );
    }
    flush_rewrite_rules();
}

/* Ensure role exists on every load in case it was removed */
add_action( 'init', function() {
    if ( ! get_role( 'org_owner' ) ) {
        $caps = get_role( 'subscriber' )->capabilities;
        $caps['edit_posts'] = true;
        add_role( 'org_owner', 'Org Owner', $caps );
    } else {
        get_role( 'org_owner' )->add_cap( 'edit_posts' );
    }
} );

/* One-time migration: set org_owner role for existing org-type subscribers */
add_action( 'init', 'cugu_migrate_org_roles' );
function cugu_migrate_org_roles() {
    if ( get_option( 'cugu_roles_migrated' ) ) return;
    $org_users = get_users( [
        'meta_key'     => 'cugu_org_type',
        'meta_compare' => 'EXISTS',
        'fields'       => 'all',
    ] );
    foreach ( $org_users as $u ) {
        $type = get_user_meta( $u->ID, 'cugu_org_type', true );
        if ( $type && $type !== 'Individual' && in_array( 'subscriber', (array) $u->roles, true ) ) {
            $u->set_role( 'org_owner' );
        }
    }
    update_option( 'cugu_roles_migrated', '1' );
}

/* Run table creation on every load if DB version is behind */
add_action( 'plugins_loaded', 'cugu_maybe_upgrade_db' );
function cugu_maybe_upgrade_db() {
    if ( get_option( 'cugu_db_version' ) !== CUGU_VERSION ) {
        cugu_create_tables();
        update_option( 'cugu_db_version', CUGU_VERSION );
    }
}

/* Ensure the Member Updates category exists — called on activation and lazily */
function cugu_ensure_member_updates_category() {
    if ( ! get_cat_ID( 'Member Updates' ) ) {
        wp_insert_category( [
            'cat_name'             => 'Member Updates',
            'category_nicename'    => 'member-updates',
            'category_description' => 'Posts submitted by The CleanUp GreenUp Alliance India member organisations.',
        ] );
    }
}

register_deactivation_hook( __FILE__, 'cugu_deactivate' );
function cugu_deactivate() {
    wp_clear_scheduled_hook( 'cugu_run_archiving' );
    flush_rewrite_rules();
}

/* ── Messaging notification helpers ─────────────────────────────────────────
   Standalone functions so they are usable from both CUGU_Messaging methods
   and the cugu_do_archiving() cron function.
──────────────────────────────────────────────────────────────────────────── */

/**
 * Returns all email addresses that should receive messaging notifications
 * for $user_id. Skips internal org-account emails; adds cugu_contact_email
 * for org owners when it differs from their login email.
 */
function cugu_msg_notify_emails( $user_id ) {
    $user = get_userdata( $user_id );
    if ( ! $user ) return [];
    $emails  = [];
    $login   = $user->user_email;
    if ( is_email( $login ) && ! str_ends_with( $login, '@internal.cleanupgreenup.org' ) ) {
        $emails[] = $login;
    }
    $org_type = get_user_meta( $user_id, 'cugu_org_type', true );
    if ( $org_type && $org_type !== 'Individual' ) {
        $contact = get_user_meta( $user_id, 'cugu_contact_email', true );
        if ( $contact && $contact !== $login && is_email( $contact ) ) {
            $emails[] = $contact;
        }
    }
    return $emails;
}

/**
 * Send a messaging notification email and log it via cugu_log_email().
 */
function cugu_msg_send_notify( $to, $subject, $body, $event = 'messaging_notification' ) {
    $from_name  = get_option( 'cugu_from_name',  'The CleanUp GreenUp Alliance India' );
    $from_email = get_option( 'cugu_from_email', get_option( 'admin_email' ) );
    $headers    = [
        'Content-Type: text/plain; charset=UTF-8',
        "From: {$from_name} <{$from_email}>",
    ];
    $sent = wp_mail( $to, $subject, $body, $headers );
    if ( $sent ) {
        cugu_log_email( $to, $subject, $event, 'transactional' );
    }
}

/* ── Archiving cron ───────────────────────────────────────── */
add_action( 'cugu_run_archiving', 'cugu_do_archiving' );
function cugu_do_archiving() {
    global $wpdb;
    $archive_months = (int) get_option( 'cugu_archive_after_months', 3 );
    $delete_months  = (int) get_option( 'cugu_delete_after_months', 12 );
    $admin_email    = get_option( 'cugu_admin_email', CUGU_ADMIN_EMAIL );
    $msgs_url       = get_permalink( get_option( 'cugu_messages_page_id' ) ) ?: home_url( '/messages/' );

    /* ── 1. Archive conversations inactive longer than $archive_months ── */
    $archive_cutoff = date( 'Y-m-d H:i:s',
        strtotime( "-{$archive_months} months", current_time( 'timestamp' ) )
    );

    /* Find threads to archive BEFORE the bulk UPDATE so we can notify participants */
    $to_archive = $wpdb->get_results( $wpdb->prepare(
        "SELECT id, title FROM {$wpdb->prefix}cugu_conversations
         WHERE status = 'active' AND updated_at < %s",
        $archive_cutoff
    ) );

    /* Bulk archive */
    $wpdb->query( $wpdb->prepare(
        "UPDATE {$wpdb->prefix}cugu_conversations
         SET status = 'archived', archived_at = %s
         WHERE status = 'active' AND updated_at < %s",
        current_time( 'mysql' ), $archive_cutoff
    ) );

    /* Notify participants of every newly archived thread */
    foreach ( $to_archive as $conv ) {
        $conv_id    = (int) $conv->id;
        $title      = $conv->title ?: "Thread #{$conv_id}";

        $p_ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT user_id FROM {$wpdb->prefix}cugu_conversation_members
             WHERE conversation_id = %d AND left_at IS NULL",
            $conv_id
        ) );

        $subject = "🗂 Your messaging thread has been archived: \"{$title}\"";
        $body    = "Hi,\n\n"
            . "A messaging thread you were part of on The CleanUp GreenUp Alliance India "
            . "has been automatically archived due to inactivity of more than {$archive_months} months.\n\n"
            . "Thread: \"{$title}\"\n\n"
            . "Archived threads are retained for a further {$delete_months} months, after which "
            . "they are permanently and irrecoverably deleted.\n"
            . "If you wish to continue this conversation, please start a new thread:\n{$msgs_url}\n\n"
            . "— The CleanUp GreenUp Alliance India";

        $sent_to = [];
        foreach ( $p_ids as $uid ) {
            foreach ( cugu_msg_notify_emails( (int) $uid ) as $email ) {
                if ( ! in_array( $email, $sent_to, true ) ) {
                    cugu_msg_send_notify( $email, $subject, $body, 'msg_archived' );
                    $sent_to[] = $email;
                }
            }
        }
        if ( $admin_email && ! in_array( $admin_email, $sent_to, true ) ) {
            cugu_msg_send_notify( $admin_email,
                "[Admin] {$subject}",
                "Participants: " . implode( ', ', array_map( 'absint', $p_ids ) ) . "\n\n" . $body,
                'msg_archived_admin'
            );
        }
    }

    /* ── 2. Permanently delete archived conversations older than $delete_months ── */
    $delete_cutoff = date( 'Y-m-d H:i:s',
        strtotime( "-{$delete_months} months", current_time( 'timestamp' ) )
    );
    $old_convs = $wpdb->get_results( $wpdb->prepare(
        "SELECT id, title FROM {$wpdb->prefix}cugu_conversations
         WHERE status = 'archived' AND archived_at < %s",
        $delete_cutoff
    ) );

    foreach ( $old_convs as $conv_row ) {
        $conv_id = (int) $conv_row->id;
        $title   = $conv_row->title ?: "Thread #{$conv_id}";

        /* Collect participant data BEFORE deletion rows are removed */
        $p_ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT user_id FROM {$wpdb->prefix}cugu_conversation_members
             WHERE conversation_id = %d",
            $conv_id
        ) );

        /* Notify participants of permanent deletion BEFORE actually deleting */
        $subject = "⚠️ Your messaging thread has been permanently deleted: \"{$title}\"";
        $body    = "Hi,\n\n"
            . "A messaging thread you were part of on The CleanUp GreenUp Alliance India "
            . "has been permanently deleted today. It was archived more than {$delete_months} months ago.\n\n"
            . "Thread: \"{$title}\"\n\n"
            . "All messages and attachments in this thread have been irrecoverably removed.\n"
            . "You can start a new conversation at:\n{$msgs_url}\n\n"
            . "— The CleanUp GreenUp Alliance India";

        $sent_to = [];
        foreach ( $p_ids as $uid ) {
            foreach ( cugu_msg_notify_emails( (int) $uid ) as $email ) {
                if ( ! in_array( $email, $sent_to, true ) ) {
                    cugu_msg_send_notify( $email, $subject, $body, 'msg_deleted' );
                    $sent_to[] = $email;
                }
            }
        }
        if ( $admin_email && ! in_array( $admin_email, $sent_to, true ) ) {
            cugu_msg_send_notify( $admin_email,
                "[Admin] {$subject}",
                "Participants: " . implode( ', ', array_map( 'absint', $p_ids ) ) . "\n\n" . $body,
                'msg_deleted_admin'
            );
        }

        /* Delete media attachments from WordPress media library */
        $att_ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT a.attachment_id
             FROM {$wpdb->prefix}cugu_message_attachments a
             INNER JOIN {$wpdb->prefix}cugu_messages m ON m.id = a.message_id
             WHERE m.conversation_id = %d",
            $conv_id
        ) );
        foreach ( $att_ids as $att_id ) {
            wp_delete_attachment( (int) $att_id, true );
        }

        /* Delete all related rows */
        $wpdb->query( $wpdb->prepare(
            "DELETE a FROM {$wpdb->prefix}cugu_message_attachments a
             INNER JOIN {$wpdb->prefix}cugu_messages m ON m.id = a.message_id
             WHERE m.conversation_id = %d",
            $conv_id
        ) );
        $wpdb->delete( $wpdb->prefix . 'cugu_message_reads',        [ 'conversation_id' => $conv_id ], [ '%d' ] );
        $wpdb->delete( $wpdb->prefix . 'cugu_messages',             [ 'conversation_id' => $conv_id ], [ '%d' ] );
        $wpdb->delete( $wpdb->prefix . 'cugu_conversation_members',  [ 'conversation_id' => $conv_id ], [ '%d' ] );
        $wpdb->delete( $wpdb->prefix . 'cugu_conversations',         [ 'id' => $conv_id ],              [ '%d' ] );

        cugu_log( 'messaging', null, "Permanently deleted archived conversation #{$conv_id}" );
    }

    /* 3. Clean up transactional email logs older than retention period */
    $email_retain_months = (int) get_option( 'cugu_email_log_retain_months', 12 );
    $email_cutoff = date( 'Y-m-d H:i:s',
        strtotime( "-{$email_retain_months} months", current_time( 'timestamp' ) )
    );
    $wpdb->query( $wpdb->prepare(
        "DELETE FROM {$wpdb->prefix}cugu_email_logs
         WHERE type = 'transactional' AND sent_at < %s",
        $email_cutoff
    ) );

    /* 4. Keep only last N update notification runs */
    $keep_runs = max( 1, (int) get_option( 'cugu_email_log_keep_runs', 3 ) );
    $run_ids = $wpdb->get_col(
        "SELECT DISTINCT run_id FROM {$wpdb->prefix}cugu_email_logs
         WHERE type = 'update' AND run_id IS NOT NULL
         ORDER BY run_id DESC"
    );
    if ( count( $run_ids ) > $keep_runs ) {
        $old_runs     = array_slice( $run_ids, $keep_runs );
        $placeholders = implode( ',', array_fill( 0, count( $old_runs ), '%s' ) );
        $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}cugu_email_logs
             WHERE type = 'update' AND run_id IN ($placeholders)",
            $old_runs
        ) );
    }
}

/* ── DB Table ─────────────────────────────────────────────── */
function cugu_create_tables() {
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    /* Logs */
    dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}cugu_logs (
        id          bigint(20)   NOT NULL AUTO_INCREMENT,
        log_time    datetime     DEFAULT CURRENT_TIMESTAMP,
        log_type    varchar(60)  NOT NULL,
        user_id     bigint(20)   DEFAULT NULL,
        message     text         NOT NULL,
        data        longtext     DEFAULT NULL,
        PRIMARY KEY (id),
        KEY log_type (log_type),
        KEY user_id  (user_id)
    ) $charset_collate;" );

    /* Conversations */
    dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}cugu_conversations (
        id          bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        title       varchar(255)        NOT NULL DEFAULT '',
        created_by  bigint(20) UNSIGNED NOT NULL,
        created_at  datetime            NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at  datetime            NOT NULL DEFAULT CURRENT_TIMESTAMP,
        status      varchar(20)         NOT NULL DEFAULT 'active',
        archived_at datetime                     DEFAULT NULL,
        PRIMARY KEY (id),
        KEY created_by (created_by),
        KEY updated_at (updated_at),
        KEY status (status)
    ) $charset_collate;" );

    /* Conversation members */
    dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}cugu_conversation_members (
        id              bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        conversation_id bigint(20) UNSIGNED NOT NULL,
        user_id         bigint(20) UNSIGNED NOT NULL,
        joined_at       datetime            NOT NULL DEFAULT CURRENT_TIMESTAMP,
        left_at         datetime                     DEFAULT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY conv_user (conversation_id, user_id),
        KEY user_id (user_id)
    ) $charset_collate;" );

    /* Messages */
    dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}cugu_messages (
        id              bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        conversation_id bigint(20) UNSIGNED NOT NULL,
        sender_id       bigint(20) UNSIGNED NOT NULL,
        body            text                NOT NULL,
        created_at      datetime            NOT NULL DEFAULT CURRENT_TIMESTAMP,
        is_deleted      tinyint(1)          NOT NULL DEFAULT 0,
        PRIMARY KEY (id),
        KEY conversation_id (conversation_id),
        KEY sender_id (sender_id)
    ) $charset_collate;" );

    /* Read receipts */
    dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}cugu_message_reads (
        id              bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        conversation_id bigint(20) UNSIGNED NOT NULL,
        user_id         bigint(20) UNSIGNED NOT NULL,
        last_read_at    datetime            NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY conv_user (conversation_id, user_id)
    ) $charset_collate;" );

    /* Message attachments */
    dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}cugu_message_attachments (
        id            bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        message_id    bigint(20) UNSIGNED NOT NULL,
        attachment_id bigint(20) UNSIGNED NOT NULL,
        file_type     varchar(20)         NOT NULL DEFAULT 'image',
        filename      varchar(255)        NOT NULL DEFAULT '',
        PRIMARY KEY (id),
        KEY message_id (message_id)
    ) $charset_collate;" );

    dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}cugu_email_logs (
        id       bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        sent_at  datetime            NOT NULL DEFAULT CURRENT_TIMESTAMP,
        type     varchar(20)         NOT NULL DEFAULT 'transactional',
        event    varchar(60)         NOT NULL DEFAULT '',
        to_email varchar(200)        NOT NULL DEFAULT '',
        subject  varchar(500)        NOT NULL DEFAULT '',
        run_id   varchar(80)                  DEFAULT NULL,
        PRIMARY KEY (id),
        KEY type_sent (type, sent_at),
        KEY run_id    (run_id)
    ) $charset_collate;" );
}

/* ── Helper: log email sent ───────────────────────────────── */
function cugu_log_email( $to, $subject, $event, $type = 'transactional', $run_id = null ) {
    global $wpdb;
    $wpdb->insert(
        "{$wpdb->prefix}cugu_email_logs",
        [
            'sent_at'  => current_time( 'mysql' ),
            'type'     => $type,
            'event'    => $event,
            'to_email' => $to,
            'subject'  => $subject,
            'run_id'   => $run_id,
        ],
        [ '%s', '%s', '%s', '%s', '%s', '%s' ]
    );
}

/* ── Helper: log ──────────────────────────────────────────── */
function cugu_log( $type, $user_id, $message, $data = null ) {
    global $wpdb;
    // Always log registration, profile changes, errors; rest only in debug mode
    $always_log = [ 'registration', 'settings_updated', 'password_reset', 'update_posted', 'error' ];
    if ( ! in_array( $type, $always_log ) && ! get_option( 'cugu_debug_mode' ) ) return;
    $wpdb->insert(
        "{$wpdb->prefix}cugu_logs",
        [
            'log_type' => $type,
            'user_id'  => $user_id ?: null,
            'message'  => $message,
            'data'     => $data ? wp_json_encode( $data ) : null,
        ],
        [ '%s', '%d', '%s', '%s' ]
    );
}

/* ── Enqueue front-end assets ─────────────────────────────── */
add_action( 'wp_enqueue_scripts', 'cugu_enqueue_scripts' );
function cugu_enqueue_scripts() {
    wp_enqueue_style(
        'cugu-style',
        CUGU_PLUGIN_URL . 'assets/cugu-style.css',
        [],
        CUGU_VERSION
    );

    /* Quill rich text editor — loaded on all front-end pages (small footprint),
       initialised in JS only when the update form is present */
    wp_enqueue_style(
        'quill-snow',
        'https://cdnjs.cloudflare.com/ajax/libs/quill/1.3.7/quill.snow.min.css',
        [],
        '1.3.7'
    );
    wp_enqueue_script(
        'quill',
        'https://cdnjs.cloudflare.com/ajax/libs/quill/1.3.7/quill.min.js',
        [],
        '1.3.7',
        true
    );

    wp_enqueue_script(
        'cugu-script',
        CUGU_PLUGIN_URL . 'assets/cugu-script.js',
        [ 'jquery', 'quill' ],
        CUGU_VERSION,
        true
    );

    $site_key = get_option( 'cugu_recaptcha_site_key', '' );
    if ( $site_key ) {
        /* Only load reCAPTCHA on pages that actually have a form shortcode
           — avoids the badge appearing site-wide on every page */
        global $post;
        $form_shortcodes = [ 'cugu_register', 'cugu_login', 'cugu_complete_profile' ];
        $needs_recaptcha  = false;
        if ( is_a( $post, 'WP_Post' ) ) {
            foreach ( $form_shortcodes as $sc ) {
                if ( has_shortcode( $post->post_content, $sc ) ) {
                    $needs_recaptcha = true;
                    break;
                }
            }
        }
        if ( $needs_recaptcha ) {
            wp_enqueue_script(
                'google-recaptcha',
                'https://www.google.com/recaptcha/api.js?render=' . esc_attr( $site_key ),
                [],
                null,
                true
            );
        }
    }

    wp_localize_script( 'cugu-script', 'cuguAjax', [
        'ajaxurl'          => admin_url( 'admin-ajax.php' ),
        'nonce'            => wp_create_nonce( 'cugu_nonce' ),
        'loginUrl'         => wp_login_url( get_permalink() ),
        'recaptchaSiteKey' => $site_key,
    ] );
}

/* ── Ownership helper ─────────────────────────────────────── */
/**
 * Returns true if $user_id is the owner of $org_user_id.
 * Ownership means: the user IS the org account, OR the org account
 * has cugu_managed_by pointing to this user, OR the user is admin.
 */
function cugu_user_owns_org( $user_id, $org_user_id ) {
    if ( (int) $user_id === (int) $org_user_id ) return true;
    $managed_by = (int) get_user_meta( $org_user_id, 'cugu_managed_by', true );
    if ( $managed_by && $managed_by === (int) $user_id ) return true;
    return false;
}

/**
 * Returns the correct post-login redirect URL for a user:
 * - Individuals → their own org page
 * - Single org owner → their org page
 * - Multi-org owner / admin with orgs → My Orgs page
 * - Admin with no orgs → home
 */
function cugu_get_redirect_for_user( $user_id ) {
    $org_type = get_user_meta( $user_id, 'cugu_org_type', true );

    /* Individuals → My Page if configured, else their org page */
    if ( $org_type === 'Individual' ) {
        $my_page = get_option( 'cugu_my_page_page_id' );
        if ( $my_page ) return get_permalink( $my_page );
        $page_id = get_user_meta( $user_id, 'cugu_page_id', true );
        return $page_id ? get_permalink( $page_id ) : home_url();
    }

    /*
     * All org owners → My Orgs page.
     * This is their management hub regardless of how many orgs they have.
     * Individual org pages (with [cugu_org_page]) are public-only.
     */
    $my_orgs_page = get_option( 'cugu_my_orgs_page_id' );
    if ( $my_orgs_page ) return get_permalink( $my_orgs_page );

    return home_url();
}

/* ── Areas of Focus master list ───────────────────────────── */
function cugu_areas_of_focus_list() {
    return [
        'Water Bodies' => [
            'Beaches & Shorelines',
            'Rivers & Riverbanks',
            'Lakes & Ponds',
            'Mangroves & Wetlands',
            'Canals & Drainage Areas',
        ],
        'Urban Areas' => [
            'Streets & Neighbourhoods',
            'Public Parks & Green Spaces',
            'Schools & Playgrounds',
            'Parking Areas & Public Transport Stations',
            'Public Buildings',
        ],
        'Natural Areas' => [
            'Forests & Woodland',
            'Mountains & Hillsides',
            'Nature Reserves & Hiking Trails',
        ],
        'Indoor & Heritage' => [
            'Public Restrooms & Lobbies',
            'Historical Sites',
        ],
        'Marine' => [
            'Ocean Cleanup',
        ],
        'Activities' => [
            'Garbage Collection & Sorting',
            'Replanting & Gardening',
            'Revitalising Public Walls',
        ],
    ];
}

/* ── Unsubscribe handler ──────────────────────────────── */
add_action( 'init', 'cugu_handle_unsubscribe' );
function cugu_handle_unsubscribe() {
    if ( ! isset( $_GET['cugu_unsub'] ) ) return;

    $user_id = absint( $_GET['cugu_unsub'] );
    $token   = sanitize_text_field( $_GET['token'] ?? '' );
    $email   = new CUGU_Email();

    if ( ! $user_id || ! $token || ! hash_equals( $email->get_unsubscribe_token( $user_id ), $token ) ) {
        wp_die( 'Invalid or expired unsubscribe link.', 'Unsubscribe Error', [ 'response' => 400 ] );
    }

    $already = get_user_meta( $user_id, 'cugu_email_unsubscribed', true );
    if ( ! $already ) {
        update_user_meta( $user_id, 'cugu_email_unsubscribed', '1' );
        cugu_log( 'unsubscribed', $user_id, 'User unsubscribed from update notifications' );
    }

    /* Show confirmation page */
    $resubscribe_url = '';
    $org_type = get_user_meta( $user_id, 'cugu_org_type', true );
    if ( $org_type === 'Individual' ) {
        $p = get_option( 'cugu_my_page_page_id' );
        $resubscribe_url = $p ? get_permalink( $p ) : '';
    } else {
        $p = get_option( 'cugu_my_orgs_page_id' );
        $resubscribe_url = $p ? get_permalink( $p ) : '';
    }

    $msg = $already
        ? 'You were already unsubscribed from The CleanUp GreenUp Alliance India update notifications.'
        : 'You have been unsubscribed from The CleanUp GreenUp Alliance India update notifications.';
    $resub = $resubscribe_url
        ? '<p>Changed your mind? <a href="' . esc_url( $resubscribe_url ) . '">Re-subscribe from your account settings.</a></p>'
        : '';

    wp_die(
        '<p>' . esc_html( $msg ) . '</p>' . $resub,
        'Unsubscribed — The CleanUp GreenUp Alliance India',
        [ 'response' => 200 ]
    );
}


add_action( 'after_setup_theme', 'cugu_hide_admin_bar_for_non_admins' );
function cugu_hide_admin_bar_for_non_admins() {
    if ( ! current_user_can( 'manage_options' ) ) {
        show_admin_bar( false );
    }
}

/* ── Global page title hide ───────────────────────────────── */
add_action( 'wp_head', 'cugu_hide_all_page_titles' );
function cugu_hide_all_page_titles() {
    if ( ! is_page() ) return;
    echo '<style>'
       . '.entry-title,.page-title,.page-header h1,'
       . '.wp-block-post-title,.ast-page-title{'
       . 'display:none!important}'
       . '</style>' . "\n";
}

/* ── Social login detection ───────────────────────────────── */
/*
 * We use template_redirect instead of wp_login because Nextend Social Login
 * does its own redirect after authentication and does not reliably trigger
 * the wp_login action hook in a way that allows us to intercept it.
 * template_redirect fires on every front-end page load, so it catches the
 * user wherever NSL drops them after the OAuth callback.
 */
add_action( 'template_redirect', 'cugu_redirect_incomplete_social_users' );
function cugu_redirect_incomplete_social_users() {
    if ( ! is_user_logged_in() ) return;
    if ( current_user_can( 'manage_options' ) ) return; /* WP admins never need profiling */

    $user_id  = get_current_user_id();
    $org_type = get_user_meta( $user_id, 'cugu_org_type', true );
    if ( $org_type ) return; /* Profile already complete — nothing to do */

    /*
     * Only intercept social login users. Nextend Social Login writes
     * nsl_user_avatar_md5 on every social login account — this is the
     * confirmed meta key on this installation. Email-registered users
     * always have cugu_org_type set during registration so they never
     * reach this point. Non-CUI WordPress users (admins etc.) who lack
     * nsl_user_avatar_md5 are left alone.
     */
    if ( ! get_user_meta( $user_id, 'nsl_user_avatar_md5', true ) ) return;

    $complete_page = get_option( 'cugu_complete_profile_page_id' );
    if ( ! $complete_page ) return;

    /* Avoid an infinite redirect loop if already on the complete profile page */
    if ( is_page( $complete_page ) ) return;

    wp_safe_redirect( get_permalink( $complete_page ) );
    exit;
}

/* ── Leave membership AJAX ────────────────────────────────── */
add_action( 'wp_ajax_cugu_leave_membership', 'cugu_handle_leave_membership' );
function cugu_handle_leave_membership() {
    check_ajax_referer( 'cugu_nonce', 'nonce' );
    if ( ! is_user_logged_in() ) {
        wp_send_json_error( [ 'message' => 'Not logged in.' ] );
    }

    $user_id = get_current_user_id();
    $reason  = sanitize_textarea_field( $_POST['reason'] ?? '' );

    cugu_deactivate_member( $user_id, $reason, 'self' );
    wp_logout();

    wp_send_json_success( [ 'message' => 'Your membership has been removed.' ] );
}

/* ── Shared deactivation helper ───────────────────────────── */
function cugu_deactivate_member( $user_id, $reason, $by = 'admin' ) {
    update_user_meta( $user_id, 'cugu_status',       'inactive' );
    update_user_meta( $user_id, 'cugu_leave_reason', $reason );
    update_user_meta( $user_id, 'cugu_leave_date',   current_time( 'mysql' ) );
    update_user_meta( $user_id, 'cugu_leave_by',     $by );

    /* Unpublish org page if exists */
    $page_id = get_user_meta( $user_id, 'cugu_page_id', true );
    if ( $page_id ) {
        wp_update_post( [ 'ID' => $page_id, 'post_status' => 'draft' ] );
    }

    cugu_log( 'membership_removed', $user_id,
        'Membership removed by ' . $by . '. Reason: ' . ( $reason ?: 'none given' ) );
}


add_action( 'init', 'cugu_register_taxonomies' );
function cugu_register_taxonomies() {

    $common = [
        'public'             => true,
        'show_ui'            => true,
        'show_in_rest'       => true,
        'hierarchical'       => false,
        'show_admin_column'  => true,
    ];

    register_taxonomy( 'cugu_organisation', 'post', array_merge( $common, [
        'labels'  => [
            'name'          => 'CUGU Organisations',
            'singular_name' => 'Organisation',
            'search_items'  => 'Search Organisations',
            'all_items'     => 'All Organisations',
        ],
        'rewrite' => [ 'slug' => 'organisation' ],
    ] ) );

    register_taxonomy( 'cugu_location', 'post', array_merge( $common, [
        'labels'  => [
            'name'          => 'CUGU Locations',
            'singular_name' => 'Location',
            'search_items'  => 'Search Locations',
            'all_items'     => 'All Locations',
        ],
        'rewrite' => [ 'slug' => 'location' ],
    ] ) );

    /* Migrate any legacy cui_organisation / cui_location terms to cugu_ taxonomies */
    cugu_migrate_taxonomies();
}

function cugu_migrate_taxonomies() {
    global $wpdb;
    static $done = false;
    if ( $done ) return;
    $done = true;

    foreach ( [ 'organisation', 'location' ] as $type ) {
        $old_tax  = "cui_{$type}";
        $new_tax  = "cugu_{$type}";

        /* Get all term_taxonomy rows for the old taxonomy */
        $old_rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT tt.term_taxonomy_id, tt.term_id FROM {$wpdb->term_taxonomy} tt
             WHERE tt.taxonomy = %s",
            $old_tax
        ) );
        if ( empty( $old_rows ) ) continue;

        foreach ( $old_rows as $row ) {
            /* Get the term name */
            $term_name = $wpdb->get_var( $wpdb->prepare(
                "SELECT name FROM {$wpdb->terms} WHERE term_id = %d", $row->term_id
            ) );
            if ( ! $term_name ) continue;

            /* Insert or get matching term in new taxonomy */
            $new_tt = $wpdb->get_var( $wpdb->prepare(
                "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy}
                 WHERE term_id = %d AND taxonomy = %s",
                $row->term_id, $new_tax
            ) );
            if ( ! $new_tt ) {
                $wpdb->insert( $wpdb->term_taxonomy, [
                    'term_id'  => $row->term_id,
                    'taxonomy' => $new_tax,
                    'count'    => 0,
                ], [ '%d', '%s', '%d' ] );
                $new_tt = $wpdb->insert_id;
            }

            /* Move all object relationships from old to new */
            $wpdb->query( $wpdb->prepare(
                "UPDATE IGNORE {$wpdb->term_relationships}
                 SET term_taxonomy_id = %d
                 WHERE term_taxonomy_id = %d",
                $new_tt, $row->term_taxonomy_id
            ) );

            /* Delete old term_taxonomy row */
            $wpdb->delete( $wpdb->term_taxonomy,
                [ 'term_taxonomy_id' => $row->term_taxonomy_id ], [ '%d' ] );
        }

        /* Recount */
        wp_update_term_count_now(
            wp_list_pluck( $wpdb->get_results(
                $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $new_tax )
            ), 'term_taxonomy_id' ),
            $new_tax
        );
    }
}

/* ── Boot ─────────────────────────────────────────────────── */
add_action( 'plugins_loaded', 'cugu_init' );
function cugu_init() {
    new CUGU_Form();
    new CUGU_Page();
    new CUGU_Admin();
    new CUGU_Email();
    new CUGU_Login();
    new CUGU_Directory();
    new CUGU_Profile();
    new CUGU_Messaging();
    new CUGU_My_Orgs();
    new CUGU_Archive();
    new CUGU_My_Page();
}
