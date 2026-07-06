<?php
if ( ! defined( 'ABSPATH' ) ) exit;
// Variables: $owner, $owner_user_id, $meta, $is_owner

$org_type        = $meta['org_type']       ?? '';
$is_individual   = $org_type === 'Individual';
$logo_id         = get_user_meta( $owner_user_id, 'cugu_logo', true );
$logo_url        = $logo_id
    ? ( wp_get_attachment_image_url( $logo_id, 'thumbnail' ) ?: wp_get_attachment_url( $logo_id ) )
    : '';
$cugu_status     = get_user_meta( $owner_user_id, 'cugu_status', true ) ?: 'active';
$contact_name    = get_user_meta( $owner_user_id, 'cugu_contact_name',  true );
$contact_email   = get_user_meta( $owner_user_id, 'cugu_contact_email', true );
$contact_phone   = get_user_meta( $owner_user_id, 'cugu_contact_phone', true );
$website_link    = $meta['website_link']    ?? '';
$membership_link = $meta['membership_link'] ?? '';
$facebook_link   = $meta['facebook_link']   ?? '';
$instagram_link  = $meta['instagram_link']  ?? '';
$whatsapp_link   = $meta['whatsapp_link']   ?? '';
$linkedin_link   = $meta['linkedin_link']   ?? '';
$other_links     = $meta['other_links']     ?? '';
$donation_link   = $meta['donation_link']   ?? '';

$display_name = $is_individual
    ? $owner->display_name
    : ( $meta['org_name'] ?: $owner->display_name );

if ( $cugu_status !== 'active' ) {
    echo '<div class="cugu-alert cugu-alert-error" style="max-width:700px;margin:40px auto">This organisation is no longer an active member of The CleanUp GreenUp Alliance India.</div>';
    return;
}

/* Load updates */
$org_name_for_query = get_user_meta( $owner_user_id, 'cugu_org_name', true );
if ( $org_name_for_query ) {
    $updates = get_posts( [
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'date',
        'order'          => 'DESC',
        'tax_query'      => [ [
            'taxonomy' => 'cugu_organisation',
            'field'    => 'name',
            'terms'    => $org_name_for_query,
        ] ],
    ] );
} else {
    $updates = get_posts( [
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'author'         => $owner_user_id,
        'posts_per_page' => -1,
        'orderby'        => 'date',
        'order'          => 'DESC',
    ] );
}

/* Load docs */
$doc_ids = get_user_meta( $owner_user_id, 'cugu_docs', true ) ?: [];

/* Tabs — same as visitor for all, plus Settings for owners */
if ( $is_individual ) {
    $tabs = [ 'about' => 'About Me', 'news' => 'Latest News' ];
} else {
    $tabs = [
        'about'      => 'About',
        'links'      => 'Links',
        'membership' => 'Join',
        'donate'     => 'Donate',
        'news'       => 'News',
        'docs'       => 'Docs',
    ];
    if ( $is_owner ) {
        $tabs['settings'] = 'Settings';
    }
}

/* All org types — covers both registration form types and admin-created types */
$all_org_types = [
    'Informal Volunteer Community',
    'Registered NGO',
    'Non-Profit Organisation',
    'Registered Society',
    'Trust',
    'Social Enterprise',
    'CSR Arm',
    'Corporate Entity',
    'Government Body',
    'Educational Institution',
    'Religious Organisation',
    'Other',
];
?>
<div class="cugu-org"
     data-owner="<?php echo esc_attr( $owner_user_id ); ?>"
     data-is-owner="<?php echo $is_owner ? '1' : '0'; ?>"
     data-nonce="<?php echo esc_attr( wp_create_nonce( 'cugu_nonce' ) ); ?>"
     data-ajaxurl="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">

    <!-- ░ Header ░ -->
    <div class="cugu-org-hdr">
        <a href="<?php echo esc_url( wp_logout_url( home_url() ) ); ?>" class="cugu-hdr-logout">Log Out</a>
        <?php if ( $logo_url ) : ?>
        <img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $display_name ); ?> logo" class="cugu-org-logo">
        <?php endif; ?>
        <h1><?php echo esc_html( $display_name ); ?></h1>
        <div class="cugu-org-hdr-meta">
            <span class="cugu-badge"><?php echo esc_html( $is_individual ? 'Individual Volunteer' : ( $org_type === 'Other' ? $meta['org_type_other'] ?: 'Other' : $org_type ) ); ?></span>
            <span class="cugu-loc">📍 <?php echo esc_html( $meta['location'] ); ?></span>
            <?php if ( ! $is_individual && ( $contact_name || $contact_email || $contact_phone ) ) : ?>
            <div class="cugu-org-contact">
                <?php if ( $contact_name )  echo '<span class="cugu-contact-item">👤 ' . esc_html( $contact_name ) . '</span>'; ?>
                <?php if ( $contact_email ) echo '<a class="cugu-contact-item cugu-contact-link" href="mailto:' . esc_attr( $contact_email ) . '">✉ ' . esc_html( $contact_email ) . '</a>'; ?>
                <?php if ( $contact_phone ) echo '<a class="cugu-contact-item cugu-contact-link" href="tel:' . esc_attr( $contact_phone ) . '">📞 ' . esc_html( $contact_phone ) . '</a>'; ?>
            </div>
            <?php endif; ?>
            <?php if ( ! $is_individual && ( $facebook_link || $instagram_link || $whatsapp_link || $linkedin_link || $website_link ) ) : ?>
            <div class="cugu-org-social">
                <?php if ( $facebook_link )  echo '<a class="cugu-social-link" href="' . esc_url( $facebook_link )  . '" target="_blank" rel="noopener" title="Facebook">📘</a>'; ?>
                <?php if ( $instagram_link ) echo '<a class="cugu-social-link" href="' . esc_url( $instagram_link ) . '" target="_blank" rel="noopener" title="Instagram">📸</a>'; ?>
                <?php if ( $whatsapp_link )  echo '<a class="cugu-social-link" href="' . esc_url( $whatsapp_link )  . '" target="_blank" rel="noopener" title="WhatsApp">💬</a>'; ?>
                <?php if ( $linkedin_link )  echo '<a class="cugu-social-link" href="' . esc_url( $linkedin_link )  . '" target="_blank" rel="noopener" title="LinkedIn">💼</a>'; ?>
                <?php if ( $website_link )   echo '<a class="cugu-social-link" href="' . esc_url( $website_link )   . '" target="_blank" rel="noopener" title="Website">🌐</a>'; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ░ Message button (logged-in non-owners) ░ -->
    <?php if ( is_user_logged_in() && ! $is_owner ) :
        $msgs_page = get_option( 'cugu_messages_page_id' );
        if ( $msgs_page ) : ?>
    <div style="padding:12px 24px">
        <a href="<?php echo esc_url( add_query_arg( 'new_with', $owner_user_id, get_permalink( $msgs_page ) ) ); ?>"
           class="cugu-btn cugu-btn-primary">💬 Message <?php echo esc_html( $display_name ); ?></a>
    </div>
    <?php endif; endif; ?>

    <!-- ░ Tabs ░ -->
    <nav class="cugu-tabs-nav" role="tablist">
        <?php $first = true; foreach ( $tabs as $id => $label ) : ?>
        <button class="cugu-tab-btn<?php echo $first ? ' active' : ''; ?>"
                data-tab="<?php echo esc_attr( $id ); ?>"
                role="tab" aria-selected="<?php echo $first ? 'true' : 'false'; ?>">
            <?php echo esc_html( $label ); ?>
        </button>
        <?php $first = false; endforeach; ?>
    </nav>

    <!-- ░░░ ABOUT ░░░ -->
    <div class="cugu-tab-pane active" id="cugu-tab-about" role="tabpanel">
        <div class="cugu-about-body">
            <?php if ( ! empty( $meta['about'] ) ) :
                echo wp_kses_post( wpautop( $meta['about'] ) );
            else : ?>
            <p class="cugu-empty">No information available.</p>
            <?php endif; ?>
            <?php
            $aof = get_user_meta( $owner_user_id, 'cugu_areas_of_focus', true );
            if ( ! empty( $aof ) && is_array( $aof ) ) : ?>
            <div class="cugu-aof-display">
                <h4 class="cugu-aof-display-title">Areas of Focus</h4>
                <div class="cugu-aof-tags">
                    <?php foreach ( $aof as $area ) : ?>
                    <span class="cugu-aof-tag"><?php echo esc_html( $area ); ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if ( $is_owner ) : ?>
            <!-- Owner: inline About edit form -->
            <div style="margin-top:32px;padding-top:24px;border-top:1px solid #dde8e3">
                <h4 style="margin:0 0 12px;font-size:1rem;color:#2E9E6F">Edit About Us</h4>
                <div id="cugu-orgpage-about-msg"></div>
                <form id="cugu-orgpage-about-form">
                    <input type="hidden" name="org_user_id" value="<?php echo esc_attr( $owner_user_id ); ?>">
                    <?php wp_nonce_field( 'cugu_nonce', '_cugu_nonce' ); ?>
                    <div class="cugu-fg">
                        <textarea name="about" class="cugu-input cugu-ta" rows="6"><?php echo esc_textarea( $meta['about'] ); ?></textarea>
                    </div>
                    <button type="submit" class="cugu-btn cugu-btn-primary">Save About Us</button>
                </form>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ( ! $is_individual ) : ?>

    <!-- ░░░ LINKS ░░░ -->
    <div class="cugu-tab-pane" id="cugu-tab-links" role="tabpanel" style="display:none">
        <?php
        $has_links = $website_link || $facebook_link || $instagram_link || $whatsapp_link || $linkedin_link || $other_links;
        if ( $has_links ) : ?>
        <div class="cugu-links-list">
            <?php if ( $website_link )   echo '<a class="cugu-link-item" href="' . esc_url( $website_link )   . '" target="_blank" rel="noopener">🌐 Website</a>'; ?>
            <?php if ( $facebook_link )  echo '<a class="cugu-link-item" href="' . esc_url( $facebook_link )  . '" target="_blank" rel="noopener">📘 Facebook</a>'; ?>
            <?php if ( $instagram_link ) echo '<a class="cugu-link-item" href="' . esc_url( $instagram_link ) . '" target="_blank" rel="noopener">📸 Instagram</a>'; ?>
            <?php if ( $whatsapp_link )  echo '<a class="cugu-link-item" href="' . esc_url( $whatsapp_link )  . '" target="_blank" rel="noopener">💬 WhatsApp Group</a>'; ?>
            <?php if ( $linkedin_link )  echo '<a class="cugu-link-item" href="' . esc_url( $linkedin_link )  . '" target="_blank" rel="noopener">💼 LinkedIn</a>'; ?>
            <?php if ( $other_links ) :
                foreach ( explode( "\n", $other_links ) as $line ) :
                    $line = trim( $line );
                    if ( $line ) echo '<a class="cugu-link-item" href="' . esc_url( $line ) . '" target="_blank" rel="noopener">🔗 ' . esc_html( $line ) . '</a>';
                endforeach;
            endif; ?>
        </div>
        <?php else : ?>
        <p class="cugu-empty">No information available.</p>
        <?php endif; ?>
    </div>

    <!-- ░░░ MEMBERSHIP ░░░ -->
    <div class="cugu-tab-pane" id="cugu-tab-membership" role="tabpanel" style="display:none">
        <div class="cugu-cta-pane">
            <h3>Become a Member of <?php echo esc_html( $display_name ); ?></h3>
            <?php if ( $membership_link ) : ?>
            <a href="<?php echo esc_url( $membership_link ); ?>" target="_blank" rel="noopener"
               class="cugu-btn cugu-btn-primary cugu-btn-lg">Join as Member →</a>
            <?php elseif ( $contact_email ) : ?>
            <p class="cugu-cta-contact">Contact <strong><?php echo esc_html( $contact_name ); ?></strong>
               at <a href="mailto:<?php echo esc_attr( $contact_email ); ?>"><?php echo esc_html( $contact_email ); ?></a></p>
            <?php else : ?>
            <p class="cugu-empty">No information available.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- ░░░ DONATE ░░░ -->
    <div class="cugu-tab-pane" id="cugu-tab-donate" role="tabpanel" style="display:none">
        <div class="cugu-cta-pane">
            <h3>Support <?php echo esc_html( $display_name ); ?></h3>
            <?php if ( $donation_link ) : ?>
            <a href="<?php echo esc_url( $donation_link ); ?>" target="_blank" rel="noopener"
               class="cugu-btn cugu-btn-red cugu-btn-lg">Donate Now ♥</a>
            <?php else : ?>
            <p class="cugu-empty">No information available.</p>
            <?php endif; ?>
        </div>
    </div>

    <?php endif; ?>

    <!-- ░░░ NEWS ░░░ -->
    <div class="cugu-tab-pane" id="cugu-tab-news" role="tabpanel" style="display:none">
        <?php if ( $is_owner ) : ?>
        <div class="cugu-post-form">
            <h3>Post an Update</h3>
            <div id="cugu-upd-msg"></div>
            <form id="cugu-update-form" enctype="multipart/form-data">
                <!-- org_user_id ensures the update is attributed to this org even when posted by a managing admin -->
                <input type="hidden" name="org_user_id" value="<?php echo esc_attr( $owner_user_id ); ?>">
                <input type="text" name="title" id="cugu-update-title" class="cugu-input"
                       placeholder="Update title *" required>
                <div id="cugu-quill-toolbar">
                    <span class="ql-formats"><button class="ql-bold"></button><button class="ql-italic"></button><button class="ql-underline"></button></span>
                    <span class="ql-formats"><button class="ql-header" value="2"></button><button class="ql-header" value="3"></button></span>
                    <span class="ql-formats"><button class="ql-list" value="ordered"></button><button class="ql-list" value="bullet"></button></span>
                    <span class="ql-formats"><button class="ql-blockquote"></button><button class="ql-link"></button><button class="ql-image" title="Insert image"></button></span>
                    <span class="ql-formats"><button class="ql-clean"></button></span>
                </div>
                <div id="cugu-quill-editor"></div>
                <input type="hidden" name="content" id="cugu-update-content">
                <div class="cugu-fg" style="margin-top:14px">
                    <label class="cugu-lbl">Featured Image <span style="font-weight:400;color:#8aab9e">(optional)</span></label>
                    <input type="file" name="featured_image" id="cugu-update-image" accept="image/*" class="cugu-file-inp">
                    <p class="cugu-hint">JPEG or PNG · 1200×630px ideal · max 300KB · landscape recommended</p>
                    <div id="cugu-update-image-preview" style="margin-top:8px"></div>
                </div>
                <div class="cugu-file-row" style="margin-top:12px">
                    <button type="submit" class="cugu-btn cugu-btn-primary">Post Update</button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <div id="cugu-news-grid"
             data-owner="<?php echo esc_attr( $owner_user_id ); ?>"
             data-ajaxurl="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
             data-nonce="<?php echo wp_create_nonce( 'cugu_nonce' ); ?>">
            <div class="cugu-archive-results cugu-news-cards">
                <div class="cugu-archive-loading">Loading updates…</div>
            </div>
            <div class="cugu-news-pagination" style="display:none">
                <button class="cugu-btn cugu-btn-dark cugu-news-prev" disabled>← Previous</button>
                <span class="cugu-news-pager"></span>
                <button class="cugu-btn cugu-btn-dark cugu-news-next">Next →</button>
            </div>
        </div>
    </div>

    <?php if ( ! $is_individual ) : ?>

    <!-- ░░░ DOCS ░░░ -->
    <div class="cugu-tab-pane" id="cugu-tab-docs" role="tabpanel" style="display:none">
        <?php if ( $is_owner ) : ?>
        <div class="cugu-doc-upload-form">
            <h3>Upload a Document</h3>
            <div id="cugu-orgpage-doc-msg"></div>
            <form id="cugu-orgpage-doc-upload-form" enctype="multipart/form-data">
                <input type="hidden" name="org_user_id" value="<?php echo esc_attr( $owner_user_id ); ?>">
                <?php wp_nonce_field( 'cugu_nonce', '_cugu_nonce' ); ?>
                <div class="cugu-fg">
                    <label class="cugu-lbl">Document Title</label>
                    <input type="text" name="doc_title" class="cugu-input" placeholder="e.g. Cleanup Guide 2024">
                </div>
                <div class="cugu-file-row">
                    <input type="file" name="doc_file" accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.txt,.jpg,.jpeg,.png" required class="cugu-file-inp">
                    <button type="submit" class="cugu-btn cugu-btn-primary">Upload</button>
                </div>
                <p class="cugu-hint">Accepted: PDF, Word, Excel, PowerPoint, images.</p>
            </form>
        </div>
        <?php endif; ?>

        <div id="cugu-docs-list">
            <?php if ( empty( $doc_ids ) ) : ?>
            <p class="cugu-empty">No documents have been shared yet.</p>
            <?php else :
                foreach ( $doc_ids as $doc ) :
                    $att_id = is_array( $doc ) ? (int) $doc['att_id'] : (int) $doc;
                    $title  = is_array( $doc ) ? ( $doc['title'] ?? '' ) : '';
                    $url    = wp_get_attachment_url( $att_id );
                    $file   = get_attached_file( $att_id );
                    if ( ! $url ) continue;
                    $fname = $title ?: basename( $file );
                    $ext   = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
                    $icons = [ 'pdf' => '📕', 'doc' => '📘', 'docx' => '📘', 'ppt' => '📙', 'pptx' => '📙',
                               'xls' => '📗', 'xlsx' => '📗', 'jpg' => '🖼', 'jpeg' => '🖼', 'png' => '🖼' ];
                    $icon  = $icons[$ext] ?? '📄';
            ?>
            <div class="cugu-doc-row" data-id="<?php echo esc_attr( $att_id ); ?>">
                <span class="cugu-doc-icon"><?php echo $icon; ?></span>
                <a href="<?php echo esc_url( $url ); ?>" target="_blank" class="cugu-doc-name"><?php echo esc_html( $fname ); ?></a>
                <?php if ( $is_owner ) : ?>
                <button class="cugu-btn-danger" onclick="cuguOrgPageDeleteDoc(<?php echo $att_id; ?>,<?php echo esc_attr( $owner_user_id ); ?>,this)">Delete</button>
                <?php endif; ?>
            </div>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <?php endif; ?>

    <?php if ( $is_owner && ! $is_individual ) : ?>
    <!-- ░░░ SETTINGS (owner / admin only) ░░░ -->
    <div class="cugu-tab-pane" id="cugu-tab-settings" role="tabpanel" style="display:none">

        <div id="cugu-orgpage-settings-msg"></div>
        <form id="cugu-orgpage-settings-form" enctype="multipart/form-data">
            <input type="hidden" name="org_user_id" value="<?php echo esc_attr( $owner_user_id ); ?>">
            <input type="hidden" name="save_areas_of_focus" value="1">
            <?php wp_nonce_field( 'cugu_nonce', '_cugu_nonce' ); ?>

            <div class="cugu-divider">Organisation Details</div>

            <div class="cugu-fg">
                <label class="cugu-lbl">Type of Organisation</label>
                <select name="org_type" class="cugu-input" id="cugu-orgpage-org-type-select">
                    <?php foreach ( $all_org_types as $t ) : ?>
                    <option value="<?php echo esc_attr( $t ); ?>" <?php selected( $org_type, $t ); ?>><?php echo esc_html( $t ); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="cugu-fg" id="cugu-orgpage-org-type-other-field" style="<?php echo $org_type === 'Other' ? '' : 'display:none'; ?>">
                <label class="cugu-lbl">Please specify (if Other)</label>
                <input type="text" name="org_type_other" class="cugu-input" value="<?php echo esc_attr( $meta['org_type_other'] ?? '' ); ?>">
            </div>

            <div class="cugu-fg">
                <label class="cugu-lbl">Organisation Name</label>
                <input type="text" name="org_name" class="cugu-input" value="<?php echo esc_attr( $meta['org_name'] ?? $display_name ); ?>">
            </div>

            <div class="cugu-fg">
                <label class="cugu-lbl">Location</label>
                <input type="text" name="location" class="cugu-input" value="<?php echo esc_attr( $meta['location'] ); ?>">
            </div>

            <div class="cugu-fg">
                <label class="cugu-lbl">About Your Organisation</label>
                <textarea name="about" class="cugu-input cugu-ta" rows="5"><?php echo esc_textarea( $meta['about'] ); ?></textarea>
            </div>

            <div class="cugu-fg">
                <label class="cugu-lbl">Logo</label>
                <?php if ( $logo_url ) : ?>
                <img src="<?php echo esc_url( $logo_url ); ?>" style="width:60px;border-radius:6px;margin-bottom:8px;display:block" alt="">
                <label class="cugu-chk" style="margin-bottom:8px"><input type="checkbox" name="remove_logo" value="1"><span>Remove current logo</span></label><br>
                <?php endif; ?>
                <input type="file" name="org_logo" accept="image/*" class="cugu-file-inp" style="margin-top:8px">
            </div>

            <div class="cugu-divider" style="margin-top:24px">Contact Information</div>

            <div class="cugu-fg">
                <label class="cugu-lbl">Contact Person Name</label>
                <input type="text" name="contact_name" class="cugu-input" value="<?php echo esc_attr( $contact_name ); ?>">
            </div>

            <div class="cugu-fg">
                <label class="cugu-lbl">Public Contact Email</label>
                <input type="email" name="contact_email" class="cugu-input" value="<?php echo esc_attr( $contact_email ); ?>">
                <p class="cugu-hint">Shown publicly on your page. Can differ from your account login email.</p>
            </div>

            <div class="cugu-fg">
                <label class="cugu-lbl">Contact Phone</label>
                <input type="tel" name="contact_phone" class="cugu-input" value="<?php echo esc_attr( $contact_phone ); ?>">
            </div>

            <div class="cugu-fg">
                <label class="cugu-lbl">Mobile (private — admin use only)</label>
                <input type="tel" name="mobile" class="cugu-input" value="<?php echo esc_attr( get_user_meta( $owner_user_id, 'cugu_mobile', true ) ); ?>">
            </div>

            <div class="cugu-divider" style="margin-top:24px">Areas of Focus</div>
            <?php
            $owner_areas = get_user_meta( $owner_user_id, 'cugu_areas_of_focus', true );
            $owner_areas = is_array( $owner_areas ) ? $owner_areas : [];
            foreach ( cugu_areas_of_focus_list() as $group => $items ) : ?>
            <div class="cugu-aof-group">
                <div class="cugu-aof-group-label"><?php echo esc_html( $group ); ?></div>
                <?php foreach ( $items as $item ) : ?>
                <label class="cugu-chk">
                    <input type="checkbox" name="areas_of_focus[]" value="<?php echo esc_attr( $item ); ?>" <?php checked( in_array( $item, $owner_areas, true ) ); ?>>
                    <span><?php echo esc_html( $item ); ?></span>
                </label>
                <?php endforeach; ?>
            </div>
            <?php endforeach; ?>

            <div class="cugu-divider" style="margin-top:24px">Links &amp; Online Presence</div>
            <p class="cugu-hint" style="margin-bottom:14px">All optional. Appear on your public page.</p>

            <div class="cugu-fg">
                <label class="cugu-lbl">Organisation website</label>
                <input type="url" name="website_link" class="cugu-input" value="<?php echo esc_attr( $website_link ); ?>" placeholder="https://yourorg.com">
            </div>
            <div class="cugu-fg">
                <label class="cugu-lbl">Membership / Join link</label>
                <input type="url" name="membership_link" class="cugu-input" value="<?php echo esc_attr( $membership_link ); ?>" placeholder="https://yourorg.com/join">
                <p class="cugu-hint">Shown in the Join tab</p>
            </div>
            <div class="cugu-fg">
                <label class="cugu-lbl">Facebook</label>
                <input type="url" name="facebook_link" class="cugu-input" value="<?php echo esc_attr( $facebook_link ); ?>" placeholder="https://facebook.com/yourpage">
            </div>
            <div class="cugu-fg">
                <label class="cugu-lbl">Instagram</label>
                <input type="url" name="instagram_link" class="cugu-input" value="<?php echo esc_attr( $instagram_link ); ?>" placeholder="https://instagram.com/yourhandle">
            </div>
            <div class="cugu-fg">
                <label class="cugu-lbl">WhatsApp group</label>
                <input type="url" name="whatsapp_link" class="cugu-input" value="<?php echo esc_attr( $whatsapp_link ); ?>" placeholder="https://chat.whatsapp.com/...">
            </div>
            <div class="cugu-fg">
                <label class="cugu-lbl">LinkedIn</label>
                <input type="url" name="linkedin_link" class="cugu-input" value="<?php echo esc_attr( $linkedin_link ); ?>" placeholder="https://linkedin.com/company/yourorg">
            </div>
            <div class="cugu-fg">
                <label class="cugu-lbl">Donation page link</label>
                <input type="url" name="donation_link" class="cugu-input" value="<?php echo esc_attr( $donation_link ); ?>" placeholder="https://razorpay.com/...">
                <p class="cugu-hint">Shown in the Donate tab</p>
            </div>
            <div class="cugu-fg">
                <label class="cugu-lbl">Any other links</label>
                <textarea name="other_links" class="cugu-input cugu-ta" rows="3" placeholder="YouTube, Twitter/X, etc. — one per line"><?php echo esc_textarea( $other_links ); ?></textarea>
            </div>

            <button type="submit" class="cugu-btn cugu-btn-primary" style="margin-top:20px">Save Settings</button>
        </form>

        <!-- Email Preferences -->
        <div class="cugu-divider" style="margin-top:32px">Email Preferences</div>
        <div id="cugu-orgpage-email-msg"></div>
        <form id="cugu-orgpage-email-form">
            <?php wp_nonce_field( 'cugu_nonce', '_cugu_nonce' ); ?>
            <?php $unsubbed = get_user_meta( $owner_user_id, 'cugu_email_unsubscribed', true ); ?>
            <label class="cugu-chk" style="margin-bottom:12px">
                <input type="checkbox" name="email_subscribed" value="1" <?php checked( ! $unsubbed ); ?>>
                <span>Receive email notifications when members post updates</span>
            </label><br>
            <button type="submit" class="cugu-btn cugu-btn-primary">Save Preferences</button>
        </form>

        <!-- Transfer Ownership -->
        <div class="cugu-divider" style="margin-top:32px">Transfer Ownership</div>
        <div id="cugu-orgpage-transfer-msg"></div>
        <p style="color:#5a7a73;font-size:.9rem">Transfer this organisation to another The CleanUp GreenUp Alliance India member. They will receive an email with an approval link.</p>
        <form id="cugu-orgpage-transfer-form">
            <?php wp_nonce_field( 'cugu_nonce', '_cugu_nonce' ); ?>
            <div class="cugu-fg">
                <label class="cugu-lbl">Recipient Email</label>
                <input type="email" name="transfer_email" class="cugu-input" placeholder="member@example.com">
            </div>
            <button type="submit" class="cugu-btn cugu-btn-dark">Send Transfer Request</button>
        </form>

        <!-- Delete Organisation -->
        <div class="cugu-divider" style="margin-top:32px;border-color:#e8a0a0">Delete Organisation</div>
        <p style="color:#c0392b;font-size:.9rem">Permanently delete this organisation and all its data. This cannot be undone.</p>
        <div id="cugu-orgpage-delete-msg"></div>
        <div class="cugu-delete-confirm-wrap">
            <p style="font-size:.88rem;color:#5a7a73">Type the organisation name <strong><?php echo esc_html( $display_name ); ?></strong> to confirm:</p>
            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
                <input type="text" id="cugu-orgpage-delete-confirm" class="cugu-input" style="max-width:280px" placeholder="Organisation name">
                <button type="button" id="cugu-orgpage-delete-btn"
                        class="cugu-btn" style="background:#c0392b;color:#fff"
                        data-org-name="<?php echo esc_attr( $display_name ); ?>">Delete Organisation</button>
            </div>
        </div>

    </div><!-- /settings -->
    <?php endif; ?>

</div><!-- /cugu-org -->
