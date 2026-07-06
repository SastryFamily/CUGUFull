<?php
if ( ! defined( 'ABSPATH' ) ) exit;
/*
 * Variables: $user_id, $user, $about, $location, $mobile, $areas, $page_url, $nonce
 */
?>
<div class="cugu-my-page-wrap"
     data-nonce="<?php echo esc_attr( $nonce ); ?>"
     data-ajaxurl="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">

    <!-- Header -->
    <div class="cugu-org-hdr">
        <a href="<?php echo esc_url( wp_logout_url( home_url() ) ); ?>" class="cugu-hdr-logout">Log Out</a>
        <h1><?php echo esc_html( $user->display_name ); ?></h1>
        <div class="cugu-org-hdr-meta">
            <span class="cugu-badge">Individual Member</span>
            <?php if ( $location ) : ?>
            <span class="cugu-loc">📍 <?php echo esc_html( $location ); ?></span>
            <?php endif; ?>
        </div>
    </div>

    <!-- Sub-tabs -->
    <nav class="cugu-tabs-nav" role="tablist">
        <button class="cugu-tab-btn active" data-tab="about" role="tab" aria-selected="true">About Me</button>
        <button class="cugu-tab-btn" data-tab="settings" role="tab" aria-selected="false">Settings</button>
    </nav>

    <!-- ░░ ABOUT ░░ -->
    <div class="cugu-tab-pane active" id="cugu-tab-about" role="tabpanel">
        <div class="cugu-about-body">
            <div id="cugu-mypage-about-msg"></div>
            <form id="cugu-mypage-about-form">
                <?php wp_nonce_field( 'cugu_nonce', '_cugu_nonce' ); ?>
                <div class="cugu-fg">
                    <label class="cugu-lbl">About Me</label>
                    <textarea name="about" class="cugu-input cugu-ta" rows="6"><?php echo esc_textarea( $about ); ?></textarea>
                </div>
                <button type="submit" class="cugu-btn cugu-btn-primary" style="margin-bottom:24px">Save About Me</button>
            </form>

            <?php if ( ! empty( $areas ) ) : ?>
            <div class="cugu-aof-display">
                <h4 class="cugu-aof-display-title">Areas of Focus</h4>
                <div class="cugu-aof-tags">
                    <?php foreach ( $areas as $area ) : ?>
                    <span class="cugu-aof-tag"><?php echo esc_html( $area ); ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if ( $page_url ) : ?>
            <p style="margin-top:20px">
                <a href="<?php echo esc_url( $page_url ); ?>" class="cugu-btn cugu-btn-dark" target="_blank">View Public Profile →</a>
            </p>
            <?php endif; ?>
        </div>
    </div>

    <!-- ░░ SETTINGS ░░ -->
    <div class="cugu-tab-pane" id="cugu-tab-settings" role="tabpanel" style="display:none">

        <div class="cugu-divider">Personal Details</div>
        <div id="cugu-mypage-settings-msg"></div>
        <form id="cugu-mypage-settings-form">
            <?php wp_nonce_field( 'cugu_nonce', '_cugu_nonce' ); ?>
            <div class="cugu-fg">
                <label class="cugu-lbl">Display Name</label>
                <input type="text" name="display_name" class="cugu-input" value="<?php echo esc_attr( $user->display_name ); ?>">
            </div>
            <div class="cugu-fg">
                <label class="cugu-lbl">Location</label>
                <input type="text" name="location" class="cugu-input" value="<?php echo esc_attr( $location ); ?>" placeholder="City or District, State">
            </div>
            <div class="cugu-fg">
                <label class="cugu-lbl">Mobile (private)</label>
                <input type="tel" name="mobile" class="cugu-input" value="<?php echo esc_attr( $mobile ); ?>" placeholder="+91 98765 43210">
            </div>
            <button type="submit" class="cugu-btn cugu-btn-primary">Save Details</button>
        </form>

        <div class="cugu-divider" style="margin-top:32px">Areas of Focus</div>
        <div id="cugu-mypage-aof-msg"></div>
        <form id="cugu-mypage-aof-form">
            <?php wp_nonce_field( 'cugu_nonce', '_cugu_nonce' ); ?>
            <?php foreach ( cugu_areas_of_focus_list() as $group => $items ) : ?>
            <div class="cugu-aof-group">
                <div class="cugu-aof-group-label"><?php echo esc_html( $group ); ?></div>
                <?php foreach ( $items as $item ) : ?>
                <label class="cugu-chk">
                    <input type="checkbox" name="areas_of_focus[]"
                           value="<?php echo esc_attr( $item ); ?>"
                           <?php checked( in_array( $item, $areas, true ) ); ?>>
                    <span><?php echo esc_html( $item ); ?></span>
                </label>
                <?php endforeach; ?>
            </div>
            <?php endforeach; ?>
            <button type="submit" class="cugu-btn cugu-btn-primary" style="margin-top:16px">Save Areas of Focus</button>
        </form>

        <div class="cugu-divider" style="margin-top:32px">Email Preferences</div>
        <div id="cugu-mypage-email-msg"></div>
        <form id="cugu-mypage-email-form">
            <?php wp_nonce_field( 'cugu_nonce', '_cugu_nonce' ); ?>
            <?php $unsubbed = get_user_meta( $user_id, 'cugu_email_unsubscribed', true ); ?>
            <label class="cugu-chk" style="margin-bottom:12px">
                <input type="checkbox" name="email_subscribed" value="1" <?php checked( ! $unsubbed ); ?>>
                <span>Receive email notifications when members post updates</span>
            </label>
            <br>
            <button type="submit" class="cugu-btn cugu-btn-primary">Save Preferences</button>
        </form>

        <div class="cugu-divider" style="margin-top:32px">Log Out</div>
        <p style="color:#5a7a73;font-size:.9rem">Log out of your The CleanUp GreenUp Alliance India account.</p>
        <a href="<?php echo esc_url( wp_logout_url( home_url() ) ); ?>" class="cugu-btn cugu-btn-dark">Log Out</a>

        <div class="cugu-divider" style="margin-top:32px;border-color:#e8a0a0">Delete Account</div>
        <p style="color:#c0392b;font-size:.9rem">Permanently delete your account and all your data. This cannot be undone.</p>
        <div id="cugu-mypage-delete-msg"></div>
        <div class="cugu-delete-confirm-wrap">
            <p style="font-size:.88rem;color:#5a7a73">Type your name <strong><?php echo esc_html( $user->display_name ); ?></strong> to confirm:</p>
            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
                <input type="text" id="cugu-mypage-delete-confirm" class="cugu-input" style="max-width:240px"
                       placeholder="Your name">
                <button type="button" class="cugu-btn" style="background:#c0392b;color:#fff"
                        id="cugu-mypage-delete-btn">Delete My Account</button>
            </div>
        </div>

    </div>

</div><!-- /cugu-my-page-wrap -->
