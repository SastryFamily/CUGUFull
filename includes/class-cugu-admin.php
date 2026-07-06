<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CUGU_Admin {

    public function __construct() {
        add_action( 'admin_menu',            [ $this, 'add_menu' ] );
        add_action( 'wp_ajax_cugu_diag_download', [ $this, 'ajax_diag_download' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
        add_action( 'wp_ajax_cugu_clear_logs',      [ $this, 'handle_clear_logs' ] );
        add_action( 'wp_ajax_cugu_test_email',      [ $this, 'handle_test_email' ] );
        add_action( 'wp_ajax_cugu_admin_remove_member', [ $this, 'handle_admin_remove' ] );
        add_action( 'wp_ajax_cugu_admin_set_owner',    [ $this, 'handle_admin_set_owner' ] );
        /* Post org reassignment meta box */
        add_action( 'add_meta_boxes',        [ $this, 'add_post_org_metabox' ] );
        add_action( 'add_meta_boxes',        [ $this, 'remove_taxonomy_metaboxes' ] );
        add_action( 'save_post',             [ $this, 'save_post_org_metabox' ], 10, 2 );
        add_action( 'quick_edit_custom_box', [ $this, 'render_quick_edit_org' ], 10, 2 );
        add_action( 'admin_footer',          [ $this, 'quick_edit_org_js' ] );
        add_filter( 'manage_posts_columns',  [ $this, 'add_org_column' ] );
        add_action( 'manage_posts_custom_column', [ $this, 'render_org_column' ], 10, 2 );
    }

    /* ── Admin Menu ─────────────────────────────────────────── */
    public function add_menu() {
        add_menu_page(
            'CUGU Alliance Members',
            'CUGU',
            'manage_options',
            'cugu-members',
            [ $this, 'page_dashboard' ],
            'dashicons-groups',
            30
        );
        add_submenu_page( 'cugu-members', 'Dashboard',        'Dashboard',    'manage_options', 'cugu-members',     [ $this, 'page_dashboard' ] );
        add_submenu_page( 'cugu-members', 'Entries',          'Entries',      'manage_options', 'cugu-entries',      [ $this, 'page_entries' ] );
        add_submenu_page( 'cugu-members', 'Members',          'Members',      'manage_options', 'cugu-members-list', [ $this, 'page_members' ] );
        add_submenu_page( 'cugu-members', 'Messages',         'Messages',     'manage_options', 'cugu-messages',     [ $this, 'page_messages' ] );
        add_submenu_page( 'cugu-members', 'Transaction Logs', 'Logs',         'manage_options', 'cugu-logs',         [ $this, 'page_logs' ] );
        add_submenu_page( 'cugu-members', 'Settings',         'Settings',     'manage_options', 'cugu-settings',     [ $this, 'page_settings' ] );
        add_submenu_page( 'cugu-members', 'Email Logs',     'Email Logs',   'manage_options', 'cugu-email-logs',   [ $this, 'page_email_logs' ] );
        add_submenu_page( 'cugu-members', 'Diagnostics',      'Diagnostics',  'manage_options', 'cugu-diagnostics',  [ $this, 'page_diagnostics' ] );
    }

    public function enqueue_admin_assets( $hook ) {
        if ( strpos( $hook, 'cugu' ) === false ) return;
        wp_enqueue_style( 'cugu-admin', CUGU_PLUGIN_URL . 'assets/cugu-admin.css', [], CUGU_VERSION );
    }

    /* ══════════════════════════════════════════════════════════
       POST ORG REASSIGNMENT META BOX
    ══════════════════════════════════════════════════════════ */
    public function add_post_org_metabox() {
        add_meta_box(
            'cugu_post_org',
            'CUGU — Organisation',
            [ $this, 'render_post_org_metabox' ],
            'post', 'side', 'default'
        );
    }

    public function render_post_org_metabox( $post ) {
        wp_nonce_field( 'cugu_post_org', 'cugu_post_org_nonce' );

        /* All org-type members */
        $orgs = get_users( [
            'role'   => 'org_owner',
            'fields' => [ 'ID', 'display_name' ],
            'orderby'=> 'display_name',
            'order'  => 'ASC',
            'number' => -1,
        ] );

        $current_author = (int) $post->post_author;
        $current_terms  = wp_get_post_terms( $post->ID, 'cugu_organisation', [ 'fields' => 'names' ] );
        $current_term   = ! empty( $current_terms ) ? $current_terms[0] : '';
        ?>
        <p style="margin-bottom:6px;font-size:.85rem;color:#646970">
            Reassign this update to a different organisation. Changes the post author and organisation tag.
        </p>
        <select name="cugu_post_org_author" style="width:100%">
            <option value="">— keep current author —</option>
            <?php foreach ( $orgs as $org ) :
                $org_name = get_user_meta( $org->ID, 'cugu_org_name', true ) ?: $org->display_name;
            ?>
            <option value="<?php echo esc_attr( $org->ID ); ?>"
                <?php selected( $current_author, $org->ID ); ?>>
                <?php echo esc_html( $org_name ); ?>
            </option>
            <?php endforeach; ?>
        </select>
        <?php if ( $current_term ) : ?>
        <p style="margin-top:8px;font-size:.82rem;color:#646970">
            Currently: <strong><?php echo esc_html( $current_term ); ?></strong>
        </p>
        <?php endif; ?>
        <?php
    }

    public function save_post_org_metabox( $post_id, $post ) {
        if ( ! isset( $_POST['cugu_post_org_nonce'] )
             || ! wp_verify_nonce( $_POST['cugu_post_org_nonce'], 'cugu_post_org' )
             || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
             || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $new_owner_id = absint( $_POST['cugu_post_org_author'] ?? 0 );
        if ( ! $new_owner_id ) return;

        /* Unhook to prevent infinite recursion when wp_update_post fires save_post */
        remove_action( 'save_post', [ $this, 'save_post_org_metabox' ], 10 );

        /* Update post author directly */
        wp_update_post( [ 'ID' => $post_id, 'post_author' => $new_owner_id ] );

        /* Re-hook */
        add_action( 'save_post', [ $this, 'save_post_org_metabox' ], 10, 2 );

        /* Update cugu_organisation taxonomy term */
        $org_name = get_user_meta( $new_owner_id, 'cugu_org_name', true );
        if ( $org_name ) {
            wp_set_object_terms( $post_id, $org_name, 'cugu_organisation' );
        }

        /* Update cugu_location taxonomy term */
        $location = get_user_meta( $new_owner_id, 'cugu_location', true );
        if ( $location ) {
            wp_set_object_terms( $post_id, $location, 'cugu_location' );
        }

        /* Update post tag to new org name */
        if ( $org_name ) {
            wp_set_post_tags( $post_id, [ $org_name ], false );
        }

        /* Mark as CUGU member update so it appears in all CUGU queries */
        update_post_meta( $post_id, '_cugu_member_update', '1' );

        cugu_log( 'post_reassigned', get_current_user_id(),
            "Post #{$post_id} reassigned to org owner #{$new_owner_id}" );
    }

    public function remove_taxonomy_metaboxes() {
        remove_meta_box( 'tagsdiv-cugu_organisation', 'post', 'side' );
        remove_meta_box( 'tagsdiv-cugu_location',     'post', 'side' );
    }

    /* ══════════════════════════════════════════════════════════
       QUICK EDIT — ORG COLUMN + QUICK EDIT FIELD
    ══════════════════════════════════════════════════════════ */

    /* Add a hidden Organisation column to the posts list so Quick Edit
       JS can read the current value and pre-populate the dropdown */
    public function add_org_column( $columns ) {
        $columns['cugu_org'] = 'Organisation';
        return $columns;
    }

    public function render_org_column( $column, $post_id ) {
        if ( $column !== 'cugu_org' ) return;
        $terms = wp_get_post_terms( $post_id, 'cugu_organisation', [ 'fields' => 'names' ] );
        echo ! empty( $terms ) ? esc_html( $terms[0] ) : '—';
    }

    /* Render the org dropdown inside the Quick Edit panel */
    public function render_quick_edit_org( $column, $post_type ) {
        if ( $column !== 'cugu_org' || $post_type !== 'post' ) return;

        $orgs = get_users( [
            'role'    => 'org_owner',
            'fields'  => [ 'ID', 'display_name' ],
            'orderby' => 'display_name',
            'order'   => 'ASC',
            'number'  => -1,
        ] );
        ?>
        <fieldset class="inline-edit-col-right">
            <div class="inline-edit-col">
                <label>
                    <span class="title">Organisation</span>
                    <select name="cugu_post_org_author">
                        <option value="">— keep current —</option>
                        <?php foreach ( $orgs as $org ) :
                            $org_name = get_user_meta( $org->ID, 'cugu_org_name', true ) ?: $org->display_name;
                        ?>
                        <option value="<?php echo esc_attr( $org->ID ); ?>">
                            <?php echo esc_html( $org_name ); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <?php wp_nonce_field( 'cugu_post_org', 'cugu_post_org_nonce' ); ?>
            </div>
        </fieldset>
        <?php
    }

    /* JS to pre-populate the dropdown when Quick Edit opens */
    public function quick_edit_org_js() {
        $screen = get_current_screen();
        if ( ! $screen || $screen->id !== 'edit-post' ) return;

        /* Build a map of org name → user ID for reverse lookup */
        $orgs = get_users( [
            'role'   => 'org_owner',
            'fields' => [ 'ID', 'display_name' ],
            'number' => -1,
        ] );
        $map = [];
        foreach ( $orgs as $org ) {
            $name = get_user_meta( $org->ID, 'cugu_org_name', true ) ?: $org->display_name;
            $map[ $name ] = $org->ID;
        }
        ?>
        <script>
        jQuery(function($){
            var orgMap = <?php echo wp_json_encode( $map ); ?>;

            var origInlineEditPost = inlineEditPost.edit;
            inlineEditPost.edit = function( id ) {
                origInlineEditPost.apply( this, arguments );

                var postId = typeof id === 'object' ? parseInt( this.getId( id ) ) : id;
                var $row   = $( '#post-' + postId );
                var orgName = $row.find( '.column-cugu_org' ).text().trim();

                var $sel = $( '#edit-' + postId ).find( 'select[name="cugu_post_org_author"]' );
                if ( orgName && orgMap[ orgName ] ) {
                    $sel.val( orgMap[ orgName ] );
                } else {
                    $sel.val( '' );
                }
            };
        });
        </script>
        <?php
    }

    /* ══════════════════════════════════════════════════════════
       DASHBOARD
    ══════════════════════════════════════════════════════════ */
    public function page_dashboard() {
        global $wpdb;

        $cugu_users      = get_users( [ 'meta_key' => 'cugu_org_type', 'fields' => 'ID' ] );
        $total          = count( $cugu_users );
        $individuals    = count( get_users( [ 'meta_key' => 'cugu_org_type', 'meta_value' => 'Individual', 'fields' => 'ID' ] ) );
        $orgs           = $total - $individuals;
        $update_count = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
             WHERE p.post_type = 'post' AND p.post_status = 'publish'
             AND pm.meta_key = '_cugu_member_update' AND pm.meta_value = '1'"
        );
        $log_count      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}cugu_logs" );

        $reg_page_id  = get_option( 'cugu_register_page_id' );
        $reg_page_url = $reg_page_id ? get_permalink( $reg_page_id ) : '';
        ?>
        <div class="wrap cugu-admin">
            <h1>🌿 The CleanUp GreenUp Alliance India</h1>
            <span class="cugu-version">v<?php echo esc_html( CUGU_VERSION ); ?></span>

            <div class="cugu-info-box">
                <h3>Shortcodes</h3>
                <table>
                    <tr><td><code>[cugu_register]</code></td><td>Registration form — add this to your Join / Register page.</td></tr>
                    <tr><td><code>[cugu_org_page]</code></td><td>Organisation page tabs — auto-inserted on every org page created by the plugin.</td></tr>
                    <tr><td><code>[cugu_my_orgs]</code></td><td>Multi-org management hub — add this to your My Orgs page.</td></tr>
                    <tr><td><code>[cugu_my_page]</code></td><td>Individual member hub — add this to your My Page page.</td></tr>
                    <tr><td><code>[cugu_posts_archive]</code></td><td>Searchable, filterable updates archive — add to your Org Blog Posts page.</td></tr>
                    <tr><td><code>[cugu_login]</code></td><td>Branded login form — add this to your Member Login page.</td></tr>
                    <tr><td><code>[cugu_members_directory]</code></td><td>Searchable grid of all member organisations — add this to your Our Members page.</td></tr>
                    <tr><td><code>[cugu_complete_profile]</code></td><td>Profile completion form for social login users.</td></tr>
                    <tr><td><code>[cugu_messages]</code></td><td>Member-to-member messaging — add this to your Messages page.</td></tr>
                </table>
                <?php if ( $reg_page_url ) : ?>
                <p><strong>Registration page:</strong> <a href="<?php echo esc_url( $reg_page_url ); ?>" target="_blank"><?php echo esc_url( $reg_page_url ); ?></a></p>
                <?php else : ?>
                <p style="color:#856404">⚠ No registration page set. Go to <a href="?page=cugu-settings">Settings</a> to link one.</p>
                <?php endif; ?>
            </div>

            <div class="cugu-stats-grid">
                <?php
                $stats = [
                    [ $total,        'Total Members',   admin_url( 'admin.php?page=cugu-members-list' ) ],
                    [ $orgs,         'Organisations',   admin_url( 'admin.php?page=cugu-members-list' ) ],
                    [ $individuals,  'Individuals',     admin_url( 'admin.php?page=cugu-members-list' ) ],
                    [ $update_count, 'Updates Posted',  admin_url( 'edit.php?post_type=post&meta_key=_cugu_member_update&meta_value=1' ) ],
                    [ $log_count,    'Log Entries',     admin_url( 'admin.php?page=cugu-logs' ) ],
                ];
                foreach ( $stats as [$num, $label, $url] ) : ?>
                <a href="<?php echo esc_url( $url ); ?>" class="cugu-stat cugu-stat-link">
                    <div class="cugu-stat-num"><?php echo number_format( $num ); ?></div>
                    <div class="cugu-stat-lbl"><?php echo esc_html( $label ); ?></div>
                </a>
                <?php endforeach; ?>
            </div>

            <h3>Recent Activity</h3>
            <?php
            $recent = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}cugu_logs ORDER BY log_time DESC LIMIT 15" );
            if ( $recent ) :

            /* ── Org ownership summary ─────────────────────── */
            $multi_owners = get_users( [
                'meta_key'   => 'cugu_managed_by',
                'meta_compare' => 'EXISTS',
                'fields'     => [ 'ID' ],
            ] );

            /* Build owner → [org names] map */
            $ownership_map = [];
            foreach ( $multi_owners as $managed_user ) {
                $owner_id  = (int) get_user_meta( $managed_user->ID, 'cugu_managed_by', true );
                $org_name  = get_user_meta( $managed_user->ID, 'cugu_org_name', true );
                $owner     = get_userdata( $owner_id );
                $owner_key = $owner ? $owner->display_name . ' (#' . $owner_id . ')' : '#' . $owner_id;
                $ownership_map[ $owner_key ][] = $org_name;
            }

            if ( ! empty( $ownership_map ) ) : ?>
            <div class="cugu-info-box" style="margin-bottom:24px">
                <h3>Org Ownership (multi-org users)</h3>
                <table class="widefat striped" style="margin-top:8px">
                    <thead><tr><th>Owner</th><th>Organisations</th></tr></thead>
                    <tbody>
                    <?php foreach ( $ownership_map as $owner_label => $org_names ) : ?>
                    <tr>
                        <td><?php echo esc_html( $owner_label ); ?></td>
                        <td><?php echo esc_html( implode( ', ', $org_names ) ); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
            <?php $this->render_log_table( $recent ); ?>
            <?php else : ?>
            <p>No activity yet.</p>
            <?php endif; ?>
        </div>
        <?php
    }

    /* ══════════════════════════════════════════════════════════
       MEMBERS LIST
    ══════════════════════════════════════════════════════════ */
    public function page_members() {

        $dashboard_url = admin_url( 'admin.php?page=cugu-members' );
        echo '<div class="cugu-admin-back"><a href="' . esc_url( $dashboard_url ) . '">&larr; Dashboard</a></div>';
        /* Handle admin org creation form submission */
        $create_notice = '';
        if ( isset( $_POST['cugu_admin_create_org'] ) && check_admin_referer( 'cugu_admin_create_org' ) ) {
            $create_notice = $this->handle_admin_create_org( $_POST );
        }

        $members = get_users( [
            'meta_key' => 'cugu_org_type',
            'orderby'  => 'registered',
            'order'    => 'DESC',
        ] );
        ?>
        <div class="wrap cugu-admin">
            <h1>All Members <span class="cugu-count"><?php echo count( $members ); ?></span></h1>

            <?php if ( $create_notice ) echo $create_notice; ?>

            <table class="widefat striped">
                <thead>
                    <tr>
                        <th>Name / Organisation</th>
                        <th>Type</th>
                        <th>Contact Email</th>
                        <th>Managed By</th>
                        <th>About</th>
                        <th>Membership</th>
                        <th>Donation</th>
                        <th>Updates</th>
                        <th>Docs</th>
                        <th>Registered</th>
                        <th>Page</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ( $members as $u ) :
                    $org_type   = get_user_meta( $u->ID, 'cugu_org_type', true );
                    $org_name   = get_user_meta( $u->ID, 'cugu_org_name', true );
                    $page_id    = get_user_meta( $u->ID, 'cugu_page_id', true );
                    $managed_by   = (int) get_user_meta( $u->ID, 'cugu_managed_by', true );
                    $manager      = $managed_by ? get_userdata( $managed_by ) : null;
                    /*
                     * "Managed By" = the email address whose login controls this org.
                     * Admin-created orgs: the managing admin's email (from cugu_managed_by).
                     * Self-registered orgs: the org's own WP account email.
                     */
                    $managed_by_email = $manager
                        ? $manager->user_email          /* admin-managed: show the manager's login email */
                        : $u->user_email;               /* self-registered: owner IS the WP account */

                    /* Contact email — shown publicly on the org page */
                    $contact_email_val = get_user_meta( $u->ID, 'cugu_contact_email', true )
                                         ?: '<span style="color:#aaa">—</span>';
                    $disp       = ( $org_type === 'Individual' ) ? $u->display_name : $org_name;

                    $about_raw  = get_user_meta( $u->ID, 'cugu_about', true );
                    $about_prev = $about_raw
                        ? esc_html( mb_substr( wp_strip_all_tags( $about_raw ), 0, 10 ) ) . '…'
                        : '<span style="color:#aaa">—</span>';
                    $mem_link   = get_user_meta( $u->ID, 'cugu_membership_link', true );
                    $mem_prev   = $mem_link
                        ? '<span style="color:green">✓</span> ' . esc_html( mb_substr( $mem_link, 0, 10 ) ) . '…'
                        : '<span style="color:#aaa">—</span>';
                    $don_link   = get_user_meta( $u->ID, 'cugu_donation_link', true );
                    $don_prev   = $don_link
                        ? '<span style="color:green">✓</span> ' . esc_html( mb_substr( $don_link, 0, 10 ) ) . '…'
                        : '<span style="color:#aaa">—</span>';
                    /* Updates count — when an org name is set, use the cugu_organisation taxonomy
                       (exactly as the org page does). The taxonomy IS the discriminator; adding a
                       meta_query would miss posts that don't have _cugu_member_update set, causing
                       a mismatch with what the org page actually shows.
                       For the author-fallback (no org name set), keep the meta filter so we don't
                       count unrelated blog posts by the same WP user. */
                    if ( $org_name ) {
                        $upd_count = count( get_posts( [
                            'post_type'      => 'post',
                            'post_status'    => 'publish',
                            'posts_per_page' => -1,
                            'fields'         => 'ids',
                            'tax_query'      => [ [
                                'taxonomy' => 'cugu_organisation',
                                'field'    => 'name',
                                'terms'    => $org_name,
                            ] ],
                        ] ) );
                    } else {
                        $upd_count = count( get_posts( [
                            'post_type'      => 'post',
                            'post_status'    => 'publish',
                            'author'         => $u->ID,
                            'posts_per_page' => -1,
                            'fields'         => 'ids',
                            'meta_query'     => [ [ 'key' => '_cugu_member_update', 'value' => '1' ] ],
                        ] ) );
                    }
                    $docs_raw   = get_user_meta( $u->ID, 'cugu_docs', true );
                    $doc_count  = is_array( $docs_raw ) ? count( $docs_raw ) : 0;
                ?>
                <tr>
                    <td><strong><?php echo esc_html( $disp ); ?></strong></td>
                    <td><span class="cugu-tag"><?php echo esc_html( $org_type ); ?></span></td>
                    <td><?php echo is_string( $contact_email_val ) && strpos( $contact_email_val, '<span' ) === false ? esc_html( $contact_email_val ) : $contact_email_val; ?></td>
                    <td><?php echo esc_html( $managed_by_email ); ?></td>
                    <td><?php echo $about_prev; ?></td>
                    <td><?php echo $mem_prev; ?></td>
                    <td><?php echo $don_prev; ?></td>
                    <td style="text-align:center"><?php echo $upd_count ?: '<span style="color:#aaa">0</span>'; ?></td>
                    <td style="text-align:center"><?php echo $doc_count ?: '<span style="color:#aaa">0</span>'; ?></td>
                    <td><?php echo esc_html( date( 'd M Y', strtotime( $u->user_registered ) ) ); ?></td>
                    <td>
                        <?php if ( $page_id ) : ?>
                        <a href="<?php echo esc_url( get_permalink( $page_id ) ); ?>" target="_blank">View</a>
                        &nbsp;|&nbsp;
                        <a href="<?php echo esc_url( add_query_arg( [ 'page' => 'cugu-entries', 'entry' => $u->ID ], admin_url( 'admin.php' ) ) ); ?>">Edit</a>
                        <?php else : echo '—'; endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <!-- Create Org on behalf of off-site requester -->
            <div class="postbox" style="padding:20px;margin-top:32px">
                <h2 class="hndle" style="padding:0 0 12px;font-size:1rem">Create Organisation on Behalf of Requester</h2>
                <p class="description" style="margin-bottom:16px">Use this when someone has requested membership off-site. The org is created with you as owner. Follow up manually using the contact details to inform them.</p>
                <form method="post">
                    <?php wp_nonce_field( 'cugu_admin_create_org' ); ?>
                    <input type="hidden" name="cugu_admin_create_org" value="1">
                    <table class="form-table" style="max-width:680px">
                        <tr><th><label>Organisation Name *</label></th>
                            <td><input type="text" name="org_name" class="regular-text" required></td></tr>
                        <tr><th><label>Organisation Type *</label></th>
                            <td><select name="org_type" required>
                                <option value="">— select —</option>
                                <?php foreach ( ['Non-Profit Organisation','Registered Society','Trust','Government Body','Educational Institution','Corporate Entity','Informal Community Group','Religious Organisation','Other'] as $t ) : ?>
                                <option value="<?php echo esc_attr($t); ?>"><?php echo esc_html($t); ?></option>
                                <?php endforeach; ?></select></td></tr>
                        <tr><th><label>Location *</label></th>
                            <td><input type="text" name="location" class="regular-text" placeholder="City or District, State" required></td></tr>
                        <tr><th><label>Contact Name *</label></th>
                            <td><input type="text" name="contact_name" class="regular-text" required></td></tr>
                        <tr><th><label>Contact Email *</label></th>
                            <td><input type="email" name="contact_email" class="regular-text" required>
                            <p class="description">Used for your reference and manual follow-up. No email is sent automatically.</p></td></tr>
                        <tr><th><label>Contact Phone</label></th>
                            <td><input type="tel" name="contact_phone" class="regular-text" placeholder="+91 98765 43210"></td></tr>
                        <tr><th><label>About</label></th>
                            <td><textarea name="about" class="large-text" rows="4"></textarea></td></tr>
                        <tr><td colspan="2"><hr><p class="description"><strong>For your organisation</strong> — all optional, can be updated later by the org owner from their settings.</p></td></tr>
                        <tr><th><label>Website membership link</label></th>
                            <td><input type="url" name="website_link" class="regular-text" placeholder="https://yourorg.com/join">
                            <p class="description">If set, a Join as Member button appears on the org page</p></td></tr>
                        <tr><th><label>Facebook page link</label></th>
                            <td><input type="url" name="facebook_link" class="regular-text" placeholder="https://facebook.com/yourpage"></td></tr>
                        <tr><th><label>Instagram page link</label></th>
                            <td><input type="url" name="instagram_link" class="regular-text" placeholder="https://instagram.com/yourhandle"></td></tr>
                        <tr><th><label>WhatsApp group link</label></th>
                            <td><input type="url" name="whatsapp_link" class="regular-text" placeholder="https://chat.whatsapp.com/..."></td></tr>
                        <tr><th><label>LinkedIn page link</label></th>
                            <td><input type="url" name="linkedin_link" class="regular-text" placeholder="https://linkedin.com/company/yourorg"></td></tr>
                        <tr><th><label>Donation page link</label></th>
                            <td><input type="url" name="donation_link" class="regular-text" placeholder="https://razorpay.com/... or UPI link">
                            <p class="description">If set, a Donate tab appears on the org page</p></td></tr>
                        <tr><th><label>Any other links</label></th>
                            <td><textarea name="other_links" class="large-text" rows="3" placeholder="YouTube, Twitter/X, website, etc. — one per line"></textarea></td></tr>
                        <tr><th><label>Enable Useful Docs tab</label></th>
                            <td><label><input type="checkbox" name="upload_guides" value="1">
                            Allow org to upload guides and documents</label></td></tr>
                    </table>
                    <p><input type="submit" class="button button-primary" value="Create Organisation"></p>
                </form>
            </div>
        </div>
        <script>
        function cuiAdminRemove(userId, nonce) {
            var reason = prompt('Optional: reason for removing this member (will be recorded):');
            if (reason === null) return;
            if (!confirm('Remove this member? Their page will be unpublished and they will be marked inactive.')) return;
            fetch(ajaxurl, {
                method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
                body:'action=cugu_admin_remove_member&user_id='+userId+'&reason='+encodeURIComponent(reason||'')+'&nonce='+encodeURIComponent(nonce)
            }).then(r=>r.json()).then(d=>{ if(d.success) location.reload(); else alert(d.data.message); });
        }
        </script>
        <?php
    }

    /* ══════════════════════════════════════════════════════════
       ADMIN ORG CREATION
    ══════════════════════════════════════════════════════════ */
    private function handle_admin_create_org( $post ) {
        $org_name      = sanitize_text_field( $post['org_name']      ?? '' );
        $org_type      = sanitize_text_field( $post['org_type']      ?? '' );
        $location      = sanitize_text_field( $post['location']      ?? '' );
        $contact_name  = sanitize_text_field( $post['contact_name']  ?? '' );
        $contact_email = sanitize_email(      $post['contact_email'] ?? '' );
        $contact_phone = sanitize_text_field( $post['contact_phone'] ?? '' );
        $about         = wp_kses_post(        $post['about']         ?? '' );
        $website_link  = esc_url_raw(         $post['website_link']  ?? '' );
        $facebook_link = esc_url_raw(         $post['facebook_link'] ?? '' );
        $instagram_link= esc_url_raw(         $post['instagram_link']?? '' );
        $whatsapp_link = esc_url_raw(         $post['whatsapp_link'] ?? '' );
        $linkedin_link = esc_url_raw(         $post['linkedin_link'] ?? '' );
        $donation_link = esc_url_raw(         $post['donation_link'] ?? '' );
        $other_links   = sanitize_textarea_field( $post['other_links'] ?? '' );
        $upload_guides = ! empty( $post['upload_guides'] ) ? 1 : 0;

        if ( ! $org_name || ! $org_type || ! $location || ! $contact_name || ! $contact_email ) {
            return '<div class="notice notice-error"><p>All required fields must be filled in.</p></div>';
        }

        /* Create a WP user account for the org */
        $admin_id  = get_current_user_id();
        $username  = 'org-' . sanitize_title( $org_name ) . '-' . wp_generate_password( 5, false );
        $int_email = 'org-' . uniqid() . '@internal.cleanupgreenup.org';

        $new_user_id = wp_insert_user( [
            'user_login'   => $username,
            'user_email'   => $int_email,
            'user_pass'    => wp_generate_password( 24 ),
            'display_name' => $org_name,
            'role'         => 'org_owner',
        ] );

        if ( is_wp_error( $new_user_id ) ) {
            return '<div class="notice notice-error"><p>Could not create org account: '
                . esc_html( $new_user_id->get_error_message() ) . '</p></div>';
        }

        /* Set all org meta — identical to what a self-registered org would have */
        $meta_map = [
            'cugu_org_type'       => $org_type,
            'cugu_org_name'       => $org_name,
            'cugu_location'       => $location,
            'cugu_about'          => $about,
            'cugu_contact_name'   => $contact_name,
            'cugu_contact_email'  => $contact_email,
            'cugu_contact_phone'  => $contact_phone,
            'cugu_website_link'   => $website_link,
            'cugu_facebook_link'  => $facebook_link,
            'cugu_instagram_link' => $instagram_link,
            'cugu_whatsapp_link'  => $whatsapp_link,
            'cugu_linkedin_link'  => $linkedin_link,
            'cugu_donation_link'  => $donation_link,
            'cugu_other_links'    => $other_links,
            'cugu_upload_guides'  => $upload_guides,
            'cugu_status'         => 'active',
            'cugu_managed_by'     => $admin_id,
        ];
        foreach ( $meta_map as $key => $val ) {
            update_user_meta( $new_user_id, $key, $val );
        }

        /* Create the org WP page */
        $page_id = wp_insert_post( [
            'post_title'   => $org_name,
            'post_content' => '[cugu_org_page]',
            'post_status'  => 'publish',
            'post_type'    => 'page',
            'post_author'  => $new_user_id,
        ] );

        if ( ! is_wp_error( $page_id ) ) {
            update_user_meta( $new_user_id, 'cugu_page_id', $page_id );
            wp_set_object_terms( $page_id, $location, 'cugu_location' );
            wp_set_object_terms( $page_id, $org_name, 'cugu_organisation' );
        }

        cugu_log( 'admin_org_created', $admin_id,
            "Admin created org '{$org_name}' (user #{$new_user_id}), contact: {$contact_name} <{$contact_email}>" );

        do_action( 'cugu_org_created_by_admin', $new_user_id, $admin_id );

        return '<div class="notice notice-success is-dismissible"><p>'
            . 'Organisation <strong>' . esc_html( $org_name ) . '</strong> created. '
            . 'Contact: ' . esc_html( $contact_name ) . ' &lt;' . esc_html( $contact_email ) . '&gt;'
            . ' — follow up manually to inform them.</p></div>';
    }

    /* ══════════════════════════════════════════════════════════
       MESSAGES
    ══════════════════════════════════════════════════════════ */
    public function page_messages() {

        $dashboard_url = admin_url( 'admin.php?page=cugu-members' );
        echo '<div class="cugu-admin-back"><a href="' . esc_url( $dashboard_url ) . '">&larr; Dashboard</a></div>';
        ( new CUGU_Messaging() )->render_admin_page();
    }

    /* ══════════════════════════════════════════════════════════
       LOGS
    ══════════════════════════════════════════════════════════ */
    public function page_logs() {

        $dashboard_url = admin_url( 'admin.php?page=cugu-members' );
        echo '<div class="cugu-admin-back"><a href="' . esc_url( $dashboard_url ) . '">&larr; Dashboard</a></div>';
        global $wpdb;
        $per_page    = 50;
        $cur_page    = max( 1, intval( $_GET['paged']    ?? 1 ) );
        $type_filter = sanitize_text_field( $_GET['log_type'] ?? '' );
        $offset      = ( $cur_page - 1 ) * $per_page;

        $where = $type_filter
            ? $wpdb->prepare( 'WHERE log_type = %s', $type_filter )
            : '';

        $logs  = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}cugu_logs {$where} ORDER BY log_time DESC LIMIT {$per_page} OFFSET {$offset}" );
        $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}cugu_logs {$where}" );

        $nonce = wp_create_nonce( 'cugu_admin_nonce' );
        ?>
        <div class="wrap cugu-admin">
            <h1>Transaction Logs <span class="cugu-count"><?php echo number_format( $total ); ?></span></h1>

            <div class="cugu-log-filters">
                <form method="get">
                    <input type="hidden" name="page" value="cugu-logs">
                    <select name="log_type">
                        <option value="">All Types</option>
                        <?php
                        $types = [ 'registration', 'update_posted', 'settings_updated', 'password_reset', 'doc_upload', 'error', 'debug' ];
                        foreach ( $types as $t ) : ?>
                        <option value="<?php echo esc_attr( $t ); ?>" <?php selected( $type_filter, $t ); ?>><?php echo esc_html( $t ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php submit_button( 'Filter', 'secondary', '', false ); ?>
                    <a href="?page=cugu-logs" class="button">Clear filter</a>
                    <button type="button" class="button" onclick="cuiClearLogs('<?php echo $nonce; ?>')">🗑 Clear all logs</button>
                </form>
            </div>

            <?php $this->render_log_table( $logs ); ?>

            <?php
            $total_pages = ceil( $total / $per_page );
            if ( $total_pages > 1 ) :
            ?>
            <div class="tablenav bottom">
                <div class="tablenav-pages">
                    <?php for ( $i = 1; $i <= $total_pages; $i++ ) :
                        $cls = $i === $cur_page ? 'button button-primary' : 'button'; ?>
                    <a class="<?php echo $cls; ?>" href="?page=cugu-logs&paged=<?php echo $i; ?>&log_type=<?php echo esc_attr( $type_filter ); ?>"><?php echo $i; ?></a>
                    <?php endfor; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <script>
        function cuiClearLogs(nonce) {
            if (!confirm('Clear ALL log entries? This cannot be undone.')) return;
            fetch(ajaxurl, {
                method: 'POST',
                headers: {'Content-Type':'application/x-www-form-urlencoded'},
                body: 'action=cugu_clear_logs&nonce=' + encodeURIComponent(nonce)
            })
            .then(r => r.json())
            .then(d => { if (d.success) location.reload(); else alert(d.data.message); });
        }
        </script>
        <?php
    }

    /* ══════════════════════════════════════════════════════════
       SETTINGS
    ══════════════════════════════════════════════════════════ */
    public function page_settings() {

        $dashboard_url = admin_url( 'admin.php?page=cugu-members' );
        echo '<div class="cugu-admin-back"><a href="' . esc_url( $dashboard_url ) . '">&larr; Dashboard</a></div>';
        $saved = false;
        if ( isset( $_POST['cugu_save'] ) ) {
            check_admin_referer( 'cugu_settings_save' );
            update_option( 'cugu_admin_email',        sanitize_email(      $_POST['cugu_admin_email']        ?? '' ) );
            update_option( 'cugu_extra_admin_emails', sanitize_text_field( $_POST['cugu_extra_admin_emails'] ?? '' ) );
            update_option( 'cugu_from_name',          sanitize_text_field( $_POST['cugu_from_name']          ?? '' ) );
            update_option( 'cugu_from_email',         sanitize_email(      $_POST['cugu_from_email']         ?? '' ) );
            update_option( 'cugu_register_page_id',   intval(              $_POST['cugu_register_page_id']   ?? 0  ) );
            update_option( 'cugu_login_page_id',      intval(              $_POST['cugu_login_page_id']      ?? 0  ) );
            update_option( 'cugu_complete_profile_page_id', intval(        $_POST['cugu_complete_profile_page_id'] ?? 0 ) );
            update_option( 'cugu_messages_page_id',         intval(        $_POST['cugu_messages_page_id']         ?? 0 ) );
            update_option( 'cugu_my_orgs_page_id',          intval(        $_POST['cugu_my_orgs_page_id']          ?? 0 ) );
            update_option( 'cugu_my_page_page_id',          intval(        $_POST['cugu_my_page_page_id']          ?? 0 ) );
            update_option( 'cugu_archive_posts_per_page',   max( 5, intval( $_POST['cugu_archive_posts_per_page'] ?? 20 ) ) );
            update_option( 'cugu_archive_page_id',          intval( $_POST['cugu_archive_page_id'] ?? 0 ) );
            update_option( 'cugu_archive_after_months',     max( 1, intval( $_POST['cugu_archive_after_months']   ?? 3 ) ) );
            update_option( 'cugu_delete_after_months',      max( 1, intval( $_POST['cugu_delete_after_months']    ?? 12 ) ) );
            update_option( 'cugu_menu_location',        sanitize_text_field( $_POST['cugu_menu_location']        ?? '' ) );
            update_option( 'cugu_mobile_menu_location', sanitize_text_field( $_POST['cugu_mobile_menu_location'] ?? '' ) );
            update_option( 'cugu_email_log_retain_months', max( 1, intval( $_POST['cugu_email_log_retain_months'] ?? 12 ) ) );
            update_option( 'cugu_email_log_keep_runs',     max( 1, intval( $_POST['cugu_email_log_keep_runs']     ?? 3  ) ) );
            update_option( 'cugu_debug_mode',         ! empty( $_POST['cugu_debug_mode'] ) ? 1 : 0 );
            update_option( 'cugu_recaptcha_site_key',  sanitize_text_field( $_POST['cugu_recaptcha_site_key']  ?? '' ) );
            update_option( 'cugu_recaptcha_secret_key', sanitize_text_field( $_POST['cugu_recaptcha_secret_key'] ?? '' ) );
            update_option( 'cugu_recaptcha_threshold',  (float) ( $_POST['cugu_recaptcha_threshold'] ?? 0.5 ) );
            $saved = true;
        }
        $pages = get_pages();
        $nonce = wp_create_nonce( 'cugu_admin_nonce' );
        ?>
        <div class="wrap cugu-admin">
            <h1>Plugin Settings</h1>

            <?php if ( $saved ) : ?>
            <div class="notice notice-success is-dismissible"><p>Settings saved.</p></div>
            <?php endif; ?>

            <form method="post">
                <?php wp_nonce_field( 'cugu_settings_save' ); ?>

                <h2>Plugin Info</h2>
                <table class="form-table">
                    <tr><th>Version</th><td><strong><?php echo esc_html( CUGU_VERSION ); ?></strong></td></tr>
                    <tr><th>Shortcodes</th><td>
                        <code>[cugu_register]</code> &mdash; registration form<br>
                        <code>[cugu_org_page]</code> &mdash; organisation page (auto-inserted)<br>
                        <code>[cugu_login]</code> &mdash; branded member login form<br>
                        <code>[cugu_members_directory]</code> &mdash; searchable member organisations grid
                    </td></tr>
                </table>

                <h2>Email Settings</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="cugu_admin_email">Primary Admin Email</label></th>
                        <td><input type="email" id="cugu_admin_email" name="cugu_admin_email"
                                   value="<?php echo esc_attr( get_option( 'cugu_admin_email', CUGU_ADMIN_EMAIL ) ); ?>"
                                   class="regular-text"></td>
                    </tr>
                    <tr>
                        <th><label for="cugu_extra_admin_emails">Additional Admin Emails</label></th>
                        <td>
                            <input type="text" id="cugu_extra_admin_emails" name="cugu_extra_admin_emails"
                                   value="<?php echo esc_attr( get_option( 'cugu_extra_admin_emails', '' ) ); ?>"
                                   class="regular-text" placeholder="email1@example.com, email2@example.com">
                            <p class="description">Comma-separated. These also receive all notifications.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="cugu_from_name">From Name</label></th>
                        <td><input type="text" id="cugu_from_name" name="cugu_from_name"
                                   value="<?php echo esc_attr( get_option( 'cugu_from_name', 'The CleanUp GreenUp Alliance India' ) ); ?>"
                                   class="regular-text"></td>
                    </tr>
                    <tr>
                        <th><label for="cugu_from_email">From Email</label></th>
                        <td><input type="email" id="cugu_from_email" name="cugu_from_email"
                                   value="<?php echo esc_attr( get_option( 'cugu_from_email', get_option( 'admin_email' ) ) ); ?>"
                                   class="regular-text"></td>
                    </tr>
                </table>

                <h2>Page Settings</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="cugu_register_page_id">Registration Page</label></th>
                        <td>
                            <select id="cugu_register_page_id" name="cugu_register_page_id">
                                <option value="">— select page —</option>
                                <?php foreach ( $pages as $p ) : ?>
                                <option value="<?php echo $p->ID; ?>" <?php selected( get_option( 'cugu_register_page_id' ), $p->ID ); ?>>
                                    <?php echo esc_html( $p->post_title ); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description">The page where you put the <code>[cugu_register]</code> shortcode.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="cugu_login_page_id">Login Page</label></th>
                        <td>
                            <select id="cugu_login_page_id" name="cugu_login_page_id">
                                <option value="">— select page —</option>
                                <?php foreach ( $pages as $p ) : ?>
                                <option value="<?php echo $p->ID; ?>" <?php selected( get_option( 'cugu_login_page_id' ), $p->ID ); ?>>
                                    <?php echo esc_html( $p->post_title ); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description">The page where you put the <code>[cugu_login]</code> shortcode. Point Astra's Account element here too.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="cugu_complete_profile_page_id">Complete Profile Page</label></th>
                        <td>
                            <select id="cugu_complete_profile_page_id" name="cugu_complete_profile_page_id">
                                <option value="">— select page —</option>
                                <?php foreach ( $pages as $p ) : ?>
                                <option value="<?php echo $p->ID; ?>" <?php selected( get_option( 'cugu_complete_profile_page_id' ), $p->ID ); ?>>
                                    <?php echo esc_html( $p->post_title ); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description">The page with <code>[cugu_complete_profile]</code> — social login users are redirected here to finish their profile.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="cugu_messages_page_id">Messages Page</label></th>
                        <td>
                            <select id="cugu_messages_page_id" name="cugu_messages_page_id">
                                <option value="">— select page —</option>
                                <?php foreach ( $pages as $p ) : ?>
                                <option value="<?php echo $p->ID; ?>" <?php selected( get_option( 'cugu_messages_page_id' ), $p->ID ); ?>>
                                    <?php echo esc_html( $p->post_title ); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description">The page with <code>[cugu_messages]</code>.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="cugu_my_orgs_page_id">My Orgs Page</label></th>
                        <td>
                            <select id="cugu_my_orgs_page_id" name="cugu_my_orgs_page_id">
                                <option value="">— select page —</option>
                                <?php foreach ( $pages as $p ) : ?>
                                <option value="<?php echo $p->ID; ?>" <?php selected( get_option( 'cugu_my_orgs_page_id' ), $p->ID ); ?>>
                                    <?php echo esc_html( $p->post_title ); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description">The page with <code>[cugu_my_orgs]</code>. Multi-org users are redirected here after login.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="cugu_my_page_page_id">My Page Page</label></th>
                        <td>
                            <select id="cugu_my_page_page_id" name="cugu_my_page_page_id">
                                <option value="">— select page —</option>
                                <?php foreach ( $pages as $p ) : ?>
                                <option value="<?php echo $p->ID; ?>" <?php selected( get_option( 'cugu_my_page_page_id' ), $p->ID ); ?>>
                                    <?php echo esc_html( $p->post_title ); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description">The page with <code>[cugu_my_page]</code>. Individual members are redirected here after login.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="cugu_archive_posts_per_page">Posts Archive — Posts Per Page</label></th>
                        <td>
                            <input type="number" id="cugu_archive_posts_per_page" name="cugu_archive_posts_per_page"
                                   value="<?php echo esc_attr( get_option( 'cugu_archive_posts_per_page', 20 ) ); ?>"
                                   min="5" max="100" style="width:80px"> posts
                            <p class="description">How many updates to show per page on the [cugu_posts_archive] page. Default: 20.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="cugu_archive_page_id">Posts Archive Page</label></th>
                        <td>
                            <select id="cugu_archive_page_id" name="cugu_archive_page_id">
                                <option value="">— select page —</option>
                                <?php foreach ( $pages as $p ) : ?>
                                <option value="<?php echo $p->ID; ?>" <?php selected( get_option( 'cugu_archive_page_id' ), $p->ID ); ?>>
                                    <?php echo esc_html( $p->post_title ); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description">The full archive page with [cugu_posts_archive]. Used for the "View all updates →" link on the home page teaser.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="cugu_archive_after_months">Archive Inactive Threads After</label></th>
                        <td>
                            <input type="number" id="cugu_archive_after_months" name="cugu_archive_after_months"
                                   value="<?php echo esc_attr( get_option( 'cugu_archive_after_months', 3 ) ); ?>"
                                   min="1" max="24" style="width:70px"> months
                            <p class="description">Threads with no activity for this many months are automatically archived. Default: 3.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="cugu_delete_after_months">Permanently Delete Archived Threads After</label></th>
                        <td>
                            <input type="number" id="cugu_delete_after_months" name="cugu_delete_after_months"
                                   value="<?php echo esc_attr( get_option( 'cugu_delete_after_months', 12 ) ); ?>"
                                   min="1" max="60" style="width:70px"> months
                            <p class="description">Archived threads are permanently deleted (including all attachments) after this many months. Default: 12.</p>
                        </td>
                    </tr>
                <table class="form-table">
                    <tr>
                        <th><label for="cugu_menu_location">Desktop Menu Location</label></th>
                        <td>
                            <?php $menu_locations = get_registered_nav_menus(); ?>
                            <select id="cugu_menu_location" name="cugu_menu_location">
                                <option value="">— disabled —</option>
                                <?php foreach ( $menu_locations as $location => $label ) : ?>
                                <option value="<?php echo esc_attr( $location ); ?>" <?php selected( get_option( 'cugu_menu_location' ), $location ); ?>>
                                    <?php echo esc_html( $label ); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description">Plugin injects My Orgs / My Page / Messages / Log Out into this menu for logged-in members.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="cugu_mobile_menu_location">Mobile Menu Location</label></th>
                        <td>
                            <select id="cugu_mobile_menu_location" name="cugu_mobile_menu_location">
                                <option value="">— disabled —</option>
                                <?php foreach ( $menu_locations as $location => $label ) : ?>
                                <option value="<?php echo esc_attr( $location ); ?>" <?php selected( get_option( 'cugu_mobile_menu_location' ), $location ); ?>>
                                    <?php echo esc_html( $label ); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description">Same links injected into the mobile menu. In Astra Pro this is usually "Mobile Header" or similar.</p>
                        </td>
                    </tr>
                </table>

                <h2>Email Logs</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="cugu_email_log_retain_months">Transactional Email Log Retention</label></th>
                        <td>
                            <input type="number" id="cugu_email_log_retain_months" name="cugu_email_log_retain_months"
                                   value="<?php echo intval( get_option( 'cugu_email_log_retain_months', 12 ) ); ?>"
                                   min="1" max="120" style="width:80px"> months
                            <p class="description">How long to keep logs of registration, settings, org events. Default: 12 months.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="cugu_email_log_keep_runs">Update Notification Runs to Keep</label></th>
                        <td>
                            <input type="number" id="cugu_email_log_keep_runs" name="cugu_email_log_keep_runs"
                                   value="<?php echo intval( get_option( 'cugu_email_log_keep_runs', 3 ) ); ?>"
                                   min="1" max="100" style="width:80px"> runs
                            <p class="description">How many past update notification broadcasts to retain logs for. Default: 3.</p>
                        </td>
                    </tr>
                </table>

                <h2>reCAPTCHA v3</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="cugu_recaptcha_site_key">Site Key</label></th>
                        <td>
                            <input type="text" id="cugu_recaptcha_site_key" name="cugu_recaptcha_site_key"
                                   value="<?php echo esc_attr( get_option( 'cugu_recaptcha_site_key', '' ) ); ?>"
                                   class="regular-text">
                            <p class="description">From <a href="https://www.google.com/recaptcha" target="_blank">google.com/recaptcha</a> → v3 → your site.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="cugu_recaptcha_secret_key">Secret Key</label></th>
                        <td>
                            <input type="password" id="cugu_recaptcha_secret_key" name="cugu_recaptcha_secret_key"
                                   value="<?php echo esc_attr( get_option( 'cugu_recaptcha_secret_key', '' ) ); ?>"
                                   class="regular-text" autocomplete="off">
                            <p class="description">Keep this private. Never share it or commit it to version control.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="cugu_recaptcha_threshold">Score Threshold</label></th>
                        <td>
                            <input type="number" id="cugu_recaptcha_threshold" name="cugu_recaptcha_threshold"
                                   value="<?php echo esc_attr( get_option( 'cugu_recaptcha_threshold', '0.5' ) ); ?>"
                                   min="0.1" max="0.9" step="0.1" style="width:80px">
                            <p class="description">0.1 = accept almost everyone · 0.9 = very strict. Default 0.5 is recommended. Submissions scoring below this are rejected as likely bots.</p>
                        </td>
                    </tr>
                </table>

                <h2>Debug</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="cugu_debug_mode">Debug Mode</label></th>
                        <td>
                            <label>
                                <input type="checkbox" id="cugu_debug_mode" name="cugu_debug_mode" value="1"
                                       <?php checked( get_option( 'cugu_debug_mode' ), 1 ); ?>>
                                Enable verbose debug logging (all events logged, not just key ones)
                            </label>
                        </td>
                    </tr>
                </table>

                <?php submit_button( 'Save Settings', 'primary', 'cugu_save' ); ?>
            </form>

            <hr>

            <h2>Test Email</h2>
            <p>
                <input type="email" id="cugu_test_email" placeholder="recipient@example.com" class="regular-text">
                <button type="button" class="button" onclick="cuiTestEmail('<?php echo $nonce; ?>')">Send Test Email</button>
                <span id="cugu-test-result" style="margin-left:10px;font-weight:600"></span>
            </p>
        </div>

        <script>
        function cuiTestEmail(nonce) {
            var email  = document.getElementById('cugu_test_email').value;
            var result = document.getElementById('cugu-test-result');
            if (!email) { alert('Please enter an email address'); return; }
            result.textContent = 'Sending…';
            result.style.color = '#555';
            fetch(ajaxurl, {
                method: 'POST',
                headers: {'Content-Type':'application/x-www-form-urlencoded'},
                body: 'action=cugu_test_email&email=' + encodeURIComponent(email) + '&nonce=' + encodeURIComponent(nonce)
            })
            .then(r => r.json())
            .then(d => {
                result.textContent = d.success ? '✓ Email sent!' : '✗ ' + d.data.message;
                result.style.color = d.success ? 'green' : 'red';
            });
        }
        </script>
        <?php
    }

    /* ══════════════════════════════════════════════════════════
       ENTRIES — LIST + DETAIL/EDIT
    ══════════════════════════════════════════════════════════ */
    public function page_entries() {

        $dashboard_url = admin_url( 'admin.php?page=cugu-members' );
        echo '<div class="cugu-admin-back"><a href="' . esc_url( $dashboard_url ) . '">&larr; Dashboard</a></div>';
        /* Save if submitted */
        if ( isset( $_POST['cugu_save_entry'], $_GET['entry'] ) ) {
            $uid = intval( $_GET['entry'] );
            check_admin_referer( 'cugu_save_entry_' . $uid );
            $this->save_entry( $uid );
            echo '<div class="notice notice-success is-dismissible"><p>Entry saved.</p></div>';
        }

        if ( isset( $_GET['entry'] ) ) {
            $this->render_entry_detail( intval( $_GET['entry'] ) );
        } else {
            $this->render_entries_list();
        }
    }

    private function render_entries_list() {
        $members = get_users( [
            'meta_key' => 'cugu_org_type',
            'orderby'  => 'registered',
            'order'    => 'DESC',
        ] );
        ?>
        <div class="wrap cugu-admin">
            <h1>Entries <span class="cugu-count"><?php echo count( $members ); ?></span></h1>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th>Name / Organisation</th>
                        <th>Type</th>
                        <th>Email</th>
                        <th>Location</th>
                        <th>Mobile</th>
                        <th>Registered</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ( $members as $u ) :
                    $org_type = get_user_meta( $u->ID, 'cugu_org_type', true );
                    $org_name = get_user_meta( $u->ID, 'cugu_org_name', true );
                    $location = get_user_meta( $u->ID, 'cugu_location', true );
                    $mobile   = get_user_meta( $u->ID, 'cugu_mobile',   true );
                    $disp     = ( $org_type === 'Individual' ) ? $u->display_name : $org_name;
                    $logo_id  = get_user_meta( $u->ID, 'cugu_logo', true );
                    $status   = get_user_meta( $u->ID, 'cugu_status', true ) ?: 'active';
                    $nonce    = wp_create_nonce( 'cugu_admin_nonce' );
                ?>
                <tr>
                    <td>
                        <?php if ( $logo_id ) : ?>
                        <?php echo wp_get_attachment_image( $logo_id, [ 32, 32 ], false, [ 'style' => 'border-radius:4px;vertical-align:middle;margin-right:8px' ] ); ?>
                        <?php endif; ?>
                        <strong><?php echo esc_html( $disp ); ?></strong>
                    </td>
                    <td><span class="cugu-tag"><?php echo esc_html( $org_type ); ?></span></td>
                    <td><?php echo esc_html( $u->user_email ); ?></td>
                    <td><?php echo esc_html( $location ); ?></td>
                    <td><?php echo esc_html( $mobile ); ?></td>
                    <td><?php echo esc_html( date( 'd M Y', strtotime( $u->user_registered ) ) ); ?></td>
                    <td>
                        <a href="<?php echo esc_url( add_query_arg( [ 'page' => 'cugu-entries', 'entry' => $u->ID ], admin_url( 'admin.php' ) ) ); ?>" class="button button-small">View / Edit</a>
                        <?php if ( $status === 'active' ) : ?>
                        &nbsp;<button class="button button-small" style="color:#c0392b" onclick="cuiAdminRemove(<?php echo $u->ID; ?>,'<?php echo $nonce; ?>')">Remove</button>
                        <?php else : ?>
                        &nbsp;<span style="color:#c0392b;font-size:.85em">Inactive</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <?php
            /* ── Set / Transfer Org Owner ───────────────────────────────────────
               All org-type members as an org dropdown; all WP users as an owner
               dropdown. Uses AJAX so the list doesn't need to reload.          */
            $orgs_for_transfer = get_users( [
                'meta_query' => [
                    'relation' => 'AND',
                    [ 'key' => 'cugu_org_type', 'compare' => 'EXISTS' ],
                    [ 'key' => 'cugu_org_type', 'value'   => 'Individual', 'compare' => '!=' ],
                    [ 'key' => 'cugu_org_type', 'value'   => '',           'compare' => '!=' ],
                ],
                'orderby' => 'display_name',
            ] );
            $all_wp_users = get_users( [
                'orderby' => 'user_email',
                'order'   => 'ASC',
                'fields'  => [ 'ID', 'user_email', 'display_name' ],
            ] );
            $set_owner_nonce = wp_create_nonce( 'cugu_admin_nonce' );
            ?>
            <h2 style="margin-top:40px">Set / Transfer Org Owner</h2>
            <p style="color:#5a7a73;max-width:700px">
                Select an organisation and a WP user to become its managing owner.
                The chosen user's login email will be shown in the "Managed By" column
                and they will be able to edit that org's page, settings, and updates
                after logging in with their own account.
            </p>
            <div id="cugu-set-owner-msg" style="max-width:700px"></div>
            <table class="form-table" style="max-width:700px">
                <tr>
                    <th scope="row"><label for="cugu-so-org">Organisation</label></th>
                    <td>
                        <select id="cugu-so-org" style="min-width:280px">
                            <option value="">— select org —</option>
                            <?php foreach ( $orgs_for_transfer as $org ) :
                                $oname = get_user_meta( $org->ID, 'cugu_org_name', true ) ?: $org->display_name;
                            ?>
                            <option value="<?php echo esc_attr( $org->ID ); ?>"><?php echo esc_html( $oname ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="cugu-so-owner">New Owner (WP user)</label></th>
                    <td>
                        <select id="cugu-so-owner" style="min-width:280px">
                            <option value="">— select user —</option>
                            <?php foreach ( $all_wp_users as $wu ) : ?>
                            <option value="<?php echo esc_attr( $wu->ID ); ?>">
                                <?php echo esc_html( $wu->user_email . ( $wu->display_name ? ' (' . $wu->display_name . ')' : '' ) ); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Notify new owner</th>
                    <td>
                        <label>
                            <input type="checkbox" id="cugu-so-notify" value="1" checked>
                            Send email to new owner with their login link and org details
                        </label>
                    </td>
                </tr>
            </table>
            <p>
                <button class="button button-primary" id="cugu-so-submit">Set Owner</button>
            </p>
            <script>
            document.getElementById('cugu-so-submit').addEventListener('click', function() {
                var orgId   = document.getElementById('cugu-so-org').value;
                var ownerId = document.getElementById('cugu-so-owner').value;
                var notify  = document.getElementById('cugu-so-notify').checked ? 1 : 0;
                var msgEl   = document.getElementById('cugu-set-owner-msg');
                if ( !orgId || !ownerId ) {
                    msgEl.innerHTML = '<div class="notice notice-error inline"><p>Please select both an organisation and a new owner.</p></div>';
                    return;
                }
                this.disabled = true;
                this.textContent = 'Saving…';
                var btn = this;
                var fd = new FormData();
                fd.append('action',   'cugu_admin_set_owner');
                fd.append('nonce',    '<?php echo esc_js( $set_owner_nonce ); ?>');
                fd.append('org_id',   orgId);
                fd.append('owner_id', ownerId);
                fd.append('notify',   notify);
                fetch('<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>', { method: 'POST', body: fd })
                    .then(function(r) { return r.json(); })
                    .then(function(d) {
                        if (d.success) {
                            msgEl.innerHTML = '<div class="notice notice-success inline"><p>' + d.data.message + '</p></div>';
                        } else {
                            msgEl.innerHTML = '<div class="notice notice-error inline"><p>' + (d.data && d.data.message ? d.data.message : 'Error.') + '</p></div>';
                        }
                        btn.disabled = false;
                        btn.textContent = 'Set Owner';
                    });
            });
            </script>

        </div>
        <?php
    }

    private function render_entry_detail( $user_id ) {
        $user     = get_userdata( $user_id );
        if ( ! $user ) { echo '<div class="wrap"><p>User not found.</p></div>'; return; }

        $org_type   = get_user_meta( $user_id, 'cugu_org_type', true );
        $is_ind     = $org_type === 'Individual';
        $logo_id    = get_user_meta( $user_id, 'cugu_logo',    true );
        $page_id    = get_user_meta( $user_id, 'cugu_page_id', true );
        $list_url   = add_query_arg( [ 'page' => 'cugu-entries' ], admin_url( 'admin.php' ) );
        $org_types  = [ 'Non-Profit Organisation','Registered Society','Trust','Government Body',
                        'Educational Institution','Corporate Entity','Informal Volunteer Community',
                        'Religious Organisation','Other' ];
        ?>
        <div class="wrap cugu-admin">
            <h1>
                <?php echo esc_html( $is_ind ? $user->display_name : get_user_meta( $user_id, 'cugu_org_name', true ) ); ?>
                <span class="cugu-tag" style="margin-left:10px"><?php echo esc_html( $org_type ); ?></span>
            </h1>
            <p><a href="<?php echo esc_url( $list_url ); ?>">&larr; Back to Entries</a>
            <?php if ( $page_id ) : ?>
            &nbsp;|&nbsp; <a href="<?php echo esc_url( get_permalink( $page_id ) ); ?>" target="_blank">View Org Page ↗</a>
            <?php endif; ?>
            </p>

            <form method="post" enctype="multipart/form-data">
                <?php wp_nonce_field( 'cugu_save_entry_' . $user_id ); ?>

                <h2>Organisation Details</h2>
                <table class="form-table" style="max-width:700px">
                    <tr><th>Email (read only)</th>
                        <td><input type="email" class="regular-text" value="<?php echo esc_attr( $user->user_email ); ?>" disabled>
                        <p class="description">Email controls account access and cannot be changed here.</p></td></tr>

                    <?php if ( $is_ind ) : ?>
                    <tr><th><label>First Name</label></th>
                        <td><input type="text" name="first_name" class="regular-text" value="<?php echo esc_attr( $user->first_name ); ?>"></td></tr>
                    <tr><th><label>Last Name</label></th>
                        <td><input type="text" name="last_name" class="regular-text" value="<?php echo esc_attr( $user->last_name ); ?>"></td></tr>
                    <?php else : ?>
                    <tr><th><label>Organisation Type</label></th>
                        <td><select name="org_type" class="regular-text" id="admin-otype-<?php echo $user_id; ?>">
                            <?php foreach ( $org_types as $t ) : ?>
                            <option value="<?php echo esc_attr($t); ?>" <?php selected( get_user_meta($user_id,'cugu_org_type',true), $t ); ?>><?php echo esc_html($t); ?></option>
                            <?php endforeach; ?>
                            </select>
                        </td></tr>
                    <tr><th><label>Type (if Other)</label></th>
                        <td><input type="text" name="org_type_other" class="regular-text" value="<?php echo esc_attr( get_user_meta($user_id,'cugu_org_type_other',true) ); ?>"></td></tr>
                    <tr><th><label>Organisation Name</label></th>
                        <td><input type="text" name="org_name" class="regular-text" value="<?php echo esc_attr( get_user_meta($user_id,'cugu_org_name',true) ); ?>"></td></tr>
                    <tr><th><label>Contact Name</label></th>
                        <td><input type="text" name="contact_name" class="regular-text" value="<?php echo esc_attr( get_user_meta($user_id,'cugu_contact_name',true) ); ?>"></td></tr>
                    <tr><th><label>Contact Phone</label></th>
                        <td><input type="tel" name="contact_phone" class="regular-text" value="<?php echo esc_attr( get_user_meta($user_id,'cugu_contact_phone',true) ); ?>"></td></tr>
                    <?php endif; ?>

                    <tr><th><label>Location</label></th>
                        <td><input type="text" name="location" class="regular-text" value="<?php echo esc_attr( get_user_meta($user_id,'cugu_location',true) ); ?>"></td></tr>
                    <tr><th><label>Mobile (private)</label></th>
                        <td><input type="tel" name="mobile" class="regular-text" value="<?php echo esc_attr( get_user_meta($user_id,'cugu_mobile',true) ); ?>"></td></tr>
                    <tr><th><label>About</label></th>
                        <td><textarea name="about" class="large-text" rows="6"><?php echo esc_textarea( get_user_meta($user_id,'cugu_about',true) ); ?></textarea></td></tr>
                </table>

                <?php if ( ! $is_ind ) : ?>
                <h2>Links &amp; Online Presence</h2>
                <table class="form-table" style="max-width:700px">
                    <tr><th><label>Organisation website</label></th>
                        <td><input type="url" name="website_link" class="regular-text" value="<?php echo esc_attr( get_user_meta($user_id,'cugu_website_link',true) ); ?>" placeholder="https://yourorg.com"></td></tr>
                    <tr><th><label>Membership / Join link</label></th>
                        <td><input type="url" name="membership_link" class="regular-text" value="<?php echo esc_attr( get_user_meta($user_id,'cugu_membership_link',true) ); ?>" placeholder="https://yourorg.com/join">
                        <p class="description">Shown as Join as Member button in the Membership tab</p></td></tr>
                    <tr><th><label>Facebook link</label></th>
                        <td><input type="url" name="facebook_link" class="regular-text" value="<?php echo esc_attr( get_user_meta($user_id,'cugu_facebook_link',true) ); ?>"></td></tr>
                    <tr><th><label>Instagram link</label></th>
                        <td><input type="url" name="instagram_link" class="regular-text" value="<?php echo esc_attr( get_user_meta($user_id,'cugu_instagram_link',true) ); ?>"></td></tr>
                    <tr><th><label>WhatsApp group link</label></th>
                        <td><input type="url" name="whatsapp_link" class="regular-text" value="<?php echo esc_attr( get_user_meta($user_id,'cugu_whatsapp_link',true) ); ?>"></td></tr>
                    <tr><th><label>LinkedIn link</label></th>
                        <td><input type="url" name="linkedin_link" class="regular-text" value="<?php echo esc_attr( get_user_meta($user_id,'cugu_linkedin_link',true) ); ?>"></td></tr>
                    <tr><th><label>Donation page link</label></th>
                        <td><input type="url" name="donation_link" class="regular-text" value="<?php echo esc_attr( get_user_meta($user_id,'cugu_donation_link',true) ); ?>" placeholder="https://razorpay.com/...">
                        <p class="description">Shown in the Donate tab</p></td></tr>
                    <tr><th><label>Other links</label></th>
                        <td><textarea name="other_links" class="large-text" rows="3"><?php echo esc_textarea( get_user_meta($user_id,'cugu_other_links',true) ); ?></textarea></td></tr>
                    <tr><th>Organisation Logo</th>
                        <td>
                            <?php if ( $logo_id ) :
                                echo wp_get_attachment_image( $logo_id, [120,120], false, [ 'style' => 'border-radius:8px;display:block;margin-bottom:10px' ] ); ?>
                            <label><input type="checkbox" name="remove_logo" value="1"> Remove current logo</label><br><br>
                            <?php else : ?>
                            <p class="description">No logo set. Upload one:</p>
                            <?php endif; ?>
                            <input type="file" name="org_logo" accept="image/*">
                        </td></tr>
                </table>

                <h2>Areas of Focus</h2>
                <?php
                $oareas = get_user_meta( $user_id, 'cugu_areas_of_focus', true );
                $oareas = is_array( $oareas ) ? $oareas : [];
                foreach ( cugu_areas_of_focus_list() as $group => $items ) : ?>
                <div style="margin-bottom:16px">
                    <strong><?php echo esc_html($group); ?></strong><br>
                    <?php foreach ($items as $item) : ?>
                    <label style="margin-right:16px;display:inline-block;margin-top:6px">
                        <input type="checkbox" name="areas_of_focus[]" value="<?php echo esc_attr($item); ?>" <?php checked(in_array($item,$oareas,true)); ?>>
                        <?php echo esc_html($item); ?>
                    </label>
                    <?php endforeach; ?>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>

                <?php submit_button( 'Save All Changes', 'primary', 'cugu_save_entry' ); ?>
            </form>
        </div>
        <?php
    }

    private function save_entry( $user_id ) {
        $org_type = get_user_meta( $user_id, 'cugu_org_type', true );
        $is_ind   = $org_type === 'Individual';

        /* Common fields */
        $meta = [
            'cugu_location' => sanitize_text_field( $_POST['location'] ?? '' ),
            'cugu_about'    => wp_kses_post(        $_POST['about']    ?? '' ),
            'cugu_mobile'   => sanitize_text_field( $_POST['mobile']   ?? '' ),
        ];

        if ( $is_ind ) {
            $fn = sanitize_text_field( $_POST['first_name'] ?? '' );
            $ln = sanitize_text_field( $_POST['last_name']  ?? '' );
            wp_update_user( [ 'ID' => $user_id, 'first_name' => $fn, 'last_name' => $ln,
                              'display_name' => trim("$fn $ln") ] );

            /* Save common meta for individuals now */
            foreach ( $meta as $key => $val ) {
                update_user_meta( $user_id, $key, $val );
            }
        } else {
            $org_name     = sanitize_text_field( $_POST['org_name']      ?? '' );
            $con_name     = sanitize_text_field( $_POST['contact_name']  ?? '' );
            $con_phone    = sanitize_text_field( $_POST['contact_phone'] ?? '' );
            $org_type_new = sanitize_text_field( $_POST['org_type']      ?? '' );
            $valid_types  = [ 'Non-Profit Organisation','Registered Society','Trust','Government Body',
                              'Educational Institution','Corporate Entity','Informal Volunteer Community',
                              'Religious Organisation','Other' ];
            $meta['cugu_org_name']        = $org_name;
            $meta['cugu_contact_name']    = $con_name;
            $meta['cugu_contact_phone']   = $con_phone;
            $meta['cugu_org_type_other']  = sanitize_text_field( $_POST['org_type_other'] ?? '' );
            $meta['cugu_website_link']    = esc_url_raw( $_POST['website_link']    ?? '' );
            $meta['cugu_membership_link'] = esc_url_raw( $_POST['membership_link'] ?? '' );
            $meta['cugu_facebook_link']   = esc_url_raw( $_POST['facebook_link']   ?? '' );
            $meta['cugu_instagram_link']  = esc_url_raw( $_POST['instagram_link']  ?? '' );
            $meta['cugu_whatsapp_link']   = esc_url_raw( $_POST['whatsapp_link']   ?? '' );
            $meta['cugu_linkedin_link']   = esc_url_raw( $_POST['linkedin_link']   ?? '' );
            $meta['cugu_donation_link']   = esc_url_raw( $_POST['donation_link']   ?? '' );
            $meta['cugu_other_links']     = sanitize_textarea_field( $_POST['other_links'] ?? '' );
            $meta['cugu_areas_of_focus']  = array_map( 'sanitize_text_field', $_POST['areas_of_focus'] ?? [] );

            if ( in_array( $org_type_new, $valid_types, true ) ) {
                $meta['cugu_org_type'] = $org_type_new;
            }

            /*
             * Save ALL user meta BEFORE calling wp_update_post.
             * wp_update_post fires the save_post action, which third-party plugins
             * (e.g. Spectra) hook into. If those hooks fail or disrupt execution,
             * any update_user_meta calls placed after wp_update_post would be skipped,
             * leaving contact name, phone and other fields unsaved.
             */
            foreach ( $meta as $key => $val ) {
                update_user_meta( $user_id, $key, $val );
            }

            /* Update org page title — happens after meta is safely persisted */
            $page_id = get_user_meta( $user_id, 'cugu_page_id', true );
            if ( $page_id && $org_name ) {
                wp_update_post( [ 'ID' => $page_id, 'post_title' => $org_name ] );
            }

            /* Logo handling */
            if ( ! empty( $_POST['remove_logo'] ) ) {
                $old = get_user_meta( $user_id, 'cugu_logo', true );
                if ( $old ) wp_delete_attachment( $old, true );
                update_user_meta( $user_id, 'cugu_logo', '' );
            }
            if ( ! empty( $_FILES['org_logo']['name'] ) ) {
                require_once ABSPATH . 'wp-admin/includes/image.php';
                require_once ABSPATH . 'wp-admin/includes/file.php';
                require_once ABSPATH . 'wp-admin/includes/media.php';
                $logo_id = media_handle_upload( 'org_logo', 0 );
                if ( ! is_wp_error( $logo_id ) ) {
                    $old = get_user_meta( $user_id, 'cugu_logo', true );
                    if ( $old ) wp_delete_attachment( $old, true );
                    update_user_meta( $user_id, 'cugu_logo', $logo_id );
                }
            }
        }

        cugu_log( 'admin_edit', get_current_user_id(), "Admin edited entry for user #{$user_id}" );
    }

    /* ── AJAX: admin remove member ───────────────────────────── */
    public function handle_admin_remove() {
        check_ajax_referer( 'cugu_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => 'Permission denied.' ] );
        }
        $user_id = intval( $_POST['user_id'] ?? 0 );
        $reason  = sanitize_textarea_field( $_POST['reason'] ?? '' );
        if ( ! $user_id ) wp_send_json_error( [ 'message' => 'Invalid user.' ] );
        cugu_deactivate_member( $user_id, $reason, 'admin' );
        wp_send_json_success( [ 'message' => 'Member removed.' ] );
    }

    /* ── AJAX: admin set org owner ──────────────────────────── */
    public function handle_admin_set_owner() {
        check_ajax_referer( 'cugu_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => 'Permission denied.' ] );
        }

        $org_id       = absint( $_POST['org_id']    ?? 0 );
        $new_owner_id = absint( $_POST['owner_id']  ?? 0 );
        $notify       = ! empty( $_POST['notify'] );

        if ( ! $org_id || ! $new_owner_id ) {
            wp_send_json_error( [ 'message' => 'Please select both an organisation and a new owner.' ] );
        }

        $org_user  = get_userdata( $org_id );
        $new_owner = get_userdata( $new_owner_id );

        if ( ! $org_user || ! $new_owner ) {
            wp_send_json_error( [ 'message' => 'Invalid user selection.' ] );
        }

        $org_name = get_user_meta( $org_id, 'cugu_org_name', true ) ?: $org_user->display_name;

        /* Set the new manager */
        update_user_meta( $org_id, 'cugu_managed_by', $new_owner_id );

        $login_url = wp_login_url();
        $page_id   = get_user_meta( $org_id, 'cugu_page_id', true );
        $org_url   = $page_id ? get_permalink( $page_id ) : home_url();
        $admin_email = get_option( 'admin_email' );
        $acting_admin = get_userdata( get_current_user_id() );

        /* Optional email notification to the new owner */
        if ( $notify ) {
            $subject = 'You are now the administrator of ' . $org_name . ' on The CleanUp GreenUp Alliance India';

            $body  = "Hi,\n\n";
            $body .= "You have been assigned as the administrator of the following organisation on The CleanUp GreenUp Alliance India:\n\n";
            $body .= "  Organisation: " . $org_name . "\n";
            $body .= "  Page: " . $org_url . "\n\n";
            $body .= "To manage your organisation's page, updates, documents and settings, please log in using your account:\n\n";
            $body .= "  Login URL: " . $login_url . "\n";
            $body .= "  Your login email: " . $new_owner->user_email . "\n\n";
            $body .= "Once logged in, visit your organisation's page at the link above to access all management options.\n\n";
            $body .= "If you have any questions, please contact the site administrator.\n\n";
            $body .= "The CleanUp GreenUp Alliance India\n" . home_url();

            wp_mail( $new_owner->user_email, $subject, $body );
            cugu_log_email( $new_owner->user_email, $subject, 'ownership_assigned', 'transactional' );
        }

        /* Always notify the WP admin — regardless of the notify checkbox */
        $admin_subject = '[CUGU Admin] Org ownership changed: ' . $org_name;

        $admin_body  = "An org ownership change was made on The CleanUp GreenUp Alliance India.\n\n";
        $admin_body .= "Organisation:   " . $org_name . "\n";
        $admin_body .= "Org page:       " . $org_url . "\n";
        $admin_body .= "New owner:      " . $new_owner->user_email
                       . ( $new_owner->display_name ? ' (' . $new_owner->display_name . ')' : '' ) . "\n";
        $admin_body .= "New owner ID:   #" . $new_owner_id . "\n";
        $admin_body .= "Changed by:     " . ( $acting_admin ? $acting_admin->user_email : 'unknown' ) . "\n";
        $admin_body .= "Time:           " . current_time( 'Y-m-d H:i:s' ) . " (site time)\n";
        $admin_body .= "New owner notified: " . ( $notify ? 'Yes' : 'No' ) . "\n\n";
        $admin_body .= "The CleanUp GreenUp Alliance India\n" . home_url();

        wp_mail( $admin_email, $admin_subject, $admin_body );
        cugu_log_email( $admin_email, $admin_subject, 'ownership_assigned_admin', 'transactional' );

        cugu_log(
            'admin_owner_set',
            get_current_user_id(),
            "Org #{$org_id} ({$org_name}) owner set to user #{$new_owner_id} ({$new_owner->user_email})"
        );

        wp_send_json_success( [
            'message' => "Owner of <strong>" . esc_html( $org_name ) . "</strong> set to "
                         . esc_html( $new_owner->user_email )
                         . ( $notify ? '. Notification email sent.' : '. No email sent.' ),
        ] );
    }

    /* ── reCAPTCHA settings (added to page_settings) ────── */
    private function render_log_table( $logs ) {
        if ( empty( $logs ) ) { echo '<p>No log entries.</p>'; return; }
        ?>
        <table class="widefat striped">
            <thead>
                <tr><th style="width:160px">Time</th><th style="width:140px">Type</th><th>User</th><th>Message</th><th style="width:60px">Data</th></tr>
            </thead>
            <tbody>
            <?php foreach ( $logs as $log ) :
                $u = $log->user_id ? get_userdata( $log->user_id ) : null;
            ?>
            <tr>
                <td><?php echo esc_html( $log->log_time ); ?></td>
                <td><span class="cugu-log-type cugu-log-<?php echo esc_attr( $log->log_type ); ?>"><?php echo esc_html( $log->log_type ); ?></span></td>
                <td><?php echo $u ? esc_html( $u->user_email ) : '<em>system</em>'; ?></td>
                <td><?php echo esc_html( $log->message ); ?></td>
                <td><?php if ( $log->data ) : ?>
                    <button class="button button-small" onclick="this.nextElementSibling.style.display='block';this.style.display='none'">Show</button>
                    <pre style="display:none;max-width:400px;overflow:auto;font-size:11px;background:#f6f6f6;padding:8px"><?php echo esc_html( json_encode( json_decode( $log->data ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); ?></pre>
                <?php else : echo '—'; endif; ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    /* ── AJAX: clear logs ────────────────────────────────────── */
    public function handle_clear_logs() {
        check_ajax_referer( 'cugu_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => 'Permission denied.' ] );
        }
        global $wpdb;
        $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}cugu_logs" );
        wp_send_json_success( [ 'message' => 'Logs cleared.' ] );
    }

    /* ── AJAX: test email ────────────────────────────────────── */
    public function handle_test_email() {
        check_ajax_referer( 'cugu_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => 'Permission denied.' ] );
        }
        $email = sanitize_email( $_POST['email'] ?? '' );
        if ( ! is_email( $email ) ) {
            wp_send_json_error( [ 'message' => 'Invalid email address.' ] );
        }
        $from_name  = get_option( 'cugu_from_name',  'The CleanUp GreenUp Alliance India' );
        $from_email = get_option( 'cugu_from_email', get_option( 'admin_email' ) );
        $sent = wp_mail(
            $email,
            'Test Email from CUGU Alliance Members Plugin',
            "This is a test email sent from the CUGU Alliance Members plugin (v" . CUGU_VERSION . ").\n\nIf you received this, your email configuration is working correctly.\n\nThe CleanUp GreenUp Alliance India\nhttps://cleanupgreenup.org",
            [ "Content-Type: text/plain; charset=UTF-8", "From: {$from_name} <{$from_email}>" ]
        );
        if ( $sent ) {
            wp_send_json_success( [ 'message' => 'Email sent.' ] );
        } else {
            wp_send_json_error( [ 'message' => 'Email sending failed. Check your SMTP / WP Mail settings.' ] );
        }
    }

    /* ══════════════════════════════════════════════════════════
       EMAIL LOGS PAGE
    ══════════════════════════════════════════════════════════ */
    public function page_email_logs() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        global $wpdb;
        $table  = $wpdb->prefix . 'cugu_email_logs';
        $tab    = sanitize_key( $_GET['log_tab'] ?? 'transactional' );
        $back   = admin_url( 'admin.php?page=cugu-members' );
        ?>
        <div class="wrap cugu-admin">
            <div class="cugu-admin-back"><a href="<?php echo esc_url( $back ); ?>">&larr; Dashboard</a></div>
            <h1>Email Logs</h1>

            <nav class="nav-tab-wrapper" style="margin-bottom:20px">
                <a href="?page=cugu-email-logs&log_tab=transactional"
                   class="nav-tab <?php echo $tab === 'transactional' ? 'nav-tab-active' : ''; ?>">
                   Transactional</a>
                <a href="?page=cugu-email-logs&log_tab=update"
                   class="nav-tab <?php echo $tab === 'update' ? 'nav-tab-active' : ''; ?>">
                   Update Notifications</a>
            </nav>

            <?php if ( $tab === 'transactional' ) :
                $retain = (int) get_option( 'cugu_email_log_retain_months', 12 );
                $rows   = $wpdb->get_results(
                    "SELECT * FROM {$table} WHERE type = 'transactional'
                     ORDER BY sent_at DESC LIMIT 500",
                    ARRAY_A
                );
            ?>
            <p style="color:#6a8a7e;font-size:.88rem">Showing up to 500 most recent. Logs retained for <?php echo $retain; ?> months.</p>
            <?php if ( empty( $rows ) ) : ?>
                <p>No transactional email logs yet.</p>
            <?php else : ?>
            <table class="widefat striped" style="font-size:.85rem">
                <thead><tr>
                    <th>Date / Time</th><th>Event</th><th>Recipient</th><th>Subject</th>
                </tr></thead>
                <tbody>
                <?php foreach ( $rows as $r ) : ?>
                <tr>
                    <td style="white-space:nowrap"><?php echo esc_html( $r['sent_at'] ); ?></td>
                    <td><code><?php echo esc_html( $r['event'] ); ?></code></td>
                    <td><?php echo esc_html( $r['to_email'] ); ?></td>
                    <td><?php echo esc_html( $r['subject'] ); ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>

            <?php else : /* update tab */
                $keep      = (int) get_option( 'cugu_email_log_keep_runs', 3 );
                $run_ids   = $wpdb->get_col(
                    "SELECT DISTINCT run_id FROM {$table}
                     WHERE type = 'update' AND run_id IS NOT NULL
                     ORDER BY run_id DESC"
                );
            ?>
            <p style="color:#6a8a7e;font-size:.88rem">Showing last <?php echo $keep; ?> broadcast run(s). Older runs are automatically deleted.</p>
            <?php if ( empty( $run_ids ) ) : ?>
                <p>No update notification logs yet.</p>
            <?php else :
                foreach ( $run_ids as $run_id ) :
                    $run_rows = $wpdb->get_results( $wpdb->prepare(
                        "SELECT * FROM {$table} WHERE run_id = %s ORDER BY sent_at ASC",
                        $run_id
                    ), ARRAY_A );
                    if ( empty( $run_rows ) ) continue;
                    $first    = $run_rows[0];
                    $count    = count( $run_rows );
                    /* Extract post ID from run_id format post_ID_timestamp */
                    preg_match( '/^post_(\d+)_/', $run_id, $m );
                    $post_id  = ! empty( $m[1] ) ? (int) $m[1] : 0;
                    $post_link = $post_id
                        ? '<a href="' . get_permalink( $post_id ) . '" target="_blank">' . esc_html( get_the_title( $post_id ) ) . '</a>'
                        : esc_html( $run_id );
            ?>
            <details style="margin-bottom:16px;border:1px solid #dde8e3;border-radius:8px;padding:12px 16px">
                <summary style="cursor:pointer;font-weight:600;font-size:.9rem">
                    <?php echo esc_html( $first['sent_at'] ); ?>
                    &mdash; <?php echo $post_link; ?>
                    <span style="color:#6a8a7e;font-weight:400"> — <?php echo $count; ?> recipients</span>
                </summary>
                <table class="widefat striped" style="font-size:.82rem;margin-top:10px">
                    <thead><tr><th>Sent at</th><th>Recipient</th><th>Subject</th></tr></thead>
                    <tbody>
                    <?php foreach ( $run_rows as $r ) : ?>
                    <tr>
                        <td><?php echo esc_html( $r['sent_at'] ); ?></td>
                        <td><?php echo esc_html( $r['to_email'] ); ?></td>
                        <td><?php echo esc_html( $r['subject'] ); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </details>
            <?php endforeach; endif; ?>
            <?php endif; ?>
        </div>
        <?php
    }

    /* ══════════════════════════════════════════════════════════
       DIAGNOSTICS
    ══════════════════════════════════════════════════════════ */
    public function page_diagnostics() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $download_url = admin_url( 'admin-ajax.php?action=cugu_diag_download&nonce=' . wp_create_nonce( 'cugu_diag_download' ) );
        ?>
        <div class="wrap cugu-admin">
            <h1>CUGU Diagnostics</h1>
            <p>Downloads a ZIP containing all CUI member meta, attachment references, settings and recent logs. Upload this file when asked for diagnostics.</p>
            <p style="color:#c0392b"><strong>Contains member data — do not share publicly.</strong></p>
            <a href="<?php echo esc_url( $download_url ); ?>" class="button button-primary button-large">⬇ Download Diagnostics ZIP</a>
        </div>
        <?php
    }

    public function ajax_diag_download() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Access denied.' );
        check_ajax_referer( 'cugu_diag_download', 'nonce' );
        $this->stream_diagnostics_zip();
    }

    private function stream_diagnostics_zip() {
        global $wpdb;

        $meta_keys = [
            'cugu_org_type', 'cugu_org_type_other', 'cugu_org_name', 'cugu_location',
            'cugu_about', 'cugu_contact_name', 'cugu_contact_email', 'cugu_contact_phone',
            'cugu_mobile', 'cugu_status', 'cugu_managed_by', 'cugu_page_id', 'cugu_logo',
            'cugu_show_membership', 'cugu_membership_link',
            'cugu_show_donation',   'cugu_donation_link',
            'cugu_upload_guides',   'cugu_docs', 'cugu_areas_of_focus',
        ];

        $users = get_users( [ 'meta_key' => 'cugu_org_type', 'number' => -1 ] );

        $members = [];
        foreach ( $users as $u ) {
            $row = [
                'wp_user_id'      => $u->ID,
                'wp_user_login'   => $u->user_login,
                'wp_user_email'   => $u->user_email,
                'wp_display_name' => $u->display_name,
                'wp_registered'   => $u->user_registered,
                'wp_roles'        => implode( ', ', $u->roles ),
            ];
            foreach ( $meta_keys as $k ) {
                $row[ $k ] = get_user_meta( $u->ID, $k, true );
            }
            $logo_id = get_user_meta( $u->ID, 'cugu_logo', true );
            if ( $logo_id ) {
                $row['logo_attachment_exists'] = (bool) get_post( $logo_id );
                $row['logo_url']               = wp_get_attachment_url( $logo_id ) ?: 'NOT FOUND';
            }
            $docs = get_user_meta( $u->ID, 'cugu_docs', true );
            if ( is_array( $docs ) && ! empty( $docs ) ) {
                $row['docs_detail'] = array_map( function( $d ) {
                    return [
                        'att_id' => $d['att_id'],
                        'title'  => $d['title'] ?? '',
                        'exists' => (bool) get_post( $d['att_id'] ),
                        'url'    => wp_get_attachment_url( $d['att_id'] ) ?: 'NOT FOUND',
                    ];
                }, $docs );
            }
            $row['update_count'] = count( get_posts( [
                'author'         => $u->ID,
                'meta_key'       => '_cugu_member_update',
                'meta_value'     => '1',
                'posts_per_page' => -1,
                'fields'         => 'ids',
            ] ) );
            $page_id = get_user_meta( $u->ID, 'cugu_page_id', true );
            $row['page_url'] = $page_id ? get_permalink( $page_id ) : '';
            $members[] = $row;
        }

        $settings = [];
        foreach ( [
            'cugu_register_page_id', 'cugu_complete_profile_page_id',
            'cugu_messages_page_id', 'cugu_my_orgs_page_id',
            'cugu_menu_location', 'cugu_mobile_menu_location',
            'cugu_archive_after_months', 'cugu_delete_after_months',
            'cugu_db_version',
        ] as $k ) {
            $settings[ $k ] = get_option( $k );
        }

        $logs = $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}cugu_logs ORDER BY log_time DESC LIMIT 200",
            ARRAY_A
        );

        $payload = [
            'generated_at' => current_time( 'c' ),
            'site_url'     => get_site_url(),
            'plugin_ver'   => CUGU_VERSION,
            'member_count' => count( $members ),
            'members'      => $members,
            'settings'     => $settings,
            'recent_logs'  => $logs,
        ];

        $json    = json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
        $fname   = 'cugu-diagnostics-' . date( 'Y-m-d_H-i-s' ) . '.json';
        $tmp_json = sys_get_temp_dir() . '/' . $fname;
        $tmp_zip  = sys_get_temp_dir() . '/cugu-diagnostics-' . date( 'Y-m-d_H-i-s' ) . '.zip';

        file_put_contents( $tmp_json, $json );

        $zip = new ZipArchive();
        $zip->open( $tmp_zip, ZipArchive::CREATE | ZipArchive::OVERWRITE );
        $zip->addFile( $tmp_json, $fname );
        $zip->close();
        unlink( $tmp_json );

        header( 'Content-Type: application/zip' );
        header( 'Content-Disposition: attachment; filename="' . basename( $tmp_zip ) . '"' );
        header( 'Content-Length: ' . filesize( $tmp_zip ) );
        header( 'Cache-Control: no-cache' );
        readfile( $tmp_zip );
        unlink( $tmp_zip );
        exit;
    }
}
