<?php
if ( ! defined( 'ABSPATH' ) ) exit;
/*
 * Variables: $user_id (int), $orgs (WP_User[])
 */
$nonce     = wp_create_nonce( 'cugu_nonce' );
$ajax_url  = admin_url( 'admin-ajax.php' );
$logout_url= wp_logout_url( home_url() );
$transfer_success = sanitize_text_field( $_GET['transfer_success'] ?? '' );
/* Pre-select a specific org tab when redirected from the public org page */
$active_org_id = absint( $_GET['org'] ?? 0 );
?>
<div class="cugu-my-orgs-wrap"
     data-nonce="<?php echo esc_attr( $nonce ); ?>"
     data-ajaxurl="<?php echo esc_url( $ajax_url ); ?>"
     data-active-org="<?php echo esc_attr( $active_org_id ); ?>">

<?php if ( $transfer_success ) : ?>
<div class="cugu-alert cugu-alert-success" style="margin-bottom:16px">
    ✅ You are now the owner of "<?php echo esc_html( $transfer_success ); ?>".
</div>
<?php endif; ?>

    <!-- ░ Top action bar ░ -->
    <div class="cugu-my-orgs-topbar">
        <h2 class="cugu-my-orgs-title">My Organisations</h2>
        <div class="cugu-my-orgs-actions">
            <button class="cugu-btn cugu-btn-primary" id="cugu-add-org-trigger">+ Add Organisation</button>
            <a href="<?php echo esc_url( $logout_url ); ?>" class="cugu-btn cugu-btn-dark">Log Out</a>
        </div>
    </div>

    <!-- ░ Add Org form ░ -->
    <div id="cugu-add-org-wrap" style="display:none">
        <div class="cugu-add-org-form-box">
            <h3>Add a New Organisation</h3>
            <div id="cugu-add-org-msg"></div>
            <form id="cugu-add-org-form" enctype="multipart/form-data">

                <div class="cugu-fg">
                    <label class="cugu-lbl req">Organisation Type</label>
                    <select name="org_type" class="cugu-input cugu-add-org-type-sel">
                        <option value="">— select —</option>
                        <?php foreach ( [
                            'Non-Profit Organisation','Registered Society','Trust',
                            'Government Body','Educational Institution','Corporate Entity',
                            'Informal Community Group','Religious Organisation','Other'
                        ] as $t ) : ?>
                        <option value="<?php echo esc_attr($t); ?>"><?php echo esc_html($t); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <em class="cugu-err" id="add-err-org_type"></em>
                </div>
                <div class="cugu-fg" id="add-f-other-type" style="display:none">
                    <label class="cugu-lbl">Please specify</label>
                    <input type="text" name="org_type_other" class="cugu-input">
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl req">Organisation Name</label>
                    <input type="text" name="org_name" class="cugu-input">
                    <em class="cugu-err" id="add-err-org_name"></em>
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl req">Location</label>
                    <input type="text" name="location" class="cugu-input" placeholder="City or District, State">
                    <em class="cugu-err" id="add-err-location"></em>
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl">About</label>
                    <textarea name="about" class="cugu-input cugu-ta" rows="4"></textarea>
                </div>
                <div class="cugu-divider">Public Contact Information</div>
                <div class="cugu-fg">
                    <label class="cugu-lbl req">Contact Name</label>
                    <input type="text" name="contact_name" class="cugu-input">
                    <em class="cugu-err" id="add-err-contact_name"></em>
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl req">Contact Email</label>
                    <input type="email" name="contact_email" class="cugu-input">
                    <em class="cugu-err" id="add-err-contact_email"></em>
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl">Contact Phone</label>
                    <input type="tel" name="contact_phone" class="cugu-input">
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl">Mobile (private)</label>
                    <input type="tel" name="mobile" class="cugu-input" placeholder="+91 98765 43210">
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl req">Areas of Focus</label>
                    <em class="cugu-err" id="add-err-areas_of_focus"></em>
                    <?php foreach ( cugu_areas_of_focus_list() as $group => $items ) : ?>
                    <div class="cugu-aof-group">
                        <div class="cugu-aof-group-label"><?php echo esc_html($group); ?></div>
                        <?php foreach ( $items as $item ) : ?>
                        <label class="cugu-chk">
                            <input type="checkbox" name="areas_of_focus[]" value="<?php echo esc_attr($item); ?>">
                            <span><?php echo esc_html($item); ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl">Logo <small>(optional)</small></label>
                    <input type="file" name="logo" accept="image/*" class="cugu-file-inp">
                </div>
                <div style="display:flex;gap:12px;margin-top:20px">
                    <button type="submit" class="cugu-btn cugu-btn-primary">Create Organisation</button>
                    <button type="button" class="cugu-btn cugu-btn-dark" id="cugu-add-org-cancel">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <?php if ( empty( $orgs ) ) : ?>
    <div class="cugu-my-orgs-empty">
        <p>You have not registered any organisations yet. Click <strong>+ Add Organisation</strong> above to get started.</p>
    </div>
    <?php else : ?>

    <!-- ░ Org switcher tabs ░ -->
    <div class="cugu-org-switcher" role="tablist">
        <?php foreach ( $orgs as $i => $org ) :
            $label = get_user_meta( $org->ID, 'cugu_org_name', true ) ?: $org->display_name;
        ?>
        <?php
            $is_active_tab = $active_org_id
                ? (int) $org->ID === $active_org_id
                : $i === 0;
        ?>
        <button class="cugu-org-tab<?php echo $is_active_tab ? ' active' : ''; ?>"
                data-org="<?php echo esc_attr( $org->ID ); ?>"
                role="tab" aria-selected="<?php echo $is_active_tab ? 'true' : 'false'; ?>">
            <?php echo esc_html( $label ); ?>
        </button>
        <?php endforeach; ?>
    </div>

    <!-- ░ Org panels ░ -->
    <?php foreach ( $orgs as $i => $org ) :
        $oid    = $org->ID;
        $oname  = get_user_meta( $oid, 'cugu_org_name',       true ) ?: $org->display_name;
        $otype  = get_user_meta( $oid, 'cugu_org_type',       true );
        $oloc   = get_user_meta( $oid, 'cugu_location',       true );
        $oabout = get_user_meta( $oid, 'cugu_about',          true );
        $ocname = get_user_meta( $oid, 'cugu_contact_name',   true );
        $ocemail= get_user_meta( $oid, 'cugu_contact_email',  true );
        $ocphone= get_user_meta( $oid, 'cugu_contact_phone',  true );
        $omobile= get_user_meta( $oid, 'cugu_mobile',         true );
        $oweblink  = get_user_meta( $oid, 'cugu_website_link',   true );
        $ofblink   = get_user_meta( $oid, 'cugu_facebook_link',  true );
        $oiglink   = get_user_meta( $oid, 'cugu_instagram_link', true );
        $owalink   = get_user_meta( $oid, 'cugu_whatsapp_link',  true );
        $olilink   = get_user_meta( $oid, 'cugu_linkedin_link',  true );
        $ootherlinks = get_user_meta( $oid, 'cugu_other_links',  true );
        $odlink    = get_user_meta( $oid, 'cugu_donation_link',  true );
        $oareas = get_user_meta( $oid, 'cugu_areas_of_focus', true );
        $oareas = is_array( $oareas ) ? $oareas : [];
        $otype_other = get_user_meta( $oid, 'cugu_org_type_other', true );
        $logo_id  = get_user_meta( $oid, 'cugu_logo', true );
        $logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, [80,80] ) : '';
        $page_id  = (int) get_user_meta( $oid, 'cugu_page_id', true );

        $updates  = get_posts( [
            'author'         => $oid,
            'meta_key'       => '_cugu_member_update',
            'meta_value'     => '1',
            'posts_per_page' => 30,
            'post_status'    => 'publish',
        ] );

        $docs = get_user_meta( $oid, 'cugu_docs', true );
        $docs = is_array( $docs ) ? $docs : [];
    ?>
    <?php $is_active_panel = $active_org_id ? (int)$oid === $active_org_id : $i === 0; ?>
    <div class="cugu-org-panel<?php echo $is_active_panel ? ' active' : ''; ?>"
         data-org="<?php echo esc_attr( $oid ); ?>"
         <?php echo ! $is_active_panel ? 'style="display:none"' : ''; ?>>

        <!-- Org header -->
        <div class="cugu-org-hdr">
            <?php if ( $logo_url ) : ?>
            <div class="cugu-org-logo-wrap">
                <img src="<?php echo esc_url($logo_url); ?>" class="cugu-org-logo" alt="">
            </div>
            <?php endif; ?>
            <h1><?php echo esc_html($oname); ?></h1>
            <div class="cugu-org-hdr-meta">
                <span class="cugu-badge"><?php echo esc_html( $otype === 'Other' ? ($otype_other ?: 'Other') : $otype ); ?></span>
                <span class="cugu-loc">📍 <?php echo esc_html($oloc); ?></span>
            </div>
        </div>

        <!-- Sub-tabs -->
        <nav class="cugu-tabs-nav" role="tablist">
            <button class="cugu-tab-btn active" data-tab="updates-<?php echo $oid; ?>" role="tab" aria-selected="true">Updates</button>
            <button class="cugu-tab-btn" data-tab="docs-<?php echo $oid; ?>" role="tab" aria-selected="false">Useful Docs</button>
            <button class="cugu-tab-btn" data-tab="about-<?php echo $oid; ?>" role="tab" aria-selected="false">About Us</button>
            <button class="cugu-tab-btn" data-tab="settings-<?php echo $oid; ?>" role="tab" aria-selected="false">Settings</button>
        </nav>

        <!-- ░░ UPDATES ░░ -->
        <div class="cugu-tab-pane active" id="cugu-tab-updates-<?php echo $oid; ?>">
            <div class="cugu-post-form">
                <h3>Post an Update</h3>
                <div id="cugu-upd-msg-<?php echo $oid; ?>"></div>
                <form class="cugu-update-form-mo" data-org="<?php echo esc_attr($oid); ?>" enctype="multipart/form-data">
                    <input type="hidden" name="org_user_id" value="<?php echo esc_attr($oid); ?>">
                    <input type="hidden" name="post_id" class="cugu-update-post-id-mo" value="">
                    <input type="text" name="title" class="cugu-input cugu-update-title-mo" placeholder="Update title *" required>
                    <div class="cugu-quill-toolbar-mo" id="cugu-qtoolbar-<?php echo $oid; ?>">
                        <span class="ql-formats"><button class="ql-bold"></button><button class="ql-italic"></button><button class="ql-underline"></button></span>
                        <span class="ql-formats"><button class="ql-header" value="2"></button><button class="ql-header" value="3"></button></span>
                        <span class="ql-formats"><button class="ql-list" value="ordered"></button><button class="ql-list" value="bullet"></button></span>
                        <span class="ql-formats"><button class="ql-blockquote"></button><button class="ql-link"></button><button class="ql-image"></button></span>
                        <span class="ql-formats"><button class="ql-clean"></button></span>
                    </div>
                    <div class="cugu-quill-editor-mo" id="cugu-qeditor-<?php echo $oid; ?>"></div>
                    <input type="hidden" name="content" class="cugu-update-content-mo">
                    <div class="cugu-fg" style="margin-top:14px">
                        <label class="cugu-lbl">Featured Image <span style="font-weight:400;color:#8aab9e">(optional — shown as thumbnail in emails and directory)</span></label>
                        <input type="file" name="featured_image" class="cugu-update-image-mo"
                               accept="image/*" class="cugu-file-inp">
                        <p class="cugu-hint">JPEG or PNG · 1200×630px ideal (1.91:1 landscape) · <strong>max 300KB</strong> for WhatsApp previews to work · minimum 300×200px · Keep key content centred. Portrait images will be centre-cropped.</p>
                        <div class="cugu-update-image-preview-mo" style="margin-top:8px"></div>
                    </div>
                    <div style="margin-top:12px;display:flex;gap:10px;align-items:center">
                        <button type="submit" class="cugu-btn cugu-btn-primary cugu-update-submit-mo">Post Update</button>
                        <button type="button" class="cugu-btn cugu-btn-dark cugu-update-cancel-mo" style="display:none">Cancel Edit</button>
                    </div>
                </form>
            </div>
            <div class="cugu-updates-list">
                <?php if ( empty($updates) ) : ?>
                <p class="cugu-empty">No updates posted yet.</p>
                <?php else : foreach ( $updates as $upd ) :
                    $thumb = get_the_post_thumbnail_url( $upd->ID, 'large' ); ?>
                <article class="cugu-upd-card">
                    <?php if ($thumb) : ?><div class="cugu-upd-img" style="background-image:url('<?php echo esc_url($thumb); ?>')"></div><?php endif; ?>
                    <div class="cugu-upd-body">
                        <h3><?php echo esc_html($upd->post_title); ?></h3>
                        <time class="cugu-upd-date"><?php echo get_the_date('j M Y', $upd->ID); ?></time>
                        <div class="cugu-upd-content cugu-quill-output"><?php echo wp_kses_post($upd->post_content); ?></div>
                        <div style="display:flex;gap:8px;margin-top:10px">
                            <button class="cugu-btn cugu-btn-dark cugu-edit-update-mo"
                                    data-post-id="<?php echo $upd->ID; ?>"
                                    data-title="<?php echo esc_attr($upd->post_title); ?>"
                                    data-content="<?php echo esc_attr($upd->post_content); ?>"
                                    data-org="<?php echo esc_attr($oid); ?>">Edit</button>
                            <button class="cugu-btn-danger" onclick="cuguDeleteUpdate(<?php echo $upd->ID; ?>,this)">Delete</button>
                        </div>
                    </div>
                </article>
                <?php endforeach; endif; ?>
            </div>
        </div>

        <!-- ░░ DOCS ░░ -->
        <div class="cugu-tab-pane" id="cugu-tab-docs-<?php echo $oid; ?>" style="display:none">
            <?php
            $page_obj = get_post( $page_id );
            /* Reuse existing doc upload shortcode rendering from class-cugu-page.php
               by instantiating it directly */
            $docs_owner_id = $oid;
            $docs_list     = get_user_meta( $oid, 'cugu_docs', true );
            $docs_list     = is_array( $docs_list ) ? $docs_list : [];
            ?>
            <div class="cugu-docs-section">
                <h3>Useful Documents</h3>
                <div id="cugu-doc-msg-<?php echo $oid; ?>"></div>
                <form class="cugu-doc-upload-form" data-org="<?php echo esc_attr($oid); ?>" enctype="multipart/form-data">
                    <input type="hidden" name="org_user_id" value="<?php echo esc_attr($oid); ?>">
                    <?php wp_nonce_field('cugu_nonce','_cugu_nonce'); ?>
                    <div class="cugu-fg">
                        <label class="cugu-lbl">Upload Document</label>
                        <input type="file" name="doc_file" class="cugu-file-inp" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx">
                    </div>
                    <div class="cugu-fg">
                        <label class="cugu-lbl">Document Title</label>
                        <input type="text" name="doc_title" class="cugu-input" placeholder="e.g. Cleanup Guide 2024">
                    </div>
                    <button type="submit" class="cugu-btn cugu-btn-primary">Upload Document</button>
                </form>


                <?php if ( ! empty( $docs_list ) ) : ?>
                <div class="cugu-docs-list" style="margin-top:20px">
                    <?php foreach ( $docs_list as $doc ) :
                        $att_url = wp_get_attachment_url( $doc['att_id'] );
                        if ( ! $att_url ) continue; ?>
                    <div class="cugu-doc-item" data-att="<?php echo esc_attr($doc['att_id']); ?>">
                        <a href="<?php echo esc_url($att_url); ?>" target="_blank" class="cugu-doc-link">
                            📄 <?php echo esc_html($doc['title'] ?: basename($att_url)); ?>
                        </a>
                        <button class="cugu-btn-danger cugu-delete-doc-mo"
                                data-att="<?php echo esc_attr($doc['att_id']); ?>"
                                data-org="<?php echo esc_attr($oid); ?>">Remove</button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else : ?>
                <p class="cugu-empty" style="margin-top:16px">No documents uploaded yet.</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- ░░ ABOUT ░░ -->
        <div class="cugu-tab-pane" id="cugu-tab-about-<?php echo $oid; ?>" style="display:none">
            <div class="cugu-about-body">
                <div id="cugu-about-msg-<?php echo $oid; ?>"></div>
                <form class="cugu-about-form-mo" data-org="<?php echo esc_attr($oid); ?>">
                    <input type="hidden" name="org_user_id" value="<?php echo esc_attr($oid); ?>">
                    <?php wp_nonce_field('cugu_nonce','_cugu_nonce'); ?>
                    <div class="cugu-fg">
                        <label class="cugu-lbl">About Us</label>
                        <textarea name="about" class="cugu-input cugu-ta" rows="6"><?php echo esc_textarea($oabout); ?></textarea>
                    </div>
                    <button type="submit" class="cugu-btn cugu-btn-primary" style="margin-bottom:24px">Save About Us</button>
                </form>
                <?php if (!empty($oareas)) : ?>
                <div class="cugu-aof-display">
                    <h4 class="cugu-aof-display-title">Areas of Focus</h4>
                    <div class="cugu-aof-tags">
                        <?php foreach ($oareas as $a) : ?>
                        <span class="cugu-aof-tag"><?php echo esc_html($a); ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ░░ SETTINGS ░░ -->
        <div class="cugu-tab-pane" id="cugu-tab-settings-<?php echo $oid; ?>" style="display:none">

            <div id="cugu-settings-msg-<?php echo $oid; ?>"></div>
            <form class="cugu-settings-form-mo" data-org="<?php echo esc_attr($oid); ?>" enctype="multipart/form-data">
                <!-- Sentinel: tells handle_save_settings to update AOF from this form submission -->
                <input type="hidden" name="save_areas_of_focus" value="1">
                <input type="hidden" name="org_user_id" value="<?php echo esc_attr($oid); ?>">
                <?php wp_nonce_field('cugu_nonce','_cugu_nonce'); ?>

                <div class="cugu-divider">Organisation Details</div>

                <div class="cugu-fg">
                    <label class="cugu-lbl">Type of Organisation *</label>
                    <select name="org_type" class="cugu-input" id="cugu-otype-set-<?php echo $oid; ?>">
                        <?php $org_types = ['Non-Profit Organisation','Registered Society','Trust','Government Body','Educational Institution','Corporate Entity','Informal Volunteer Community','Religious Organisation','Other'];
                        foreach ($org_types as $t) : ?>
                        <option value="<?php echo esc_attr($t); ?>" <?php selected($otype, $t); ?>><?php echo esc_html($t); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="cugu-fg" id="cugu-otype-other-set-<?php echo $oid; ?>" style="<?php echo $otype === 'Other' ? '' : 'display:none'; ?>">
                    <label class="cugu-lbl">Please specify</label>
                    <input type="text" name="org_type_other" class="cugu-input" value="<?php echo esc_attr(get_user_meta($oid,'cugu_org_type_other',true)); ?>">
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl">Organisation Name *</label>
                    <input type="text" name="org_name" class="cugu-input" value="<?php echo esc_attr($oname); ?>" required>
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl">Location (City / Town / Village) *</label>
                    <input type="text" name="location" class="cugu-input" value="<?php echo esc_attr($oloc); ?>" required>
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl">About Your Organisation</label>
                    <textarea name="about" class="cugu-input cugu-ta" rows="5"><?php echo esc_textarea($oabout); ?></textarea>
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl">Logo</label>
                    <?php if ($logo_url) : ?><img src="<?php echo esc_url($logo_url); ?>" style="width:60px;border-radius:6px;margin-bottom:8px;display:block"><?php endif; ?>
                    <input type="file" name="org_logo" accept="image/*" class="cugu-file-inp">
                </div>

                <div class="cugu-divider" style="margin-top:24px">Contact Information</div>
                <div class="cugu-fg">
                    <label class="cugu-lbl">Contact Person Name *</label>
                    <input type="text" name="contact_name" class="cugu-input" value="<?php echo esc_attr($ocname); ?>" required>
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl">Public Contact Email</label>
                    <input type="email" name="contact_email" class="cugu-input" value="<?php echo esc_attr($ocemail); ?>">
                    <p class="cugu-hint">Shown publicly on your org page. Can differ from your account login email.</p>
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl">Contact Phone</label>
                    <input type="tel" name="contact_phone" class="cugu-input" value="<?php echo esc_attr($ocphone); ?>" placeholder="+91 98765 43210">
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl">Mobile (private — for admin use only)</label>
                    <input type="tel" name="mobile" class="cugu-input" value="<?php echo esc_attr($omobile); ?>" placeholder="+91 98765 43210">
                </div>

                <div class="cugu-divider" style="margin-top:24px">Areas of Focus</div>
                <?php foreach ( cugu_areas_of_focus_list() as $group => $items ) : ?>
                <div class="cugu-aof-group">
                    <div class="cugu-aof-group-label"><?php echo esc_html($group); ?></div>
                    <?php foreach ($items as $item) : ?>
                    <label class="cugu-chk">
                        <input type="checkbox" name="areas_of_focus[]" value="<?php echo esc_attr($item); ?>" <?php checked(in_array($item,$oareas,true)); ?>>
                        <span><?php echo esc_html($item); ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <?php endforeach; ?>

                <div class="cugu-divider" style="margin-top:24px">Links &amp; Online Presence</div>
                <p class="cugu-hint" style="margin-bottom:14px">All fields optional. Links appear on your public organisation page.</p>
                <div class="cugu-fg">
                    <label class="cugu-lbl">Organisation website</label>
                    <input type="url" name="website_link" class="cugu-input" value="<?php echo esc_attr($oweblink); ?>" placeholder="https://yourorg.com">
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl">Membership / Join link</label>
                    <input type="url" name="membership_link" class="cugu-input" value="<?php echo esc_attr(get_user_meta($oid,'cugu_membership_link',true)); ?>" placeholder="https://yourorg.com/join">
                    <p class="cugu-hint">Where visitors can join your organisation — shown in the Membership tab</p>
                    <p class="cugu-hint">Shown in the Membership tab of your page</p>
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl">Facebook page link</label>
                    <input type="url" name="facebook_link" class="cugu-input" value="<?php echo esc_attr($ofblink); ?>" placeholder="https://facebook.com/yourpage">
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl">Instagram page link</label>
                    <input type="url" name="instagram_link" class="cugu-input" value="<?php echo esc_attr($oiglink); ?>" placeholder="https://instagram.com/yourhandle">
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl">WhatsApp group link</label>
                    <input type="url" name="whatsapp_link" class="cugu-input" value="<?php echo esc_attr($owalink); ?>" placeholder="https://chat.whatsapp.com/...">
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl">LinkedIn page link</label>
                    <input type="url" name="linkedin_link" class="cugu-input" value="<?php echo esc_attr($olilink); ?>" placeholder="https://linkedin.com/company/yourorg">
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl">Donation page link</label>
                    <input type="url" name="donation_link" class="cugu-input" value="<?php echo esc_attr($odlink); ?>" placeholder="https://razorpay.com/... or UPI link">
                    <p class="cugu-hint">Shown in the Donate tab of your page</p>
                </div>
                <div class="cugu-fg">
                    <label class="cugu-lbl">Any other links</label>
                    <textarea name="other_links" class="cugu-input cugu-ta" rows="3"
                              placeholder="YouTube, Twitter/X, website, etc. — one per line"><?php echo esc_textarea($ootherlinks); ?></textarea>
                </div>

                <button type="submit" class="cugu-btn cugu-btn-primary" style="margin-top:20px">Save Settings</button>
            </form>

            <div class="cugu-divider" style="margin-top:32px">Email Preferences</div>
            <div id="cugu-email-pref-msg-<?php echo $oid; ?>"></div>
            <form class="cugu-email-pref-form" data-org="<?php echo esc_attr($oid); ?>">
                <?php wp_nonce_field( 'cugu_nonce', '_cugu_nonce' ); ?>
                <?php $unsubbed = get_user_meta( $oid, 'cugu_email_unsubscribed', true ); ?>
                <label class="cugu-chk" style="margin-bottom:12px">
                    <input type="checkbox" name="email_subscribed" value="1" <?php checked( ! $unsubbed ); ?>>
                    <span>Receive email notifications when members post updates</span>
                </label><br>
                <button type="submit" class="cugu-btn cugu-btn-primary">Save Preferences</button>
            </form>

            <div class="cugu-divider" style="margin-top:32px">Transfer Ownership</div>
            <div id="cugu-transfer-msg-<?php echo $oid; ?>"></div>
            <p style="color:#5a7a73;font-size:.9rem">Transfer this organisation to another member. They will receive an email with an approval link.</p>
            <form class="cugu-transfer-form-mo" data-org="<?php echo esc_attr($oid); ?>">
                <div class="cugu-fg">
                    <label class="cugu-lbl">Recipient Email</label>
                    <input type="email" name="transfer_email" class="cugu-input" placeholder="member@example.com">
                </div>
                <button type="submit" class="cugu-btn cugu-btn-dark">Send Transfer Request</button>
            </form>

            <div class="cugu-divider" style="margin-top:32px;border-color:#e8a0a0">Delete Organisation</div>
            <p style="color:#c0392b;font-size:.9rem">Permanently delete this organisation and all its data. This cannot be undone.</p>
            <div id="cugu-delete-org-msg-<?php echo $oid; ?>"></div>
            <div class="cugu-delete-confirm-wrap">
                <p style="font-size:.88rem;color:#5a7a73">Type the organisation name <strong><?php echo esc_html($oname); ?></strong> to confirm:</p>
                <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
                    <input type="text" class="cugu-input cugu-delete-org-confirm" style="max-width:280px"
                           data-org="<?php echo esc_attr($oid); ?>" placeholder="Organisation name">
                    <button type="button" class="cugu-btn cugu-delete-org-btn"
                            style="background:#c0392b;color:#fff"
                            data-org="<?php echo esc_attr($oid); ?>">Delete Organisation</button>
                </div>
            </div>

        </div><!-- /settings -->
        </div><!-- /org-panel -->
        <?php endforeach; ?>

        <?php endif; /* end if orgs */ ?>

</div><!-- /cugu-my-orgs-wrap -->

