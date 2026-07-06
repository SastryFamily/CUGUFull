<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php /* Variables available: $user (WP_User) */ ?>

<div class="cugu-form-wrap" id="cugu-complete-wrap">

    <div class="cugu-form-header">
        <div class="cugu-form-logo">🌿</div>
        <h2>Complete Your Profile</h2>
        <p>You're almost in. Just a few details and you'll be part of The CleanUp GreenUp Alliance India.</p>
    </div>

    <div class="cugu-alert cugu-alert-success" style="margin-bottom:20px">
        Logged in as <strong><?php echo esc_html( $user->display_name ); ?></strong>
        (<?php echo esc_html( $user->user_email ); ?>)
    </div>

    <div id="cugu-complete-msg"></div>

    <form id="cugu-complete-form" novalidate enctype="multipart/form-data">
        <?php wp_nonce_field( 'cugu_nonce', '_cugu_nonce' ); ?>
        <input type="hidden" name="org_type" id="cugu_cp_org_type" value="">

        <!-- Member type -->
        <div class="cugu-fg">
            <label class="cugu-lbl req">Type of Member</label>
            <div class="cugu-member-type-row">
                <label class="cugu-member-type-card" id="cp-card-individual">
                    <input type="radio" name="member_type" value="Individual" id="cugu_cp_mt_individual">
                    <span class="cugu-mt-icon">👤</span>
                    <span class="cugu-mt-title">Individual</span>
                    <span class="cugu-mt-sub">A person volunteering independently</span>
                </label>
                <label class="cugu-member-type-card" id="cp-card-organisation">
                    <input type="radio" name="member_type" value="Organisation" id="cugu_cp_mt_organisation">
                    <span class="cugu-mt-icon">🏢</span>
                    <span class="cugu-mt-title">Organisation</span>
                    <span class="cugu-mt-sub">An NGO, community group, company, or enterprise</span>
                </label>
            </div>
            <em class="cugu-err" id="cp-err-org_type"></em>
        </div>

        <!-- Org sub-type -->
        <div class="cugu-fg cugu-cond" id="cp-f-org-subtype" style="display:none">
            <label for="cugu_cp_org_subtype" class="cugu-lbl req">Type of Organisation</label>
            <select name="org_subtype" id="cugu_cp_org_subtype" class="cugu-input">
                <option value="">— Please select —</option>
                <option value="Informal Volunteer Community">Informal Volunteer Community</option>
                <option value="Registered NGO">Registered NGO</option>
                <option value="Social Enterprise">Social Enterprise</option>
                <option value="CSR Arm">CSR Arm</option>
                <option value="Other">Other</option>
            </select>
            <em class="cugu-err" id="cp-err-org_subtype"></em>
        </div>

        <div class="cugu-fg cugu-cond" id="cp-f-org_type_other" style="display:none">
            <label for="cugu_cp_org_type_other" class="cugu-lbl req">Please specify if Other</label>
            <input type="text" name="org_type_other" id="cugu_cp_org_type_other" class="cugu-input" maxlength="120">
        </div>

        <!-- Org name -->
        <div class="cugu-fg cugu-cond" id="cp-f-org-name" style="display:none">
            <label for="cugu_cp_org_name" class="cugu-lbl req">Organisation Name</label>
            <input type="text" name="org_name" id="cugu_cp_org_name" class="cugu-input">
            <em class="cugu-err" id="cp-err-org_name"></em>
        </div>

        <!-- Common fields -->
        <div class="cugu-cond" id="cp-f-common" style="display:none">

            <div class="cugu-fg">
                <label for="cugu_cp_location" class="cugu-lbl req">Location (City / Town / Village)</label>
                <input type="text" name="location" id="cugu_cp_location" class="cugu-input"
                       placeholder="e.g. Bengaluru, Karnataka">
                <em class="cugu-err" id="cp-err-location"></em>
            </div>

            <div class="cugu-fg">
                <label for="cugu_cp_about" class="cugu-lbl">About You / Your Organisation</label>
                <textarea name="about" id="cugu_cp_about" class="cugu-input cugu-ta" rows="5"
                          placeholder="Tell us about your work and mission…"></textarea>
                <div class="cugu-wc"><span id="cugu-cp-wc-n">0</span> / 500 words</div>
            </div>

            <div class="cugu-fg">
                <label for="cugu_cp_mobile" class="cugu-lbl req">Mobile Number</label>
                <input type="tel" name="mobile" id="cugu_cp_mobile" class="cugu-input"
                       placeholder="+91 98765 43210">
                <p class="cugu-hint">For account use only. Not shown publicly.</p>
                <em class="cugu-err" id="cp-err-mobile"></em>
            </div>

            <!-- Areas of Focus -->
            <div class="cugu-fg">
                <label class="cugu-lbl req">Areas of Focus</label>
                <p class="cugu-hint" style="margin-bottom:12px">Select all that apply.</p>
                <em class="cugu-err" id="cp-err-areas_of_focus"></em>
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

            <!-- Public contact (org only) -->
            <div class="cugu-cond" id="cp-f-contact" style="display:none">
                <div class="cugu-divider">Public Contact Information</div>
                <p class="cugu-hint" style="margin-bottom:16px">Shown on your organisation page.</p>

                <div class="cugu-fg">
                    <label for="cugu_cp_contact_name" class="cugu-lbl req">Contact Person's Name</label>
                    <input type="text" name="contact_name" id="cugu_cp_contact_name" class="cugu-input">
                    <em class="cugu-err" id="cp-err-contact_name"></em>
                </div>
                <div class="cugu-fg">
                    <label for="cugu_cp_contact_email" class="cugu-lbl req">Public Contact Email</label>
                    <input type="email" name="contact_email" id="cugu_cp_contact_email" class="cugu-input">
                    <em class="cugu-err" id="cp-err-contact_email"></em>
                </div>
                <div class="cugu-fg">
                    <label for="cugu_cp_contact_phone" class="cugu-lbl">Public Contact Phone <small>(optional)</small></label>
                    <input type="tel" name="contact_phone" id="cugu_cp_contact_phone" class="cugu-input">
                </div>
            </div>

            <!-- Logo (org only) -->
            <div class="cugu-cond" id="cp-f-logo" style="display:none">
                <div class="cugu-divider">Organisation Logo <small style="font-weight:400;text-transform:none">(optional)</small></div>
                <div class="cugu-fg">
                    <input type="file" name="org_logo" id="cugu_cp_org_logo" accept="image/*" class="cugu-file-inp">
                    <div class="cugu-logo-preview" id="cugu-cp-logo-preview" style="display:none">
                        <img id="cugu-cp-logo-preview-img" src="" alt="Logo preview">
                    </div>
                    <p class="cugu-hint">PNG, JPG or SVG. Square, at least 200×200px recommended.</p>
                </div>
            </div>

            <!-- Org extras -->
            <div class="cugu-cond" id="cp-f-org-extras" style="display:none">
                <div class="cugu-divider">Optional Features for Your Organisation Page</div>
                <div class="cugu-fg">
                    <label class="cugu-chk">
                        <input type="checkbox" name="show_membership" value="1">
                        <span>Show a membership link?</span>
                    </label>
                </div>
                <div class="cugu-fg">
                    <label class="cugu-chk">
                        <input type="checkbox" name="show_donation" value="1">
                        <span>Show a donation link?</span>
                    </label>
                </div>
                <div class="cugu-fg">
                    <label class="cugu-chk">
                        <input type="checkbox" name="upload_guides" value="1">
                        <span>Enable a Useful Docs tab?</span>
                    </label>
                </div>
            </div>

            <div class="cugu-fg" style="margin-top:28px">
                <button type="submit" class="cugu-btn-submit" id="cugu-complete-btn">
                    <span class="btn-txt">Complete My Profile &rarr;</span>
                    <span class="btn-ld" style="display:none">Saving&hellip;</span>
                </button>
            </div>

        </div><!-- /cp-f-common -->

    </form>

    <div id="cugu-complete-success" style="display:none"></div>

</div>
