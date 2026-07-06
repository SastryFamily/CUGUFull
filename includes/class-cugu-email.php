<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CUGU_Email {

    public function __construct() {
        add_action( 'cugu_registration_complete', [ $this, 'on_registration'           ], 10, 3 );
        add_action( 'cugu_registration_complete', [ $this, 'notify_new_org_to_members' ], 20, 3 );
        add_action( 'cugu_settings_updated',      [ $this, 'on_settings_updated'       ], 10, 1 );
        add_action( 'cugu_org_created_by_admin',  [ $this, 'on_admin_org_created'      ], 10, 2 );
        add_action( 'cugu_account_deleted',       [ $this, 'on_account_deleted'        ], 10, 3 );
        add_action( 'transition_post_status',     [ $this, 'on_update_published'       ], 10, 3 );
    }

    /* ══════════════════════════════════════════════════════════
       REGISTRATION (standard + social login)
    ══════════════════════════════════════════════════════════ */
    public function on_registration( $user_id, $data, $page_id ) {
        $admin_email = get_option( 'cugu_admin_email', CUGU_ADMIN_EMAIL );
        $user        = get_userdata( $user_id );

        /* Normalise $data — profile completion passes cugu_* prefixed meta */
        if ( isset( $data['cugu_org_type'] ) ) {
            $data = [
                'email'     => $user->user_email,
                'org_type'  => $data['cugu_org_type'],
                'org_name'  => $data['cugu_org_name']  ?? '',
                'location'  => $data['cugu_location']  ?? '',
                'mobile'    => $data['cugu_mobile']     ?? '',
                'first_name'=> $user->first_name,
                'last_name' => $user->last_name,
            ];
        }

        $is_individual = $data['org_type'] === 'Individual';
        $name     = $is_individual
            ? trim( ( $data['first_name'] ?? '' ) . ' ' . ( $data['last_name'] ?? '' ) )
            : ( $data['org_name'] ?? '' );
        $name     = $name ?: $user->display_name;
        $page_url = $page_id ? get_permalink( $page_id ) : '';

        /* Welcome email to new member */
        $this->send( $data['email'], 'Welcome to The CleanUp GreenUp Alliance India!',
            $this->welcome_body( $name, $data['org_type'], $page_url ), 'registration' );

        /* Notification to admin */
        $subject = 'New Registration: ' . $name . ' (' . $data['org_type'] . ')';
        $body    = $this->admin_registration_body( $name, $data, $page_url );
        $this->send( $admin_email, $subject, $body, 'registration_admin' );

        /* Extra admin emails */
        $extra = get_option( 'cugu_extra_admin_emails', '' );
        if ( $extra ) {
            foreach ( explode( ',', $extra ) as $extra_email ) {
                $extra_email = trim( $extra_email );
                if ( is_email( $extra_email ) && $extra_email !== $admin_email ) {
                    $this->send( $extra_email, $subject, $body, 'registration_admin' );
                }
            }
        }
    }

    /* ══════════════════════════════════════════════════════════
       SETTINGS UPDATED (member saves own profile OR admin saves for them)
    ══════════════════════════════════════════════════════════ */
    public function on_settings_updated( $user_id ) {
        $user     = get_userdata( $user_id );
        $org_type = get_user_meta( $user_id, 'cugu_org_type', true );
        $name     = $org_type === 'Individual'
            ? $user->display_name
            : get_user_meta( $user_id, 'cugu_org_name', true );

        /* Only email if the user has a real email (managed org accounts use internal emails) */
        $real_email = $user->user_email;
        $is_internal = strpos( $real_email, '@internal.cleanupgreenup.org' ) !== false;

        if ( ! $is_internal ) {
            $this->send(
                $real_email,
                'Your The CleanUp GreenUp Alliance India profile has been updated',
                "Dear {$name},\n\n"
                . "Your The CleanUp GreenUp Alliance India profile was updated on " . current_time( 'd M Y H:i' ) . ".\n\n"
                . "If you did not make this change, please contact us at "
                . get_option( 'cugu_admin_email', CUGU_ADMIN_EMAIL ) . ".\n\n"
                . "Team The CleanUp GreenUp Alliance India\nhttps://cleanupgreenup.org",
                'settings_updated'
            );
        } else {
            /* For managed org accounts, email the public contact email instead */
            $contact_email = get_user_meta( $user_id, 'cugu_contact_email', true );
            if ( $contact_email ) {
                $this->send(
                    $contact_email,
                    'Your organisation profile on The CleanUp GreenUp Alliance India has been updated',
                    "Dear {$name},\n\n"
                    . "Your organisation's profile on The CleanUp GreenUp Alliance India was updated on "
                    . current_time( 'd M Y H:i' ) . ".\n\n"
                    . "If you did not expect this change, please contact us at "
                    . get_option( 'cugu_admin_email', CUGU_ADMIN_EMAIL ) . ".\n\n"
                    . "Team The CleanUp GreenUp Alliance India\nhttps://cleanupgreenup.org",
                'settings_updated'
                );
            }
        }

        /* Admin notification */
        $admin_email = get_option( 'cugu_admin_email', CUGU_ADMIN_EMAIL );
        $this->send(
            $admin_email,
            'Profile updated: ' . $name,
            "Profile updated for: {$name}\n"
            . "Email: {$real_email}\n"
            . "Time: " . current_time( 'd M Y H:i' ),
            'settings_updated_admin'
        );
    }

    /* ══════════════════════════════════════════════════════════
       ADMIN CREATES ORG (on behalf of requester)
    ══════════════════════════════════════════════════════════ */
    public function on_admin_org_created( $org_user_id, $created_by_id ) {
        $admin_email   = get_option( 'cugu_admin_email', CUGU_ADMIN_EMAIL );
        $org_name      = get_user_meta( $org_user_id, 'cugu_org_name',      true );
        $contact_name  = get_user_meta( $org_user_id, 'cugu_contact_name',  true );
        $contact_email = get_user_meta( $org_user_id, 'cugu_contact_email', true );
        $location      = get_user_meta( $org_user_id, 'cugu_location',      true );
        $org_type      = get_user_meta( $org_user_id, 'cugu_org_type',      true );
        $page_id       = get_user_meta( $org_user_id, 'cugu_page_id',       true );
        $page_url      = $page_id ? get_permalink( $page_id ) : '';
        $creator       = get_userdata( $created_by_id );
        $my_orgs_url   = get_option( 'cugu_my_orgs_page_id' )
                         ? get_permalink( get_option( 'cugu_my_orgs_page_id' ) ) : home_url();

        /* Admin confirmation */
        $this->send(
            $admin_email,
            'Org created: ' . $org_name,
            "Organisation created by: {$creator->display_name}\n"
            . "Org name:    {$org_name}\n"
            . "Type:        {$org_type}\n"
            . "Location:    {$location}\n"
            . "Contact:     {$contact_name} <{$contact_email}>\n"
            . ( $page_url ? "Page URL:    {$page_url}\n" : '' )
            . "Time:        " . current_time( 'd M Y H:i' ),
            'org_created_admin'
        );

        /* Notification to org contact if email provided */
        if ( $contact_email ) {
            $this->send(
                $contact_email,
                "Your organisation \"{$org_name}\" has been registered on The CleanUp GreenUp Alliance India",
                "Dear {$contact_name},\n\n"
                . "Your organisation \"{$org_name}\" has been registered on The CleanUp GreenUp Alliance India "
                . "by our team.\n\n"
                . ( $page_url ? "Your public page is now live at:\n{$page_url}\n\n" : '' )
                . "To manage your organisation, register or log in at:\n{$my_orgs_url}\n\n"
                . "If you did not expect this registration, please contact us at "
                . $admin_email . ".\n\n"
                . "Team The CleanUp GreenUp Alliance India\nhttps://cleanupgreenup.org",
                'org_created_contact'
            );
        }
    }

    /* ══════════════════════════════════════════════════════════
       ACCOUNT DELETED
    ══════════════════════════════════════════════════════════ */
    public function on_account_deleted( $name, $email, $type ) {
        $admin_email = get_option( 'cugu_admin_email', CUGU_ADMIN_EMAIL );
        $is_internal = strpos( $email, '@internal.cleanupgreenup.org' ) !== false;

        /* Farewell to member (skip internal org accounts) */
        if ( ! $is_internal && is_email( $email ) ) {
            $this->send(
                $email,
                'Your The CleanUp GreenUp Alliance India account has been removed',
                "Dear {$name},\n\n"
                . "Your The CleanUp GreenUp Alliance India {$type} account has been successfully deleted as requested.\n\n"
                . "All your data has been removed from our platform. "
                . "If this was done in error, please contact us at {$admin_email}.\n\n"
                . "Thank you for being part of the clean-up movement. We hope to see you again!\n\n"
                . "Team The CleanUp GreenUp Alliance India\nhttps://cleanupgreenup.org",
                'settings_updated'
            );
        } else {
            /* For managed org accounts, email the contact email */
            // (contact_email is passed as the $email param for org accounts)
        }

        /* Admin notification */
        $this->send(
            $admin_email,
            'Account deleted: ' . $name . ' (' . $type . ')',
            "Account deleted on The CleanUp GreenUp Alliance India\n"
            . "Name:  {$name}\n"
            . "Email: {$email}\n"
            . "Type:  {$type}\n"
            . "Time:  " . current_time( 'd M Y H:i' )
        );
    }


    /* ══════════════════════════════════════════════════════════
       MEMBER UPDATE PUBLISHED — notify all members
    ══════════════════════════════════════════════════════════ */
    public function on_update_published( $new_status, $old_status, $post ) {
        /* Only fire when transitioning TO published */
        if ( $new_status !== 'publish' || $old_status === 'publish' ) return;

        /* Only CUI member update posts */
        if ( ! get_post_meta( $post->ID, '_cugu_member_update', true ) ) return;

        /* Only send once per post */
        if ( get_post_meta( $post->ID, '_cugu_update_notified', true ) ) return;
        update_post_meta( $post->ID, '_cugu_update_notified', '1' );

        /* Author details */
        $author_id   = $post->post_author;
        $org_type    = get_user_meta( $author_id, 'cugu_org_type', true );
        $author_name = ( $org_type && $org_type !== 'Individual' )
            ? get_user_meta( $author_id, 'cugu_org_name', true )
            : get_userdata( $author_id )->display_name;

        /* Post details */
        $post_url    = get_permalink( $post->ID );
        $post_title  = $post->post_title;
        $excerpt     = $post->post_excerpt
            ? $post->post_excerpt
            : wp_trim_words( wp_strip_all_tags( $post->post_content ), 40, '…' );
        $thumb_url   = get_the_post_thumbnail_url( $post->ID, 'medium' );

        $subject = 'Update from The CleanUp GreenUp Alliance India member — ' . $author_name;

        /* HTML body */
        $thumb_html = $thumb_url
            ? '<p><a href="' . esc_url( $post_url ) . '"><img src="' . esc_url( $thumb_url )
              . '" alt="' . esc_attr( $post_title ) . '" style="max-width:100%;height:auto;border-radius:8px;margin-bottom:16px"></a></p>'
            : '';

        $html_body = '<!DOCTYPE html><html><body style="font-family:sans-serif;max-width:600px;margin:0 auto;color:#0F2F2F">'
            . '<div style="background:#0F2F2F;padding:20px 28px;border-radius:8px 8px 0 0">'
            . '<h2 style="color:#fff;margin:0;font-size:1.1rem">Update from The CleanUp GreenUp Alliance India member</h2>'
            . '</div>'
            . '<div style="padding:24px 28px;border:1px solid #dde8e3;border-top:none;border-radius:0 0 8px 8px">'
            . $thumb_html
            . '<h3 style="margin:0 0 6px;font-size:1.2rem"><a href="' . esc_url( $post_url ) . '" style="color:#0F2F2F;text-decoration:none">' . esc_html( $post_title ) . '</a></h3>'
            . '<p style="margin:0 0 12px;font-size:.85rem;color:#2E9E6F;font-weight:600">By ' . esc_html( $author_name ) . '</p>'
            . '<p style="margin:0 0 20px;line-height:1.6;color:#3a5a50">' . esc_html( $excerpt ) . '</p>'
            . '<a href="' . esc_url( $post_url ) . '" style="background:#2E9E6F;color:#fff;padding:10px 22px;border-radius:20px;text-decoration:none;font-weight:600;font-size:.9rem">Read the full update →</a>'
            . '<hr style="margin:28px 0;border:none;border-top:1px solid #dde8e3">'
            . '<p style="font-size:.78rem;color:#8aab9e;margin:0">You are receiving this because you are a registered member of The CleanUp GreenUp Alliance India. '
            . '<a href="' . home_url() . '" style="color:#2E9E6F">cleanupgreenup.org</a></p>'
            . '</div></body></html>';

        /* Plain text fallback */
        $text_body = "Update from The CleanUp GreenUp Alliance India member\n"
            . str_repeat( '-', 40 ) . "\n\n"
            . "{$post_title}\n"
            . "By {$author_name}\n\n"
            . "{$excerpt}\n\n"
            . "Read the full update:\n{$post_url}\n\n"
            . "---\ncleanupgreenup.org";

        /* Generate a run_id for this broadcast */
        $run_id = 'post_' . $post->ID . '_' . current_time( 'timestamp' );

        /* Collect all member emails — skip unsubscribed */
        $members = get_users( [
            'meta_key'     => 'cugu_org_type',
            'meta_compare' => 'EXISTS',
            'number'       => -1,
            'fields'       => 'all',
        ] );

        $from_name  = get_option( 'cugu_from_name',  'The CleanUp GreenUp Alliance India' );
        $from_email = get_option( 'cugu_from_email', get_option( 'admin_email' ) );
        $headers    = [
            'Content-Type: text/html; charset=UTF-8',
            "From: {$from_name} <{$from_email}>",
        ];

        $sent = 0;
        foreach ( $members as $member ) {
            /* Skip unsubscribed members */
            if ( get_user_meta( $member->ID, 'cugu_email_unsubscribed', true ) ) continue;

            $is_internal = strpos( $member->user_email, '@internal.cleanupgreenup.org' ) !== false;
            $email = $is_internal
                ? get_user_meta( $member->ID, 'cugu_contact_email', true )
                : $member->user_email;
            if ( ! is_email( $email ) ) continue;

            /* Add personalised unsubscribe link to this member's copy */
            $unsub_url      = $this->get_unsubscribe_url( $member->ID );
            $org_type_m     = get_user_meta( $member->ID, 'cugu_org_type', true );
            $settings_page  = $org_type_m === 'Individual'
                ? ( get_option( 'cugu_my_page_page_id' ) ? get_permalink( get_option( 'cugu_my_page_page_id' ) ) : '' )
                : ( get_option( 'cugu_my_orgs_page_id' ) ? get_permalink( get_option( 'cugu_my_orgs_page_id' ) ) : '' );
            $settings_label = $org_type_m === 'Individual' ? 'My Page' : 'My Orgs';
            $resub_line = $settings_page
                ? ' You can resubscribe anytime from the Settings tab in <a href="' . esc_url( $settings_page ) . '" style="color:#8aab9e">' . $settings_label . '</a>.'
                : ' You can resubscribe anytime from the Settings tab in your account.';
            $unsub_line = '<p style="font-size:.72rem;color:#8aab9e;margin:8px 0 0;font-style:italic">'
                . '<a href="' . esc_url( $unsub_url ) . '" style="color:#8aab9e">Unsubscribe from update notifications</a>.'
                . $resub_line
                . '</p>';
            $personalised = str_replace(
                '<p style="font-size:.78rem;color:#8aab9e;margin:0">You are receiving this',
                $unsub_line . '<p style="font-size:.78rem;color:#8aab9e;margin:0">You are receiving this',
                $html_body
            );

            $ok = wp_mail( $email, $subject, $personalised, $headers );
            if ( $ok ) {
                cugu_log_email( $email, $subject, 'update_notification', 'update', $run_id );
                $sent++;
            }
        }

        cugu_log( 'update_notification', $author_id,
            "Sent update notification for post #{$post->ID} to {$sent} members" );

        /* Also notify admin */
        $admin_email = get_option( 'cugu_admin_email', CUGU_ADMIN_EMAIL );
        $admin_headers = [
            'Content-Type: text/html; charset=UTF-8',
            "From: {$from_name} <{$from_email}>",
        ];
        wp_mail( $admin_email, $subject, $html_body, $admin_headers );
        cugu_log_email( $admin_email, $subject, 'update_notification_admin', 'transactional', null );
    }

    /* ══════════════════════════════════════════════════════════
       HELPERS
    ══════════════════════════════════════════════════════════ */
    private function send( $to, $subject, $body, $event = 'transactional', $run_id = null ) {
        $from_name  = get_option( 'cugu_from_name',  'The CleanUp GreenUp Alliance India' );
        $from_email = get_option( 'cugu_from_email', get_option( 'admin_email' ) );
        $is_html    = ( strpos( $body, '<html' ) !== false || strpos( $body, '<!DOCTYPE' ) !== false );
        $headers    = [
            ( $is_html ? 'Content-Type: text/html' : 'Content-Type: text/plain' ) . '; charset=UTF-8',
            "From: {$from_name} <{$from_email}>",
        ];
        $sent = wp_mail( $to, $subject, $body, $headers );
        if ( $sent ) {
            $log_type = $run_id ? 'update' : 'transactional';
            cugu_log_email( $to, $subject, $event, $log_type, $run_id );
        }
    }

    private function welcome_body( $name, $org_type, $page_url ) {
        $page_line = $page_url
            ? "\nYour page is live at:\n{$page_url}\n"
            : '';
        $login_url = get_option( 'cugu_login_page_id' )
            ? get_permalink( get_option( 'cugu_login_page_id' ) )
            : home_url( '/account/' );
        return "Dear {$name},\n\n"
            . "Welcome to The CleanUp GreenUp Alliance India! 🌿\n\n"
            . "Thank you for registering as a {$org_type}. You are now part of a growing movement "
            . "to clean up India's beaches, rivers, mountains, roads, and more.\n"
            . $page_line
            . "\nLog in to your account at:\n{$login_url}\n\n"
            . "Let's make India cleaner together!\n\n"
            . "Team The CleanUp GreenUp Alliance India\nhttps://cleanupgreenup.org";
    }

    private function admin_registration_body( $name, $data, $page_url ) {
        $is_individual = $data['org_type'] === 'Individual';
        $lines = [
            "New member registered on The CleanUp GreenUp Alliance India",
            str_repeat( '-', 40 ),
            "Name:       {$name}",
            "Type:       {$data['org_type']}",
            "Email:      {$data['email']}",
            "Location:   " . ( $data['location'] ?? '' ),
            "Mobile:     " . ( $data['mobile']   ?? '' ),
            "Time:       " . current_time( 'd M Y H:i' ),
        ];
        if ( ! $is_individual && $page_url ) {
            $lines[] = "Org page:   {$page_url}";
        }
        return implode( "\n", $lines );
    }

    /* ══════════════════════════════════════════════════════════
       NEW ORG JOINED — notify all existing active members
    ══════════════════════════════════════════════════════════ */
    public function notify_new_org_to_members( $user_id, $data, $page_id ) {

        /* Only fire for org registrations */
        $org_type = $data['org_type'] ?? get_user_meta( $user_id, 'cugu_org_type', true );
        if ( $org_type === 'Individual' ) return;

        /* Collect all public details from meta (freshly written by this point) */
        $org_name      = get_user_meta( $user_id, 'cugu_org_name',      true ) ?: ( $data['org_name'] ?? '' );
        $location      = get_user_meta( $user_id, 'cugu_location',      true ) ?: ( $data['location'] ?? '' );
        $about         = get_user_meta( $user_id, 'cugu_about',         true );
        $contact_name  = get_user_meta( $user_id, 'cugu_contact_name',  true );
        $contact_email = get_user_meta( $user_id, 'cugu_contact_email', true );
        $contact_phone = get_user_meta( $user_id, 'cugu_contact_phone', true );
        $areas         = get_user_meta( $user_id, 'cugu_areas_of_focus', true );
        $website       = get_user_meta( $user_id, 'cugu_website_link',   true );
        $membership    = get_user_meta( $user_id, 'cugu_membership_link', true );
        $facebook      = get_user_meta( $user_id, 'cugu_facebook_link',  true );
        $instagram     = get_user_meta( $user_id, 'cugu_instagram_link', true );
        $whatsapp      = get_user_meta( $user_id, 'cugu_whatsapp_link',  true );
        $linkedin      = get_user_meta( $user_id, 'cugu_linkedin_link',  true );
        $donation      = get_user_meta( $user_id, 'cugu_donation_link',  true );
        $page_url      = $page_id ? get_permalink( $page_id ) : '';

        $subject = "New Alliance Member: {$org_name} has joined The CleanUp GreenUp Alliance India";
        $body    = $this->new_org_notification_body(
            $org_name, $org_type, $location, $about,
            $contact_name, $contact_email, $contact_phone,
            is_array( $areas ) ? $areas : [],
            $website, $membership, $facebook, $instagram,
            $whatsapp, $linkedin, $donation, $page_url
        );

        /* Track sent addresses to avoid duplicates */
        $sent_to = [];

        /* All active members except the new one */
        $all_members = get_users( [
            'meta_query' => [
                'relation' => 'AND',
                [ 'key' => 'cugu_org_type',  'compare' => 'EXISTS' ],
                [ 'key' => 'cugu_org_type',  'value'   => '',       'compare' => '!=' ],
                [ 'key' => 'cugu_status',    'value'   => 'active', 'compare' => '='  ],
            ],
            'exclude' => [ $user_id ],
        ] );

        foreach ( $all_members as $member ) {
            /* Respect email opt-out */
            if ( get_user_meta( $member->ID, 'cugu_email_unsubscribed', true ) ) continue;

            $member_org_type = get_user_meta( $member->ID, 'cugu_org_type', true );
            $login_email     = $member->user_email;
            $is_internal     = str_ends_with( $login_email, '@internal.cleanupgreenup.org' );

            /* Login email (skip internal system addresses) */
            if ( ! $is_internal && is_email( $login_email ) && ! in_array( $login_email, $sent_to, true ) ) {
                $this->send( $login_email, $subject, $body, 'new_org_notification' );
                $sent_to[] = $login_email;
            }

            /* For orgs: also send to public contact email if different from login email */
            if ( $member_org_type !== 'Individual' ) {
                $c_email = get_user_meta( $member->ID, 'cugu_contact_email', true );
                if ( $c_email && $c_email !== $login_email
                     && is_email( $c_email )
                     && ! in_array( $c_email, $sent_to, true ) ) {
                    $this->send( $c_email, $subject, $body, 'new_org_notification' );
                    $sent_to[] = $c_email;
                }
            }
        }

        /* WP / CUGU admin */
        $admin_email = get_option( 'cugu_admin_email', CUGU_ADMIN_EMAIL );
        if ( $admin_email && is_email( $admin_email ) && ! in_array( $admin_email, $sent_to, true ) ) {
            $this->send( $admin_email, "[Admin] {$subject}", $body, 'new_org_notification_admin' );
        }
    }

    private function new_org_notification_body(
        $org_name, $org_type, $location, $about,
        $contact_name, $contact_email, $contact_phone,
        $areas,
        $website, $membership, $facebook, $instagram,
        $whatsapp, $linkedin, $donation, $page_url
    ) {
        $sep = str_repeat( '─', 44 );

        $body  = "A new organisation has joined The CleanUp GreenUp Alliance India!\n\n";
        $body .= $sep . "\n";
        $body .= "  {$org_name}\n";
        $body .= "  {$org_type}  ·  {$location}\n";
        $body .= $sep . "\n\n";

        if ( $about ) {
            $body .= "About:\n" . wordwrap( strip_tags( $about ), 72, "\n", false ) . "\n\n";
        }

        if ( $areas ) {
            $body .= "Areas of Focus:\n  " . implode( ', ', $areas ) . "\n\n";
        }

        /* Contact */
        $has_contact = $contact_name || $contact_email || $contact_phone;
        if ( $has_contact ) {
            $body .= "Contact:\n";
            if ( $contact_name  ) $body .= "  Name:   {$contact_name}\n";
            if ( $contact_email ) $body .= "  Email:  {$contact_email}\n";
            if ( $contact_phone ) $body .= "  Phone:  {$contact_phone}\n";
            $body .= "\n";
        }

        /* Online presence */
        $links = array_filter( [
            'Website'    => $website,
            'Join'       => $membership,
            'Facebook'   => $facebook,
            'Instagram'  => $instagram,
            'WhatsApp'   => $whatsapp,
            'LinkedIn'   => $linkedin,
            'Donate'     => $donation,
        ] );
        if ( $links ) {
            $body .= "Online:\n";
            foreach ( $links as $label => $url ) {
                $body .= "  {$label}:  {$url}\n";
            }
            $body .= "\n";
        }

        if ( $page_url ) {
            $body .= "View their page:\n  {$page_url}\n\n";
        }

        $body .= $sep . "\n";
        $body .= "The CleanUp GreenUp Alliance India\nhttps://cleanupgreenup.org\n\n";
        $body .= "You are receiving this because you are a member of The CleanUp GreenUp Alliance India.\n";
        $body .= "To unsubscribe from member notifications, log in and update your email preferences.";

        return $body;
    }

    /* ══════════════════════════════════════════════════════════
       UNSUBSCRIBE HELPERS
    ══════════════════════════════════════════════════════════ */
    public function get_unsubscribe_token( $user_id ) {
        return wp_hash( $user_id . 'cugu_unsub_v1' );
    }

    public function get_unsubscribe_url( $user_id ) {
        return add_query_arg( [
            'cugu_unsub' => absint( $user_id ),
            'token'     => $this->get_unsubscribe_token( $user_id ),
        ], home_url( '/' ) );
    }
}
