<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CUGU_Directory {

    public function __construct() {
        add_shortcode( 'cugu_members_directory', [ $this, 'render_directory' ] );
        add_action( 'wp_ajax_cugu_search_members',        [ $this, 'handle_search' ] );
        add_action( 'wp_ajax_nopriv_cugu_search_members', [ $this, 'handle_search' ] );
    }

    /* ══════════════════════════════════════════════════════════
       SHORTCODE
    ══════════════════════════════════════════════════════════ */
    public function render_directory() {
        $orgs         = $this->get_orgs( '', '', '', 'name' );
        $initial_html = $this->render_tiles( $orgs );
        $count        = count( $orgs );

        ob_start();
        include CUGU_PLUGIN_DIR . 'templates/directory.php';
        return ob_get_clean();
    }

    /* ══════════════════════════════════════════════════════════
       AJAX SEARCH / FILTER / SORT
    ══════════════════════════════════════════════════════════ */
    public function handle_search() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );

        $search   = sanitize_text_field( $_POST['search']   ?? '' );
        $org_type = sanitize_text_field( $_POST['org_type'] ?? '' );
        $aof      = sanitize_text_field( $_POST['aof']      ?? '' );
        $sort     = sanitize_text_field( $_POST['sort']     ?? 'name' );

        $orgs = $this->get_orgs( $search, $org_type, $aof, $sort );
        $html = $this->render_tiles( $orgs );

        wp_send_json_success( [
            'html'  => $html,
            'count' => count( $orgs ),
        ] );
    }

    /* ══════════════════════════════════════════════════════════
       TILE HTML RENDERER  (used by both shortcode and AJAX)
    ══════════════════════════════════════════════════════════ */
    private function render_tiles( $orgs ) {
        if ( empty( $orgs ) ) {
            return '<div class="cugu-dir-empty">'
                . '<span class="cugu-dir-empty-icon">🔍</span>'
                . '<p>No organisations found matching your search.</p>'
                . '</div>';
        }

        /* Type → accent colour map */
        $type_colours = [
            'Registered NGO'               => '#2E9E6F',
            'Informal Volunteer Community' => '#e67e22',
            'Social Enterprise'            => '#2980b9',
            'CSR Arm'                      => '#8e44ad',
            'Other'                        => '#7f8c8d',
        ];

        ob_start();
        foreach ( $orgs as $org ) :
            $excerpt = $org['about']
                ? wp_trim_words( wp_strip_all_tags( $org['about'] ), 22, '…' )
                : '';
            $colour  = $type_colours[ $org['org_type'] ] ?? '#2E9E6F';
            $updates = (int) $org['update_count'];
        ?>
        <a href="<?php echo esc_url( $org['page_url'] ); ?>" class="cugu-dir-tile">
            <div class="cugu-dir-tile-bar" style="background:<?php echo esc_attr( $colour ); ?>"></div>
            <div class="cugu-dir-tile-body">
                <div class="cugu-dir-tile-top">
                    <?php if ( $org['logo_url'] ) : ?>
                    <img src="<?php echo esc_url( $org['logo_url'] ); ?>" alt="<?php echo esc_attr( $org['org_name'] ); ?> logo" class="cugu-dir-tile-logo">
                    <?php endif; ?>
                    <div class="cugu-dir-tile-top-text">
                        <h3 class="cugu-dir-tile-name"><?php echo esc_html( $org['org_name'] ); ?></h3>
                        <span class="cugu-badge" style="background:<?php echo esc_attr( $colour ); ?>"><?php echo esc_html( $org['org_type'] ); ?></span>
                    </div>
                </div>
                <div class="cugu-dir-tile-loc">📍 <?php echo esc_html( $org['location'] ); ?></div>
                <?php if ( $excerpt ) : ?>
                <p class="cugu-dir-tile-excerpt"><?php echo esc_html( $excerpt ); ?></p>
                <?php endif; ?>
                <div class="cugu-dir-tile-footer">
                    <?php if ( ! empty( $org['areas_of_focus'] ) ) : ?>
                    <div class="cugu-dir-tile-aof">
                        <?php foreach ( array_slice( $org['areas_of_focus'], 0, 3 ) as $area ) : ?>
                        <span class="cugu-aof-tag cugu-aof-tag-sm cugu-aof-filter-tag"
                              data-area="<?php echo esc_attr( $area ); ?>"
                              title="Filter by: <?php echo esc_attr( $area ); ?>">
                            <?php echo esc_html( $area ); ?>
                        </span>
                        <?php endforeach; ?>
                        <?php if ( count( $org['areas_of_focus'] ) > 3 ) : ?>
                        <span class="cugu-aof-tag cugu-aof-tag-sm cugu-aof-more">+<?php echo count( $org['areas_of_focus'] ) - 3; ?> more</span>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    <?php if ( $updates > 0 ) : ?>
                    <span class="cugu-dir-update-count">
                        <?php echo $updates; ?> update<?php echo $updates !== 1 ? 's' : ''; ?>
                    </span>
                    <?php endif; ?>
                    <span class="cugu-dir-view-btn">View Page →</span>
                </div>
            </div>
        </a>
        <?php
        endforeach;
        return ob_get_clean();
    }

    /* ══════════════════════════════════════════════════════════
       DATA FETCHER
    ══════════════════════════════════════════════════════════ */
    private function get_orgs( $search, $org_type_filter, $aof_filter, $sort ) {
        global $wpdb;

        /* Base query: all non-individual CUI members who have an org page */
        $meta_query = [
            'relation' => 'AND',
            [
                'key'     => 'cugu_org_type',
                'value'   => 'Individual',
                'compare' => '!=',
            ],
            [
                'key'     => 'cugu_page_id',
                'compare' => 'EXISTS',
            ],
            [
                'key'     => 'cugu_page_id',
                'value'   => '',
                'compare' => '!=',
            ],
        ];

        if ( $org_type_filter ) {
            $meta_query[] = [
                'key'   => 'cugu_org_type',
                'value' => $org_type_filter,
            ];
        }

        $users = get_users( [
            'meta_query' => $meta_query,
            'number'     => -1,
            'fields'     => 'all',
        ] );

        if ( empty( $users ) ) return [];

        /* Fetch all update counts in a single DB query — by _cugu_member_update meta flag */
        $author_ids  = array_map( 'intval', array_column( $users, 'ID' ) );
        $ids_in      = implode( ',', $author_ids );
        $update_rows = $wpdb->get_results( "
            SELECT p.post_author, COUNT(*) AS cnt
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
            WHERE p.post_type   = 'post'
              AND p.post_status = 'publish'
              AND pm.meta_key   = '_cugu_member_update'
              AND pm.meta_value = '1'
              AND p.post_author IN ({$ids_in})
            GROUP BY p.post_author
        " );
        $update_counts = [];
        foreach ( $update_rows as $row ) {
            $update_counts[ (int) $row->post_author ] = (int) $row->cnt;
        }

        /* Build org data array */
        $orgs = [];
        foreach ( $users as $user ) {
            $org_name   = get_user_meta( $user->ID, 'cugu_org_name',        true );
            $location   = get_user_meta( $user->ID, 'cugu_location',        true );
            $about      = get_user_meta( $user->ID, 'cugu_about',           true );
            $page_id    = get_user_meta( $user->ID, 'cugu_page_id',         true );
            $type       = get_user_meta( $user->ID, 'cugu_org_type',        true );
            $type_other = get_user_meta( $user->ID, 'cugu_org_type_other',  true );

            if ( ! $org_name || ! $page_id ) continue;

            /* Search filter: org name OR location */
            if ( $search ) {
                $s = strtolower( $search );
                if ( strpos( strtolower( $org_name ), $s ) === false
                  && strpos( strtolower( $location ),  $s ) === false ) {
                    continue;
                }
            }

            /* Areas of focus filter */
            $areas = get_user_meta( $user->ID, 'cugu_areas_of_focus', true );
            $areas = is_array( $areas ) ? $areas : [];
            if ( $aof_filter && ! in_array( $aof_filter, $areas, true ) ) {
                continue;
            }

            $display_type = ( $type === 'Other' && $type_other )
                ? $type_other
                : $type;

            $orgs[] = [
                'user_id'        => $user->ID,
                'org_name'       => $org_name,
                'location'       => $location,
                'about'          => $about,
                'page_id'        => (int) $page_id,
                'page_url'       => get_permalink( (int) $page_id ),
                'org_type'       => $display_type,
                'update_count'   => $update_counts[ $user->ID ] ?? 0,
                'registered'     => $user->user_registered,
                'areas_of_focus' => $areas,
                'logo_url'       => ( $lid = get_user_meta( $user->ID, 'cugu_logo', true ) )
                                    ? ( wp_get_attachment_image_url( $lid, 'thumbnail' )
                                        ?: wp_get_attachment_url( $lid ) )
                                    : '',
            ];
        }

        /* Sort */
        usort( $orgs, function ( $a, $b ) use ( $sort ) {
            if ( $sort === 'newest' ) {
                return strtotime( $b['registered'] ) - strtotime( $a['registered'] );
            }
            /* Default: alphabetical by org name */
            return strcasecmp( $a['org_name'], $b['org_name'] );
        } );

        return $orgs;
    }
}
