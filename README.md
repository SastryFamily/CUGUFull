# CUGU Alliance Members — WordPress Plugin

**Plugin slug:** `cleanupgreenup-members`
**Current version:** 1.2.20
**Platform:** WordPress 6.x · PHP 8.x · MySQL 8.x
**Hosting:** Hostinger (LiteSpeed) · hPanel
**Theme:** Astra Pro + Spectra page builder
**Site:** [cleanupgreenup.org](https://cleanupgreenup.org)

---

## Overview

The operational backbone of **The CleanUp GreenUp Alliance India** — a platform connecting volunteer individuals, NGOs, informal communities, social enterprises and CSR arms across India for environmental clean-up activities.

The plugin manages the full member lifecycle: registration, public organisation pages, a member directory, a messaging system, email notifications, and admin tooling — all without any third-party membership plugin dependency.

---

## Requirements

| Requirement | Detail |
|---|---|
| Three user types | WP admins · org-type subscribers (`org_owner` role) · individual subscribers |
| Organisation pages | Public-facing page per org with tabs: About, Links, Join, Donate, News, Docs |
| Owner/admin editing | Owners and WP admins see the same tabs as visitors + a Settings tab with inline editing |
| Member directory | Searchable/filterable directory of all active members |
| Messaging | Member-to-member and group messaging with thread management |
| Notifications | Transactional emails for registration, new org joins, messaging events, archive/delete |
| Admin tooling | Admin panel: Entries, Members, Messages, Logs, Email Logs, Settings, Diagnostics |
| Org ownership | Admins can create orgs on behalf of users and transfer ownership via dropdown UI |
| reCAPTCHA v3 | Spam protection on registration and contact forms |
| Email logging | All outbound emails logged with event type, recipient, subject, timestamp |

---

## Technical Stack

- **WordPress** hooks and shortcodes (no REST API dependency for core features)
- **WP Ajax** for all dynamic operations (messaging, search, settings save, doc upload)
- **Quill.js** rich text editor for org updates
- **WP Mail SMTP** for transactional email delivery
- **WP Cron** for messaging thread archiving and deletion
- **Custom DB tables** for messaging (conversations, messages, members, attachments, reads)
- **WordPress user meta** as the primary data store for member and org profiles
- **WordPress custom taxonomies** (`cugu_organisation`, `cugu_location`) for update posts

---

## Plugin Architecture

```
cleanupgreenup-members/
├── cleanupgreenup-members.php   Main plugin file: constants, includes, activation,
│                                 cron, global helper functions
├── assets/
│   ├── cugu-script.js           All front-end JavaScript (~2100 lines)
│   ├── cugu-style.css           All front-end CSS
│   └── cugu-admin.css           Admin panel CSS
├── includes/
│   ├── class-cugu-admin.php     WP admin panel (Entries, Members, Logs, Settings,
│   │                             Email Logs, Diagnostics, Set Owner form)
│   ├── class-cugu-page.php      [cugu_org_page] shortcode, all org-page AJAX handlers
│   │                             (save settings, post update, upload doc, delete org, AOF)
│   ├── class-cugu-my-orgs.php   [cugu_my_orgs] shortcode — multi-org hub for owners
│   ├── class-cugu-my-page.php   [cugu_my_page] shortcode — individual member hub
│   ├── class-cugu-form.php      [cugu_registration_form] shortcode + AJAX handler
│   ├── class-cugu-email.php     All outbound email logic, hooks into WP actions
│   ├── class-cugu-directory.php [cugu_directory] shortcode — member search/filter
│   ├── class-cugu-messaging.php [cugu_messaging] shortcode + all messaging AJAX handlers
│   ├── class-cugu-archive.php   [cugu_archive] shortcode — org updates archive/feed
│   ├── class-cugu-login.php     [cugu_login] shortcode — custom login form
│   ├── class-cugu-profile.php   Social login profile completion flow
│   └── class-cugu-recaptcha.php reCAPTCHA v3 integration
└── templates/
    ├── org-page.php             Public org page (visitors) + owner/admin inline editing
    ├── my-orgs.php              Owner multi-org management hub
    ├── my-page.php              Individual member hub
    ├── form.php                 3-step registration form
    ├── directory.php            Member directory template
    ├── messaging.php            Messaging UI template
    ├── login.php                Login form template
    └── complete-profile.php     Social login profile completion template
```

---

## Key Features

### Organisation Pages
Each org gets a WordPress page with shortcode `[cugu_org_page]`. Tabs (About · Links · Join · Donate · News · Docs) are identical for visitors and owners. Owners and WP admins additionally see a **Settings** tab with full inline editing including: org details, logo, public contact email, areas of focus, all links, email preferences, ownership transfer, and deletion. The owner redirect to My Orgs was removed in v1.2.10 so owners see the same page as visitors.

### Ownership Model
- Self-registered orgs: the registrant's WP account IS the org account
- Admin-created orgs: a separate internal WP user account is created for the org; `cugu_managed_by` user meta points to the managing admin
- `cugu_user_owns_org($user_id, $org_user_id)` is the single authority function used across all permission checks

### Messaging System
- Custom DB tables (not WP posts)
- Poll-based real-time update (configurable interval)
- Group threads with add/leave/rename
- File and image attachments
- Thread archiving (configurable months) and permanent deletion via WP Cron
- Notifications: first message → "new conversation" email; subsequent messages → only if thread dormant >24h; archive/delete → participants and admin notified

### Email Notifications
All emails go through `cugu_log_email()` for audit logging. Event types:

| Event | Trigger |
|---|---|
| `registration` | New member welcome email |
| `registration_admin` | Admin notified of new registration |
| `new_org_notification` | All members notified when a new org joins |
| `msg_new_conversation` | Recipients notified of first message in a thread |
| `msg_dormant_resume` | Recipients notified when a thread resumes after 24h+ dormancy |
| `msg_archived` | Participants notified when a thread is auto-archived |
| `msg_deleted` | Participants notified before permanent thread deletion |
| `ownership_assigned` | New owner notified when org ownership is transferred |
| `ownership_assigned_admin` | Admin always notified of ownership changes |

### Admin Panel
Accessed at WP Admin → CUGU Alliance. Subpages:
- **Dashboard** — quick stats
- **Entries** — all member records with full edit, plus "Set / Transfer Org Owner" form
- **Members** — org member list with View/Edit links (Edit routes to Entries, not WP block editor)
- **Messages** — admin view of all conversations
- **Logs** — activity log
- **Email Logs** — transactional and update notification email log
- **Settings** — site-wide plugin config
- **Diagnostics** — system info

---

## Critical Patterns & Gotchas

| Pattern | Detail |
|---|---|
| `wp_update_post` ordering | Must come **after** all `update_user_meta` calls. Spectra's `save_post` hook can disrupt execution if called first, silently skipping meta saves. Fixed in `save_entry` and `handle_save_settings`. |
| Silent function deletion | `str_replace` operations that include a function declaration in `old_str` but omit it from `new_str` silently delete that function. Always run `php -l` before packaging. |
| `cugu_managed_by` | Set for admin-created orgs only. Self-registered orgs have no this meta; ownership is inferred from `user_id === org_user_id`. |
| Internal org emails | Admin-created org WP accounts have `user_email = org-XYZ@internal.cleanupgreenup.org`. All notification code skips these and uses `cugu_contact_email` instead. |
| `save_areas_of_focus` sentinel | A hidden `save_areas_of_focus=1` field tells `handle_save_settings` whether to update AOF, preventing accidental blanking from forms that don't include AOF checkboxes. |
| Email logging | Always call `cugu_log_email()` after `wp_mail()`. Direct `wp_mail()` calls without this appear to send but leave no audit trail. |
| `org_owner` role | Requires `edit_posts` capability so org users appear in the WP admin author dropdown. |
| `form.php` truncation | The template was truncated at the "Any other links" field in v1.2.0, removing the Back/Submit buttons and closing tags. Restored in v1.2.16. |
| PHP syntax checking | `php -l` is mandatory before every zip delivery. Past failures from function deletions and duplications caused site crashes. |

---

## Version History

| Version | Key changes |
|---|---|
| 1.2.8 | Fixed `save_entry` meta ordering bug; Members Edit link → CUGU Entries editor; admin CSS hook fix; `$int_email` undefined variable fix |
| 1.2.9 | Unified org page: owners see same tabs as visitors + Settings tab; `contact_email` editable; owner redirect removed; 3 missing AJAX actions registered; admin capability added to all AJAX handlers |
| 1.2.10 | Managed By column shows email for all orgs (not just admin-created); Email column → Contact Email; Updates count uses taxonomy query |
| 1.2.11 | Set/Transfer Org Owner form on Entries page with AJAX handler |
| 1.2.12 | Ownership change emails with admin notification; crash fix (duplicate method) |
| 1.2.13 | PHP parse error fix: `render_log_table` function declaration restored |
| 1.2.14 | WP admin always notified on ownership change regardless of notify checkbox |
| 1.2.15 | Ownership notification emails logged via `cugu_log_email` |
| 1.2.16 | `form.php` restored: Back button, Submit button, closing tags, `#cugu-success` div |
| 1.2.17 | New org join notifications sent to all active members, contact emails, and admin |
| 1.2.18 | Messaging notifications overhauled: first-message and 24h-dormancy events only; correct email addressing (skips internal addresses, includes contact email); admin copies on all events; archive/delete cron notifications added |
| 1.2.19 | Messaging second field replaced with alphabetical org combobox with in-browser progressive filtering |
| 1.2.20 | Group conversation hint added below org combobox |

---

## Development Workflow

After every change:

1. Make code changes in `/tmp/plugin_129/`
2. Run `php -l` on all modified PHP files
3. Run JS syntax check via Node: `node -e "new Function(require('fs').readFileSync('assets/cugu-script.js','utf8'))"`
4. Bump version in `cleanupgreenup-members.php` (header comment + `CUGU_VERSION` constant)
5. Package: `zip -rq cleanupgreenup-members-X_Y_Z.zip cleanupgreenup-members/`
6. Copy zip to `/mnt/user-data/outputs/` and present to user
7. Update `README.md` if features or architecture changed
8. Commit and push to GitHub:
   ```bash
   cd /tmp/plugin_129
   git add -A
   git commit -m "vX.Y.Z — description of changes"
   git push
   ```

---

*Maintained by The CleanUp GreenUp Alliance India · [cleanupgreenup.org](https://cleanupgreenup.org)*
