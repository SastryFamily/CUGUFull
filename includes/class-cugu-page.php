<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CUGU_Page {

    public function __construct() {
        add_shortcode( 'cugu_org_page', [ $this, 'render_org_page' ] );
        add_action( 'wp_head', [ $this, 'hide_org_page_title' ] );

        /* Updates */
        add_action( 'wp_ajax_cugu_post_update',    [ $this, 'handle_post_update' ] );
        add_action( 'wp_ajax_nopriv_cugu_post_update', [ $this, 'handle_post_update_nopriv' ] );
        add_action( 'wp_ajax_cugu_delete_update',  [ $this, 'handle_delete_update' ] );
        add_action( 'wp_ajax_cugu_org_news_fetch',        [ $this, 'ajax_org_news' ] );
        add_action( 'wp_ajax_nopriv_cugu_org_news_fetch', [ $this, 'ajax_org_news' ] );

        /* Settings */
        add_action( 'wp_ajax_cugu_save_settings',  [ $this, 'handle_save_settings' ] );

        add_action( 'wp_ajax_cugu_save_aof',       [ $this, 'handle_save_aof' ] );

        /* Password */
        add_action( 'wp_ajax_cugu_reset_password', [ $this, 'handle_reset_password' ] );

        /* Documents */
        add_action( 'wp_ajax_cugu_upload_doc',          [ $this, 'handle_upload_doc' ] );
        add_action( 'wp_ajax_cugu_delete_doc',          [ $this, 'handle_delete_doc' ] );
        add_action( 'wp_ajax_cugu_upload_org_doc',      [ $this, 'handle_upload_org_doc' ] );
        add_action( 'wp_ajax_cugu_delete_org_doc',      [ $this, 'handle_delete_org_doc' ] );
        add_action( 'wp_ajax_cugu_upload_update_image', [ $this, 'handle_upload_update_image' ] );
        add_action( 'wp_ajax_cugu_delete_org',          [ $this, 'handle_delete_org' ] );
    }

    /* ── Suppress the WP page title on org pages ─────────── */
    public function hide_org_page_title() {
        if ( ! is_page() ) return;
        global $post;
        if ( ! $post || ! has_shortcode( $post->post_content, 'cugu_org_page' ) ) return;
        echo '<style>'
           . '.entry-title,.page-title,.page-header h1,.wp-block-post-title{'
           . 'display:none!important}'
           . '</style>' . "\n";
    }

    /* ══════════════════════════════════════════════════════════
       SHORTCODE RENDERER
    ══════════════════════════════════════════════════════════ */
    public function render_org_page() {
        global $post;

        if ( ! $post ) return '<p>Page not found.</p>';

        /* Find the member user who owns this page */
        $owner_user_id = null;

        if ( $post->post_author ) {
            $check = get_user_meta( $post->post_author, 'cugu_page_id', true );
            if ( (int) $check === (int) $post->ID ) {
                $owner_user_id = $post->post_author;
            }
        }

        /* Fallback: search all CUI users */
        if ( ! $owner_user_id ) {
            $users = get_users( [
                'meta_key'   => 'cugu_page_id',
                'meta_value' => $post->ID,
                'number'     => 1,
                'fields'     => 'ID',
            ] );
            if ( ! empty( $users ) ) $owner_user_id = $users[0];
        }

        if ( ! $owner_user_id ) {
            return '<p>Organisation page not found.</p>';
        }

        $owner    = get_userdata( $owner_user_id );
        $meta     = $this->get_member_meta( $owner_user_id );
        $is_owner = is_user_logged_in()
                    && ( cugu_user_owns_org( get_current_user_id(), $owner_user_id )
                         || current_user_can( 'manage_options' ) );

        /*
         * Owners and WP admins now see the org page directly with editing
         * capabilities inline. The My Orgs page (/my-orgs/) remains the hub
         * for switching between multiple organisations.
         */

        ob_start();
        include CUGU_PLUGIN_DIR . 'templates/org-page.php';
        return ob_get_clean();
    }

    /* ── Get all member meta ─────────────────────────────── */
    public function get_member_meta( $user_id ) {
        $keys = [
            'cugu_org_type', 'cugu_org_type_other', 'cugu_org_name',
            'cugu_location', 'cugu_about', 'cugu_contact_name',
            'cugu_contact_email', 'cugu_contact_phone',
            'cugu_mobile', 'cugu_website_link', 'cugu_membership_link', 'cugu_facebook_link',
            'cugu_instagram_link', 'cugu_whatsapp_link', 'cugu_linkedin_link',
            'cugu_other_links', 'cugu_donation_link',
            'cugu_areas_of_focus',
        ];
        $meta = [];
        foreach ( $keys as $key ) {
            $short        = str_replace( 'cugu_', '', $key );
            $meta[$short] = get_user_meta( $user_id, $key, true );
        }
        return $meta;
    }

    /* ══════════════════════════════════════════════════════════
       POST UPDATE
    ══════════════════════════════════════════════════════════ */
    public function handle_post_update() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );

        if ( ! is_user_logged_in() ) {
            wp_send_json_error( [ 'message' => 'You must be logged in to post updates.' ] );
        }

        if ( ! CUGU_Recaptcha::verify( $_POST['recaptcha_token'] ?? '', 'post_update' ) ) {
            wp_send_json_error( [ 'message' => 'Security check failed. Please refresh and try again.' ] );
        }

        $current_user = get_current_user_id();
        $org_user_id  = absint( $_POST['org_user_id'] ?? 0 );
        if ( $org_user_id && $org_user_id !== $current_user ) {
            if ( ! cugu_user_owns_org( $current_user, $org_user_id ) && ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( [ 'message' => 'Access denied.' ] );
            }
            $user_id = $org_user_id;
        } else {
            $user_id = $current_user;
        }

        $title   = sanitize_text_field( $_POST['title']   ?? '' );
        $content = wp_kses_post(        $_POST['content'] ?? '' );
        $post_id_edit = absint( $_POST['post_id'] ?? 0 );

        if ( empty( $title ) || empty( $content ) ) {
            wp_send_json_error( [ 'message' => 'Title and content are required.' ] );
        }

        /* Validate featured image if uploaded */
        if ( ! empty( $_FILES['featured_image']['name'] ) ) {
            $max_bytes = 300 * 1024; /* 300 KB */
            if ( $_FILES['featured_image']['size'] > $max_bytes ) {
                wp_send_json_error( [ 'message' => 'Featured image must be under 300KB for WhatsApp previews to work. Please compress and re-upload.' ] );
            }
            $img_info = @getimagesize( $_FILES['featured_image']['tmp_name'] );
            if ( $img_info ) {
                if ( $img_info[0] < 300 || $img_info[1] < 200 ) {
                    wp_send_json_error( [ 'message' => 'Featured image must be at least 300×200px. Recommended: 1200×630px.' ] );
                }
            }
        }

        /* Convert Quill HTML to WordPress blocks */
        $block_content = $this->html_to_blocks( $content );

        /* ── Edit existing post ── */
        if ( $post_id_edit ) {
            $existing = get_post( $post_id_edit );
            if ( ! $existing || (int) $existing->post_author !== (int) $user_id ) {
                wp_send_json_error( [ 'message' => 'Access denied or post not found.' ] );
            }
            $result = wp_update_post( [
                'ID'           => $post_id_edit,
                'post_title'   => $title,
                'post_content' => $block_content,
            ], true );
            if ( is_wp_error( $result ) ) {
                wp_send_json_error( [ 'message' => 'Could not save update.' ] );
            }
            /* Update featured image if a new one was uploaded */
            if ( ! empty( $_FILES['featured_image']['name'] ) ) {
                $this->set_featured_image( $post_id_edit, $user_id );
            }
            cugu_log( 'update_edited', $user_id, 'Edited update: ' . $title );
            wp_send_json_success( [ 'message' => 'Update saved!', 'post_id' => $post_id_edit ] );
        }

        /* ── Create new post ── */
        $org_type      = get_user_meta( $user_id, 'cugu_org_type', true );
        $is_individual = $org_type === 'Individual';
        $type_cat_name = $is_individual ? 'Individual' : 'Organisation';
        $type_cat_id   = get_cat_ID( $type_cat_name );
        if ( ! $type_cat_id ) {
            $result      = wp_insert_category( [ 'cat_name' => $type_cat_name ] );
            $type_cat_id = is_wp_error( $result ) ? 0 : $result;
        }

        $author_name = $is_individual
            ? get_userdata( $user_id )->display_name
            : get_user_meta( $user_id, 'cugu_org_name', true );

        $post_id = wp_insert_post( [
            'post_title'    => $title,
            'post_content'  => $block_content,
            'post_status'   => 'publish',
            'post_type'     => 'post',
            'post_author'   => $user_id,
            'post_category' => $type_cat_id ? [ $type_cat_id ] : [],
            'tags_input'    => [ $author_name ],
        ] );

        if ( is_wp_error( $post_id ) ) {
            wp_send_json_error( [ 'message' => 'Could not save update.' ] );
        }

        /* Internal flag — used to identify CUI member updates in queries */
        update_post_meta( $post_id, '_cugu_member_update', '1' );

        /* Set featured image if uploaded */
        if ( ! empty( $_FILES['featured_image']['name'] ) ) {
            $this->set_featured_image( $post_id, $user_id );
        }

        /* Auto-assign custom taxonomy terms */
        $org_name = get_user_meta( $user_id, 'cugu_org_name', true );
        if ( $org_name ) {
            wp_set_object_terms( $post_id, $org_name, 'cugu_organisation' );
        }
        $location = get_user_meta( $user_id, 'cugu_location', true );
        if ( $location ) {
            wp_set_object_terms( $post_id, $location, 'cugu_location' );
        }

        cugu_log( 'update_posted', $user_id, 'New update: ' . $title );
        wp_send_json_success( [ 'message' => 'Update posted!', 'post_id' => $post_id ] );
    }

    public function handle_post_update_nopriv() {
        wp_send_json_error( [ 'message' => 'You must be logged in to post updates.' ] );
    }

    /* ══════════════════════════════════════════════════════════
       ORG NEWS TAB — PAGINATED AJAX FETCH
    ══════════════════════════════════════════════════════════ */
    public function ajax_org_news() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );

        $owner_id = absint( $_POST['owner_id'] ?? 0 );
        $page     = max( 1, absint( $_POST['page'] ?? 1 ) );
        $per_page = 3;

        if ( ! $owner_id ) wp_send_json_error( [ 'message' => 'Invalid org.' ] );

        $org_name = get_user_meta( $owner_id, 'cugu_org_name', true );

        $args = [
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => $per_page,
            'paged'          => $page,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ];

        if ( $org_name ) {
            $args['tax_query'] = [ [
                'taxonomy' => 'cugu_organisation',
                'field'    => 'name',
                'terms'    => $org_name,
            ] ];
        } else {
            $args['author'] = $owner_id;
        }

        $query = new WP_Query( $args );
        $posts = [];

        foreach ( $query->posts as $post ) {
            $thumb   = get_the_post_thumbnail_url( $post->ID, 'medium' )
                    ?: get_the_post_thumbnail_url( $post->ID, 'full' )
                    ?: '';
            $excerpt = $post->post_excerpt
                ? $post->post_excerpt
                : wp_trim_words( wp_strip_all_tags( $post->post_content ), 25, '…' );
            $posts[] = [
                'id'      => $post->ID,
                'title'   => $post->post_title,
                'url'     => get_permalink( $post->ID ),
                'thumb'   => $thumb,
                'excerpt' => $excerpt,
                'date'    => get_the_date( 'j M Y', $post->ID ),
            ];
        }

        wp_send_json_success( [
            'posts' => $posts,
            'total' => $query->found_posts,
            'pages' => (int) $query->max_num_pages,
            'page'  => $page,
        ] );
    }

    /* ══════════════════════════════════════════════════════════
       QUILL IMAGE UPLOAD — called by Quill's custom image handler
    ══════════════════════════════════════════════════════════ */
    public function handle_upload_update_image() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );

        if ( ! is_user_logged_in() ) {
            wp_send_json_error( [ 'message' => 'Not logged in.' ] );
        }

        if ( empty( $_FILES['image']['name'] ) ) {
            wp_send_json_error( [ 'message' => 'No file received.' ] );
        }

        /* 4 MB limit for inline update images */
        if ( $_FILES['image']['size'] > 4194304 ) {
            wp_send_json_error( [ 'message' => 'Image must be under 4 MB.' ] );
        }

        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $att_id = media_handle_upload( 'image', 0 );

        if ( is_wp_error( $att_id ) ) {
            wp_send_json_error( [ 'message' => 'Upload failed: ' . $att_id->get_error_message() ] );
        }

        /* Return large size URL — Quill inserts it as <img src="…"> */
        $url = wp_get_attachment_image_url( $att_id, 'large' );
        wp_send_json_success( [ 'url' => $url ] );
    }

    public function handle_delete_update() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );

        if ( ! is_user_logged_in() ) {
            wp_send_json_error( [ 'message' => 'Not logged in.' ] );
        }

        $user_id = get_current_user_id();
        $post_id = intval( $_POST['post_id'] ?? 0 );
        $post    = get_post( $post_id );

        if ( ! $post
             || $post->post_type !== 'post'
             || ! get_post_meta( $post->ID, '_cugu_member_update', true ) ) {
            wp_send_json_error( [ 'message' => 'Permission denied.' ] );
        }

        /* Allow: the post author, any user who owns/manages that org, or a WP admin */
        $can_delete = (int) $post->post_author === $user_id
                      || cugu_user_owns_org( $user_id, (int) $post->post_author )
                      || current_user_can( 'manage_options' );

        if ( ! $can_delete ) {
            wp_send_json_error( [ 'message' => 'Permission denied.' ] );
        }

        wp_delete_post( $post_id, true );
        wp_send_json_success( [ 'message' => 'Update deleted.' ] );
    }

    /* ══════════════════════════════════════════════════════════
       SETTINGS
    ══════════════════════════════════════════════════════════ */
    public function handle_save_settings() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );

        if ( ! is_user_logged_in() ) {
            wp_send_json_error( [ 'message' => 'Not logged in.' ] );
        }

        $current_user = get_current_user_id();

        /* Support saving for a managed org */
        $org_user_id = absint( $_POST['org_user_id'] ?? 0 );
        if ( $org_user_id && $org_user_id !== $current_user ) {
            if ( ! cugu_user_owns_org( $current_user, $org_user_id ) && ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( [ 'message' => 'Access denied.' ] );
            }
            $user_id = $org_user_id;
        } else {
            $user_id = $current_user;
        }

        $org_type = get_user_meta( $user_id, 'cugu_org_type', true );

        /* Only update fields that were actually submitted in this form.
           This prevents e.g. the About-only form from blanking Settings fields
           and the Settings form from blanking the About field. */
        $field_map = [
            'org_name'        => [ 'key' => 'cugu_org_name',        'fn' => 'sanitize_text_field' ],
            'org_type'        => [ 'key' => 'cugu_org_type',        'fn' => 'sanitize_text_field' ],
            'org_type_other'  => [ 'key' => 'cugu_org_type_other',  'fn' => 'sanitize_text_field' ],
            'location'        => [ 'key' => 'cugu_location',        'fn' => 'sanitize_text_field' ],
            'about'           => [ 'key' => 'cugu_about',           'fn' => 'wp_kses_post' ],
            'mobile'          => [ 'key' => 'cugu_mobile',          'fn' => 'sanitize_text_field' ],
            'contact_name'    => [ 'key' => 'cugu_contact_name',    'fn' => 'sanitize_text_field' ],
            'contact_email'   => [ 'key' => 'cugu_contact_email',   'fn' => 'sanitize_email' ],
            'contact_phone'   => [ 'key' => 'cugu_contact_phone',   'fn' => 'sanitize_text_field' ],
            'website_link'    => [ 'key' => 'cugu_website_link',    'fn' => 'esc_url_raw' ],
            'membership_link' => [ 'key' => 'cugu_membership_link', 'fn' => 'esc_url_raw' ],
            'facebook_link'   => [ 'key' => 'cugu_facebook_link',   'fn' => 'esc_url_raw' ],
            'instagram_link'  => [ 'key' => 'cugu_instagram_link',  'fn' => 'esc_url_raw' ],
            'whatsapp_link'   => [ 'key' => 'cugu_whatsapp_link',   'fn' => 'esc_url_raw' ],
            'linkedin_link'   => [ 'key' => 'cugu_linkedin_link',   'fn' => 'esc_url_raw' ],
            'other_links'     => [ 'key' => 'cugu_other_links',     'fn' => 'sanitize_textarea_field' ],
            'donation_link'   => [ 'key' => 'cugu_donation_link',   'fn' => 'esc_url_raw' ],
        ];
        $meta_updates = [];
        foreach ( $field_map as $post_key => $cfg ) {
            if ( isset( $_POST[ $post_key ] ) ) {
                $meta_updates[ $cfg['key'] ] = call_user_func( $cfg['fn'], $_POST[ $post_key ] );
            }
        }

        if ( $org_type === 'Individual' ) {
            wp_update_user( [
                'ID'           => $user_id,
                'first_name'   => sanitize_text_field( $_POST['first_name'] ?? '' ),
                'last_name'    => sanitize_text_field( $_POST['last_name']  ?? '' ),
                'display_name' => trim( sanitize_text_field( $_POST['first_name'] ?? '' )
                                      . ' '
                                      . sanitize_text_field( $_POST['last_name'] ?? '' ) ),
            ] );

            /* Save individual meta immediately */
            foreach ( $meta_updates as $key => $value ) {
                update_user_meta( $user_id, $key, $value );
            }
        } else {
            $new_org_name = sanitize_text_field( $_POST['org_name'] ?? '' );
            if ( $new_org_name ) $meta_updates['cugu_org_name'] = $new_org_name;
            if ( isset( $_POST['contact_name'] ) ) {
                $meta_updates['cugu_contact_name'] = sanitize_text_field( $_POST['contact_name'] );
            }

            /*
             * Save all user meta BEFORE calling wp_update_post.
             * wp_update_post fires the save_post action; third-party hooks (e.g. Spectra)
             * can disrupt execution, so we persist meta first to guarantee it is saved.
             */
            foreach ( $meta_updates as $key => $value ) {
                update_user_meta( $user_id, $key, $value );
            }

            /* Areas of focus — saved only when the full settings form is submitted
               (sentinel field prevents blank-save from forms that don't include AOF) */
            if ( isset( $_POST['save_areas_of_focus'] ) ) {
                $valid_areas = array_merge( ...array_values( cugu_areas_of_focus_list() ) );
                $raw_areas   = is_array( $_POST['areas_of_focus'] ?? null ) ? $_POST['areas_of_focus'] : [];
                $areas       = array_values( array_filter( $raw_areas,
                    fn( $a ) => in_array( $a, $valid_areas, true )
                ) );
                update_user_meta( $user_id, 'cugu_areas_of_focus', $areas );
            }

            /* Update org page title after meta is safely persisted */
            $page_id = get_user_meta( $user_id, 'cugu_page_id', true );
            if ( $page_id && $new_org_name ) {
                wp_update_post( [ 'ID' => $page_id, 'post_title' => $new_org_name ] );
            }

            /* Handle logo upload */
            if ( ! empty( $_FILES['org_logo']['name'] ) ) {
                require_once ABSPATH . 'wp-admin/includes/image.php';
                require_once ABSPATH . 'wp-admin/includes/file.php';
                require_once ABSPATH . 'wp-admin/includes/media.php';
                $logo_id = media_handle_upload( 'org_logo', 0 );
                if ( ! is_wp_error( $logo_id ) ) {
                    $old_logo = get_user_meta( $user_id, 'cugu_logo', true );
                    if ( $old_logo ) wp_delete_attachment( $old_logo, true );
                    update_user_meta( $user_id, 'cugu_logo', $logo_id );
                }
            }

            /* Handle logo removal */
            if ( ! empty( $_POST['remove_logo'] ) ) {
                $old_logo = get_user_meta( $user_id, 'cugu_logo', true );
                if ( $old_logo ) wp_delete_attachment( $old_logo, true );
                delete_user_meta( $user_id, 'cugu_logo' );
            }
        }

        cugu_log( 'settings_updated', $user_id, 'Profile updated' );
        do_action( 'cugu_settings_updated', $user_id );

        wp_send_json_success( [ 'message' => 'Settings saved successfully!' ] );
    }

    /* ══════════════════════════════════════════════════════════
       SAVE AREAS OF FOCUS
    ══════════════════════════════════════════════════════════ */
    public function handle_save_aof() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );

        if ( ! is_user_logged_in() ) {
            wp_send_json_error( [ 'message' => 'Not logged in.' ] );
        }

        $current_user = get_current_user_id();
        $org_user_id  = absint( $_POST['org_user_id'] ?? 0 );
        if ( $org_user_id && $org_user_id !== $current_user ) {
            if ( ! cugu_user_owns_org( $current_user, $org_user_id ) && ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( [ 'message' => 'Access denied.' ] );
            }
            $user_id = $org_user_id;
        } else {
            $user_id = $current_user;
        }

        $valid_areas = array_merge( ...array_values( cugu_areas_of_focus_list() ) );
        $raw         = isset( $_POST['areas_of_focus'] ) && is_array( $_POST['areas_of_focus'] )
                       ? $_POST['areas_of_focus'] : [];
        $areas       = array_values( array_filter( $raw,
            fn( $a ) => in_array( $a, $valid_areas, true )
        ) );

        if ( empty( $areas ) ) {
            wp_send_json_error( [ 'message' => 'Please select at least one area of focus.' ] );
        }

        update_user_meta( $user_id, 'cugu_areas_of_focus', $areas );
        wp_send_json_success( [ 'message' => 'Areas of focus saved!' ] );
    }

    /* ══════════════════════════════════════════════════════════
       CONVERT QUILL HTML TO WORDPRESS BLOCKS
    ══════════════════════════════════════════════════════════ */
    private function html_to_blocks( $html ) {
        if ( empty( trim( $html ) ) ) return '';

        /* Use DOMDocument to parse the HTML safely */
        $dom = new DOMDocument( '1.0', 'UTF-8' );
        libxml_use_internal_errors( true );
        $dom->loadHTML( '<?xml encoding="utf-8" ?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
        libxml_clear_errors();

        $blocks = '';
        $wrap   = $dom->getElementsByTagName( 'div' )->item( 0 );
        if ( ! $wrap ) return '<!-- wp:html -->' . $html . '<!-- /wp:html -->';

        foreach ( $wrap->childNodes as $node ) {
            if ( $node->nodeType !== XML_ELEMENT_NODE ) {
                /* Text node — wrap in paragraph if non-empty */
                $text = trim( $node->textContent );
                if ( $text ) $blocks .= "\n<!-- wp:paragraph -->\n<p>" . esc_html( $text ) . "</p>\n<!-- /wp:paragraph -->\n";
                continue;
            }

            $tag  = strtolower( $node->nodeName );
            $inner = $dom->saveHTML( $node );
            /* Strip outer tag for re-wrapping */
            $inner_content = preg_replace( '/^<' . $tag . '[^>]*>|<\/' . $tag . '>$/i', '', $inner );

            switch ( $tag ) {
                case 'p':
                    /* If the paragraph contains only an image, emit a wp:image block instead */
                    $imgs = $node->getElementsByTagName( 'img' );
                    if ( $imgs->length > 0 && trim( strip_tags( $inner_content ) ) === '' ) {
                        foreach ( $imgs as $img_node ) {
                            $src = $img_node->getAttribute( 'src' );
                            $alt = esc_attr( $img_node->getAttribute( 'alt' ) );
                            if ( $src ) {
                                $blocks .= "\n<!-- wp:image -->\n<figure class=\"wp-block-image\"><img src=\"" . esc_url( $src ) . "\" alt=\"{$alt}\"/></figure>\n<!-- /wp:image -->\n";
                            }
                        }
                        break;
                    }
                    if ( trim( strip_tags( $inner_content ) ) === '' ) break;
                    $blocks .= "\n<!-- wp:paragraph -->\n<p>" . $inner_content . "</p>\n<!-- /wp:paragraph -->\n";
                    break;

                case 'h1':
                case 'h2':
                case 'h3':
                case 'h4':
                case 'h5':
                case 'h6':
                    $level   = (int) substr( $tag, 1 );
                    $blocks .= "\n<!-- wp:heading {\"level\":{$level}} -->\n<h{$level} class=\"wp-block-heading\">" . $inner_content . "</h{$level}>\n<!-- /wp:heading -->\n";
                    break;

                case 'ul':
                    $blocks .= "\n<!-- wp:list -->\n<ul class=\"wp-block-list\">" . $inner_content . "</ul>\n<!-- /wp:list -->\n";
                    break;

                case 'ol':
                    $blocks .= "\n<!-- wp:list {\"ordered\":true} -->\n<ol class=\"wp-block-list\">" . $inner_content . "</ol>\n<!-- /wp:list -->\n";
                    break;

                case 'blockquote':
                    $blocks .= "\n<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\"><p>" . $inner_content . "</p></blockquote>\n<!-- /wp:quote -->\n";
                    break;

                case 'img':
                    $src = $node->getAttribute( 'src' );
                    $alt = esc_attr( $node->getAttribute( 'alt' ) );
                    if ( $src ) {
                        $blocks .= "\n<!-- wp:image -->\n<figure class=\"wp-block-image\"><img src=\"" . esc_url( $src ) . "\" alt=\"{$alt}\"/></figure>\n<!-- /wp:image -->\n";
                    }
                    break;

                default:
                    /* Wrap anything else as paragraph */
                    if ( trim( strip_tags( $inner_content ) ) ) {
                        $blocks .= "\n<!-- wp:paragraph -->\n<p>" . $inner_content . "</p>\n<!-- /wp:paragraph -->\n";
                    }
            }
        }

        return trim( $blocks );
    }

    /* ══════════════════════════════════════════════════════════
       SET FEATURED IMAGE FROM FILE UPLOAD
    ══════════════════════════════════════════════════════════ */
    private function set_featured_image( $post_id, $user_id ) {
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $att_id = media_handle_upload( 'featured_image', $post_id );
        if ( ! is_wp_error( $att_id ) ) {
            set_post_thumbnail( $post_id, $att_id );
        }
    }

    /* ══════════════════════════════════════════════════════════
       DELETE INDIVIDUAL ACCOUNT
    ══════════════════════════════════════════════════════════ */
    public function handle_delete_account() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );
        $user_id  = get_current_user_id();
        if ( ! $user_id ) wp_send_json_error( [ 'message' => 'Not logged in.' ] );

        $org_type = get_user_meta( $user_id, 'cugu_org_type', true );
        if ( $org_type !== 'Individual' ) {
            wp_send_json_error( [ 'message' => 'Use Delete Organisation for org accounts.' ] );
        }

        $confirm  = sanitize_text_field( $_POST['confirm_name'] ?? '' );
        $user     = get_userdata( $user_id );
        $name     = $user->display_name;

        if ( strtolower( $confirm ) !== strtolower( $name ) ) {
            wp_send_json_error( [ 'message' => 'Name does not match. Please type your name exactly.' ] );
        }

        /* Delete their page */
        $page_id = get_user_meta( $user_id, 'cugu_page_id', true );
        if ( $page_id ) wp_delete_post( $page_id, true );

        /* Fire notification before deleting user */
        do_action( 'cugu_account_deleted', $name, $user->user_email, 'Individual' );
        cugu_log( 'account_deleted', $user_id, "Individual account deleted: {$user->user_email}" );

        /* Delete the WP user */
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user( $user_id );

        wp_send_json_success( [
            'message'  => 'Your account has been deleted.',
            'redirect' => home_url(),
        ] );
    }

    /* ══════════════════════════════════════════════════════════
       DELETE ORG ACCOUNT
    ══════════════════════════════════════════════════════════ */
    public function handle_delete_org() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );
        $current_user = get_current_user_id();
        $org_user_id  = absint( $_POST['org_user_id'] ?? 0 );

        if ( ! $org_user_id || ( ! cugu_user_owns_org( $current_user, $org_user_id ) && ! current_user_can( 'manage_options' ) ) ) {
            wp_send_json_error( [ 'message' => 'Access denied.' ] );
        }

        $confirm  = sanitize_text_field( $_POST['confirm_name'] ?? '' );
        $org_name = get_user_meta( $org_user_id, 'cugu_org_name', true );

        if ( strtolower( trim( $confirm ) ) !== strtolower( trim( $org_name ) ) ) {
            wp_send_json_error( [ 'message' => 'Organisation name does not match. Please type it exactly.' ] );
        }

        $org_user      = get_userdata( $org_user_id );
        $contact_email = get_user_meta( $org_user_id, 'cugu_contact_email', true )
                         ?: $org_user->user_email;
        $org_type      = get_user_meta( $org_user_id, 'cugu_org_type', true );

        /* Delete org page */
        $page_id = get_user_meta( $org_user_id, 'cugu_page_id', true );
        if ( $page_id ) wp_delete_post( $page_id, true );

        /* Delete docs from media library */
        $docs = get_user_meta( $org_user_id, 'cugu_docs', true );
        if ( is_array( $docs ) ) {
            foreach ( $docs as $doc ) {
                wp_delete_attachment( $doc['att_id'] ?? 0, true );
            }
        }

        /* Delete logo */
        $logo = get_user_meta( $org_user_id, 'cugu_logo', true );
        if ( $logo ) wp_delete_attachment( $logo, true );

        /* Fire notification */
        do_action( 'cugu_account_deleted', $org_name, $contact_email, $org_type );
        cugu_log( 'org_deleted', $current_user, "Org deleted: {$org_name} (user #{$org_user_id})" );

        /* Delete the org WP user account */
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user( $org_user_id );

        wp_send_json_success( [
            'message'  => "Organisation \"{$org_name}\" has been deleted.",
            'reload'   => true,
        ] );
    }

    /* ══════════════════════════════════════════════════════════
       ORG DOC UPLOAD (My Orgs page)
    ══════════════════════════════════════════════════════════ */
    public function handle_upload_org_doc() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );
        $current_user = get_current_user_id();
        $org_user_id  = absint( $_POST['org_user_id'] ?? 0 );

        if ( ! $org_user_id || ( ! cugu_user_owns_org( $current_user, $org_user_id ) && ! current_user_can( 'manage_options' ) ) ) {
            wp_send_json_error( [ 'message' => 'Access denied.' ] );
        }
        if ( empty( $_FILES['doc_file']['name'] ) ) {
            wp_send_json_error( [ 'message' => 'No file received.' ] );
        }

        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $page_id = get_user_meta( $org_user_id, 'cugu_page_id', true ) ?: 0;
        $att_id  = media_handle_upload( 'doc_file', $page_id );

        if ( is_wp_error( $att_id ) ) {
            wp_send_json_error( [ 'message' => 'Upload failed: ' . $att_id->get_error_message() ] );
        }

        $title   = sanitize_text_field( $_POST['doc_title'] ?? '' ) ?: get_the_title( $att_id );
        $docs    = get_user_meta( $org_user_id, 'cugu_docs', true );
        $docs    = is_array( $docs ) ? $docs : [];
        $docs[]  = [ 'att_id' => $att_id, 'title' => $title ];
        update_user_meta( $org_user_id, 'cugu_docs', $docs );

        wp_send_json_success( [
            'att_id'  => $att_id,
            'title'   => $title,
            'url'     => wp_get_attachment_url( $att_id ),
        ] );
    }

    /* ══════════════════════════════════════════════════════════
       ORG DOC DELETE (My Orgs page)
    ══════════════════════════════════════════════════════════ */
    public function handle_delete_org_doc() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );
        $current_user = get_current_user_id();
        $org_user_id  = absint( $_POST['org_user_id'] ?? 0 );
        $att_id       = absint( $_POST['att_id']      ?? 0 );

        if ( ! $org_user_id || ( ! cugu_user_owns_org( $current_user, $org_user_id ) && ! current_user_can( 'manage_options' ) ) ) {
            wp_send_json_error( [ 'message' => 'Access denied.' ] );
        }

        $docs = get_user_meta( $org_user_id, 'cugu_docs', true );
        $docs = is_array( $docs ) ? $docs : [];
        $docs = array_values( array_filter( $docs, fn( $d ) => (int) $d['att_id'] !== $att_id ) );
        update_user_meta( $org_user_id, 'cugu_docs', $docs );
        wp_delete_attachment( $att_id, true );

        wp_send_json_success( [] );
    }

    /* ══════════════════════════════════════════════════════════
       PASSWORD RESET
    ══════════════════════════════════════════════════════════ */
    public function handle_reset_password() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );

        if ( ! is_user_logged_in() ) {
            wp_send_json_error( [ 'message' => 'Not logged in.' ] );
        }

        $user_id          = get_current_user_id();
        $current_password = $_POST['current_password'] ?? '';
        $new_password     = $_POST['new_password']     ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        $user             = get_userdata( $user_id );

        if ( ! wp_check_password( $current_password, $user->user_pass, $user_id ) ) {
            wp_send_json_error( [ 'message' => 'Current password is incorrect.' ] );
        }
        if ( $new_password !== $confirm_password ) {
            wp_send_json_error( [ 'message' => 'New passwords do not match.' ] );
        }
        if ( strlen( $new_password ) < 8 ) {
            wp_send_json_error( [ 'message' => 'Password must be at least 8 characters.' ] );
        }

        wp_set_password( $new_password, $user_id );
        cugu_log( 'password_reset', $user_id, 'Password changed by user' );

        wp_send_json_success( [ 'message' => 'Password changed! Please log in again.' ] );
    }

    /* ══════════════════════════════════════════════════════════
       DOCUMENT UPLOAD / DELETE
    ══════════════════════════════════════════════════════════ */
    public function handle_upload_doc() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );

        if ( ! is_user_logged_in() ) {
            wp_send_json_error( [ 'message' => 'Not logged in.' ] );
        }

        if ( empty( $_FILES['doc_file']['name'] ) ) {
            wp_send_json_error( [ 'message' => 'No file was uploaded.' ] );
        }

        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $user_id    = get_current_user_id();
        $att_id     = media_handle_upload( 'doc_file', 0 );

        if ( is_wp_error( $att_id ) ) {
            wp_send_json_error( [ 'message' => $att_id->get_error_message() ] );
        }

        update_post_meta( $att_id, 'cugu_doc_owner', $user_id );

        $docs   = get_user_meta( $user_id, 'cugu_docs', true ) ?: [];
        $docs[] = $att_id;
        update_user_meta( $user_id, 'cugu_docs', $docs );

        wp_send_json_success( [
            'message'       => 'Document uploaded!',
            'attachment_id' => $att_id,
            'url'           => wp_get_attachment_url( $att_id ),
            'filename'      => basename( get_attached_file( $att_id ) ),
        ] );
    }

    public function handle_delete_doc() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );

        if ( ! is_user_logged_in() ) {
            wp_send_json_error( [ 'message' => 'Not logged in.' ] );
        }

        $user_id    = get_current_user_id();
        $att_id     = intval( $_POST['attachment_id'] ?? 0 );
        $owner      = get_post_meta( $att_id, 'cugu_doc_owner', true );

        if ( (int) $owner !== $user_id ) {
            wp_send_json_error( [ 'message' => 'Permission denied.' ] );
        }

        wp_delete_attachment( $att_id, true );

        $docs = get_user_meta( $user_id, 'cugu_docs', true ) ?: [];
        $docs = array_values( array_filter( $docs, fn( $id ) => (int) $id !== $att_id ) );
        update_user_meta( $user_id, 'cugu_docs', $docs );

        wp_send_json_success( [ 'message' => 'Document deleted.' ] );
    }
}
