/* CUGU Alliance Members — cugu-script.js v1.0.0 */
(function ($) {
    'use strict';

    /* ═══════════════════════════════════════════════
       RECAPTCHA v3 HELPER
    ═══════════════════════════════════════════════ */

    function cuguGetRecaptchaToken( action ) {
        return new Promise( function ( resolve ) {
            if ( ! cuguAjax.recaptchaSiteKey || typeof grecaptcha === 'undefined' ) {
                resolve( '' );
                return;
            }
            grecaptcha.ready( function () {
                grecaptcha.execute( cuguAjax.recaptchaSiteKey, { action: action } )
                    .then( function ( token ) { resolve( token ); } )
                    .catch( function () { resolve( '' ); } );
            } );
        } );
    }

    /* ═══════════════════════════════════════════════
       LOGO PREVIEW
    ═══════════════════════════════════════════════ */

    $( document ).on( 'change', '#cugu_org_logo, #cugu_org_logo_settings', function () {
        var file = this.files[0];
        if ( ! file ) return;
        var reader = new FileReader();
        reader.onload = function ( e ) {
            $( '#cugu-logo-preview-img' ).attr( 'src', e.target.result );
            $( '#cugu-logo-preview' ).show();
        };
        reader.readAsDataURL( file );
    } );

    /* ═══════════════════════════════════════════════
       MEMBERS DIRECTORY
    ═══════════════════════════════════════════════ */

    var cuguDirTimer = null;

    function cuguDirFetch() {
        var $grid    = $( '#cugu-dir-grid' );
        var $spinner = $( '#cugu-dir-spinner' );

        $grid.addClass( 'loading' );
        $spinner.show();

        $.post( cuguAjax.ajaxurl, {
            action:   'cugu_search_members',
            nonce:    cuguAjax.nonce,
            search:   $( '#cugu-dir-search' ).val(),
            org_type: $( '#cugu-dir-type' ).val(),
            aof:      $( '#cugu-dir-aof' ).val(),
            sort:     $( '#cugu-dir-sort' ).val(),
        }, function ( res ) {
            if ( res.success ) {
                $grid.html( res.data.html );
                var n = res.data.count;
                $( '#cugu-dir-count' ).text( n );
                /* Update trailing word */
                $( '.cugu-dir-meta' ).contents().filter( function () {
                    return this.nodeType === 3; /* text nodes */
                } ).last().replaceWith( ' organisation' + ( n !== 1 ? 's' : '' ) + ' found ' );
            }
        } ).always( function () {
            $grid.removeClass( 'loading' );
            $spinner.hide();
        } );
    }

    /* Debounce search input, instant on select changes */
    $( document ).on( 'input', '#cugu-dir-search', function () {
        clearTimeout( cuguDirTimer );
        cuguDirTimer = setTimeout( cuguDirFetch, 320 );
    } );

    $( document ).on( 'change', '#cugu-dir-type, #cugu-dir-aof, #cugu-dir-sort', function () {
        clearTimeout( cuguDirTimer );
        cuguDirFetch();
    } );

    /* Clicking an area tag in a tile sets the AOF filter and re-fetches */
    $( document ).on( 'click', '.cugu-aof-filter-tag', function ( e ) {
        e.preventDefault();
        e.stopPropagation(); /* prevent the tile <a> link from firing */
        var area = $( this ).data( 'area' );
        var $aof = $( '#cugu-dir-aof' );
        if ( $aof.length ) {
            $aof.val( area );
            clearTimeout( cuguDirTimer );
            cuguDirFetch();
            $( 'html,body' ).animate( { scrollTop: $( '#cugu-dir-search' ).offset().top - 80 }, 300 );
        }
    } );

    /* ═══════════════════════════════════════════════
       LOGIN FORM
    ═══════════════════════════════════════════════ */

    $(document).on('submit', '#cugu-login-form', function (e) {
        e.preventDefault();

        var $btn = $('#cugu-login-btn');
        $btn.find('.btn-txt').hide();
        $btn.find('.btn-ld').show();
        $btn.prop('disabled', true);

        var fd = new FormData(this);
        fd.append('action', 'cugu_login');
        fd.append('nonce',  cuguAjax.nonce);

        cuguGetRecaptchaToken('login').then(function(token) {
            fd.append('recaptcha_token', token);
            $.ajax({
                url:         cuguAjax.ajaxurl,
                type:        'POST',
                data:        fd,
                processData: false,
                contentType: false,
                success: function (res) {
                    if (res.success) {
                        showMsg('#cugu-login-msg', 'success', 'Logged in! Taking you to your page…');
                        setTimeout(function () { window.location = res.data.redirect; }, 1000);
                    } else {
                        showMsg('#cugu-login-msg', 'error', (res.data && res.data.message) || 'Login failed. Please try again.');
                        $btn.find('.btn-txt').show();
                        $btn.find('.btn-ld').hide();
                        $btn.prop('disabled', false);
                    }
                },
                error: function () {
                    showMsg('#cugu-login-msg', 'error', 'A server error occurred. Please try again.');
                    $btn.find('.btn-txt').show();
                    $btn.find('.btn-ld').hide();
                    $btn.prop('disabled', false);
                }
            });
        }); // end cuguGetRecaptchaToken
    });

    /* ═══════════════════════════════════════════════
       STEPPED REGISTRATION — STEP NAVIGATION
    ═══════════════════════════════════════════════ */

    var cuiCurrentStep = 1;

    function cuiGoToStep( step ) {
        $( '.cugu-step-panel' ).hide();
        $( '#cugu-panel-' + step ).show();

        /* Update progress indicators */
        $( '.cugu-step' ).each( function ( i ) {
            var n = i / 2 + 1; // steps are at indices 0, 2, 4 (lines at 1, 3)
            // Actually let's just use data approach
        } );

        /* Update step indicators */
        $( '[id^="cugu-step-ind-"]' ).each( function () {
            var num = parseInt( $( this ).attr( 'id' ).replace( 'cugu-step-ind-', '' ) );
            $( this ).removeClass( 'active done' );
            if ( num === step ) $( this ).addClass( 'active' );
            if ( num < step )  $( this ).addClass( 'done' );
        } );

        /* Update step lines */
        $( '.cugu-step-line' ).each( function ( i ) {
            $( this ).toggleClass( 'done', i + 2 <= step );
        } );

        cuiCurrentStep = step;
        $( 'html, body' ).animate( { scrollTop: $( '#cugu-register-wrap' ).offset().top - 80 }, 250 );
    }

    /* Step 1 → 2 */
    $( document ).on( 'click', '#cugu-next-1', function () {
        clearErrors();
        var firstName = $( '#cugu_first_name_s1' ).val().trim();
        var lastName  = $( '#cugu_last_name_s1' ).val().trim();
        var email     = $( '#cugu_email_s1' ).val().trim();
        var password  = $( '#cugu_password_s1' ).val();
        var ok = true;

        if ( ! firstName ) { $( '#err-first_name' ).text( 'First name is required.' ); ok = false; }
        if ( ! lastName )  { $( '#err-last_name' ).text( 'Last name is required.' );  ok = false; }
        if ( ! email )     { $( '#err-email' ).text( 'Email is required.' );           ok = false; }
        else if ( ! /\S+@\S+\.\S+/.test( email ) ) { $( '#err-email' ).text( 'Please enter a valid email.' ); ok = false; }
        if ( password.length < 8 ) { $( '#err-password' ).text( 'Password must be at least 8 characters.' ); ok = false; }

        if ( ok ) cuiGoToStep( 2 );
    } );

    /* Step 2 → 1 */
    $( document ).on( 'click', '#cugu-back-2', function () { cuiGoToStep( 1 ); } );

    /* Step 2 → 3 */
    $( document ).on( 'click', '#cugu-next-2', function () {
        var memberType = $( 'input[name="member_type"]:checked' ).val();
        if ( ! memberType ) {
            $( '#err-org_type' ).text( 'Please select Individual or Organisation.' );
            return;
        }
        $( '#err-org_type' ).text( '' );
        applyMemberType();
        cuiGoToStep( 3 );
    } );

    /* Step 3 → 2 */
    $( document ).on( 'click', '#cugu-back-3', function () { cuiGoToStep( 2 ); } );

    /* Member type selection */
    function applyMemberType() {
        var memberType = $( 'input[name="member_type"]:checked' ).val();
        var isInd      = memberType === 'Individual';
        var isOrg      = memberType === 'Organisation';

        $( '#f-org-subtype, #f-org-name, #f-contact-info, #f-org-extras, #f-org-logo' ).toggle( isOrg );
        $( '#cugu-about-lbl' ).text( isInd ? 'About You' : 'About Your Organisation' );

        /* Update hidden org_type field */
        if ( isInd ) {
            $( '#cugu_org_type' ).val( 'Individual' );
        } else {
            applyOrgSubtype();
        }

        /* Style cards */
        $( '.cugu-member-type-card' ).removeClass( 'selected' );
        if ( isInd ) $( '#card-individual' ).addClass( 'selected' );
        if ( isOrg ) $( '#card-organisation' ).addClass( 'selected' );
    }

    function applyOrgSubtype() {
        var subtype = $( '#cugu_org_subtype' ).val();
        $( '#cugu_org_type' ).val( subtype );
        $( '#f-org_type_other' ).toggle( subtype === 'Other' );
    }

    $( document ).on( 'change', 'input[name="member_type"]', applyMemberType );
    $( document ).on( 'change', '#cugu_org_subtype', applyOrgSubtype );

    /* Word count */
    $( document ).on( 'input', '#cugu_about', function () {
        var txt   = $( this ).val().trim();
        var words = txt === '' ? 0 : txt.split( /\s+/ ).length;
        $( '#cugu-wc-n' ).text( words ).css( 'color', words > 500 ? '#c0392b' : '' );
    } );

    /* ═══════════════════════════════════════════════
       REGISTRATION FORM SUBMIT
    ═══════════════════════════════════════════════ */

    $(document).on('submit', '#cugu-reg-form', function (e) {
        e.preventDefault();

        var memberType = $('input[name="member_type"]:checked').val();
        var isOrg      = memberType === 'Organisation';

        if ( isOrg && ! $('#cugu_org_subtype').val() ) {
            showMsg('#cugu-form-msg', 'error', 'Please select your organisation type.');
            cuiGoToStep(3); return;
        }

        var aboutTxt = $('#cugu_about').val().trim();
        if (aboutTxt && aboutTxt.split(/\s+/).length > 500) {
            showMsg('#cugu-form-msg', 'error', 'The About field must not exceed 500 words.');
            return;
        }

        var aofChecked = $('input[name="areas_of_focus[]"]:checked').length;
        if ( aofChecked === 0 ) {
            $( '#err-areas_of_focus' ).text( 'Please select at least one area of focus.' );
            $( 'html,body' ).animate( { scrollTop: $( '#err-areas_of_focus' ).offset().top - 90 }, 300 );
            return;
        }
        $( '#err-areas_of_focus' ).text( '' );

        var $btn = $('#cugu-submit-btn');
        $btn.find('.btn-txt').hide();
        $btn.find('.btn-ld').show();
        $btn.prop('disabled', true);

        clearErrors();

        var fd = new FormData(this);
        fd.append('action', 'cugu_register');
        fd.append('nonce',  cuguAjax.nonce);

        if (!$('#cugu_upload_guides').is(':checked')) fd.set('upload_guides', '');

        cuguGetRecaptchaToken('register').then(function(token) {
            fd.append('recaptcha_token', token);
            $.ajax({
                url: cuguAjax.ajaxurl, type: 'POST',
                data: fd, processData: false, contentType: false,
                success: function (res) {
                    if (res.success) {
                        $('#cugu-reg-form').slideUp(300);
                        var isInd = res.data.is_individual;
                        var html  = '<h3>🌿 Welcome to The CleanUp GreenUp Alliance India!</h3>'
                            + '<p>Your registration is complete. A welcome email has been sent to you.</p>'
                            + '<p style="margin-top:20px"><a href="' + res.data.page_url
                            + '" class="cugu-btn cugu-btn-primary" style="display:inline-flex">'
                            + ( isInd ? 'Go to My Page &rarr;' : 'Go to My Organisation Page &rarr;' )
                            + '</a></p>';
                        $('#cugu-success').html(html).slideDown(400);
                    } else {
                        var errs = (res.data && res.data.errors) ? res.data.errors : {};
                        var hasErr = false;
                        $.each(errs, function (field, msg) {
                            $('#err-' + field).text(msg);
                            hasErr = true;
                        });
                        if (errs.email || errs.first_name || errs.last_name || errs.password) {
                            cuiGoToStep(1);
                        }
                        showMsg('#cugu-form-msg', 'error',
                            hasErr ? 'Please correct the errors above.' : 'Submission failed. Please try again.');
                    }
                },
                error: function () {
                    showMsg('#cugu-form-msg', 'error', 'A server error occurred. Please try again.');
                },
                complete: function () {
                    $btn.find('.btn-txt').show();
                    $btn.find('.btn-ld').hide();
                    $btn.prop('disabled', false);
                }
            });
        }); // end cuguGetRecaptchaToken
    });

    /* ═══════════════════════════════════════════════
       TAB SWITCHING
    ═══════════════════════════════════════════════ */

    $(document).on('click', '.cugu-tab-btn', function () {
        var $btn   = $(this);
        var tab    = $btn.data('tab');
        var $nav   = $btn.closest('.cugu-tabs-nav');

        /* My Orgs context */
        var $panel = $btn.closest('.cugu-org-panel');
        if ( $panel.length ) {
            var orgId = $panel.data('org');
            $panel.find('.cugu-tab-btn').removeClass('active').attr('aria-selected', 'false');
            $btn.addClass('active').attr('aria-selected', 'true');
            $panel.find('.cugu-tab-pane').hide();
            $panel.find('#cugu-tab-' + tab).show();
            if ( tab === 'updates-' + orgId ) {
                requestAnimationFrame( function () {
                    requestAnimationFrame( function () { moInitQuill( orgId ); } );
                } );
            }
            return;
        }

        /* My Page or public org page context — find nearest common ancestor */
        var $container = $btn.closest('.cugu-my-page-wrap, .cugu-org');
        $nav.find('.cugu-tab-btn').removeClass('active').attr('aria-selected', 'false');
        $btn.addClass('active').attr('aria-selected', 'true');
        $container.find('.cugu-tab-pane').hide();
        $container.find('#cugu-tab-' + tab).show();
    });

    /* ═══════════════════════════════════════════════
       POST UPDATE
    ═══════════════════════════════════════════════ */

    /* ═══════════════════════════════════════════════
       QUILL RICH TEXT EDITOR (update form)
    ═══════════════════════════════════════════════ */

    var quill = null;

    if ( $( '#cugu-quill-editor' ).length && typeof Quill !== 'undefined' ) {
        quill = new Quill( '#cugu-quill-editor', {
            theme:   'snow',
            modules: {
                toolbar: {
                    container: '#cugu-quill-toolbar',
                    handlers: {
                        /* Override default image handler to upload via AJAX */
                        image: function () {
                            var input = document.createElement( 'input' );
                            input.setAttribute( 'type', 'file' );
                            input.setAttribute( 'accept', 'image/*' );
                            input.click();
                            input.onchange = function () {
                                var file = input.files[0];
                                if ( ! file ) return;
                                if ( file.size > 4194304 ) {
                                    alert( 'Image must be under 4 MB.' );
                                    return;
                                }
                                var fd = new FormData();
                                fd.append( 'action', 'cugu_upload_update_image' );
                                fd.append( 'nonce',  cuguAjax.nonce );
                                fd.append( 'image',  file );
                                $.ajax( {
                                    url:         cuguAjax.ajaxurl,
                                    type:        'POST',
                                    data:        fd,
                                    processData: false,
                                    contentType: false,
                                    success: function ( res ) {
                                        if ( res.success && res.data.url ) {
                                            var range = quill.getSelection( true );
                                            quill.insertEmbed( range.index, 'image', res.data.url, 'user' );
                                            quill.setSelection( range.index + 1 );
                                        } else {
                                            alert( ( res.data && res.data.message ) || 'Image upload failed.' );
                                        }
                                    }
                                } );
                            };
                        }
                    }
                }
            },
            placeholder: 'Write your update, news, or story. Use the toolbar to add headings, lists, links, and inline images…'
        } );
    }

    /* ═══════════════════════════════════════════════
       POST UPDATE
    ═══════════════════════════════════════════════ */

    /* Featured image preview */
    $( document ).on( 'change', '#cugu-update-image', function () {
        var file = this.files[0];
        var $preview = $( '#cugu-update-image-preview' );
        if ( ! file ) { $preview.empty(); return; }
        var reader = new FileReader();
        reader.onload = function ( e ) {
            $preview.html( '<img src="' + e.target.result + '" style="max-width:200px;max-height:120px;border-radius:6px;border:1px solid #dde8e3">' );
        };
        reader.readAsDataURL( file );
    } );

    $(document).on('submit', '#cugu-update-form', function (e) {
        e.preventDefault();

        var title = $( '#cugu-update-title' ).val().trim();
        if ( ! title ) {
            showMsg( '#cugu-upd-msg', 'error', 'Please enter a title.' );
            return;
        }

        /* Extract HTML from Quill and put it in the hidden field */
        var content = '';
        if ( quill ) {
            content = quill.root.innerHTML.trim();
            /* Quill's empty state */
            if ( content === '<p><br></p>' ) content = '';
        }
        if ( ! content ) {
            showMsg( '#cugu-upd-msg', 'error', 'Please write something in the update body.' );
            return;
        }
        $( '#cugu-update-content' ).val( content );

        var fd = new FormData( this );
        fd.append( 'action', 'cugu_post_update' );
        fd.append( 'nonce',  cuguAjax.nonce );

        var $btn = $(this).find('button[type="submit"]');
        $btn.prop('disabled', true).text('Posting…');

        cuguGetRecaptchaToken( 'post_update' ).then( function ( token ) {
            fd.append( 'recaptcha_token', token );
            $.ajax({
                url: cuguAjax.ajaxurl, type: 'POST',
                data: fd, processData: false, contentType: false,
                success: function (res) {
                    if (res.success) {
                        showMsg('#cugu-upd-msg', 'success', 'Update posted! Refreshing…');
                        setTimeout(function () { location.reload(); }, 1600);
                    } else {
                        showMsg('#cugu-upd-msg', 'error', (res.data && res.data.message) || 'Error posting update.');
                        $btn.prop('disabled', false).text('Post Update');
                    }
                },
                error: function () {
                    showMsg('#cugu-upd-msg', 'error', 'Server error. Please try again.');
                    $btn.prop('disabled', false).text('Post Update');
                }
            });
        } );
    });

    /* ═══════════════════════════════════════════════
       DELETE UPDATE
    ═══════════════════════════════════════════════ */

    window.cuguDeleteUpdate = function (postId, btn) {
        if (!confirm('Delete this update? This cannot be undone.')) return;
        $.post(cuguAjax.ajaxurl,
            { action: 'cugu_delete_update', post_id: postId, nonce: cuguAjax.nonce },
            function (res) {
                if (res.success) {
                    $(btn).closest('.cugu-upd-card').fadeOut(300, function () { $(this).remove(); });
                } else {
                    alert((res.data && res.data.message) || 'Could not delete update.');
                }
            }
        );
    };

    /* ═══════════════════════════════════════════════
       SETTINGS FORM
    ═══════════════════════════════════════════════ */

    $(document).on('submit', '#cugu-settings-form', function (e) {
        e.preventDefault();
        var fd = new FormData(this);
        fd.append('action', 'cugu_save_settings');
        fd.append('nonce',  cuguAjax.nonce);

        // Ensure unchecked boxes send empty
        if (!$(this).find('[name="show_membership"]').is(':checked')) fd.set('show_membership', '');
        if (!$(this).find('[name="show_donation"]').is(':checked'))   fd.set('show_donation',   '');
        if (!$(this).find('[name="upload_guides"]').is(':checked'))   fd.set('upload_guides',   '');

        var $btn = $(this).find('button[type="submit"]');
        $btn.prop('disabled', true).text('Saving…');

        cuguGetRecaptchaToken('save_settings').then(function(token) {
            fd.append('recaptcha_token', token);
            $.ajax({
                url: cuguAjax.ajaxurl, type: 'POST',
                data: fd, processData: false, contentType: false,
                success: function (res) {
                    if (res.success) {
                        showMsg('#cugu-settings-msg', 'success', (res.data && res.data.message) || 'Settings saved!');
                    } else {
                        showMsg('#cugu-settings-msg', 'error', (res.data && res.data.message) || 'Error saving settings.');
                    }
                },
                error: function () {
                    showMsg('#cugu-settings-msg', 'error', 'Server error. Please try again.');
                },
                complete: function () {
                    $btn.prop('disabled', false).text('Save Settings');
                }
            });
        }); // end cuguGetRecaptchaToken
    });

    /* ═══════════════════════════════════════════════
       AREAS OF FOCUS FORM (settings tab)
    ═══════════════════════════════════════════════ */

    $( document ).on( 'submit', '#cugu-aof-form', function ( e ) {
        e.preventDefault();
        var checked = [];
        $( this ).find( 'input[name="areas_of_focus[]"]:checked' ).each( function () {
            checked.push( $( this ).val() );
        } );
        if ( checked.length === 0 ) {
            showMsg( '#cugu-aof-msg', 'error', 'Please select at least one area of focus.' );
            return;
        }
        $.post( cuguAjax.ajaxurl, {
            action:          'cugu_save_aof',
            nonce:           cuguAjax.nonce,
            areas_of_focus:  checked,
        }, function ( res ) {
            if ( res.success ) {
                showMsg( '#cugu-aof-msg', 'success', res.data.message );
            } else {
                showMsg( '#cugu-aof-msg', 'error', ( res.data && res.data.message ) || 'Error saving. Please try again.' );
            }
        } );
    } );

    /* ═══════════════════════════════════════════════
       TRANSFER OWNERSHIP FORM (settings tab)
    ═══════════════════════════════════════════════ */

    $( document ).on( 'submit', '#cugu-transfer-form', function ( e ) {
        e.preventDefault();
        var orgId = $( this ).data( 'org' );
        var email = $( this ).find( '[name="transfer_email"]' ).val().trim();
        if ( ! email ) return;
        var $btn = $( this ).find( 'button[type="submit"]' );
        $btn.prop( 'disabled', true ).text( 'Sending…' );
        $.post( cuguAjax.ajaxurl, {
            action:         'cugu_request_transfer',
            nonce:          cuguAjax.nonce,
            org_user_id:    orgId,
            transfer_email: email,
        }, function ( res ) {
            showMsg( '#cugu-transfer-msg',
                res.success ? 'success' : 'error',
                ( res.data && res.data.message ) || ( res.success ? 'Request sent!' : 'Error.' )
            );
            $btn.prop( 'disabled', false ).text( 'Send Transfer Request' );
        } );
    } );

    /* ═══════════════════════════════════════════════
       PASSWORD FORM
    ═══════════════════════════════════════════════ */

    $(document).on('submit', '#cugu-pw-form', function (e) {
        e.preventDefault();
        var fd = new FormData(this);
        fd.append('action', 'cugu_reset_password');
        fd.append('nonce',  cuguAjax.nonce);

        var $btn = $(this).find('button[type="submit"]');
        $btn.prop('disabled', true).text('Changing…');

        $.ajax({
            url: cuguAjax.ajaxurl, type: 'POST',
            data: fd, processData: false, contentType: false,
            success: function (res) {
                if (res.success) {
                    showMsg('#cugu-pw-msg', 'success', (res.data && res.data.message) || 'Password changed!');
                    setTimeout(function () { window.location = cuguAjax.loginUrl; }, 2200);
                } else {
                    showMsg('#cugu-pw-msg', 'error', (res.data && res.data.message) || 'Error changing password.');
                    $btn.prop('disabled', false).text('Change Password');
                }
            },
            error: function () {
                showMsg('#cugu-pw-msg', 'error', 'Server error. Please try again.');
                $btn.prop('disabled', false).text('Change Password');
            }
        });
    });

    /* ═══════════════════════════════════════════════
       DOCUMENT UPLOAD
    ═══════════════════════════════════════════════ */

    $(document).on('submit', '#cugu-doc-form', function (e) {
        e.preventDefault();
        var fd = new FormData(this);
        fd.append('action', 'cugu_upload_doc');
        fd.append('nonce',  cuguAjax.nonce);

        var $btn = $(this).find('button[type="submit"]');
        $btn.prop('disabled', true).text('Uploading…');

        $.ajax({
            url: cuguAjax.ajaxurl, type: 'POST',
            data: fd, processData: false, contentType: false,
            success: function (res) {
                if (res.success) {
                    showMsg('#cugu-doc-msg', 'success', 'Document uploaded successfully!');
                    var ext  = res.data.filename.split('.').pop().toLowerCase();
                    var icons = {pdf:'📕',doc:'📘',docx:'📘',ppt:'📙',pptx:'📙',
                                 xls:'📗',xlsx:'📗',jpg:'🖼',jpeg:'🖼',png:'🖼'};
                    var icon = icons[ext] || '📄';
                    var row = '<div class="cugu-doc-row" data-id="' + res.data.attachment_id + '">'
                        + '<span class="cugu-doc-icon">' + icon + '</span>'
                        + '<a href="' + res.data.url + '" target="_blank" class="cugu-doc-name">' + res.data.filename + '</a>'
                        + '<button class="cugu-btn-danger" onclick="cuguDeleteDoc(' + res.data.attachment_id + ',this)">Delete</button>'
                        + '</div>';
                    $('#cugu-docs-list .cugu-empty').remove();
                    $('#cugu-docs-list').append(row);
                    $('#cugu-doc-form')[0].reset();
                } else {
                    showMsg('#cugu-doc-msg', 'error', (res.data && res.data.message) || 'Upload failed.');
                }
            },
            error: function () {
                showMsg('#cugu-doc-msg', 'error', 'Server error. Please try again.');
            },
            complete: function () {
                $btn.prop('disabled', false).text('Upload');
            }
        });
    });

    /* ═══════════════════════════════════════════════
       DELETE DOCUMENT
    ═══════════════════════════════════════════════ */

    window.cuguDeleteDoc = function (attachmentId, btn) {
        if (!confirm('Delete this document?')) return;
        $.post(cuguAjax.ajaxurl,
            { action: 'cugu_delete_doc', attachment_id: attachmentId, nonce: cuguAjax.nonce },
            function (res) {
                if (res.success) {
                    $(btn).closest('.cugu-doc-row').fadeOut(300, function () { $(this).remove(); });
                } else {
                    alert((res.data && res.data.message) || 'Could not delete document.');
                }
            }
        );
    };

    /* ═══════════════════════════════════════════════
       COMPLETE PROFILE FORM (social login)
    ═══════════════════════════════════════════════ */

    function applyCpMemberType() {
        var memberType = $( 'input[name="member_type"]:checked', '#cugu-complete-form' ).val();
        var isInd      = memberType === 'Individual';
        var isOrg      = memberType === 'Organisation';
        $( '#cp-f-org-subtype, #cp-f-org-name, #cp-f-contact, #cp-f-logo, #cp-f-org-extras' ).toggle( isOrg );
        $( '#cp-f-common' ).toggle( isInd || isOrg );
        $( '.cugu-member-type-card', '#cugu-complete-form' ).removeClass( 'selected' );
        if ( isInd ) { $( '#cp-card-individual' ).addClass( 'selected' ); $( '#cugu_cp_org_type' ).val( 'Individual' ); }
        if ( isOrg ) { $( '#cp-card-organisation' ).addClass( 'selected' ); applyCpOrgSubtype(); }
    }

    function applyCpOrgSubtype() {
        var sub = $( '#cugu_cp_org_subtype' ).val();
        $( '#cugu_cp_org_type' ).val( sub );
        $( '#cp-f-org_type_other' ).toggle( sub === 'Other' );
    }

    $( document ).on( 'change', '#cugu-complete-form input[name="member_type"]', applyCpMemberType );
    $( document ).on( 'change', '#cugu_cp_org_subtype', applyCpOrgSubtype );

    $( document ).on( 'input', '#cugu_cp_about', function () {
        var words = $( this ).val().trim() === '' ? 0 : $( this ).val().trim().split( /\s+/ ).length;
        $( '#cugu-cp-wc-n' ).text( words ).css( 'color', words > 500 ? '#c0392b' : '' );
    } );

    $( document ).on( 'change', '#cugu_cp_org_logo', function () {
        var file = this.files[0];
        if ( ! file ) return;
        var reader = new FileReader();
        reader.onload = function ( e ) {
            $( '#cugu-cp-logo-preview-img' ).attr( 'src', e.target.result );
            $( '#cugu-cp-logo-preview' ).show();
        };
        reader.readAsDataURL( file );
    } );

    $( document ).on( 'submit', '#cugu-complete-form', function ( e ) {
        e.preventDefault();
        var memberType = $( 'input[name="member_type"]:checked', this ).val();
        if ( ! memberType ) { showMsg( '#cugu-complete-msg', 'error', 'Please select Individual or Organisation.' ); return; }
        if ( memberType === 'Organisation' && ! $( '#cugu_cp_org_subtype' ).val() ) {
            showMsg( '#cugu-complete-msg', 'error', 'Please select your organisation type.' ); return;
        }
        var cpAofChecked = $( 'input[name="areas_of_focus[]"]:checked', this ).length;
        if ( cpAofChecked === 0 ) {
            $( '#cp-err-areas_of_focus' ).text( 'Please select at least one area of focus.' );
            $( 'html,body' ).animate( { scrollTop: $( '#cp-err-areas_of_focus' ).offset().top - 90 }, 300 );
            return;
        }
        $( '#cp-err-areas_of_focus' ).text( '' );
        var $btn = $( '#cugu-complete-btn' );
        $btn.find( '.btn-txt' ).hide(); $btn.find( '.btn-ld' ).show(); $btn.prop( 'disabled', true );
        var fd = new FormData( this );
        fd.append( 'action', 'cugu_complete_profile' );
        fd.append( 'nonce', cuguAjax.nonce );
        $.ajax({
            url: cuguAjax.ajaxurl, type: 'POST', data: fd, processData: false, contentType: false,
            success: function ( res ) {
                if ( res.success ) {
                    $( '#cugu-complete-form' ).slideUp( 300 );
                    var html = '<h3>🌿 Welcome to The CleanUp GreenUp Alliance India!</h3><p>Your profile is complete.</p>';
                    if ( res.data.page_url ) {
                        var linkTxt = res.data.is_individual ? 'Go to My Page &rarr;' : 'View Your Organisation Page &rarr;';
                        html += '<p style="margin-top:20px"><a href="' + res.data.page_url + '" class="cugu-btn cugu-btn-primary" style="display:inline-flex">' + linkTxt + '</a></p>';
                    }
                    $( '#cugu-complete-success' ).html( html ).slideDown( 400 );
                } else {
                    var errs = ( res.data && res.data.errors ) ? res.data.errors : {};
                    $.each( errs, function ( f, m ) { $( '#cp-err-' + f ).text( m ); } );
                    showMsg( '#cugu-complete-msg', 'error', 'Please correct the errors above.' );
                    $btn.find( '.btn-txt' ).show(); $btn.find( '.btn-ld' ).hide(); $btn.prop( 'disabled', false );
                }
            },
            error: function () {
                showMsg( '#cugu-complete-msg', 'error', 'Server error. Please try again.' );
                $btn.find( '.btn-txt' ).show(); $btn.find( '.btn-ld' ).hide(); $btn.prop( 'disabled', false );
            }
        });
    });

    /* ═══════════════════════════════════════════════
       LEAVE MEMBERSHIP
    ═══════════════════════════════════════════════ */

    $( document ).on( 'click', '#cugu-leave-btn', function () {
        $( '#cugu-leave-dialog' ).slideDown( 200 );
    } );

    $( document ).on( 'click', '#cugu-leave-cancel', function () {
        $( '#cugu-leave-dialog' ).slideUp( 200 );
        $( '#cugu-leave-reason' ).val( '' );
    } );

    $( document ).on( 'click', '#cugu-leave-confirm', function () {
        var reason = $( '#cugu-leave-reason' ).val();
        var $btn   = $( this );
        $btn.prop( 'disabled', true ).text( 'Processing…' );

        $.post( cuguAjax.ajaxurl, {
            action: 'cugu_leave_membership',
            nonce:  cuguAjax.nonce,
            reason: reason,
        }, function ( res ) {
            if ( res.success ) {
                showMsg( '#cugu-leave-msg', 'success', 'Your membership has been removed. Goodbye and thank you for being part of The CleanUp GreenUp Alliance India.' );
                setTimeout( function () { window.location = cuguAjax.loginUrl; }, 2500 );
            } else {
                showMsg( '#cugu-leave-msg', 'error', ( res.data && res.data.message ) || 'Error. Please try again.' );
                $btn.prop( 'disabled', false ).text( 'Yes, leave The CleanUp GreenUp Alliance India' );
            }
        } );
    } );

    /* ═══════════════════════════════════════════════
       HELPERS
    ═══════════════════════════════════════════════ */

    function showMsg(selector, type, text) {
        var cls = type === 'success' ? 'cugu-alert-success' : 'cugu-alert-error';
        var $el = $(selector);
        $el.html('<div class="cugu-alert ' + cls + '">' + text + '</div>');
        if ($el.length) {
            $('html,body').animate({ scrollTop: $el.offset().top - 90 }, 350);
        }
    }

    function clearErrors() {
        $('.cugu-err').text('');
    }

    /* ═══════════════════════════════════════════════
       MESSAGING
    ═══════════════════════════════════════════════ */

    var $msgWrap = $( '#cugu-msg-wrap' );
    if ( $msgWrap.length ) {
        var msgAjax    = $msgWrap.data( 'ajaxurl' );
        var msgNonce   = $msgWrap.data( 'nonce' );
        var msgPoll    = $msgWrap.data( 'poll' );
        var msgPageUrl = $msgWrap.data( 'messages-url' );
        var msgNewWith = parseInt( $msgWrap.data( 'new-with' ), 10 ) || 0;
        var msgOpenConv= parseInt( $msgWrap.data( 'open-conv' ), 10 ) || 0;

        var currentConvId  = 0;
        var lastMsgId      = 0;
        var pollTimer      = null;
        var newSelectedIds = []; /* users selected in new-conversation modal */

        /* ── Utility ──────────────────────────────── */
        function msgPost( action, data, cb ) {
            data.action = action;
            data.nonce  = msgNonce;
            $.post( msgAjax, data, cb );
        }

        /* ── Load conversation list ───────────────── */
        function loadConvList() {
            msgPost( 'cugu_get_conversations', {}, function ( res ) {
                if ( ! res.success ) return;
                var $sel  = $( '#cugu-msg-conv-select' );
                var prev  = parseInt( $sel.val(), 10 ) || currentConvId;
                $sel.find( 'option:not(:first)' ).remove();
                res.data.forEach( function ( c ) {
                    var badge = c.unread > 0 ? ' (' + c.unread + ' new)' : '';
                    $sel.append( '<option value="' + c.id + '">' + $('<span>').text(c.title).html() + badge + '</option>' );
                } );
                if ( prev ) $sel.val( prev );
            } );
        }

        /* ── Open a conversation ──────────────────── */
        function openConversation( convId ) {
            currentConvId = convId;
            lastMsgId     = 0;
            $( '#cugu-msg-thread-empty' ).hide();
            $( '#cugu-msg-thread-active' ).show();
            $( '#cugu-msg-messages' ).html( '<div class="cugu-msg-loading">Loading…</div>' );
            $( '#cugu-msg-conv-select' ).val( convId );

            msgPost( 'cugu_get_messages', { conversation_id: convId }, function ( res ) {
                if ( ! res.success ) return;
                $( '#cugu-msg-thread-title' ).text( res.data.title );
                renderMessages( res.data.messages, false );
                renderParticipants( res.data.participants );
                if ( res.data.messages.length ) {
                    lastMsgId = res.data.messages[ res.data.messages.length - 1 ].id;
                }
                markRead( convId );
                startPolling();
            } );
        }

        /* ── Dropdown → open thread ───────────────── */
        $( document ).on( 'change', '#cugu-msg-conv-select', function () {
            var id = parseInt( $( this ).val(), 10 );
            if ( id ) openConversation( id );
        } );

        /* ── Org combobox (second topbar field) ────── */
        function filterOrgDropdown( q ) {
            var $opts  = $( '#cugu-msg-org-dropdown .cugu-msg-org-option' );
            var qLow   = q.toLowerCase();
            var shown  = 0;
            $opts.each( function () {
                /* Match against the pre-built lowercase data-name attribute */
                var match = ! qLow || $( this ).data( 'name' ).indexOf( qLow ) !== -1;
                $( this ).toggle( match );
                if ( match ) shown++;
            } );
            $( '#cugu-msg-org-no-match' ).toggle( shown === 0 && $opts.length > 0 );
        }

        $( document ).on( 'focus', '#cugu-msg-org-search', function () {
            filterOrgDropdown( $( this ).val().trim() );
            $( '#cugu-msg-org-dropdown' ).show();
        } );

        $( document ).on( 'input', '#cugu-msg-org-search', function () {
            filterOrgDropdown( $( this ).val().trim() );
            $( '#cugu-msg-org-dropdown' ).show();
        } );

        $( document ).on( 'click', '#cugu-msg-org-dropdown .cugu-msg-org-option', function () {
            var uid = parseInt( $( this ).data( 'id' ), 10 );
            $( '#cugu-msg-org-search' ).val( '' );
            $( '#cugu-msg-org-dropdown' ).hide();
            msgPost( 'cugu_new_conversation', { recipients: [ uid ] }, function ( res ) {
                if ( res.success ) { loadConvList(); openConversation( res.data.conversation_id ); }
            } );
        } );

        $( document ).on( 'click', function ( e ) {
            if ( ! $( e.target ).closest( '.cugu-msg-new-search-wrap' ).length ) {
                $( '#cugu-msg-org-dropdown' ).hide();
            }
        } );
        /* ── Render messages ──────────────────────── */
        function renderMessages( msgs, append ) {
            var $area = $( '#cugu-msg-messages' );
            if ( ! append ) $area.empty();
            msgs.forEach( function ( m ) {
                var cls  = m.is_me ? 'cugu-msg-bubble me' : 'cugu-msg-bubble them';
                var imgs = '';
                m.images.forEach( function ( img ) {
                    imgs += '<a href="' + img.full + '" target="_blank" rel="noopener">'
                         + '<img src="' + img.thumb + '" class="cugu-msg-img-thumb" alt=""></a>';
                } );
                var docs = '';
                if ( m.documents && m.documents.length ) {
                    m.documents.forEach( function ( doc ) {
                        var ext = doc.filename.split('.').pop().toUpperCase();
                        docs += '<a href="' + doc.url + '" target="_blank" rel="noopener" class="cugu-msg-doc-pill">'
                              + '<span class="cugu-msg-doc-icon">📄</span>'
                              + '<span class="cugu-msg-doc-name">' + $('<span>').text( doc.filename ).html() + '</span>'
                              + '<span class="cugu-msg-doc-ext">' + ext + '</span>'
                              + '</a>';
                    } );
                }
                var bubble = '<div class="' + cls + '" data-id="' + m.id + '">'
                    + ( ! m.is_me ? '<div class="cugu-msg-sender">' + $('<span>').text( m.sender ).html() + '</div>' : '' )
                    + ( m.body ? '<div class="cugu-msg-body-text">' + $('<span>').text( m.body ).html().replace(/\n/g,'<br>') + '</div>' : '' )
                    + ( imgs ? '<div class="cugu-msg-imgs">' + imgs + '</div>' : '' )
                    + ( docs ? '<div class="cugu-msg-docs">' + docs + '</div>' : '' )
                    + '<div class="cugu-msg-time">' + m.time_fmt + '</div>'
                    + '</div>';
                $area.append( bubble );
            } );
            $area.scrollTop( $area[0].scrollHeight );
        }

        /* ── Render participants ──────────────────── */
        function renderParticipants( participants ) {
            var html = '';
            participants.forEach( function ( p ) {
                html += '<div class="cugu-msg-participant">'
                    + ( p.page_url
                        ? '<a href="' + p.page_url + '" target="_blank">' + $('<span>').text( p.name ).html() + '</a>'
                        : $('<span>').text( p.name ).html() )
                    + ( p.is_me ? ' <em>(you)</em>' : '' )
                    + '</div>';
            } );
            $( '#cugu-msg-participants-list' ).html( html );
        }

        /* ── Polling ──────────────────────────────── */
        function startPolling() {
            clearInterval( pollTimer );
            pollTimer = setInterval( function () {
                if ( ! currentConvId ) return;
                msgPost( 'cugu_get_messages', {
                    conversation_id: currentConvId,
                    since_id:        lastMsgId,
                }, function ( res ) {
                    if ( ! res.success || ! res.data.messages.length ) return;
                    renderMessages( res.data.messages, true );
                    lastMsgId = res.data.messages[ res.data.messages.length - 1 ].id;
                    markRead( currentConvId );
                } );
            }, msgPoll );
        }

        function markRead( convId ) {
            msgPost( 'cugu_mark_read', { conversation_id: convId }, function () {} );
        }

        /* ── Send message ─────────────────────────── */
        $( document ).on( 'click', '#cugu-msg-send-btn', sendMessage );
        $( document ).on( 'keydown', '#cugu-msg-body', function ( e ) {
            if ( e.key === 'Enter' && ( e.ctrlKey || e.metaKey ) ) { e.preventDefault(); sendMessage(); }
        } );

        function sendMessage() {
            if ( ! currentConvId ) return;
            var body     = $( '#cugu-msg-body' ).val().trim();
            var imgFiles = $( '#cugu-msg-images' )[0].files;
            var docFiles = $( '#cugu-msg-documents' )[0].files;
            if ( ! body && ! imgFiles.length && ! docFiles.length ) return;

            /* Client-side size validation */
            var sizeErrors = [];
            var maxImg = 2 * 1024 * 1024;
            var maxDoc = 5 * 1024 * 1024;
            var allowedDocs = ['pdf','doc','docx','xls','xlsx','ppt','pptx'];
            for ( var i = 0; i < imgFiles.length; i++ ) {
                if ( imgFiles[i].size > maxImg ) {
                    sizeErrors.push( imgFiles[i].name + ' exceeds 2 MB.' );
                }
            }
            for ( var j = 0; j < docFiles.length; j++ ) {
                if ( docFiles[j].size > maxDoc ) {
                    sizeErrors.push( docFiles[j].name + ' exceeds 5 MB.' );
                }
                var ext = docFiles[j].name.split('.').pop().toLowerCase();
                if ( allowedDocs.indexOf( ext ) === -1 ) {
                    sizeErrors.push( docFiles[j].name + ' is not an allowed document type.' );
                }
            }
            if ( sizeErrors.length ) {
                $( '#cugu-msg-img-note' ).text( sizeErrors.join( ' ' ) );
                return;
            }
            $( '#cugu-msg-img-note' ).text( '' );

            var fd = new FormData();
            fd.append( 'action',          'cugu_send_message' );
            fd.append( 'nonce',           msgNonce );
            fd.append( 'conversation_id', currentConvId );
            fd.append( 'body', body );
            for ( var k = 0; k < imgFiles.length; k++ ) fd.append( 'images[]', imgFiles[k] );
            for ( var l = 0; l < docFiles.length; l++ ) fd.append( 'documents[]', docFiles[l] );

            $( '#cugu-msg-send-btn' ).prop( 'disabled', true ).text( '…' );

            $.ajax( {
                url:         msgAjax,
                type:        'POST',
                data:        fd,
                processData: false,
                contentType: false,
                success: function ( res ) {
                    if ( res.success ) {
                        $( '#cugu-msg-body' ).val( '' );
                        $( '#cugu-msg-images' ).val( '' );
                        $( '#cugu-msg-documents' ).val( '' );
                        $( '#cugu-msg-img-previews' ).empty();
                        $( '#cugu-msg-img-note' ).text(
                            res.data.upload_errors && res.data.upload_errors.length
                                ? res.data.upload_errors.join( ' ' ) : ''
                        );
                        renderMessages( [ res.data.message ], true );
                        lastMsgId = res.data.message.id;
                        loadConvList();
                    }
                },
                complete: function () {
                    $( '#cugu-msg-send-btn' ).prop( 'disabled', false ).text( 'Send' );
                }
            } );
        }

        /* ── Image/doc preview ────────────────────────── */
        $( document ).on( 'change', '#cugu-msg-images', function () {
            var $prev = $( '#cugu-msg-img-previews' );
            /* Remove old image previews, keep doc pills */
            $prev.find( '.cugu-msg-img-preview-thumb' ).remove();
            var files = this.files;
            for ( var i = 0; i < Math.min( files.length, 5 ); i++ ) {
                var url = URL.createObjectURL( files[i] );
                $prev.append( '<img src="' + url + '" class="cugu-msg-img-preview-thumb" alt="">' );
            }
        } );

        $( document ).on( 'change', '#cugu-msg-documents', function () {
            var $prev = $( '#cugu-msg-img-previews' );
            $prev.find( '.cugu-msg-doc-preview-pill' ).remove();
            var files = this.files;
            for ( var i = 0; i < Math.min( files.length, 3 ); i++ ) {
                $prev.append( '<span class="cugu-msg-doc-preview-pill">📄 '
                    + $('<span>').text( files[i].name ).html() + '</span>' );
            }
        } );

        /* ── Back button (mobile) ─────────────────── */
        $( document ).on( 'click', '#cugu-msg-back-btn', function () {
            $msgWrap.removeClass( 'thread-open' );
            clearInterval( pollTimer );
            currentConvId = 0;
        } );

        /* ── Participants toggle ──────────────────── */
        $( document ).on( 'click', '#cugu-msg-participants-btn', function () {
            $( '#cugu-msg-participants-panel' ).toggle();
            $( '#cugu-msg-add-panel, #cugu-msg-rename-panel' ).hide();
        } );

        /* ── Add member ───────────────────────────── */
        $( document ).on( 'click', '#cugu-msg-add-btn', function () {
            $( '#cugu-msg-add-panel' ).toggle();
            $( '#cugu-msg-participants-panel, #cugu-msg-rename-panel' ).hide();
            $( '#cugu-msg-add-search' ).val( '' );
            $( '#cugu-msg-add-results' ).empty();
        } );

        var addSearchTimer;
        $( document ).on( 'input', '#cugu-msg-add-search', function () {
            clearTimeout( addSearchTimer );
            var q = $( this ).val();
            addSearchTimer = setTimeout( function () {
                msgPost( 'cugu_search_members_msg', {
                    q:               q,
                    conversation_id: currentConvId,
                }, function ( res ) {
                    if ( ! res.success ) return;
                    var html = '';
                    res.data.forEach( function ( u ) {
                        html += '<div class="cugu-msg-search-result" data-id="' + u.id + '" data-name="' + $('<span>').text(u.name).html() + '">'
                            + $('<span>').text( u.name ).html()
                            + ' <small>' + $('<span>').text( u.location || u.type ).html() + '</small>'
                            + '</div>';
                    } );
                    $( '#cugu-msg-add-results' ).html( html || '<div class="cugu-msg-no-results">No members found.</div>' );
                } );
            }, 300 );
        } );

        $( document ).on( 'click', '#cugu-msg-add-results .cugu-msg-search-result', function () {
            var uid = $( this ).data( 'id' );
            msgPost( 'cugu_add_member', {
                conversation_id: currentConvId,
                user_id:         uid,
            }, function ( res ) {
                if ( res.success ) {
                    $( '#cugu-msg-add-panel' ).hide();
                    renderParticipants( res.data.participants );
                    loadConvList();
                }
            } );
        } );

        /* ── Leave conversation ───────────────────── */
        $( document ).on( 'click', '#cugu-msg-leave-btn', function () {
            if ( ! confirm( 'Leave this conversation? You will no longer receive messages from it.' ) ) return;
            msgPost( 'cugu_leave_conversation', { conversation_id: currentConvId }, function ( res ) {
                if ( res.success ) {
                    currentConvId = 0;
                    $msgWrap.removeClass( 'thread-open' );
                    $( '#cugu-msg-thread-active' ).hide();
                    $( '#cugu-msg-thread-empty' ).show();
                    clearInterval( pollTimer );
                    loadConvList();
                }
            } );
        } );

        /* ── Rename ───────────────────────────────── */
        $( document ).on( 'click', '#cugu-msg-rename-btn', function () {
            $( '#cugu-msg-rename-input' ).val( $( '#cugu-msg-thread-title' ).text() );
            $( '#cugu-msg-rename-panel' ).show();
            $( '#cugu-msg-participants-panel, #cugu-msg-add-panel' ).hide();
            $( '#cugu-msg-rename-input' ).focus();
        } );

        $( document ).on( 'click', '#cugu-msg-rename-cancel', function () {
            $( '#cugu-msg-rename-panel' ).hide();
        } );

        $( document ).on( 'click', '#cugu-msg-rename-save', function () {
            var title = $( '#cugu-msg-rename-input' ).val().trim();
            if ( ! title ) return;
            msgPost( 'cugu_rename_conversation', {
                conversation_id: currentConvId,
                title:           title,
            }, function ( res ) {
                if ( res.success ) {
                    $( '#cugu-msg-thread-title' ).text( res.data.title );
                    $( '#cugu-msg-rename-panel' ).hide();
                    loadConvList();
                }
            } );
        } );

        /* ── Click conversation item ──────────────── */
        $( document ).on( 'click', '.cugu-msg-conv-item', function () {
            openConversation( parseInt( $( this ).data( 'id' ), 10 ) );
        } );

        /* ── Conversation search filter ───────────── */
        $( document ).on( 'input', '#cugu-msg-conv-search', function () {
            /* Re-render from cached list — just reload */
            loadConvList();
        } );

        /* ── New conversation modal ───────────────── */
        $( document ).on( 'click', '#cugu-msg-new-btn', function () {
            newSelectedIds = [];
            $( '#cugu-msg-new-selected' ).empty();
            $( '#cugu-msg-new-search' ).val( '' );
            $( '#cugu-msg-new-results' ).empty();
            $( '#cugu-msg-new-error' ).hide();
            $( '#cugu-msg-new-modal' ).show();
        } );

        $( document ).on( 'click', '#cugu-msg-new-modal-close', function () {
            $( '#cugu-msg-new-modal' ).hide();
        } );

        var newSearchTimer;
        $( document ).on( 'input', '#cugu-msg-new-search', function () {
            clearTimeout( newSearchTimer );
            var q = $( this ).val();
            newSearchTimer = setTimeout( function () {
                msgPost( 'cugu_search_members_msg', { q: q, conversation_id: 0 }, function ( res ) {
                    if ( ! res.success ) return;
                    var html = '';
                    res.data.forEach( function ( u ) {
                        if ( newSelectedIds.indexOf( u.id ) !== -1 ) return;
                        html += '<div class="cugu-msg-search-result" data-id="' + u.id + '" data-name="' + $('<span>').text(u.name).html() + '">'
                            + $('<span>').text( u.name ).html()
                            + ' <small>' + $('<span>').text( u.location || u.type ).html() + '</small>'
                            + '</div>';
                    } );
                    $( '#cugu-msg-new-results' ).html( html || '<div class="cugu-msg-no-results">No members found.</div>' );
                } );
            }, 300 );
        } );

        $( document ).on( 'click', '#cugu-msg-new-results .cugu-msg-search-result', function () {
            var uid  = $( this ).data( 'id' );
            var name = $( this ).data( 'name' );
            newSelectedIds.push( uid );
            $( this ).remove();
            $( '#cugu-msg-new-selected' ).append(
                '<span class="cugu-msg-selected-chip" data-id="' + uid + '">'
                + name + ' <button class="cugu-msg-chip-remove" data-id="' + uid + '">✕</button></span>'
            );
        } );

        $( document ).on( 'click', '.cugu-msg-chip-remove', function () {
            var uid = $( this ).data( 'id' );
            newSelectedIds = newSelectedIds.filter( function ( id ) { return id !== uid; } );
            $( this ).closest( '.cugu-msg-selected-chip' ).remove();
        } );

        $( document ).on( 'click', '#cugu-msg-new-start', function () {
            if ( ! newSelectedIds.length ) {
                $( '#cugu-msg-new-error' ).text( 'Please select at least one member.' ).show();
                return;
            }
            msgPost( 'cugu_new_conversation', { recipients: newSelectedIds }, function ( res ) {
                if ( res.success ) {
                    $( '#cugu-msg-new-modal' ).hide();
                    loadConvList();
                    openConversation( res.data.conversation_id );
                } else {
                    $( '#cugu-msg-new-error' ).text( ( res.data && res.data.message ) || 'Error.' ).show();
                }
            } );
        } );

        /* ── Initialise ───────────────────────────── */
        loadConvList();

        /* Pre-open conversation from ?new_with or ?conversation param */
        if ( msgNewWith ) {
            msgPost( 'cugu_new_conversation', { recipients: [ msgNewWith ] }, function ( res ) {
                if ( res.success ) {
                    loadConvList();
                    openConversation( res.data.conversation_id );
                }
            } );
        } else if ( msgOpenConv ) {
            openConversation( msgOpenConv );
        }

        /* ── Policy bar dismiss ───────────────────── */
        if ( sessionStorage.getItem( 'cugu_msg_policy_dismissed' ) ) {
            $( '#cugu-msg-policy-bar' ).hide();
        }
        $( document ).on( 'click', '#cugu-msg-policy-dismiss', function () {
            $( '#cugu-msg-policy-bar' ).slideUp( 200 );
            sessionStorage.setItem( 'cugu_msg_policy_dismissed', '1' );
        } );

    } /* end if $msgWrap */

    /* ═══════════════════════════════════════════════
       MY PAGE — individual member hub
    ═══════════════════════════════════════════════ */
    if ( $( '.cugu-my-page-wrap' ).length ) {
        var mpAjax  = $( '.cugu-my-page-wrap' ).data( 'ajaxurl' );
        var mpNonce = $( '.cugu-my-page-wrap' ).data( 'nonce' );

        /* About form */
        $( document ).on( 'submit', '#cugu-mypage-about-form', function ( e ) {
            e.preventDefault();
            var fd = new FormData( this );
            fd.append( 'action', 'cugu_save_individual_settings' );
            fd.append( 'nonce',  mpNonce );
            var $btn = $( this ).find( 'button[type="submit"]' );
            $btn.prop( 'disabled', true ).text( 'Saving…' );
            $.ajax( { url: mpAjax, type: 'POST', data: fd, processData: false, contentType: false,
                success: function ( res ) {
                    showMsg( '#cugu-mypage-about-msg', res.success ? 'success' : 'error',
                        ( res.data && res.data.message ) || ( res.success ? 'Saved!' : 'Error.' ) );
                    $btn.prop( 'disabled', false ).text( 'Save About Me' );
                }
            } );
        } );

        /* Settings form */
        $( document ).on( 'submit', '#cugu-mypage-settings-form', function ( e ) {
            e.preventDefault();
            var fd = new FormData( this );
            fd.append( 'action', 'cugu_save_individual_settings' );
            fd.append( 'nonce',  mpNonce );
            var $btn = $( this ).find( 'button[type="submit"]' );
            $btn.prop( 'disabled', true ).text( 'Saving…' );
            $.ajax( { url: mpAjax, type: 'POST', data: fd, processData: false, contentType: false,
                success: function ( res ) {
                    showMsg( '#cugu-mypage-settings-msg', res.success ? 'success' : 'error',
                        ( res.data && res.data.message ) || ( res.success ? 'Saved!' : 'Error.' ) );
                    $btn.prop( 'disabled', false ).text( 'Save Details' );
                }
            } );
        } );

        /* AOF form */
        $( document ).on( 'submit', '#cugu-mypage-aof-form', function ( e ) {
            e.preventDefault();
            var checked = [];
            $( this ).find( 'input[name="areas_of_focus[]"]:checked' ).each( function () {
                checked.push( $( this ).val() );
            } );
            if ( ! checked.length ) {
                showMsg( '#cugu-mypage-aof-msg', 'error', 'Please select at least one area of focus.' );
                return;
            }
            $.post( mpAjax, { action: 'cugu_save_aof', nonce: mpNonce, areas_of_focus: checked },
                function ( res ) {
                    showMsg( '#cugu-mypage-aof-msg', res.success ? 'success' : 'error',
                        ( res.data && res.data.message ) || ( res.success ? 'Saved!' : 'Error.' ) );
                } );
        } );

        /* Email preferences — My Page */
        $( document ).on( 'submit', '#cugu-mypage-email-form', function ( e ) {
            e.preventDefault();
            var subscribed = $( this ).find( 'input[name="email_subscribed"]' ).is( ':checked' ) ? 1 : 0;
            $.post( mpAjax, { action: 'cugu_save_email_pref', nonce: mpNonce, email_subscribed: subscribed },
                function ( res ) {
                    showMsg( '#cugu-mypage-email-msg', res.success ? 'success' : 'error',
                        ( res.data && res.data.message ) || ( res.success ? 'Saved!' : 'Error.' ) );
                } );
        } );

        /* Delete account */
        $( document ).on( 'click', '#cugu-mypage-delete-btn', function () {
            var confirm_name = $( '#cugu-mypage-delete-confirm' ).val().trim();
            if ( ! confirm_name ) {
                showMsg( '#cugu-mypage-delete-msg', 'error', 'Please type your name to confirm.' );
                return;
            }
            $( this ).prop( 'disabled', true ).text( 'Deleting…' );
            $.post( mpAjax, {
                action:       'cugu_delete_account',
                nonce:        mpNonce,
                confirm_name: confirm_name,
            }, function ( res ) {
                if ( res.success ) {
                    showMsg( '#cugu-mypage-delete-msg', 'success', res.data.message + ' Redirecting…' );
                    setTimeout( function () { window.location.href = res.data.redirect; }, 2000 );
                } else {
                    showMsg( '#cugu-mypage-delete-msg', 'error', ( res.data && res.data.message ) || 'Error.' );
                    $( '#cugu-mypage-delete-btn' ).prop( 'disabled', false ).text( 'Delete My Account' );
                }
            } );
        } );
    }

    /* ═══════════════════════════════════════════════
       MY ORGS — full management hub
    ═══════════════════════════════════════════════ */

    var $myOrgsWrap = $( '.cugu-my-orgs-wrap' );
    if ( $myOrgsWrap.length ) {

        var myOrgsAjax  = $myOrgsWrap.data( 'ajaxurl' );
        var myOrgsNonce = $myOrgsWrap.data( 'nonce' );
        var moQuills    = {}; /* orgId → Quill instance */

        /* ── Email preferences ─────────────────────── */
        $( document ).on( 'submit', '.cugu-email-pref-form', function ( e ) {
            e.preventDefault();
            var orgId      = $( this ).data( 'org' );
            var subscribed = $( this ).find( 'input[name="email_subscribed"]' ).is( ':checked' ) ? 1 : 0;
            $.post( cuguAjax.ajaxurl, {
                action:          'cugu_save_email_pref',
                nonce:           cuguAjax.nonce,
                org_user_id:     orgId,
                email_subscribed: subscribed,
            }, function ( res ) {
                showMsg( '#cugu-email-pref-msg-' + orgId, res.success ? 'success' : 'error',
                    ( res.data && res.data.message ) || ( res.success ? 'Saved!' : 'Error.' ) );
            } );
        } );

        /* ── Delete Organisation ───────────────────── */
        $( document ).on( 'click', '.cugu-delete-org-btn', function () {
            var orgId   = $( this ).data( 'org' );
            var confirm_name = $( '.cugu-delete-org-confirm[data-org="' + orgId + '"]' ).val().trim();
            if ( ! confirm_name ) {
                showMsg( '#cugu-delete-org-msg-' + orgId, 'error', 'Please type the organisation name to confirm.' );
                return;
            }
            var $btn = $( this ).prop( 'disabled', true ).text( 'Deleting…' );
            $.post( myOrgsAjax, {
                action:       'cugu_delete_org',
                nonce:        myOrgsNonce,
                org_user_id:  orgId,
                confirm_name: confirm_name,
            }, function ( res ) {
                if ( res.success ) {
                    showMsg( '#cugu-delete-org-msg-' + orgId, 'success', res.data.message + ' Reloading…' );
                    setTimeout( function () { location.reload(); }, 2000 );
                } else {
                    showMsg( '#cugu-delete-org-msg-' + orgId, 'error', ( res.data && res.data.message ) || 'Error.' );
                    $btn.prop( 'disabled', false ).text( 'Delete Organisation' );
                }
            } );
        } );

        /* ── Add Org toggle ────────────────────────── */
        $( document ).on( 'click', '#cugu-add-org-trigger', function () {
            $( '#cugu-add-org-wrap' ).slideToggle( 250 );
        } );
        $( document ).on( 'click', '#cugu-add-org-cancel', function () {
            $( '#cugu-add-org-wrap' ).slideUp( 250 );
        } );
        $( document ).on( 'change', '.cugu-add-org-type-sel', function () {
            $( '#add-f-other-type' ).toggle( $( this ).val() === 'Other' );
        } );

        /* ── Org tab switching ─────────────────────── */
        $( document ).on( 'click', '.cugu-org-tab', function () {
            var orgId = $( this ).data( 'org' );
            $( '.cugu-org-tab' ).removeClass( 'active' ).attr( 'aria-selected', 'false' );
            $( this ).addClass( 'active' ).attr( 'aria-selected', 'true' );
            $( '.cugu-org-panel' ).hide();
            $( '.cugu-org-panel[data-org="' + orgId + '"]' ).show();
            /* Init Quill for this org's updates tab */
            setTimeout( function () { moInitQuill( orgId ); }, 50 );
        } );

        /* ── Sub-tab switching (scoped to panel) ──── */
        $( document ).on( 'click', '.cugu-tab-btn', function () {
            var tab    = $( this ).data( 'tab' );
            var $panel = $( this ).closest( '.cugu-org-panel' );
            var orgId  = $panel.data( 'org' );
            $panel.find( '.cugu-tab-btn' ).removeClass( 'active' ).attr( 'aria-selected', 'false' );
            $( this ).addClass( 'active' ).attr( 'aria-selected', 'true' );
            $panel.find( '.cugu-tab-pane' ).hide();
            $panel.find( '#cugu-tab-' + tab ).show();
            if ( tab === 'updates-' + orgId ) setTimeout( function () { moInitQuill( orgId ); }, 50 );
        } );

        /* ── Quill per org ─────────────────────────── */
        function moInitQuill( orgId ) {
            if ( moQuills[ orgId ] || typeof Quill === 'undefined' ) return;
            var toolbar  = document.getElementById( 'cugu-qtoolbar-' + orgId );
            var editorEl = document.getElementById( 'cugu-qeditor-' + orgId );
            if ( ! toolbar || ! editorEl ) return;
            moQuills[ orgId ] = new Quill( editorEl, {
                theme: 'snow',
                modules: {
                    toolbar: {
                        container: toolbar,
                        handlers: {
                            image: function () {
                                var q    = moQuills[ orgId ];
                                var inp  = document.createElement( 'input' );
                                inp.setAttribute( 'type', 'file' );
                                inp.setAttribute( 'accept', 'image/*' );
                                inp.click();
                                inp.onchange = function () {
                                    var file = inp.files[0];
                                    if ( ! file ) return;
                                    if ( file.size > 4194304 ) { alert( 'Image must be under 4 MB.' ); return; }
                                    var fd = new FormData();
                                    fd.append( 'action', 'cugu_upload_update_image' );
                                    fd.append( 'nonce', cuguAjax.nonce );
                                    fd.append( 'image', file );
                                    $.ajax( { url: cuguAjax.ajaxurl, type: 'POST', data: fd, processData: false, contentType: false,
                                        success: function ( res ) {
                                            if ( res.success && res.data.url ) {
                                                var range = q.getSelection( true );
                                                q.insertEmbed( range.index, 'image', res.data.url, 'user' );
                                                q.setSelection( range.index + 1 );
                                            } else { alert( ( res.data && res.data.message ) || 'Upload failed.' ); }
                                        }
                                    } );
                                };
                            }
                        }
                    }
                },
                placeholder: 'Write your update…'
            } );
        }

        /* Init Quill for the active org on load */
        var activeOrgId = parseInt( $myOrgsWrap.data( 'active-org' ), 10 ) || 0;
        var $firstPanel = activeOrgId
            ? $( '.cugu-org-panel[data-org="' + activeOrgId + '"]' )
            : $( '.cugu-org-panel.active' );
        if ( $firstPanel.length ) moInitQuill( $firstPanel.data( 'org' ) );

        /* ── Post Update ───────────────────────────── */
        /* Featured image preview — My Orgs */
        $( document ).on( 'change', '.cugu-update-image-mo', function () {
            var file     = this.files[0];
            var $preview = $( this ).closest( 'form' ).find( '.cugu-update-image-preview-mo' );
            if ( ! file ) { $preview.empty(); return; }
            var reader = new FileReader();
            reader.onload = function ( e ) {
                $preview.html( '<img src="' + e.target.result + '" style="max-width:200px;max-height:120px;border-radius:6px;border:1px solid #dde8e3">' );
            };
            reader.readAsDataURL( file );
        } );

        $( document ).on( 'submit', '.cugu-update-form-mo', function ( e ) {
            e.preventDefault();
            var $form   = $( this );
            var orgId   = $form.data( 'org' );
            var title   = $form.find( '.cugu-update-title-mo' ).val().trim();
            var postId  = $form.find( '.cugu-update-post-id-mo' ).val();
            var q       = moQuills[ orgId ];
            var content = q ? q.root.innerHTML.trim() : '';
            if ( content === '<p><br></p>' ) content = '';
            if ( ! title )   { showMsg( '#cugu-upd-msg-' + orgId, 'error', 'Please enter a title.' ); return; }
            if ( ! content ) { showMsg( '#cugu-upd-msg-' + orgId, 'error', 'Please write something in the body.' ); return; }
            $form.find( '.cugu-update-content-mo' ).val( content );
            var fd   = new FormData( $form[0] );
            fd.append( 'action', 'cugu_post_update' );
            fd.append( 'nonce',  cuguAjax.nonce );
            var $btn = $form.find( '.cugu-update-submit-mo' );
            var origText = $btn.text();
            $btn.prop( 'disabled', true ).text( postId ? 'Saving…' : 'Posting…' );
            cuguGetRecaptchaToken( 'post_update' ).then( function ( token ) {
                fd.append( 'recaptcha_token', token );
                $.ajax( { url: cuguAjax.ajaxurl, type: 'POST', data: fd, processData: false, contentType: false,
                    success: function ( res ) {
                        if ( res.success ) {
                            showMsg( '#cugu-upd-msg-' + orgId, 'success', ( postId ? 'Update saved!' : 'Update posted!' ) + ' Reloading…' );
                            setTimeout( function () { location.reload(); }, 1600 );
                        } else {
                            showMsg( '#cugu-upd-msg-' + orgId, 'error', ( res.data && res.data.message ) || 'Error.' );
                            $btn.prop( 'disabled', false ).text( origText );
                        }
                    }
                } );
            } );
        } );

        /* ── About Us form ─────────────────────────── */
        $( document ).on( 'submit', '.cugu-about-form-mo', function ( e ) {
            e.preventDefault();
            var orgId = $( this ).data( 'org' );
            var fd    = new FormData( this );
            fd.append( 'action', 'cugu_save_settings' );
            fd.append( 'nonce',  cuguAjax.nonce );
            var $btn  = $( this ).find( 'button[type="submit"]' );
            $btn.prop( 'disabled', true ).text( 'Saving…' );
            $.ajax( { url: cuguAjax.ajaxurl, type: 'POST', data: fd, processData: false, contentType: false,
                success: function ( res ) {
                    showMsg( '#cugu-about-msg-' + orgId,
                        res.success ? 'success' : 'error',
                        ( res.data && res.data.message ) || ( res.success ? 'Saved!' : 'Error.' ) );
                    $btn.prop( 'disabled', false ).text( 'Save About Us' );
                }
            } );
        } );

        /* ── Settings form ─────────────────────────── */
        $( document ).on( 'submit', '.cugu-settings-form-mo', function ( e ) {
            e.preventDefault();
            var orgId = $( this ).data( 'org' );
            var fd    = new FormData( this );
            fd.append( 'action', 'cugu_save_settings' );
            fd.append( 'nonce',  cuguAjax.nonce );
            var $btn  = $( this ).find( 'button[type="submit"]' );
            $btn.prop( 'disabled', true ).text( 'Saving…' );
            $.ajax( { url: cuguAjax.ajaxurl, type: 'POST', data: fd, processData: false, contentType: false,
                success: function ( res ) {
                    showMsg( '#cugu-settings-msg-' + orgId,
                        res.success ? 'success' : 'error',
                        ( res.data && res.data.message ) || ( res.success ? 'Saved!' : 'Error.' ) );
                    $btn.prop( 'disabled', false ).text( 'Save Details' );
                }
            } );
        } );

        /* ── Areas of Focus form ───────────────────── */
        $( document ).on( 'submit', '.cugu-aof-form-mo', function ( e ) {
            e.preventDefault();
            var orgId   = $( this ).data( 'org' );
            var checked = [];
            $( this ).find( 'input[name="areas_of_focus[]"]:checked' ).each( function () { checked.push( $( this ).val() ); } );
            if ( ! checked.length ) { showMsg( '#cugu-aof-msg-' + orgId, 'error', 'Please select at least one area.' ); return; }
            $.post( cuguAjax.ajaxurl, { action: 'cugu_save_aof', nonce: cuguAjax.nonce, areas_of_focus: checked, org_user_id: orgId },
                function ( res ) {
                    showMsg( '#cugu-aof-msg-' + orgId, res.success ? 'success' : 'error',
                        ( res.data && res.data.message ) || ( res.success ? 'Saved!' : 'Error.' ) );
                } );
        } );

        /* ── Transfer form ─────────────────────────── */
        $( document ).on( 'submit', '.cugu-transfer-form-mo', function ( e ) {
            e.preventDefault();
            var orgId = $( this ).data( 'org' );
            var email = $( this ).find( '[name="transfer_email"]' ).val().trim();
            if ( ! email ) return;
            var $btn  = $( this ).find( 'button[type="submit"]' );
            $btn.prop( 'disabled', true ).text( 'Sending…' );
            $.post( myOrgsAjax, { action: 'cugu_request_transfer', nonce: myOrgsNonce, org_user_id: orgId, transfer_email: email },
                function ( res ) {
                    showMsg( '#cugu-transfer-msg-' + orgId, res.success ? 'success' : 'error',
                        ( res.data && res.data.message ) || ( res.success ? 'Request sent!' : 'Error.' ) );
                    $btn.prop( 'disabled', false ).text( 'Send Transfer Request' );
                } );
        } );

        /* ── Edit existing update ──────────────────── */
        $( document ).on( 'click', '.cugu-edit-update-mo', function () {
            var orgId   = $( this ).data( 'org' );
            var postId  = $( this ).data( 'post-id' );
            var title   = $( this ).data( 'title' );
            var rawHtml = $( this ).data( 'content' );
            var $panel  = $( '.cugu-org-panel[data-org="' + orgId + '"]' );

            /* Populate form */
            $panel.find( '.cugu-update-title-mo' ).val( title );
            $panel.find( '.cugu-update-post-id-mo' ).val( postId );
            $panel.find( '.cugu-update-submit-mo' ).text( 'Save Changes' );
            $panel.find( '.cugu-update-cancel-mo' ).show();

            /* Populate Quill */
            var q = moQuills[ orgId ] || moInitQuill( orgId );
            if ( q ) {
                q.root.innerHTML = rawHtml;
            }

            /* Scroll to form */
            $( 'html,body' ).animate( { scrollTop: $panel.find( '.cugu-post-form' ).offset().top - 80 }, 300 );
        } );

        /* ── Cancel edit ───────────────────────────── */
        $( document ).on( 'click', '.cugu-update-cancel-mo', function () {
            var $panel = $( this ).closest( '.cugu-org-panel' );
            var orgId  = $panel.data( 'org' );
            $panel.find( '.cugu-update-title-mo' ).val( '' );
            $panel.find( '.cugu-update-post-id-mo' ).val( '' );
            $panel.find( '.cugu-update-submit-mo' ).text( 'Post Update' );
            $( this ).hide();
            var q = moQuills[ orgId ];
            if ( q ) q.root.innerHTML = '';
        } );

        /* ── Doc upload ────────────────────────────── */
        $( document ).on( 'submit', '.cugu-doc-upload-form', function ( e ) {
            e.preventDefault();
            var orgId = $( this ).data( 'org' );
            var fd    = new FormData( this );
            fd.append( 'action', 'cugu_upload_org_doc' );
            fd.append( 'nonce',  cuguAjax.nonce );
            var $btn  = $( this ).find( 'button[type="submit"]' );
            $btn.prop( 'disabled', true ).text( 'Uploading…' );
            $.ajax( { url: cuguAjax.ajaxurl, type: 'POST', data: fd, processData: false, contentType: false,
                success: function ( res ) {
                    if ( res.success ) {
                        showMsg( '#cugu-doc-msg-' + orgId, 'success', 'Document uploaded!' );
                        setTimeout( function () { location.reload(); }, 1200 );
                    } else {
                        showMsg( '#cugu-doc-msg-' + orgId, 'error', ( res.data && res.data.message ) || 'Upload failed.' );
                        $btn.prop( 'disabled', false ).text( 'Upload Document' );
                    }
                }
            } );
        } );

        /* ── Doc delete ────────────────────────────── */
        $( document ).on( 'click', '.cugu-delete-doc-mo', function () {
            if ( ! confirm( 'Remove this document permanently?' ) ) return;
            var orgId  = $( this ).data( 'org' );
            var attId  = $( this ).data( 'att' );
            var $item  = $( this ).closest( '.cugu-doc-item' );
            $.post( cuguAjax.ajaxurl, { action: 'cugu_delete_org_doc', nonce: cuguAjax.nonce, org_user_id: orgId, att_id: attId },
                function ( res ) {
                    if ( res.success ) $item.fadeOut( 300, function () { $( this ).remove(); } );
                    else showMsg( '#cugu-doc-msg-' + orgId, 'error', 'Error removing document.' );
                } );
        } );

        /* ── Add Org form submit ────────────────────── */
        $( document ).on( 'submit', '#cugu-add-org-form', function ( e ) {
            e.preventDefault();
            $( '[id^="add-err-"]' ).text( '' );
            var aofChecked = $( this ).find( 'input[name="areas_of_focus[]"]:checked' ).length;
            if ( ! aofChecked ) {
                $( '#add-err-areas_of_focus' ).text( 'Please select at least one area of focus.' );
                $( 'html,body' ).animate( { scrollTop: $( '#add-err-areas_of_focus' ).offset().top - 90 }, 300 );
                return;
            }
            var fd   = new FormData( this );
            fd.append( 'action', 'cugu_add_org' );
            fd.append( 'nonce',  myOrgsNonce );
            var $btn = $( this ).find( 'button[type="submit"]' );
            $btn.prop( 'disabled', true ).text( 'Creating…' );
            $.ajax( { url: myOrgsAjax, type: 'POST', data: fd, processData: false, contentType: false,
                success: function ( res ) {
                    if ( res.success ) {
                        showMsg( '#cugu-add-org-msg', 'success', res.data.message + ' Reloading…' );
                        setTimeout( function () { location.reload(); }, 1800 );
                    } else {
                        if ( res.data && res.data.errors ) $.each( res.data.errors, function ( f, m ) { $( '#add-err-' + f ).text( m ); } );
                        showMsg( '#cugu-add-org-msg', 'error', ( res.data && res.data.message ) || 'Error.' );
                        $btn.prop( 'disabled', false ).text( 'Create Organisation' );
                    }
                }
            } );
        } );

    } /* end if $myOrgsWrap */



    /* ═══════════════════════════════════════════════
       POSTS ARCHIVE — [cugu_posts_archive]
    ═══════════════════════════════════════════════ */
    if ( $( '.cugu-archive-wrap' ).length ) {

        var $arcWrap   = $( '.cugu-archive-wrap' );
        var arcAjax    = $arcWrap.data( 'ajaxurl' );
        var arcPerPage = $arcWrap.data( 'per-page' ) || 12;
        var arcTeaser  = $arcWrap.data( 'teaser' ) === 1 || $arcWrap.data( 'teaser' ) === '1';
        var arcPage    = 1;
        var arcTotal   = 0;
        var arcPages   = 0;
        var arcTimer;

        function arcParams( page ) {
            return {
                action:   'cugu_archive_fetch',
                search:   ( $( '#cugu-arc-search' ).val()    || '' ).trim(),
                category: ( $( '#cugu-arc-category' ).val()  || '' ),
                tag:      ( $( '#cugu-arc-tag' ).val()        || '' ),
                page:     page || 1,
                per_page: arcPerPage,
            };
        }

        function arcRenderCard( p ) {
            var thumb = p.thumb
                ? '<div class="cugu-arc-card-img" style="background-image:url(\'' + p.thumb + '\')"></div>'
                : '<div class="cugu-arc-card-img cugu-arc-card-img-empty"></div>';
            return '<article class="cugu-arc-card">'
                + '<a href="' + p.url + '">' + thumb + '</a>'
                + '<div class="cugu-arc-card-body">'
                + '<span class="cugu-arc-card-meta">' + p.cat + ' · ' + p.author + ' · ' + p.date + '</span>'
                + '<h3 class="cugu-arc-card-title"><a href="' + p.url + '">' + p.title + '</a></h3>'
                + '<p class="cugu-arc-card-excerpt">' + p.excerpt + '</p>'
                + '<a href="' + p.url + '" class="cugu-arc-card-more">View update →</a>'
                + '</div>'
                + '</article>';
        }

        function arcFetch( append ) {
            if ( ! append ) {
                arcPage = 1;
                $( '#cugu-arc-results' ).html( '<div class="cugu-archive-loading">Loading…</div>' );
                $( '#cugu-arc-more-wrap' ).hide();
            }
            $.post( arcAjax, arcParams( arcPage ), function( res ) {
                if ( ! res.success ) return;
                arcTotal = res.data.total;
                arcPages = res.data.pages;

                /* Count line */
                var label = arcTotal === 1 ? '1 update found' : arcTotal + ' updates found';
                $( '#cugu-arc-count' ).text( label );

                if ( arcTotal === 0 ) {
                    $( '#cugu-arc-results' ).html( '<p class="cugu-archive-empty">No updates match your search. Try different filters or <button class="cugu-arc-inline-reset">reset</button>.</p>' );
                    return;
                }

                var html = '';
                res.data.posts.forEach( function( p ) { html += arcRenderCard( p ); } );

                if ( append ) {
                    $( '#cugu-arc-results' ).append( html );
                } else {
                    $( '#cugu-arc-results' ).html( html );
                }

                /* Load more button */
                if ( arcPage < arcPages ) {
                    $( '#cugu-arc-more-wrap' ).show();
                } else {
                    $( '#cugu-arc-more-wrap' ).hide();
                }
            } );
        }

        /* Initial load */
        arcFetch( false );

        /* Filter and load more — only in full mode */
        if ( ! arcTeaser ) {
            $( document ).on( 'input', '#cugu-arc-search', function() {
                clearTimeout( arcTimer );
                arcTimer = setTimeout( function() { arcFetch( false ); }, 400 );
            } );

            $( document ).on( 'change', '#cugu-arc-category, #cugu-arc-tag', function() {
                arcFetch( false );
            } );

            $( document ).on( 'click', '#cugu-arc-submit', function() {
                clearTimeout( arcTimer );
                arcFetch( false );
            } );

            $( document ).on( 'click', '#cugu-arc-reset, .cugu-arc-inline-reset', function() {
                $( '#cugu-arc-search' ).val( '' );
                $( '#cugu-arc-category' ).val( '' );
                $( '#cugu-arc-tag' ).val( '' );
                arcFetch( false );
            } );

            $( document ).on( 'click', '#cugu-arc-more', function() {
                arcPage++;
                arcFetch( true );
            } );
        }
    }


    /* ═══════════════════════════════════════════════
       ORG PAGE — NEWS TAB PAGINATED CARDS
    ═══════════════════════════════════════════════ */
    if ( $( '#cugu-news-grid' ).length ) {

        var $newsGrid  = $( '#cugu-news-grid' );
        var newsAjax   = $newsGrid.data( 'ajaxurl' );
        var newsNonce  = $newsGrid.data( 'nonce' );
        var newsOwner  = $newsGrid.data( 'owner' );
        var newsPage   = 1;
        var newsTotal  = 0;
        var newsPages  = 0;

        function newsRenderCard( p ) {
            var thumb = p.thumb
                ? '<a href="' + p.url + '" target="_blank"><div class="cugu-arc-card-img" style="background-image:url(\'' + p.thumb + '\')"></div></a>'
                : '';
            return '<article class="cugu-arc-card">'
                + thumb
                + '<div class="cugu-arc-card-body">'
                + '<span class="cugu-arc-card-meta">' + p.date + '</span>'
                + '<h3 class="cugu-arc-card-title"><a href="' + p.url + '" target="_blank">' + p.title + '</a></h3>'
                + '<p class="cugu-arc-card-excerpt">' + p.excerpt + '</p>'
                + '<a href="' + p.url + '" target="_blank" class="cugu-arc-card-more">View update →</a>'
                + '</div>'
                + '</article>';
        }

        function newsFetch( page ) {
            $newsGrid.find( '.cugu-news-cards' ).html( '<div class="cugu-archive-loading">Loading…</div>' );
            $.post( newsAjax, {
                action:   'cugu_org_news_fetch',
                nonce:    newsNonce,
                owner_id: newsOwner,
                page:     page,
            }, function( res ) {
                if ( ! res.success || ! res.data.posts.length ) {
                    $newsGrid.find( '.cugu-news-cards' ).html( '<p class="cugu-empty">No updates posted yet.</p>' );
                    $newsGrid.find( '.cugu-news-pagination' ).hide();
                    return;
                }

                newsTotal = res.data.total;
                newsPages = res.data.pages;
                newsPage  = res.data.page;

                var html = '';
                res.data.posts.forEach( function( p ) { html += newsRenderCard( p ); } );
                $newsGrid.find( '.cugu-news-cards' ).html( html );

                /* Pagination */
                var $pag  = $newsGrid.find( '.cugu-news-pagination' );
                var start = ( newsPage - 1 ) * 3 + 1;
                var end   = Math.min( newsPage * 3, newsTotal );
                $pag.find( '.cugu-news-pager' ).text( 'Showing ' + start + '–' + end + ' of ' + newsTotal );
                $pag.find( '.cugu-news-prev' ).prop( 'disabled', newsPage <= 1 );
                $pag.find( '.cugu-news-next' ).prop( 'disabled', newsPage >= newsPages );
                if ( newsTotal > 3 ) $pag.show(); else $pag.hide();
            } );
        }

        /* Initial load */
        newsFetch( 1 );

        /* Pagination buttons */
        $( document ).on( 'click', '.cugu-news-prev', function() {
            if ( newsPage > 1 ) newsFetch( newsPage - 1 );
        } );
        $( document ).on( 'click', '.cugu-news-next', function() {
            if ( newsPage < newsPages ) newsFetch( newsPage + 1 );
        } );
    }

    /* ═══════════════════════════════════════════════════════════════════
       ORG PAGE — OWNER / ADMIN MANAGEMENT FORMS
       Handles all owner-mode forms on the public org page when the
       viewer is the org owner or a WP admin (data-is-owner="1").
    ═══════════════════════════════════════════════════════════════════ */
    (function () {
        var $org = $( '.cugu-org[data-is-owner="1"]' );
        if ( ! $org.length ) return;

        var orgAjax  = $org.data( 'ajaxurl' );
        var orgNonce = $org.data( 'nonce' );
        var ownerId  = parseInt( $org.data( 'owner' ), 10 );

        /* ── Org type → "Other" field toggle in Settings ────────────── */
        $( document ).on( 'change', '#cugu-orgpage-org-type-select', function () {
            $( '#cugu-orgpage-org-type-other-field' ).toggle( $( this ).val() === 'Other' );
        } );

        /* ── About edit form ─────────────────────────────────────────── */
        $( document ).on( 'submit', '#cugu-orgpage-about-form', function ( e ) {
            e.preventDefault();
            var fd  = new FormData( this );
            fd.append( 'action', 'cugu_save_settings' );
            fd.append( 'nonce',  orgNonce );
            var $btn = $( this ).find( 'button[type="submit"]' );
            $btn.prop( 'disabled', true ).text( 'Saving…' );
            $.ajax( {
                url: orgAjax, type: 'POST', data: fd, processData: false, contentType: false,
                success: function ( res ) {
                    showMsg( '#cugu-orgpage-about-msg',
                        res.success ? 'success' : 'error',
                        ( res.data && res.data.message ) || ( res.success ? 'Saved!' : 'Error saving.' ) );
                    $btn.prop( 'disabled', false ).text( 'Save About Us' );
                }
            } );
        } );

        /* ── Settings form ───────────────────────────────────────────── */
        $( document ).on( 'submit', '#cugu-orgpage-settings-form', function ( e ) {
            e.preventDefault();
            var fd  = new FormData( this );
            fd.append( 'action', 'cugu_save_settings' );
            fd.append( 'nonce',  orgNonce );
            var $btn = $( this ).find( 'button[type="submit"]' );
            $btn.prop( 'disabled', true ).text( 'Saving…' );
            $.ajax( {
                url: orgAjax, type: 'POST', data: fd, processData: false, contentType: false,
                success: function ( res ) {
                    showMsg( '#cugu-orgpage-settings-msg',
                        res.success ? 'success' : 'error',
                        ( res.data && res.data.message ) || ( res.success ? 'Saved!' : 'Error saving.' ) );
                    $btn.prop( 'disabled', false ).text( 'Save Settings' );
                }
            } );
        } );

        /* ── Doc upload ──────────────────────────────────────────────── */
        $( document ).on( 'submit', '#cugu-orgpage-doc-upload-form', function ( e ) {
            e.preventDefault();
            var fd  = new FormData( this );
            fd.append( 'action', 'cugu_upload_org_doc' );
            fd.append( 'nonce',  orgNonce );
            var $btn = $( this ).find( 'button[type="submit"]' );
            $btn.prop( 'disabled', true ).text( 'Uploading…' );
            $.ajax( {
                url: orgAjax, type: 'POST', data: fd, processData: false, contentType: false,
                success: function ( res ) {
                    if ( res.success ) {
                        showMsg( '#cugu-orgpage-doc-msg', 'success', 'Document uploaded!' );
                        var ext   = res.data.url ? res.data.url.split( '.' ).pop().toLowerCase() : '';
                        var icons = { pdf:'📕', doc:'📘', docx:'📘', ppt:'📙', pptx:'📙',
                                      xls:'📗', xlsx:'📗', jpg:'🖼', jpeg:'🖼', png:'🖼' };
                        var icon  = icons[ ext ] || '📄';
                        var label = res.data.title || res.data.url.split( '/' ).pop();
                        var row   = '<div class="cugu-doc-row" data-id="' + res.data.att_id + '">'
                            + '<span class="cugu-doc-icon">' + icon + '</span>'
                            + '<a href="' + $( '<span>' ).text( res.data.url ).html() + '" target="_blank" class="cugu-doc-name">'
                            + $( '<span>' ).text( label ).html() + '</a>'
                            + '<button class="cugu-btn-danger" onclick="cuguOrgPageDeleteDoc('
                            + res.data.att_id + ',' + ownerId + ',this)">Delete</button>'
                            + '</div>';
                        $( '#cugu-docs-list .cugu-empty' ).remove();
                        $( '#cugu-docs-list' ).append( row );
                        $( '#cugu-orgpage-doc-upload-form' )[ 0 ].reset();
                    } else {
                        showMsg( '#cugu-orgpage-doc-msg', 'error',
                            ( res.data && res.data.message ) || 'Upload failed.' );
                    }
                    $btn.prop( 'disabled', false ).text( 'Upload' );
                }
            } );
        } );

        /* ── Doc delete (exposed globally for onclick attributes) ────── */
        window.cuguOrgPageDeleteDoc = function ( attId, orgUserId, btn ) {
            if ( ! confirm( 'Delete this document?' ) ) return;
            $.post( orgAjax, {
                action:      'cugu_delete_org_doc',
                nonce:       orgNonce,
                org_user_id: orgUserId,
                att_id:      attId,
            }, function ( res ) {
                if ( res.success ) {
                    $( btn ).closest( '.cugu-doc-row' ).fadeOut( 300, function () { $( this ).remove(); } );
                } else {
                    alert( ( res.data && res.data.message ) || 'Could not delete document.' );
                }
            } );
        };

        /* ── Email preferences ───────────────────────────────────────── */
        $( document ).on( 'submit', '#cugu-orgpage-email-form', function ( e ) {
            e.preventDefault();
            var subscribed = $( this ).find( 'input[name="email_subscribed"]' ).is( ':checked' ) ? 1 : 0;
            var $btn = $( this ).find( 'button[type="submit"]' );
            $btn.prop( 'disabled', true );
            $.post( orgAjax, {
                action:           'cugu_save_email_pref',
                nonce:            orgNonce,
                org_user_id:      ownerId,
                email_subscribed: subscribed,
            }, function ( res ) {
                showMsg( '#cugu-orgpage-email-msg',
                    res.success ? 'success' : 'error',
                    ( res.data && res.data.message ) || ( res.success ? 'Preferences saved.' : 'Error saving.' ) );
                $btn.prop( 'disabled', false );
            } );
        } );

        /* ── Transfer ownership ──────────────────────────────────────── */
        $( document ).on( 'submit', '#cugu-orgpage-transfer-form', function ( e ) {
            e.preventDefault();
            var email = $( this ).find( '[name="transfer_email"]' ).val().trim();
            if ( ! email ) return;
            var $btn = $( this ).find( 'button[type="submit"]' );
            $btn.prop( 'disabled', true ).text( 'Sending…' );
            $.post( orgAjax, {
                action:         'cugu_request_transfer',
                nonce:          orgNonce,
                org_user_id:    ownerId,
                transfer_email: email,
            }, function ( res ) {
                showMsg( '#cugu-orgpage-transfer-msg',
                    res.success ? 'success' : 'error',
                    ( res.data && res.data.message ) || ( res.success ? 'Request sent!' : 'Error.' ) );
                $btn.prop( 'disabled', false ).text( 'Send Transfer Request' );
            } );
        } );

        /* ── Delete organisation ─────────────────────────────────────── */
        $( document ).on( 'click', '#cugu-orgpage-delete-btn', function () {
            var confirmName = $( '#cugu-orgpage-delete-confirm' ).val().trim();
            var orgName     = $( this ).data( 'org-name' );
            if ( ! confirmName ) {
                showMsg( '#cugu-orgpage-delete-msg', 'error', 'Please type the organisation name to confirm.' );
                return;
            }
            var $btn = $( this ).prop( 'disabled', true ).text( 'Deleting…' );
            $.post( orgAjax, {
                action:       'cugu_delete_org',
                nonce:        orgNonce,
                org_user_id:  ownerId,
                confirm_name: confirmName,
            }, function ( res ) {
                if ( res.success ) {
                    showMsg( '#cugu-orgpage-delete-msg', 'success',
                        ( res.data && res.data.message ) + ' Redirecting…' );
                    setTimeout( function () { window.location.href = '/'; }, 2000 );
                } else {
                    showMsg( '#cugu-orgpage-delete-msg', 'error',
                        ( res.data && res.data.message ) || 'Could not delete.' );
                    $btn.prop( 'disabled', false ).text( 'Delete Organisation' );
                }
            } );
        } );

    })();

})(jQuery);
