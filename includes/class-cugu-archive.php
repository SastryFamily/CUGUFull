<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CUGU_Archive {

    public function __construct() {
        add_shortcode( 'cugu_posts_archive', [ $this, 'render' ] );
        add_action( 'wp_ajax_cugu_archive_fetch',        [ $this, 'ajax_fetch' ] );
        add_action( 'wp_ajax_nopriv_cugu_archive_fetch', [ $this, 'ajax_fetch' ] );
    }

    /* ══════════════════════════════════════════════════════════
       SHORTCODE
    ══════════════════════════════════════════════════════════ */
    public function render( $atts ) {
        $atts = shortcode_atts( [
            'posts_per_page' => get_option( 'cugu_archive_posts_per_page', 20 ),
            'display'        => 'full',   /* 'full' = filters + load more | 'teaser' = cards only */
        ], $atts );
        $is_teaser = $atts['display'] === 'teaser';

        /* Build tag list from actual CUGU post tags */
        $tags = get_terms( [
            'taxonomy'   => 'post_tag',
            'hide_empty' => true,
            'orderby'    => 'name',
            'order'      => 'ASC',
        ] );

        ob_start();
        ?>
        <div class="cugu-archive-wrap<?php echo $is_teaser ? ' cugu-archive-teaser' : ''; ?>"
             data-ajaxurl="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
             data-per-page="<?php echo intval( $atts['posts_per_page'] ); ?>"
             data-teaser="<?php echo $is_teaser ? '1' : '0'; ?>">

            <?php if ( ! $is_teaser ) : ?>
            <!-- ░ Filter bar ░ -->
            <div class="cugu-archive-filters">
                <div class="cugu-archive-filter-row">
                    <div class="cugu-archive-search-wrap">
                        <p class="cugu-hint" style="margin:0 0 5px">Results update as you type</p>
                        <input type="search" id="cugu-arc-search" class="cugu-archive-search"
                               placeholder="Search updates…" autocomplete="off">
                    </div>
                    <select id="cugu-arc-category" class="cugu-archive-select">
                        <option value="">All types</option>
                        <option value="individual">Individual</option>
                        <option value="organisation">Organisation</option>
                    </select>
                    <select id="cugu-arc-tag" class="cugu-archive-select">
                        <option value="">All members</option>
                        <?php foreach ( $tags as $tag ) : ?>
                        <option value="<?php echo esc_attr( $tag->slug ); ?>"><?php echo esc_html( $tag->name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="cugu-archive-btn-group">
                        <button type="button" id="cugu-arc-submit" class="cugu-btn cugu-btn-primary" style="padding:9px 20px">Search</button>
                        <button type="button" id="cugu-arc-reset" class="cugu-archive-reset">Reset</button>
                    </div>
                </div>
                <div class="cugu-archive-count" id="cugu-arc-count"></div>
            </div>
            <?php endif; ?>

            <!-- ░ Results ░ -->
            <div id="cugu-arc-results" class="cugu-archive-results">
                <div class="cugu-archive-loading">Loading updates…</div>
            </div>

            <?php if ( ! $is_teaser ) : ?>
            <!-- ░ Load more ░ -->
            <div class="cugu-archive-more-wrap" id="cugu-arc-more-wrap" style="display:none">
                <button type="button" id="cugu-arc-more" class="cugu-btn cugu-btn-dark">Load more</button>
            </div>
            <?php else :
                $archive_page = get_option( 'cugu_archive_page_id' );
                $archive_url  = $archive_page ? get_permalink( $archive_page ) : '';
                if ( $archive_url ) : ?>
            <div class="cugu-archive-teaser-more">
                <a href="<?php echo esc_url( $archive_url ); ?>" class="cugu-btn cugu-btn-dark">View all updates →</a>
            </div>
            <?php endif; endif; ?>

        </div>
        <?php
        return ob_get_clean();
    }

    /* ══════════════════════════════════════════════════════════
       AJAX
    ══════════════════════════════════════════════════════════ */
    public function ajax_fetch() {
        $search   = sanitize_text_field( $_POST['search']   ?? '' );
        $category = sanitize_text_field( $_POST['category'] ?? '' );
        $tag      = sanitize_text_field( $_POST['tag']      ?? '' );
        $page     = max( 1, intval( $_POST['page']     ?? 1 ) );
        $per_page = max( 1, min( 24, intval( $_POST['per_page'] ?? 12 ) ) );

        /* Identify CUGU posts — check all known category slugs and meta keys */
        $cugu_cats = [];
        foreach ( [ 'individual', 'organisation', 'member-updates' ] as $slug ) {
            $cat = get_category_by_slug( $slug );
            if ( $cat ) $cugu_cats[] = $cat->term_id;
        }

        $args = [
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => $per_page,
            'paged'          => $page,
        ];

        if ( $category ) {
            /* Specific type filter from dropdown */
            $args['category_name'] = $category;
        } elseif ( ! empty( $cugu_cats ) ) {
            /* Any known CUGU category */
            $args['category__in'] = $cugu_cats;
        } else {
            /* Last resort: meta key fallback */
            $args['meta_query'] = [ 'relation' => 'OR',
                [ 'key' => '_cugu_member_update', 'value' => '1' ],
                [ 'key' => '_cui_member_update',  'value' => '1' ],
            ];
        }

        if ( $search ) {
            $args['s'] = $search;
        }

        if ( $tag ) {
            $args['tag'] = $tag;
        }

        $query = new WP_Query( $args );
        $posts = [];

        foreach ( $query->posts as $post ) {
            $thumb_url = get_the_post_thumbnail_url( $post->ID, 'medium' )
                      ?: get_the_post_thumbnail_url( $post->ID, 'full' )
                      ?: '';
            $excerpt   = $post->post_excerpt
                ? $post->post_excerpt
                : wp_trim_words( wp_strip_all_tags( $post->post_content ), 25, '…' );
            $tags      = get_the_tags( $post->ID );
            $author    = $tags ? $tags[0]->name : get_the_author_meta( 'display_name', $post->post_author );
            $cats      = get_the_category( $post->ID );
            $cat_label = $cats ? $cats[0]->name : '';

            $posts[] = [
                'id'        => $post->ID,
                'title'     => $post->post_title,
                'url'       => get_permalink( $post->ID ),
                'thumb'     => $thumb_url,
                'excerpt'   => $excerpt,
                'author'    => $author,
                'cat'       => $cat_label,
                'date'      => get_the_date( 'j M Y', $post->ID ),
            ];
        }

        wp_send_json_success( [
            'posts'     => $posts,
            'total'     => $query->found_posts,
            'pages'     => $query->max_num_pages,
            'page'      => $page,
        ] );
    }
}
