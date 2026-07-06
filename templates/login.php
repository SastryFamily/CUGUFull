<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>

<?php
$register_page_id = get_option( 'cugu_register_page_id' );
$register_url     = $register_page_id ? get_permalink( $register_page_id ) : home_url();
?>

<div class="cugu-form-wrap" id="cugu-login-wrap">

    <div class="cugu-form-header">
        <div class="cugu-form-logo">🌿</div>
        <h2>Member Login</h2>
        <p>Log in to post updates, upload guides, and manage your organisation settings.</p>
    </div>

    <div id="cugu-login-msg"></div>

    <form id="cugu-login-form" novalidate>
        <?php wp_nonce_field( 'cugu_nonce', '_cugu_nonce' ); ?>

        <div class="cugu-fg">
            <label for="cugu_login_email" class="cugu-lbl req">Email Address</label>
            <input type="email" name="email" id="cugu_login_email"
                   class="cugu-input" required autocomplete="email"
                   placeholder="you@example.com">
        </div>

        <div class="cugu-fg">
            <label for="cugu_login_password" class="cugu-lbl req">Password</label>
            <input type="password" name="password" id="cugu_login_password"
                   class="cugu-input" required autocomplete="current-password">
            <p class="cugu-hint">
                <a href="<?php echo esc_url( wp_lostpassword_url( get_permalink() ) ); ?>"
                   class="cugu-link">Forgot your password?</a>
            </p>
        </div>

        <div class="cugu-fg">
            <label class="cugu-chk">
                <input type="checkbox" name="remember" value="1">
                <span>Keep me logged in</span>
            </label>
        </div>

        <div class="cugu-fg" style="margin-top:28px">
            <button type="submit" class="cugu-btn-submit" id="cugu-login-btn">
                <span class="btn-txt">Log In &rarr;</span>
                <span class="btn-ld" style="display:none">Logging in&hellip;</span>
            </button>
        </div>

    </form>

    <p class="cugu-form-footer">
        Not yet a member?
        <a href="<?php echo esc_url( $register_url ); ?>" class="cugu-link">Join The CleanUp GreenUp Alliance India &rarr;</a>
    </p>

    <?php
    /* Social login buttons — rendered by Nextend Social Login if active */
    if ( function_exists( 'NSL_Popup_Render' ) || shortcode_exists( 'nextend_social_login' ) ) : ?>
    <div class="cugu-social-divider"><span>or</span></div>
    <div class="cugu-social-btns">
        <?php echo do_shortcode( '[nextend_social_login]' ); ?>
    </div>
    <?php endif; ?>

</div>
