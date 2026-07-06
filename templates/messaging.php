<?php if ( ! defined( 'ABSPATH' ) ) exit;
$archive_months = (int) get_option( 'cugu_archive_after_months', 3 );
$delete_months  = (int) get_option( 'cugu_delete_after_months',  12 );
?>
<div class="cugu-msg-policy-bar" id="cugu-msg-policy-bar">
    <span>💬 Threads inactive for <strong><?php echo $archive_months; ?> months</strong> are archived and permanently deleted after <strong><?php echo $delete_months; ?> months</strong>.</span>
    <button class="cugu-msg-policy-dismiss" id="cugu-msg-policy-dismiss" title="Dismiss">✕</button>
</div>

<div class="cugu-msg-wrap" id="cugu-msg-wrap"
     data-nonce="<?php echo esc_attr( wp_create_nonce( 'cugu_nonce' ) ); ?>"
     data-ajaxurl="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
     data-poll="<?php echo CUGU_Messaging::POLL_INTERVAL_MS; ?>"
     data-new-with="<?php echo esc_attr( $new_with ); ?>"
     data-open-conv="<?php echo esc_attr( $open_conv ); ?>"
     data-messages-url="<?php echo esc_url( $messages_url ); ?>">

    <!-- ░ Top bar ░ -->
    <div class="cugu-msg-topbar">
        <div class="cugu-msg-topbar-col">
            <label class="cugu-msg-topbar-label">Previous Threads</label>
            <select id="cugu-msg-conv-select" class="cugu-msg-conv-select">
                <option value="">— Select a thread —</option>
            </select>
        </div>
        <div class="cugu-msg-topbar-col">
            <label class="cugu-msg-topbar-label">Message a member organisation</label>
            <div class="cugu-msg-new-search-wrap">
                <input type="text" id="cugu-msg-org-search" class="cugu-msg-new-member-input"
                       placeholder="Type to search organisations…" autocomplete="off" autocorrect="off">
                <div class="cugu-msg-new-member-results" id="cugu-msg-org-dropdown" style="display:none">
                    <?php if ( empty( $org_list ) ) : ?>
                    <div class="cugu-msg-no-results">No member organisations found.</div>
                    <?php else : foreach ( $org_list as $org ) : ?>
                    <div class="cugu-msg-search-result cugu-msg-org-option"
                         data-id="<?php echo esc_attr( $org['id'] ); ?>"
                         data-name="<?php echo esc_attr( strtolower( $org['name'] ) ); ?>">
                        <?php echo esc_html( $org['name'] ); ?>
                        <?php if ( $org['location'] ) : ?>
                        <small><?php echo esc_html( $org['location'] ); ?></small>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; endif; ?>
                    <div class="cugu-msg-no-results" id="cugu-msg-org-no-match" style="display:none">No organisations match.</div>
                </div>
                <p class="cugu-msg-search-hint">Once the thread is open, use ➕ to add more organisations for a group conversation.</p>
            </div>
        </div>
    </div>

    <!-- ░ Empty state ░ -->
    <div id="cugu-msg-thread-empty" class="cugu-msg-thread-empty">
        <div class="cugu-msg-thread-empty-icon">💬</div>
        <p>Select a thread above or choose a member organisation to start a conversation.</p>
    </div>

    <!-- ░ Active thread ░ -->
    <div id="cugu-msg-thread-active" style="display:none">

        <div class="cugu-msg-thread-hdr">
            <div class="cugu-msg-thread-title-wrap">
                <span class="cugu-msg-thread-title" id="cugu-msg-thread-title"></span>
                <button class="cugu-msg-rename-btn" id="cugu-msg-rename-btn" title="Rename">✏️</button>
            </div>
            <div class="cugu-msg-thread-actions">
                <button class="cugu-msg-participants-btn" id="cugu-msg-participants-btn" title="Participants">👥</button>
                <button class="cugu-msg-add-btn" id="cugu-msg-add-btn" title="Add member">➕</button>
                <button class="cugu-msg-leave-btn" id="cugu-msg-leave-btn" title="Leave">🚪</button>
            </div>
        </div>

        <div class="cugu-msg-participants-panel" id="cugu-msg-participants-panel" style="display:none">
            <div class="cugu-msg-participants-hdr">Participants</div>
            <div class="cugu-msg-participants-list" id="cugu-msg-participants-list"></div>
        </div>
        <div class="cugu-msg-add-panel" id="cugu-msg-add-panel" style="display:none">
            <div class="cugu-msg-add-hdr">Add a member</div>
            <input type="search" id="cugu-msg-add-search" class="cugu-msg-add-search"
                   placeholder="Search by name or organisation…" autocomplete="off">
            <div class="cugu-msg-add-results" id="cugu-msg-add-results"></div>
        </div>
        <div class="cugu-msg-rename-panel" id="cugu-msg-rename-panel" style="display:none">
            <input type="text" id="cugu-msg-rename-input" class="cugu-msg-rename-input"
                   placeholder="Conversation name…" maxlength="120">
            <button class="cugu-btn cugu-btn-primary" id="cugu-msg-rename-save">Save</button>
            <button class="cugu-btn cugu-btn-dark" id="cugu-msg-rename-cancel">Cancel</button>
        </div>

        <div class="cugu-msg-messages" id="cugu-msg-messages"></div>

        <div class="cugu-msg-compose">
            <div class="cugu-msg-img-previews" id="cugu-msg-img-previews"></div>
            <div class="cugu-msg-compose-row">
                <textarea id="cugu-msg-body" class="cugu-msg-body"
                          placeholder="Write a message… (Ctrl+Enter to send)" rows="1"></textarea>
                <label class="cugu-msg-img-btn" title="Attach images (max 5, 2 MB each)">
                    🖼️<input type="file" id="cugu-msg-images" accept="image/*" multiple style="display:none">
                </label>
                <label class="cugu-msg-img-btn" title="Attach documents (max 3, 5 MB each)">
                    📎<input type="file" id="cugu-msg-documents"
                             accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx" multiple style="display:none">
                </label>
                <button class="cugu-msg-send-btn" id="cugu-msg-send-btn">Send</button>
            </div>
            <div class="cugu-msg-img-note" id="cugu-msg-img-note"></div>
        </div>
    </div>

</div>
