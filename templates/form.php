<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php
$nextend_active = is_plugin_active( 'nextend-social-login-and-register/nextend-social-login.php' )
               || shortcode_exists( 'nextend_social_login' );
?>

<div class="cugu-form-wrap" id="cugu-register-wrap">

    <div class="cugu-form-header">
        <div class="cugu-form-logo">🌿</div>
        <h2>Join The CleanUp GreenUp Alliance India</h2>
        <p>Become part of India's clean-up movement.</p>
    </div>

    <!-- Progress bar -->
    <div class="cugu-steps">
        <div class="cugu-step active" id="cugu-step-ind-1">
            <span class="cugu-step-num">1</span>
            <span class="cugu-step-lbl">Your Account</span>
        </div>
        <div class="cugu-step-line"></div>
        <div class="cugu-step" id="cugu-step-ind-2">
            <span class="cugu-step-num">2</span>
            <span class="cugu-step-lbl">Member Type</span>
        </div>
        <div class="cugu-step-line"></div>
        <div class="cugu-step" id="cugu-step-ind-3">
            <span class="cugu-step-num">3</span>
            <span class="cugu-step-lbl">Your Details</span>
        </div>
    </div>

    <div id="cugu-form-msg"></div>

    <form id="cugu-reg-form" novalidate enctype="multipart/form-data">
        <?php wp_nonce_field( 'cugu_nonce', '_cugu_nonce' ); ?>
        <input type="hidden" name="org_type" id="cugu_org_type" value="">

        <!-- ══════════════════════════════
             STEP 1 — Account credentials
        ══════════════════════════════ -->
        <div class="cugu-step-panel active" id="cugu-panel-1">

            <div class="cugu-fg">
                <label for="cugu_first_name_s1" class="cugu-lbl req">First Name</label>
                <input type="text" name="first_name" id="cugu_first_name_s1" class="cugu-input"
                       autocomplete="given-name">
                <em class="cugu-err" id="err-first_name"></em>
            </div>

            <div class="cugu-fg">
                <label for="cugu_last_name_s1" class="cugu-lbl req">Last Name</label>
                <input type="text" name="last_name" id="cugu_last_name_s1" class="cugu-input"
                       autocomplete="family-name">
                <em class="cugu-err" id="err-last_name"></em>
            </div>

            <div class="cugu-fg">
                <label for="cugu_email_s1" class="cugu-lbl req">Email Address</label>
                <input type="email" name="email" id="cugu_email_s1" class="cugu-input"
                       autocomplete="email">
                <em class="cugu-err" id="err-email"></em>
            </div>

            <div class="cugu-fg">
                <label for="cugu_password_s1" class="cugu-lbl req">Password</label>
                <input type="password" name="password" id="cugu_password_s1" class="cugu-input"
                       minlength="8" autocomplete="new-password">
                <p class="cugu-hint">Minimum 8 characters.</p>
                <em class="cugu-err" id="err-password"></em>
            </div>

            <?php if ( $nextend_active ) : ?>
            <div class="cugu-social-divider">
                <span>or continue with</span>
            </div>
            <div class="cugu-social-btns">
                <?php echo do_shortcode( '[nextend_social_login]' ); ?>
            </div>
            <?php endif; ?>

            <div class="cugu-step-nav">
                <button type="button" class="cugu-btn-submit" id="cugu-next-1">
                    Continue &rarr;
                </button>
            </div>

        </div><!-- /panel-1 -->

        <!-- ══════════════════════════════
             STEP 2 — Member type
        ══════════════════════════════ -->
        <div class="cugu-step-panel" id="cugu-panel-2" style="display:none">

            <div class="cugu-fg">
                <label class="cugu-lbl req">I am joining as a…</label>
                <div class="cugu-member-type-row">
                    <label class="cugu-member-type-card" id="card-individual">
                        <input type="radio" name="member_type" value="Individual" id="cugu_mt_individual">
                        <span class="cugu-mt-icon">👤</span>
                        <span class="cugu-mt-title">Individual</span>
                        <span class="cugu-mt-sub">A volunteer joining independently</span>
                    </label>
                    <label class="cugu-member-type-card" id="card-organisation">
                        <input type="radio" name="member_type" value="Organisation" id="cugu_mt_organisation">
                        <span class="cugu-mt-icon">🏢</span>
                        <span class="cugu-mt-title">Organisation</span>
                        <span class="cugu-mt-sub">An NGO, community group, company, or enterprise</span>
                    </label>
                </div>
                <em class="cugu-err" id="err-org_type"></em>
            </div>

            <div class="cugu-step-nav cugu-step-nav-2">
                <button type="button" class="cugu-btn cugu-btn-dark" id="cugu-back-2">&larr; Back</button>
                <button type="button" class="cugu-btn cugu-btn-primary" id="cugu-next-2">Continue &rarr;</button>
            </div>

        </div><!-- /panel-2 -->

        <!-- ══════════════════════════════
             STEP 3 — Member details
        ══════════════════════════════ -->
        <div class="cugu-step-panel" id="cugu-panel-3" style="display:none">

            <!-- Org sub-type (org only) -->
            <div class="cugu-fg cugu-cond" id="f-org-subtype" style="display:none">
                <label for="cugu_org_subtype" class="cugu-lbl req">Type of Organisation</label>
                <select name="org_subtype" id="cugu_org_subtype" class="cugu-input">
                    <option value="">— Please select —</option>
                    <option value="Informal Volunteer Community">Informal Volunteer Community</option>
                    <option value="Registered NGO">Registered NGO</option>
                    <option value="Social Enterprise">Social Enterprise</option>
                    <option value="CSR Arm">CSR Arm</option>
                    <option value="Other">Other</option>
                </select>
                <em class="cugu-err" id="err-org_subtype"></em>
            </div>

            <div class="cugu-fg cugu-cond" id="f-org_type_other" style="display:none">
                <label for="cugu_org_type_other" class="cugu-lbl req">Please specify if Other</label>
                <input type="text" name="org_type_other" id="cugu_org_type_other" class="cugu-input" maxlength="120">
                <em class="cugu-err" id="err-org_type_other"></em>
            </div>

            <!-- Org name (org only) -->
            <div class="cugu-fg cugu-cond" id="f-org-name" style="display:none">
                <label for="cugu_org_name" class="cugu-lbl req">Organisation Name</label>
                <input type="text" name="org_name" id="cugu_org_name" class="cugu-input">
                <em class="cugu-err" id="err-org_name"></em>
            </div>

            <!-- Location -->
            <div class="cugu-fg">
                <label for="cugu_location" class="cugu-lbl req">Location (City / Town / Village)</label>
                <input type="text" name="location" id="cugu_location" class="cugu-input"
                       placeholder="e.g. Bengaluru, Karnataka">
                <em class="cugu-err" id="err-location"></em>
            </div>

            <!-- About -->
            <div class="cugu-fg">
                <label for="cugu_about" class="cugu-lbl" id="cugu-about-lbl">About You</label>
                <textarea name="about" id="cugu_about" class="cugu-input cugu-ta" rows="5"
                          placeholder="Tell us about your work, mission, and what you have achieved…"></textarea>
                <div class="cugu-wc"><span id="cugu-wc-n">0</span> / 500 words</div>
            </div>

            <!-- Mobile -->
            <div class="cugu-fg">
                <label for="cugu_mobile" class="cugu-lbl req">Mobile Number</label>
                <input type="tel" name="mobile" id="cugu_mobile" class="cugu-input"
                       placeholder="+91 98765 43210">
                <p class="cugu-hint">For account use only. Not shown publicly.</p>
                <em class="cugu-err" id="err-mobile"></em>
            </div>

            <!-- Areas of Focus -->
            <div class="cugu-fg">
                <label class="cugu-lbl req">Areas of Focus</label>
                <p class="cugu-hint" style="margin-bottom:12px">Select all that apply.</p>
                <em class="cugu-err" id="err-areas_of_focus"></em>
                <?php foreach ( cugu_areas_of_focus_list() as $group => $items ) : ?>
                <div class="cugu-aof-group">
                    <div class="cugu-aof-group-label"><?php echo esc_html( $group ); ?></div>
                    <?php foreach ( $items as $item ) : ?>
                    <label class="cugu-chk">
                        <input type="checkbox" name="areas_of_focus[]" value="<?php echo esc_attr( $item ); ?>">
                        <span><?php echo esc_html( $item ); ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Public Contact (org only) -->
            <div class="cugu-cond" id="f-contact-info" style="display:none">
                <div class="cugu-divider">Public Contact Information</div>
                <p class="cugu-hint" style="margin-bottom:16px">Shown publicly on your organisation page.</p>
                <div class="cugu-fg">
                    <label for="cugu_contact_name" class="cugu-lbl req">Contact Person's Name</label>
                    <input type="text" name="contact_name" id="cugu_contact_name" class="cugu-input">
                    <em class="cugu-err" id="err-contact_name"></em>
                </div>
                <div class="cugu-fg">
                    <label for="cugu_contact_email" class="cugu-lbl req">Public Contact Email</label>
                    <input type="email" name="contact_email" id="cugu_contact_email" class="cugu-input">
                    <p class="cugu-hint">Can be same as or different from your account email.</p>
                    <em class="cugu-err" id="err-contact_email"></em>
                </div>
                <div class="cugu-fg">
                    <label for="cugu_contact_phone" class="cugu-lbl">Public Contact Phone <small>(optional)</small></label>
                    <input type="tel" name="contact_phone" id="cugu_contact_phone" class="cugu-input">
                </div>
            </div>

            <!-- Logo (org only) -->
            <div class="cugu-cond" id="f-org-logo" style="display:none">
                <div class="cugu-divider">Organisation Logo <small style="font-weight:400;text-transform:none">(optional)</small></div>
                <div class="cugu-fg">
                    <input type="file" name="org_logo" id="cugu_org_logo" accept="image/*" class="cugu-file-inp">
                    <div class="cugu-logo-preview" id="cugu-logo-preview" style="display:none">
                        <img id="cugu-logo-preview-img" src="" alt="Logo preview">
                    </div>
                    <p class="cugu-hint">PNG, JPG or SVG. Square, at least 200×200px recommended.</p>
                </div>
            </div>

            <!-- Optional extras (org only) -->
            <div class="cugu-cond" id="f-org-extras" style="display:none">
                <div class="cugu-divider">For your organisation:</div>
                <p class="cugu-hint" style="margin-bottom:16px">All fields below are optional. You can add or update them later from your settings.</p>
                <div class="cugu-fg">
                    <label for="cugu_website_link" class="cugu-lbl">Organisation website</label>
                    <input type="url" name="website_link" id="cugu_website_link" class="cugu-input" placeholder="https://yourorg.com">
                </div>
                <div class="cugu-fg">
                    <label for="cugu_membership_link" class="cugu-lbl">Membership / Join link</label>
                    <input type="url" name="membership_link" id="cugu_membership_link" class="cugu-input" placeholder="https://yourorg.com/join">
                    <p class="cugu-hint">Where visitors can join your organisation — shown in the Membership tab</p>
                </div>
                <div class="cugu-fg">
                    <label for="cugu_facebook_link" class="cugu-lbl">Facebook page link</label>
                    <input type="url" name="facebook_link" id="cugu_facebook_link" class="cugu-input" placeholder="https://facebook.com/yourpage">
                </div>
                <div class="cugu-fg">
                    <label for="cugu_instagram_link" class="cugu-lbl">Instagram page link</label>
                    <input type="url" name="instagram_link" id="cugu_instagram_link" class="cugu-input" placeholder="https://instagram.com/yourhandle">
                </div>
                <div class="cugu-fg">
                    <label for="cugu_whatsapp_link" class="cugu-lbl">WhatsApp group link</label>
                    <input type="url" name="whatsapp_link" id="cugu_whatsapp_link" class="cugu-input" placeholder="https://chat.whatsapp.com/...">
                </div>
                <div class="cugu-fg">
                    <label for="cugu_linkedin_link" class="cugu-lbl">LinkedIn page link</label>
                    <input type="url" name="linkedin_link" id="cugu_linkedin_link" class="cugu-input" placeholder="https://linkedin.com/company/yourorg">
                </div>
                <div class="cugu-fg">
                    <label for="cugu_donation_link" class="cugu-lbl">Donation page link</label>
                    <input type="url" name="donation_link" id="cugu_donation_link" class="cugu-input" placeholder="https://razorpay.com/... or UPI link">
                    <p class="cugu-hint">Shown in the Donate tab of your page</p>
                </div>
                <div class="cugu-fg">
                    <label for="cugu_other_links" class="cugu-lbl">Any other links</label>
                    <textarea name="other_links" id="cugu_other_links" class="cugu-input cugu-ta" rows="3"
                              placeholder="YouTube channel, Twitter/X, website, etc. — one per line"></textarea>
                </div>
            </div><!-- /f-org-extras -->

            <!-- Step 3 navigation -->
            <div class="cugu-step-nav cugu-step-nav-3">
                <button type="button" class="cugu-btn cugu-btn-dark" id="cugu-back-3">&larr; Back</button>
                <button type="submit" class="cugu-btn cugu-btn-primary cugu-btn-submit" id="cugu-submit-btn">
                    <span class="btn-txt">Complete Registration</span>
                    <span class="btn-ld" style="display:none">Registering&hellip;</span>
                </button>
            </div>

        </div><!-- /cugu-panel-3 -->

    </form>

    <div id="cugu-success" style="display:none"></div>

</div><!-- /cugu-form-wrap -->


