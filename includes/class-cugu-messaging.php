<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CUGU_Messaging {

    const MAX_IMAGES_PER_USER_PER_THREAD = 5;
    const MAX_DOCS_PER_USER_PER_THREAD   = 3;
    const MAX_IMAGE_SIZE_BYTES           = 2097152;  /* 2 MB */
    const MAX_DOC_SIZE_BYTES             = 5242880;  /* 5 MB */
    const ALLOWED_DOC_TYPES             = [ 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx' ];
    const POLL_INTERVAL_MS               = 30000; /* 30 s, passed to JS */

    public function __construct() {
        add_shortcode( 'cugu_messages', [ $this, 'render' ] );

        $ajax_actions = [
            'cugu_get_conversations',
            'cugu_get_messages',
            'cugu_new_conversation',
            'cugu_send_message',
            'cugu_add_member',
            'cugu_leave_conversation',
            'cugu_mark_read',
            'cugu_search_members_msg',
            'cugu_rename_conversation',
            'cugu_get_unread_count',
            'cugu_restore_conversation',
        ];
        foreach ( $ajax_actions as $a ) {
            add_action( 'wp_ajax_' . $a, [ $this, 'handle_' . substr( $a, 4 ) ] );
        }
    }

    /* ══════════════════════════════════════════════════════════
       SHORTCODE
    ══════════════════════════════════════════════════════════ */
    public function render() {
        if ( ! is_user_logged_in() ) {
            $login = get_option( 'cugu_login_page_id' )
                   ? get_permalink( get_option( 'cugu_login_page_id' ) )
                   : wp_login_url( get_permalink() );
            return '<div class="cugu-msg-wrap"><p class="cugu-empty">Please '
                . '<a href="' . esc_url( $login ) . '">log in</a> to access messages.</p></div>';
        }

        $user_id      = get_current_user_id();
        $new_with     = absint( $_GET['new_with']     ?? 0 );
        $open_conv    = absint( $_GET['conversation']  ?? 0 );
        $messages_url = get_permalink();

        /* Build alphabetical org list for the combobox — all active orgs except the current user */
        $org_user_ids = get_users( [
            'fields'     => 'ids',
            'exclude'    => [ $user_id ],
            'meta_query' => [
                'relation' => 'AND',
                [ 'key' => 'cugu_org_type', 'compare' => 'EXISTS' ],
                [ 'key' => 'cugu_org_type', 'value'   => 'Individual', 'compare' => '!=' ],
                [ 'key' => 'cugu_org_type', 'value'   => '',           'compare' => '!=' ],
                [ 'key' => 'cugu_status',   'value'   => 'active',     'compare' => '='  ],
            ],
        ] );
        $org_list = [];
        foreach ( $org_user_ids as $oid ) {
            $oname = get_user_meta( $oid, 'cugu_org_name', true );
            $oloc  = get_user_meta( $oid, 'cugu_location', true );
            if ( $oname ) {
                $org_list[] = [ 'id' => (int) $oid, 'name' => $oname, 'location' => $oloc ];
            }
        }
        usort( $org_list, fn( $a, $b ) => strcasecmp( $a['name'], $b['name'] ) );

        ob_start();
        include CUGU_PLUGIN_DIR . 'templates/messaging.php';
        return ob_get_clean();
    }

    /* ══════════════════════════════════════════════════════════
       AJAX — get conversation list
    ══════════════════════════════════════════════════════════ */
    public function handle_get_conversations() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );
        $user_id = get_current_user_id();
        if ( ! $user_id ) wp_send_json_error( [ 'message' => 'Not logged in.' ] );

        wp_send_json_success( $this->get_conversations( $user_id ) );
    }

    /* ══════════════════════════════════════════════════════════
       AJAX — get messages in a conversation
    ══════════════════════════════════════════════════════════ */
    public function handle_get_messages() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );
        $user_id  = get_current_user_id();
        $conv_id  = absint( $_POST['conversation_id'] ?? 0 );
        $since_id = absint( $_POST['since_id']        ?? 0 ); /* for polling */

        if ( ! $user_id || ! $conv_id ) wp_send_json_error( [ 'message' => 'Invalid request.' ] );
        if ( ! $this->is_member( $conv_id, $user_id ) ) wp_send_json_error( [ 'message' => 'Access denied.' ] );

        wp_send_json_success( [
            'messages'     => $this->get_messages( $conv_id, $since_id ),
            'participants' => $this->get_participants( $conv_id ),
            'title'        => $this->get_conv_title( $conv_id, $user_id ),
        ] );
    }

    /* ══════════════════════════════════════════════════════════
       AJAX — create new conversation
    ══════════════════════════════════════════════════════════ */
    public function handle_new_conversation() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );
        $user_id    = get_current_user_id();
        $recipients = array_filter( array_map( 'absint',
            (array) ( $_POST['recipients'] ?? [] )
        ) );

        if ( ! $user_id ) wp_send_json_error( [ 'message' => 'Not logged in.' ] );
        if ( empty( $recipients ) ) wp_send_json_error( [ 'message' => 'Please select at least one recipient.' ] );

        $members = array_unique( array_merge( [ $user_id ], $recipients ) );

        /* If it's a 1-to-1 and a thread already exists between these two,
           reopen it (reactivating if archived) */
        if ( count( $members ) === 2 ) {
            $existing = $this->find_1to1_conversation( $user_id, $recipients[0] );
            if ( $existing ) {
                /* Reactivate if archived */
                global $wpdb;
                $wpdb->query( $wpdb->prepare(
                    "UPDATE {$wpdb->prefix}cugu_conversations
                     SET status = 'active', archived_at = NULL, updated_at = %s
                     WHERE id = %d AND status = 'archived'",
                    current_time( 'mysql' ), $existing
                ) );
                wp_send_json_success( [ 'conversation_id' => $existing ] );
                return;
            }
        }

        global $wpdb;
        $title = $this->auto_title( $members );

        $wpdb->insert( $wpdb->prefix . 'cugu_conversations', [
            'title'      => $title,
            'created_by' => $user_id,
            'created_at' => current_time( 'mysql' ),
            'updated_at' => current_time( 'mysql' ),
        ], [ '%s', '%d', '%s', '%s' ] );

        $conv_id = (int) $wpdb->insert_id;

        foreach ( $members as $mid ) {
            $wpdb->insert( $wpdb->prefix . 'cugu_conversation_members', [
                'conversation_id' => $conv_id,
                'user_id'         => $mid,
                'joined_at'       => current_time( 'mysql' ),
            ], [ '%d', '%d', '%s' ] );
        }

        wp_send_json_success( [ 'conversation_id' => $conv_id ] );
    }

    /* ══════════════════════════════════════════════════════════
       AJAX — send a message
    ══════════════════════════════════════════════════════════ */
    public function handle_send_message() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );
        $user_id = get_current_user_id();
        $conv_id = absint( $_POST['conversation_id'] ?? 0 );
        $body    = sanitize_textarea_field( $_POST['body'] ?? '' );

        if ( ! $user_id || ! $conv_id ) wp_send_json_error( [ 'message' => 'Invalid request.' ] );
        if ( ! $this->is_member( $conv_id, $user_id ) ) wp_send_json_error( [ 'message' => 'Access denied.' ] );

        $has_images = ! empty( $_FILES['images']['name'][0] );
        $has_docs   = ! empty( $_FILES['documents']['name'][0] );

        if ( $body === '' && ! $has_images && ! $has_docs ) {
            wp_send_json_error( [ 'message' => 'Message cannot be empty.' ] );
        }

        global $wpdb;

        /* Capture conversation state BEFORE any changes so notify_members can
           determine whether this is the first message or a dormant-thread resume */
        $pre_state    = $wpdb->get_row( $wpdb->prepare(
            "SELECT c.updated_at,
                    ( SELECT COUNT(*) FROM {$wpdb->prefix}cugu_messages
                      WHERE conversation_id = %d AND is_deleted = 0 ) AS msg_count
             FROM {$wpdb->prefix}cugu_conversations c WHERE c.id = %d",
            $conv_id, $conv_id
        ) );
        $is_first_msg = ! $pre_state || (int) $pre_state->msg_count === 0;
        $was_dormant  = ! $is_first_msg && $pre_state
            && strtotime( $pre_state->updated_at ) < ( time() - DAY_IN_SECONDS );

        $wpdb->insert( $wpdb->prefix . 'cugu_messages', [
            'conversation_id' => $conv_id,
            'sender_id'       => $user_id,
            'body'            => $body,
            'created_at'      => current_time( 'mysql' ),
            'is_deleted'      => 0,
        ], [ '%d', '%d', '%s', '%s', '%d' ] );

        $msg_id = (int) $wpdb->insert_id;

        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $upload_errors = [];

        /* ── Images ─────────────────────────────────── */
        if ( $has_images ) {
            $already = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}cugu_message_attachments a
                 INNER JOIN {$wpdb->prefix}cugu_messages m ON m.id = a.message_id
                 WHERE m.conversation_id = %d AND m.sender_id = %d AND a.file_type = 'image'",
                $conv_id, $user_id
            ) );
            $slots    = max( 0, self::MAX_IMAGES_PER_USER_PER_THREAD - $already );
            $files    = $this->reindex_files( $_FILES['images'] );
            $uploaded = 0;
            foreach ( $files as $file ) {
                if ( $uploaded >= $slots ) {
                    $upload_errors[] = 'Image limit reached — max ' . self::MAX_IMAGES_PER_USER_PER_THREAD . ' images per thread.';
                    break;
                }
                if ( $file['size'][0] > self::MAX_IMAGE_SIZE_BYTES ) {
                    $upload_errors[] = esc_html( $file['name'][0] ) . ' exceeds the 2 MB image size limit.';
                    continue;
                }
                $_FILES['cugu_msg_img'] = $file;
                $att_id = media_handle_upload( 'cugu_msg_img', 0 );
                if ( ! is_wp_error( $att_id ) ) {
                    $wpdb->insert( $wpdb->prefix . 'cugu_message_attachments', [
                        'message_id'    => $msg_id,
                        'attachment_id' => $att_id,
                        'file_type'     => 'image',
                        'filename'      => sanitize_file_name( $file['name'][0] ),
                    ], [ '%d', '%d', '%s', '%s' ] );
                    $uploaded++;
                }
            }
        }

        /* ── Documents ──────────────────────────────── */
        if ( $has_docs ) {
            $already = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}cugu_message_attachments a
                 INNER JOIN {$wpdb->prefix}cugu_messages m ON m.id = a.message_id
                 WHERE m.conversation_id = %d AND m.sender_id = %d AND a.file_type = 'document'",
                $conv_id, $user_id
            ) );
            $slots    = max( 0, self::MAX_DOCS_PER_USER_PER_THREAD - $already );
            $files    = $this->reindex_files( $_FILES['documents'] );
            $uploaded = 0;
            foreach ( $files as $file ) {
                if ( $uploaded >= $slots ) {
                    $upload_errors[] = 'Document limit reached — max ' . self::MAX_DOCS_PER_USER_PER_THREAD . ' documents per thread.';
                    break;
                }
                if ( $file['size'][0] > self::MAX_DOC_SIZE_BYTES ) {
                    $upload_errors[] = esc_html( $file['name'][0] ) . ' exceeds the 5 MB document size limit.';
                    continue;
                }
                $ext = strtolower( pathinfo( $file['name'][0], PATHINFO_EXTENSION ) );
                if ( ! in_array( $ext, self::ALLOWED_DOC_TYPES, true ) ) {
                    $upload_errors[] = esc_html( $file['name'][0] ) . ' is not an allowed document type (PDF, Word, Excel, PowerPoint).';
                    continue;
                }
                $_FILES['cugu_msg_doc'] = $file;
                $att_id = media_handle_upload( 'cugu_msg_doc', 0 );
                if ( ! is_wp_error( $att_id ) ) {
                    $wpdb->insert( $wpdb->prefix . 'cugu_message_attachments', [
                        'message_id'    => $msg_id,
                        'attachment_id' => $att_id,
                        'file_type'     => 'document',
                        'filename'      => sanitize_file_name( $file['name'][0] ),
                    ], [ '%d', '%d', '%s', '%s' ] );
                    $uploaded++;
                }
            }
        }

        $wpdb->update(
            $wpdb->prefix . 'cugu_conversations',
            [ 'updated_at' => current_time( 'mysql' ) ],
            [ 'id' => $conv_id ],
            [ '%s' ], [ '%d' ]
        );

        $this->mark_read( $conv_id, $user_id );
        $this->notify_members( $conv_id, $user_id, $msg_id, $is_first_msg, $was_dormant );

        wp_send_json_success( [
            'message'       => $this->format_message(
                $wpdb->get_row( $wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}cugu_messages WHERE id = %d", $msg_id
                ) ),
                $user_id
            ),
            'upload_errors' => $upload_errors,
        ] );
    }

    /* ══════════════════════════════════════════════════════════
       AJAX — add member to conversation
    ══════════════════════════════════════════════════════════ */
    public function handle_add_member() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );
        $user_id    = get_current_user_id();
        $conv_id    = absint( $_POST['conversation_id'] ?? 0 );
        $new_member = absint( $_POST['user_id']         ?? 0 );

        if ( ! $this->is_member( $conv_id, $user_id ) ) wp_send_json_error( [ 'message' => 'Access denied.' ] );
        if ( ! $new_member ) wp_send_json_error( [ 'message' => 'Invalid user.' ] );

        global $wpdb;

        /* Re-join if previously left */
        $existing = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}cugu_conversation_members
             WHERE conversation_id = %d AND user_id = %d",
            $conv_id, $new_member
        ) );

        if ( $existing ) {
            $wpdb->update(
                $wpdb->prefix . 'cugu_conversation_members',
                [ 'left_at' => null ],
                [ 'conversation_id' => $conv_id, 'user_id' => $new_member ],
                [ '%s' ], [ '%d', '%d' ]
            );
        } else {
            $wpdb->insert( $wpdb->prefix . 'cugu_conversation_members', [
                'conversation_id' => $conv_id,
                'user_id'         => $new_member,
                'joined_at'       => current_time( 'mysql' ),
            ], [ '%d', '%d', '%s' ] );
        }

        /* Update auto-title */
        $members = $this->get_active_member_ids( $conv_id );
        $wpdb->update(
            $wpdb->prefix . 'cugu_conversations',
            [ 'title' => $this->auto_title( $members ), 'updated_at' => current_time( 'mysql' ) ],
            [ 'id' => $conv_id ],
            [ '%s', '%s' ], [ '%d' ]
        );

        wp_send_json_success( [ 'participants' => $this->get_participants( $conv_id ) ] );
    }

    /* ══════════════════════════════════════════════════════════
       AJAX — leave conversation
    ══════════════════════════════════════════════════════════ */
    public function handle_leave_conversation() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );
        $user_id = get_current_user_id();
        $conv_id = absint( $_POST['conversation_id'] ?? 0 );

        if ( ! $this->is_member( $conv_id, $user_id ) ) wp_send_json_error( [ 'message' => 'Access denied.' ] );

        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'cugu_conversation_members',
            [ 'left_at' => current_time( 'mysql' ) ],
            [ 'conversation_id' => $conv_id, 'user_id' => $user_id ],
            [ '%s' ], [ '%d', '%d' ]
        );

        wp_send_json_success( [] );
    }

    /* ══════════════════════════════════════════════════════════
       AJAX — mark conversation as read
    ══════════════════════════════════════════════════════════ */
    public function handle_mark_read() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );
        $user_id = get_current_user_id();
        $conv_id = absint( $_POST['conversation_id'] ?? 0 );
        if ( $user_id && $conv_id ) $this->mark_read( $conv_id, $user_id );
        wp_send_json_success( [] );
    }

    /* ══════════════════════════════════════════════════════════
       AJAX — rename conversation
    ══════════════════════════════════════════════════════════ */
    public function handle_rename_conversation() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );
        $user_id = get_current_user_id();
        $conv_id = absint( $_POST['conversation_id'] ?? 0 );
        $title   = sanitize_text_field( $_POST['title'] ?? '' );

        if ( ! $this->is_member( $conv_id, $user_id ) ) wp_send_json_error( [ 'message' => 'Access denied.' ] );
        if ( ! $title ) wp_send_json_error( [ 'message' => 'Title cannot be empty.' ] );

        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'cugu_conversations',
            [ 'title' => $title ],
            [ 'id' => $conv_id ],
            [ '%s' ], [ '%d' ]
        );

        wp_send_json_success( [ 'title' => $title ] );
    }

    /* ══════════════════════════════════════════════════════════
       AJAX — search CUI members (for add-to-thread)
    ══════════════════════════════════════════════════════════ */
    public function handle_search_members_msg() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );
        $user_id = get_current_user_id();
        $q       = sanitize_text_field( $_POST['q'] ?? '' );
        $conv_id = absint( $_POST['conversation_id'] ?? 0 );

        if ( ! $user_id || strlen( $q ) < 2 ) wp_send_json_success( [] );

        /* Exclude users already in the conversation */
        $already = $conv_id ? $this->get_active_member_ids( $conv_id ) : [];

        $users = get_users( [
            'meta_key'     => 'cugu_page_id',
            'meta_compare' => 'EXISTS',
            'search'       => '*' . $q . '*',
            'search_columns' => [ 'display_name', 'user_email' ],
            'number'       => 10,
            'exclude'      => array_merge( [ $user_id ], $already ),
        ] );

        $results = [];
        foreach ( $users as $u ) {
            $org_type = get_user_meta( $u->ID, 'cugu_org_type', true );
            if ( ! $org_type ) continue;
            $results[] = [
                'id'       => $u->ID,
                'name'     => get_user_meta( $u->ID, 'cugu_org_name', true ) ?: $u->display_name,
                'location' => get_user_meta( $u->ID, 'cugu_location', true ),
                'type'     => $org_type,
            ];
        }

        wp_send_json_success( $results );
    }

    /* ══════════════════════════════════════════════════════════
       AJAX — get total unread count
    ══════════════════════════════════════════════════════════ */
    public function handle_get_unread_count() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );
        $user_id = get_current_user_id();
        wp_send_json_success( [ 'count' => $this->total_unread( $user_id ) ] );
    }

    /* ══════════════════════════════════════════════════════════
       DATA HELPERS
    ══════════════════════════════════════════════════════════ */

    private function get_conversations( $user_id ) {
        global $wpdb;

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT c.id, c.title, c.updated_at, c.status
             FROM {$wpdb->prefix}cugu_conversations c
             INNER JOIN {$wpdb->prefix}cugu_conversation_members cm
                     ON cm.conversation_id = c.id
                    AND cm.user_id = %d
                    AND cm.left_at IS NULL
             WHERE c.status = 'active'
             ORDER BY c.updated_at DESC",
            $user_id
        ) );

        $convs = [];
        foreach ( $rows as $row ) {
            $last_msg = $wpdb->get_row( $wpdb->prepare(
                "SELECT body, sender_id, created_at FROM {$wpdb->prefix}cugu_messages
                 WHERE conversation_id = %d AND is_deleted = 0
                 ORDER BY id DESC LIMIT 1",
                $row->id
            ) );

            $unread = $this->unread_count( $row->id, $user_id );

            $convs[] = [
                'id'          => (int) $row->id,
                'title'       => $this->get_conv_title( $row->id, $user_id, $row->title ),
                'updated_at'  => $row->updated_at,
                'last_msg'    => $last_msg ? wp_trim_words( $last_msg->body, 10, '…' ) : '',
                'last_sender' => $last_msg ? $this->display_name( (int) $last_msg->sender_id ) : '',
                'unread'      => $unread,
            ];
        }

        return $convs;
    }

    private function get_messages( $conv_id, $since_id = 0 ) {
        global $wpdb;

        $where = $since_id
            ? $wpdb->prepare(
                "WHERE conversation_id = %d AND is_deleted = 0 AND id > %d",
                $conv_id, $since_id )
            : $wpdb->prepare(
                "WHERE conversation_id = %d AND is_deleted = 0",
                $conv_id );

        $rows = $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}cugu_messages {$where} ORDER BY id ASC LIMIT 200"
        );

        $me = get_current_user_id();
        return array_map( fn( $r ) => $this->format_message( $r, $me ), $rows );
    }

    private function format_message( $row, $me ) {
        global $wpdb;

        $atts = $wpdb->get_results( $wpdb->prepare(
            "SELECT attachment_id, file_type, filename FROM {$wpdb->prefix}cugu_message_attachments WHERE message_id = %d",
            $row->id
        ) );

        $images    = [];
        $documents = [];
        foreach ( $atts as $att ) {
            if ( $att->file_type === 'document' ) {
                $url = wp_get_attachment_url( $att->attachment_id );
                if ( $url ) $documents[] = [ 'url' => $url, 'filename' => $att->filename ];
            } else {
                $thumb = wp_get_attachment_image_url( $att->attachment_id, 'medium' );
                $full  = wp_get_attachment_url( $att->attachment_id );
                if ( $thumb ) $images[] = [ 'thumb' => $thumb, 'full' => $full ];
            }
        }

        return [
            'id'         => (int) $row->id,
            'sender_id'  => (int) $row->sender_id,
            'sender'     => $this->display_name( (int) $row->sender_id ),
            'is_me'      => (int) $row->sender_id === $me,
            'body'       => esc_html( $row->body ),
            'images'     => $images,
            'documents'  => $documents,
            'created_at' => $row->created_at,
            'time_fmt'   => human_time_diff( strtotime( $row->created_at ), current_time( 'timestamp' ) ) . ' ago',
        ];
    }

    private function get_participants( $conv_id ) {
        $ids    = $this->get_active_member_ids( $conv_id );
        $me     = get_current_user_id();
        $result = [];
        foreach ( $ids as $uid ) {
            $result[] = [
                'id'       => $uid,
                'name'     => $this->display_name( $uid ),
                'is_me'    => $uid === $me,
                'page_url' => ( $pid = get_user_meta( $uid, 'cugu_page_id', true ) )
                             ? get_permalink( $pid ) : '',
            ];
        }
        return $result;
    }

    private function get_active_member_ids( $conv_id ) {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT user_id FROM {$wpdb->prefix}cugu_conversation_members
             WHERE conversation_id = %d AND left_at IS NULL",
            $conv_id
        ) );
        return array_map( fn( $r ) => (int) $r->user_id, $rows );
    }

    private function is_member( $conv_id, $user_id ) {
        global $wpdb;
        return (bool) $wpdb->get_var( $wpdb->prepare(
            "SELECT 1 FROM {$wpdb->prefix}cugu_conversation_members
             WHERE conversation_id = %d AND user_id = %d AND left_at IS NULL",
            $conv_id, $user_id
        ) );
    }

    private function mark_read( $conv_id, $user_id ) {
        global $wpdb;
        $wpdb->replace( $wpdb->prefix . 'cugu_message_reads', [
            'conversation_id' => $conv_id,
            'user_id'         => $user_id,
            'last_read_at'    => current_time( 'mysql' ),
        ], [ '%d', '%d', '%s' ] );
    }

    private function unread_count( $conv_id, $user_id ) {
        global $wpdb;
        $last_read = $wpdb->get_var( $wpdb->prepare(
            "SELECT last_read_at FROM {$wpdb->prefix}cugu_message_reads
             WHERE conversation_id = %d AND user_id = %d",
            $conv_id, $user_id
        ) );
        if ( ! $last_read ) {
            return (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}cugu_messages
                 WHERE conversation_id = %d AND is_deleted = 0 AND sender_id != %d",
                $conv_id, $user_id
            ) );
        }
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}cugu_messages
             WHERE conversation_id = %d AND is_deleted = 0
               AND sender_id != %d AND created_at > %s",
            $conv_id, $user_id, $last_read
        ) );
    }

    private function total_unread( $user_id ) {
        global $wpdb;
        $conv_ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT conversation_id FROM {$wpdb->prefix}cugu_conversation_members
             WHERE user_id = %d AND left_at IS NULL",
            $user_id
        ) );
        $total = 0;
        foreach ( $conv_ids as $cid ) {
            $total += $this->unread_count( (int) $cid, $user_id );
        }
        return $total;
    }

    private function find_1to1_conversation( $user_a, $user_b ) {
        global $wpdb;
        /* Find a conversation where exactly these two users are active members,
           regardless of archived status — we reactivate if needed */
        return $wpdb->get_var( $wpdb->prepare(
            "SELECT c.id
             FROM {$wpdb->prefix}cugu_conversations c
             WHERE c.status != 'deleted'
             AND (
                 SELECT COUNT(*) FROM {$wpdb->prefix}cugu_conversation_members
                 WHERE conversation_id = c.id AND left_at IS NULL
             ) = 2
             AND EXISTS (
                 SELECT 1 FROM {$wpdb->prefix}cugu_conversation_members
                 WHERE conversation_id = c.id AND user_id = %d AND left_at IS NULL
             )
             AND EXISTS (
                 SELECT 1 FROM {$wpdb->prefix}cugu_conversation_members
                 WHERE conversation_id = c.id AND user_id = %d AND left_at IS NULL
             )
             LIMIT 1",
            $user_a, $user_b
        ) );
    }

    private function auto_title( $member_ids ) {
        $names = [];
        foreach ( array_slice( $member_ids, 0, 4 ) as $uid ) {
            $user = get_userdata( $uid );
            if ( ! $user ) continue;
            $org_name = get_user_meta( $uid, 'cugu_org_name', true );
            $names[]  = $org_name ?: $user->first_name ?: $user->display_name;
        }
        $extra = count( $member_ids ) > 4 ? ' & ' . ( count( $member_ids ) - 4 ) . ' more' : '';
        return implode( ', ', $names ) . $extra;
    }

    private function get_conv_title( $conv_id, $user_id, $raw_title = null ) {
        global $wpdb;
        if ( $raw_title === null ) {
            $raw_title = $wpdb->get_var( $wpdb->prepare(
                "SELECT title FROM {$wpdb->prefix}cugu_conversations WHERE id = %d",
                $conv_id
            ) );
        }
        return $raw_title ?: 'Conversation';
    }

    public function display_name( $user_id ) {
        $org = get_user_meta( $user_id, 'cugu_org_name', true );
        if ( $org ) return $org;
        $u = get_userdata( $user_id );
        return $u ? $u->display_name : 'Unknown';
    }

    private function reindex_files( $files ) {
        $result = [];
        foreach ( $files['name'] as $i => $name ) {
            if ( ! $name ) continue;
            $result[] = [
                'name'     => [ $files['name'][$i] ],
                'type'     => [ $files['type'][$i] ],
                'tmp_name' => [ $files['tmp_name'][$i] ],
                'error'    => [ $files['error'][$i] ],
                'size'     => [ $files['size'][$i] ],
            ];
        }
        return $result;
    }

    /* ══════════════════════════════════════════════════════════
       EMAIL NOTIFICATIONS
    ══════════════════════════════════════════════════════════ */
    private function notify_members( $conv_id, $sender_id, $msg_id,
                                     $is_first_msg = false, $was_dormant = false ) {
        /* Only notify on the first message or when resuming a dormant thread */
        if ( ! $is_first_msg && ! $was_dormant ) return;

        global $wpdb;

        $body_text = $wpdb->get_var( $wpdb->prepare(
            "SELECT body FROM {$wpdb->prefix}cugu_messages WHERE id = %d", $msg_id
        ) );
        $title    = $this->get_conv_title( $conv_id, $sender_id );
        $sender   = $this->display_name( $sender_id );
        $msgs_url = get_permalink( get_option( 'cugu_messages_page_id' ) ) ?: home_url( '/messages/' );
        $preview  = $body_text
            ? wp_trim_words( strip_tags( $body_text ), 20, '…' )
            : '(attachment)';

        $admin_email = get_option( 'cugu_admin_email', CUGU_ADMIN_EMAIL );

        if ( $is_first_msg ) {
            $subject = "💬 {$sender} has started a new conversation with you";
            $event   = 'msg_new_conversation';
        } else {
            $subject = "💬 Conversation resumed: \"{$title}\"";
            $event   = 'msg_dormant_resume';
        }

        $member_ids = $this->get_active_member_ids( $conv_id );
        $sent_to    = [];

        foreach ( $member_ids as $uid ) {
            if ( $uid === $sender_id ) continue;
            $recipient = get_userdata( $uid );
            if ( ! $recipient ) continue;

            $greeting = $recipient->display_name ?: 'there';
            $preview_line = $preview !== '(attachment)'
                ? "\"{$preview}\"\n\n"
                : "(This message contains an attachment.)\n\n";

            if ( $is_first_msg ) {
                $email_body = "Hi {$greeting},\n\n"
                    . "{$sender} has started a new messaging conversation with you "
                    . "on The CleanUp GreenUp Alliance India.\n\n"
                    . $preview_line
                    . "View and reply:\n{$msgs_url}\n\n"
                    . "— The CleanUp GreenUp Alliance India";
            } else {
                $email_body = "Hi {$greeting},\n\n"
                    . "{$sender} has resumed the conversation \"{$title}\" "
                    . "on The CleanUp GreenUp Alliance India, which had been inactive for more than 24 hours.\n\n"
                    . $preview_line
                    . "View and reply:\n{$msgs_url}\n\n"
                    . "— The CleanUp GreenUp Alliance India";
            }

            foreach ( cugu_msg_notify_emails( $uid ) as $email ) {
                if ( ! in_array( $email, $sent_to, true ) ) {
                    cugu_msg_send_notify( $email, $subject, $email_body, $event );
                    $sent_to[] = $email;
                }
            }
        }

        /* Admin copy — always */
        if ( $admin_email && is_email( $admin_email ) && ! in_array( $admin_email, $sent_to, true ) ) {
            $admin_body = ( $is_first_msg
                    ? "New conversation started by {$sender} (user #{$sender_id})."
                    : "Dormant conversation resumed by {$sender} (user #{$sender_id})." )
                . "\nThread: \"{$title}\" (ID: #{$conv_id})"
                . "\nParticipants: " . count( $member_ids )
                . "\n\nLatest message:\n{$preview_line}"
                . "Messaging page:\n{$msgs_url}\n\n"
                . "— The CleanUp GreenUp Alliance India";

            cugu_msg_send_notify( $admin_email,
                "[Admin] {$subject}",
                $admin_body,
                $event . '_admin'
            );
        }
    }

    /* ══════════════════════════════════════════════════════════
       AJAX — restore archived conversation (admin only)
    ══════════════════════════════════════════════════════════ */
    public function handle_restore_conversation() {
        check_ajax_referer( 'cugu_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => 'Access denied.' ] );
        }
        $conv_id = absint( $_POST['conversation_id'] ?? 0 );
        if ( ! $conv_id ) wp_send_json_error( [ 'message' => 'Invalid ID.' ] );

        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'cugu_conversations',
            [ 'status' => 'active', 'archived_at' => null, 'updated_at' => current_time( 'mysql' ) ],
            [ 'id' => $conv_id ],
            [ '%s', '%s', '%s' ], [ '%d' ]
        );
        wp_send_json_success( [] );
    }

    /* ══════════════════════════════════════════════════════════
       ADMIN — conversations list (called from CUI_Admin)
    ══════════════════════════════════════════════════════════ */
    public function render_admin_page() {
        global $wpdb;

        $archive_months = (int) get_option( 'cugu_archive_after_months', 3 );
        $delete_months  = (int) get_option( 'cugu_delete_after_months', 12 );
        $tab            = $_GET['cugu_msg_tab'] ?? 'active';
        $search         = sanitize_text_field( $_GET['s'] ?? '' );
        $nonce          = wp_create_nonce( 'cugu_nonce' );
        $ajaxurl        = admin_url( 'admin-ajax.php' );

        $status_filter = ( $tab === 'archived' ) ? 'archived' : 'active';
        $search_sql    = $search
            ? $wpdb->prepare( "AND c.title LIKE %s", '%' . $wpdb->esc_like( $search ) . '%' )
            : '';

        $convs = $wpdb->get_results(
            "SELECT c.*, COUNT(DISTINCT cm.user_id) AS member_count,
                    COUNT(DISTINCT m.id) AS message_count
             FROM {$wpdb->prefix}cugu_conversations c
             LEFT JOIN {$wpdb->prefix}cugu_conversation_members cm ON cm.conversation_id = c.id AND cm.left_at IS NULL
             LEFT JOIN {$wpdb->prefix}cugu_messages m ON m.conversation_id = c.id AND m.is_deleted = 0
             WHERE c.status = '{$status_filter}' {$search_sql}
             GROUP BY c.id
             ORDER BY c.updated_at DESC
             LIMIT 200"
        );

        $active_url   = admin_url( 'admin.php?page=cugu-messages&cugu_msg_tab=active' );
        $archived_url = admin_url( 'admin.php?page=cugu-messages&cugu_msg_tab=archived' );

        echo '<div class="wrap">';
        echo '<h1>Member Messages</h1>';

        /* Policy notice */
        printf(
            '<div class="notice notice-info" style="margin:12px 0;padding:10px 14px">' .
            '<strong>Archiving policy:</strong> Threads inactive for %d months are automatically archived. ' .
            'Archived threads are permanently deleted after %d months. ' .
            'Both periods are configurable in <a href="%s">Settings</a>.</div>',
            $archive_months,
            $delete_months,
            esc_url( admin_url( 'admin.php?page=cugu-settings' ) )
        );

        /* Tabs */
        echo '<nav class="nav-tab-wrapper">';
        printf( '<a href="%s" class="nav-tab%s">Active</a>', esc_url( $active_url ),   $tab === 'active'   ? ' nav-tab-active' : '' );
        printf( '<a href="%s" class="nav-tab%s">Archived</a>', esc_url( $archived_url ), $tab === 'archived' ? ' nav-tab-active' : '' );
        echo '</nav>';

        /* Search form for archived tab */
        if ( $tab === 'archived' ) {
            printf(
                '<form method="get" style="margin:12px 0">' .
                '<input type="hidden" name="page" value="cugu-messages">' .
                '<input type="hidden" name="cugu_msg_tab" value="archived">' .
                '<input type="search" name="s" value="%s" placeholder="Search archived threads…" style="width:280px;padding:5px 8px">' .
                '<button type="submit" class="button">Search</button></form>',
                esc_attr( $search )
            );
        }

        /* Table */
        $extra_col = $tab === 'archived' ? '<th>Archived On</th><th>Action</th>' : '';
        echo '<table class="widefat striped"><thead><tr>'
            . '<th>ID</th><th>Title</th><th>Members</th><th>Messages</th><th>Last Activity</th>'
            . $extra_col
            . '</tr></thead><tbody>';

        foreach ( $convs as $c ) {
            $members = $wpdb->get_results( $wpdb->prepare(
                "SELECT user_id FROM {$wpdb->prefix}cugu_conversation_members
                 WHERE conversation_id = %d AND left_at IS NULL",
                $c->id
            ) );
            $names = implode( ', ', array_map(
                fn( $r ) => esc_html( $this->display_name( $r->user_id ) ),
                $members
            ) );
            $extra_cells = '';
            if ( $tab === 'archived' ) {
                $extra_cells = sprintf(
                    '<td>%s</td><td><button class="button cugu-admin-restore-btn" data-id="%d" data-nonce="%s" data-ajaxurl="%s">Restore</button></td>',
                    esc_html( $c->archived_at ?: '—' ),
                    $c->id,
                    esc_attr( $nonce ),
                    esc_url( $ajaxurl )
                );
            }
            printf(
                '<tr id="cugu-conv-row-%d"><td>%d</td><td>%s</td><td>%s</td><td>%d</td><td>%s</td>%s</tr>',
                $c->id, $c->id,
                esc_html( $c->title ),
                $names,
                $c->message_count,
                esc_html( $c->updated_at ),
                $extra_cells
            );
        }

        if ( ! $convs ) {
            echo '<tr><td colspan="7" style="padding:20px;color:#888">No conversations found.</td></tr>';
        }

        echo '</tbody></table>';

        if ( $tab === 'archived' ) {
            echo '<script>
            jQuery(function($){
                $(".cugu-admin-restore-btn").on("click", function(){
                    var $btn = $(this);
                    var id   = $btn.data("id");
                    if ( ! confirm("Restore this conversation?") ) return;
                    $btn.prop("disabled", true).text("Restoring…");
                    $.post( $btn.data("ajaxurl"), {
                        action:          "cugu_restore_conversation",
                        nonce:           $btn.data("nonce"),
                        conversation_id: id
                    }, function(res){
                        if ( res.success ) {
                            $("#cugu-conv-row-" + id).fadeOut(400, function(){ $(this).remove(); });
                        } else {
                            alert("Error restoring. Please try again.");
                            $btn.prop("disabled", false).text("Restore");
                        }
                    });
                });
            });
            </script>';
        }

        echo '</div>';
    }
}
