# Reference

## Trials

**Try for 14 days** sits next to Apply on every smaller-role recommendation, and on the review step. It gives the person the recommended role the same way Apply does, through the change log, so Undo works. Only accounts that are still in use can be tried (`role_right_sizer_trial_types`), and a person has one open trial at a time.

While a trial is open, only that person is watched, and only for refusals that mean something:

| What happened | Shown as |
| --- | --- |
| An admin screen the menu refused (`admin_page_access_denied`) | "Tried to open Plugins" |
| A `wp_die()` with a 401 or 403 after a capability check failed, in a page or an AJAX call | "Could not edit a page by another author" |
| A REST request that changes something and was answered 401 or 403 | "Could not create categories through the REST API", or the capability words when a check failed |

Menus that hide entries, checks that decide what to show, `GET` requests and an expired nonce are not walls. The same wall is grouped and counted ("3 times, last 2 hours ago"). Nothing is written while the request runs: the refusals are saved on `shutdown`.

At a wall the person sees "Your access was reduced 3 days ago as a trial. Ask for it back." with a **Request my access back** button. It emails whoever started the trial (or the site admin address for WP-CLI) once a day at most. The page also says when the trial ends and has a **Back** link, and the button returns the person to the screen they came from. REST errors carry the same sentence under `role_right_sizer_trial`, and the shared `axle_wall` data too: in the block editor and in wp-admin a refused request becomes a notice with a **Request my access back** button, which posts to `role-right-sizer/v1/trial/request-access` (it needs the person's REST nonce and an open trial of their own).

On **Users > Right-Sizer > Trials** you can restore the old role at any time, extend the trial, or make the smaller role permanent. Restore and Make permanent ask first, in place. When the time is up the person keeps the smaller role and the trial waits for a decision, and whoever started it gets an email. With the setting "Make the smaller role permanent" a trial that ended with no denials closes on its own. A trial with denials is never closed on its own. Undoing the change from the Changes tab also closes the trial. Site Health notes trials that wait for a decision.

## Access reviews

**Users > Right-Sizer > Reviews** is for the question an auditor asks: when did you last go through who has access, and what did you decide?

1. **Start a review.** It takes a snapshot of every account you may edit (`edit_user`): roles, last login and activity, the capabilities they used, and what Right-Sizer recommended at that moment. A name, a due date (14 days from now by default, `role_right_sizer_review_due_days`) and the people to tell are optional. Starting changes nothing. One review is open at a time. A site with more accounts than `role_right_sizer_review_limit` (5000) is refused, not cut short.
2. **Decide for each account.** Keep, Reduce to a role or Remove access. **Reduce to** lists only roles that grant fewer capabilities than the person has now, all of them ones they already have (the recommended role is preselected, otherwise nothing is), and the server refuses any other role, from the screen, WP-CLI or an ability, with an optional note. "Keep everyone not decided yet" marks the rest Keep. Decisions are saved with who made them and when, and several people can work on the same review. Your own account and accounts you may not change (`promote_user`) can only be kept.
3. **Finish.** Every account needs a decision. The screen first lists what finishing would change and what it would skip, with the capabilities each person loses. Finishing applies Reduce and Remove through the change log as one batch, with the same protections as Apply: never your own account, never the last administrator, never the exclude list, never more access than the person has now, and not someone on a trial. An account that cannot be changed is recorded with the reason and does not stop the others. **Undo all changes** puts the batch back; the evidence then says which changes were undone.
4. **Look at the keys.** Each account on the page with an application password or a login session is listed under **Application passwords and sessions**: name, when it was made, when it was last used and from which address. The list is read live. The review itself keeps only the counts, the last use and the last address for each account (`role_right_sizer_review_keys` turns that off). **Revoke application passwords** and **Sign out everywhere** delete them for good, only in an open review, never for your own account, and only for accounts you may change. It cannot be undone and the screen says so first. The change log gets a row without an Undo button, and the evidence says what was revoked, when and by whom.
5. **Export the evidence.** **Download CSV** has one row per account: roles at the review, recommendation, decision, note, who decided and when, the outcome, the roles after, the capabilities lost and the change number. **Open printable report** is a plain HTML page with the same, who started and finished the review, and counts. Use the browser's Print command to save it as a PDF. Both leave out accounts you may not edit and say how many.

An open review emails its reviewers a few days before the due date (`role_right_sizer_review_reminder_days`, 3) and again when it is overdue. Once `review_interval` days (90 by default, 0 for never, `role_right_sizer_review_interval_days`) have passed since the last finished review, an email goes to the site admin address once, and Site Health says a review is due. An open review past its date shows in Site Health too. Set the interval on the Settings tab or with `wp role-right-sizer settings --review-interval=60`.

Abilities and WP-CLI list and export reviews. Agents cannot start, decide or finish one.

## Why can't they?

Someone writes "I can't upload images" after a role change. **Check what Pat can do** (a row action on Users, a button on the profile, or `Users > Right-Sizer` with `view=check`) tries one admin screen or one REST route as Pat and says what stopped it.

- Not signed in as them. The request carries a logged-in cookie made for that one call. Its session token is destroyed right afterwards, whatever happens, and a signed probe cookie works once, for two minutes (`role_right_sizer_probe_ttl`), only for the person it names.
- Nothing is saved. A REST route is answered right after its permission check, so a `POST`, `PUT`, `PATCH` or `DELETE` creates, changes and deletes nothing. A screen is always loaded with `GET`. No page or response body ever reaches you, only allowed or refused, the capability, and the roles that have it.
- Only this site, only people you may edit. The target must be an admin file of this site (`upload.php`, `admin.php?page=my-plugin`) or a route of this site (`/wp/v2/media`). Files that act on a plain request (`admin-ajax.php`, `admin-post.php`, `update.php`, `export.php` and a few more) are refused (`role_right_sizer_probe_blocked_screens`). A screen is opened for real, as that person, with `GET`, so a plugin screen that changes data on a plain link with no nonce would run too. Add such a screen to the filter, with its query if it is only one screen of `admin.php` (`admin.php?page=my-plugin&action=delete`). It needs the Right-Sizer capability and `edit_user` for the person.
- The answer. Allowed, or refused with the capability, the roles that have it (smallest first) and every refused check. A screen the menu hides is refused with the capability its menu entry asks for. If WordPress refuses outright (`do_not_allow`), or no capability check failed, it says so and offers no fix.
- The smallest fix. Give that one capability to the person only, or add the smallest role that has it on top of their roles. You only get what you could give yourself: a capability you hold, a role WordPress lets you assign (`get_editable_roles()`), never your own account, never the exclude list, never someone on a role trial. Each fix asks first, goes through the change log (`fix_cap` or `fix_role`) and has Undo.

```sh
wp role-right-sizer access check pat --route=/wp/v2/media --method=POST [--format=json]
wp role-right-sizer access check pat --screen=plugins.php
wp role-right-sizer access fix pat --cap=upload_files [--dry-run] [--yes]
wp role-right-sizer access fix pat --role=author
```

The abilities `role-right-sizer/check-access` (read-only) and `role-right-sizer/give-access` do the same for agents. A site that cannot reach its own address from the server (some Docker setups) points the request somewhere that works with `role_right_sizer_probe_fetch_url` and `role_right_sizer_probe_request_args`.

## Usage recording

Everything is collected in memory during a request and written once, on `shutdown`. The same capability is written at most once an hour per user (`role_right_sizer_record_interval`), so a busy editor costs a few user meta writes an hour. Only capabilities the user really has are recorded, so a hook that fires for everyone cannot make a role look needed.

| Source | Counts as |
| --- | --- |
| Mapped hooks | The capability the event proves, worked out the way core's `map_meta_cap()` decides it. Editing someone else's published post is `edit_others_posts` and `edit_published_posts`; publishing is the post type's `publish_posts`. The full map is below |
| Admin screens | The capability the screen's menu entry needs, looked up in `$menu` and `$submenu` the way `user_can_access_admin_page()` does |
| REST API | Requests that change something (not `GET`, `HEAD` or `OPTIONS`) and succeed: every capability check that passed while the route's permission callback ran. Checks made while the response is built, such as which buttons the editor may show, are left out |
| Abilities | Every ability run, by name, on WordPress 6.9 and later |
| Axle Elevate | Access lent for a time (a role from Axle Elevate) is detected from Elevate's stored active elevations (`axle_elevate_active` user meta, or its `Active` class when loaded). What a person did with a capability they only had through the loan is kept apart, shown as "N capabilities through Elevate", and never counts towards a recommendation. A lent role is not counted as an administrator by the last-administrator guard, and changing the permanent role keeps the lent one |
| Logins and activity | The last login (network-wide) and the last logged-in request on the site, at most once an hour |

The default hook map:

| Hook | Capability |
| --- | --- |
| `transition_post_status` | the post type's `publish_posts`, when a post is published or scheduled |
| `save_post` | the post type's `edit_posts`, `edit_others_posts`, `edit_published_posts` or `edit_private_posts`, from the status before the save |
| `wp_trash_post`, `before_delete_post` | the post type's delete capabilities, the same way |
| `add_attachment` | `upload_files` |
| `activated_plugin`, `deactivated_plugin` | `activate_plugins` |
| `upgrader_process_complete` | `install_plugins`, `update_plugins`, `install_themes`, `update_themes`, `update_core` or `install_languages` |
| `switch_theme` | `switch_themes` |
| `user_register`, `profile_update`, `delete_user`, `remove_user_from_blog` | `create_users`, `edit_users`, `delete_users`, `remove_users`, when the account is someone else's |
| `set_user_role` | `promote_users`, when someone else's existing account changes role |
| `allowed_options` | the settings page capability (`manage_options` by default), on a save with a valid nonce |
| `created_term`, `edit_terms`, `pre_delete_term` | the taxonomy's edit or delete capability, mapped to primitives (`manage_categories` for categories and tags) |
| `transition_comment_status` | `moderate_comments` |
| `customize_save_after` | what `customize` maps to (`edit_theme_options`) |
| `export_wp` | `export` |
| `import_start` | `import` |
| `wp_update_nav_menu` | `edit_theme_options` |

## Recommendations

Recommendations stay hidden until tracking has run for the learning period (30 days). A capability counts as used if its last use is inside the window (90 days). Only users with a role that grants more than `read` are looked at.

- **Smaller role** (`downgrade`): the role with the fewest capabilities that covers everything the user used. It only counts roles whose capabilities the user already has, so a recommendation never gives more access, and a role without `read` never replaces one with it. Roles are compared by how many capabilities they grant; equal sizes keep the site's order.
- **Dormant** (`dormant`): no login or activity for 90 days. The recommendation is no role on this site, or the fallback role from the settings screen. A fallback role that gives more than the user has now is skipped.
- **Never logged in** (`never`): no login or activity since tracking began, or since the account was created if that was later, once the learning period has passed since then.
- **Unused capability on a role** (`unused_cap`): a capability a role grants that no user with that role used in the window. Core capabilities are never suggested, only the ones plugins and custom roles add. On top of that:
  - Protected roles are skipped: `administrator` and every role that grants `manage_options` (`role_right_sizer_protected_roles`). Plugins put their own screens behind capabilities on those roles, and removing one can lock every administrator out. Users with these roles still get a smaller role when they qualify.
  - A capability only counts once it has been on the role since the start of the window, or since tracking began if that is later, and for at least a whole learning period. One a plugin added last week never had the chance to be used. The capability history below records when each role gained each capability. A capability put back with Undo counts from that moment too, so a suggestion you undid does not come back for a whole window.
  - Each one says who it belongs to, when that can be told: the plugin that added it (read from the call stack when the role changed), a registered post type or taxonomy that checks it, or an active plugin whose folder name is in the capability name (`manage_woocommerce`). Filter it with `role_right_sizer_capability_owner`. The screen groups them by role and owner, and `apply --all` leaves the ones of an active owner alone unless you add `--include-plugin-caps`.

**Alerts.** Role Right-Sizer also notices when access grows without it: an account becomes an administrator (any role that can manage options), an account is given a capability of its own, or a role gains a capability. Each is an alert with who did it (a logged-in user, WP-CLI, a scheduled task or the plugin whose code made the change), one email per request to the site admin address, a note in Site Health and a card on the Changes tab. A new administrator can be put back to the roles the account had, through the change log, so Undo works. Not alerts: anything Role Right-Sizer itself applied or undid, anything Axle Elevate does, and capabilities a role gains while a plugin is activated, updated or installed. Alerts are kept for 90 days (`role_right_sizer_alert_keep_days`) and are part of the personal data exporter and eraser.

**Impact preview.** The confirmation step for a capability on a role opens a list of the people who have the role, when each last used the capability, and who would really lose it: people who hold it through another role or on their own account keep it. Use while Axle Elevate lent access is shown apart and never counts as use of the role. Only accounts you may edit are listed or counted, so the list never reveals who else exists. It stops at 500 people (`role_right_sizer_impact_limit`). `wp role-right-sizer impact <role> <capability>` prints the same list. It changes nothing.

Site Health only makes it a security recommendation when accounts have more access than they use. Leftover capabilities on roles are mentioned as housekeeping: a capability no code checks grants nothing. Capabilities of an active owner are not counted.

The screen also says how many accounts it did not check and why: accounts that have not logged in yet but are younger than the learning period are not flagged yet, and accounts with nothing beyond `read` have nothing to make smaller (`role_right_sizer_skipped_lines`).

Never touched: users and roles on the exclude list, super admins on multisite, your own account, and the last administrator (the last user with a role that grants `manage_options`). Capabilities granted straight to a user, not through a role, are left alone.

The report is built 100 users at a time. A build runs up to 20 batches in the request that asks for it and the rest through WP-Cron, and a daily event rebuilds it. Opening the screen rebuilds it when it is more than a day old.

## Hooks

| Hook | Type | Use |
| --- | --- | --- |
| `role_right_sizer_capability` | filter | `( string $capability )`. Who may open the screen, the CSV and the abilities. Default `promote_users`. Details about one account also need `edit_user` for that account, and changing it needs `edit_user` and `promote_user` for that account |
| `role_right_sizer_can_view_user` | filter | `( bool $allowed, int $user_id )`. Whether the current user may see capabilities, usage, changes and trials of an account. Default whether they may edit it. WP-CLI always may |
| `role_right_sizer_review_keys` | filter | `( bool $record )`. Whether a review records each account's application passwords and sessions when it starts. Default true |
| `role_right_sizer_keys_limit` | filter | `( int $limit )`. Most application passwords and sessions listed for one account. Default 20 |
| `role_right_sizer_keys_revoked` | action | `( array $change, array $entry, int $review_id )`. Application passwords or sessions were revoked during a review |
| `role_right_sizer_alert` | action | `( array $event )`. Access grew outside Role Right-Sizer and the alert was saved. `id`, `time`, `type` (`admin_gained`, `cap_gained`, `role_cap_gained`), `user_id`, `login`, `role`, `caps`, `before`, `by`, `source` |
| `role_right_sizer_alert_ignore` | filter | `( bool $ignore, array $event )`. Leave a change out of the alerts. Default true for Axle Elevate, false otherwise |
| `role_right_sizer_alert_recipients` | filter | `( string[] $emails )`. Who gets the email. Default the site admin email. Return an empty array to send none |
| `role_right_sizer_alert_keep_days` | filter | `( int $days )`. Days alerts are kept. Default 90 |
| `role_right_sizer_impact_limit` | filter | `( int $limit )`. Most people an impact preview lists for one role. Default 500 |
| `role_right_sizer_impact` | filter | `( array $result, string $role, string $cap )`. The impact preview before it is shown or returned |
| `role_right_sizer_can_edit_role_cap` | filter | `( bool $allowed, string $role, string $cap )`. Whether the current user may remove a capability from a role, or put it back with Undo. Default: they hold the capability or `manage_options`. WP-CLI always may |
| `role_right_sizer_hook_capability_map` | filter | `( array $map )`. Hook name => capability, list of capabilities, or a callable that gets the hook's arguments and returns capabilities. Read on `init` |
| `role_right_sizer_screen_capability` | filter | `( string $cap, WP_Screen\|null $screen )`. The capability an admin screen visit counts as. `''` records nothing |
| `role_right_sizer_ignored_capabilities` | filter | `( string[] $caps )`. Never counted as used, lost or unused. Default `exist` and `level_0` to `level_10` |
| `role_right_sizer_ignored_post_types` | filter | `( string[] $types )`. Post types whose saves and deletes are not recorded. Default revisions, oEmbed caches, changesets, privacy requests and menu items |
| `role_right_sizer_record_interval` | filter | `( int $seconds )`. How often the same capability is written for the same user. Default 3600, 0 to 604800 |
| `role_right_sizer_learning_days` | filter | `( int $days )`. Days of recording before recommendations show up. Default 30, 0 to 3650 |
| `role_right_sizer_window_days` | filter | `( int $days )`. How far back a capability counts as used. Default 90 |
| `role_right_sizer_dormant_days` | filter | `( int $days )`. Days without activity before an account is dormant. Default 90 |
| `role_right_sizer_dormant_action` | filter | `( string $action, WP_User $user )`. `remove` (no role on this site) or `fallback`. Anything else is `remove` |
| `role_right_sizer_fallback_role` | filter | `( string $role, WP_User $user )`. The role dormant accounts move to. A role that does not exist means no role |
| `role_right_sizer_reduce_roles` | filter | `( string[] $roles, WP_User $user )`. The roles an access review offers under Reduce to for a person. Only roles with fewer capabilities, all of them held now, survive whatever you return |
| `role_right_sizer_temporary_access` | filter | `( array $entries, int $user_id )`. Access lent for a time: entries with `kind` (`role`, `bundle`, `super_admin`), `role` and `expires`. Default Axle Elevate's active elevations. Lent roles do not count as administrator and their use is kept apart |
| `role_right_sizer_trial_wall_data` | filter | `( array $data, array\|null $trial )`. The `axle_wall` data of a refused REST request: `plugin`, `capability`, `message`, `action_label`, `request_route` |
| `role_right_sizer_can_probe` | filter | `( bool $allowed, int $user_id )`. Whether the current user may run "Why can't they?" for a person. Default whether they may edit the person. WP-CLI always may |
| `role_right_sizer_probe_ttl` | filter | `( int $seconds )`. How long the one-request cookie and session live. Default 120, 30 to 300 |
| `role_right_sizer_probe_blocked_screens` | filter | `( string[] $files )`. Admin files that cannot be loaded as another person. An entry with a query (`admin.php?page=my-plugin&action=delete`) blocks targets that start with it |
| `role_right_sizer_probe_presets` | filter | `( array $presets )`. The quick picks on the check form: `kind`, `target`, `method`, `label` |
| `role_right_sizer_probe_fetch_url` | filter | `( string $url, string $kind )`. Where the request goes, for a site that cannot reach its own address |
| `role_right_sizer_probe_request_args` | filter | `( array $args, string $kind )`. Arguments of that request, such as a Host header. The cookies cannot be changed |
| `role_right_sizer_fix_roles` | filter | `( string[] $roles )`. The roles "Why can't they?" offers to give. Roles the current user does not fully hold are dropped from the result whatever it holds |
| `role_right_sizer_probe_run` | action | `( array $result, int $user_id )`. A check ran: `verdict`, `status`, `cap`, `failed`, `about` |
| `role_right_sizer_candidate_roles` | filter | `( string[] $roles, WP_User $user )`. Roles that may be recommended for a user. Default every role |
| `role_right_sizer_excluded_users` | filter | `( int[] $user_ids )`. Users never to touch. Default the list on the settings screen |
| `role_right_sizer_excluded_roles` | filter | `( string[] $roles )`. Roles never to touch: their users keep them, and the role keeps its capabilities |
| `role_right_sizer_core_capabilities` | filter | `( string[] $caps )`. Capabilities never suggested for removal from a role. Default every capability core gives its own roles |
| `role_right_sizer_protected_roles` | filter | `( string[] $roles )`. Roles whose capabilities are never suggested for removal. Default `administrator` and every role that grants `manage_options`. Return fewer to have their unused capabilities listed too. Applying is checked against it again |
| `role_right_sizer_capability_owner` | filter | `( array\|null $owner, string $cap, string $role )`. Who a capability on a role belongs to: `name`, `active`, and optionally `type` and `id`. Return null when unknown. Active owners are marked and left out of `apply --all` |
| `role_right_sizer_skipped_lines` | filter | `( string[] $lines, array $report )`. The lines under the toolbar that say which accounts were not checked and why |
| `role_right_sizer_site_health_result` | filter | `( array $result )`. The Site Health result. A `status` other than good, recommended or critical is ignored |
| `role_right_sizer_recommendation` | filter | `( array $recommendation, WP_User $user )`. Return null to drop it, or change `proposed` to another role. The lost capabilities are worked out again, and the last administrator check still runs after it |
| `role_right_sizer_build_batch_size` | filter | `( int $size )`. Users per batch of the report build. Default 100, 10 to 500 |
| `role_right_sizer_log_size` | filter | `( int $size )`. Changes the log keeps. Default 500, 10 to 5000 |
| `role_right_sizer_trial_days` | filter | `( int $days )`. How long a trial lasts, and how many days an extension adds. Default 14, 1 to 365 |
| `role_right_sizer_trial_types` | filter | `( string[] $types )`. Recommendation types that can be tried first. Default `downgrade`. Others: `dormant`, `never` |
| `role_right_sizer_trial_end_action` | filter | `( string $action )`. What happens when a trial ends with no denials: `ask` (default) or `keep`. A trial with denials is never closed on its own |
| `role_right_sizer_review_interval_days` | filter | `( int $days )`. Days between access reviews before a reminder and a Site Health note. Default 90 or the saved setting, 0 to 730. 0 turns the reminder off |
| `role_right_sizer_review_due_days` | filter | `( int $days )`. Days from now a new review is due, as the form's default. Default 14, 0 for no date |
| `role_right_sizer_review_reminder_days` | filter | `( int $days )`. Days before the due date the reviewers get a reminder. Default 3 |
| `role_right_sizer_review_limit` | filter | `( int $limit )`. Most accounts one review can hold. A bigger site is refused. Default 5000 |
| `role_right_sizer_review_finish_batch` | filter | `( int $size )`. Accounts finishing applies before it saves its progress. Default 50 |
| `role_right_sizer_review_finish_seconds` | filter | `( int $seconds )`. Seconds one Finish call may spend before it stops and the review waits for Finish again. Default 20 |
| `role_right_sizer_review_keep` | filter | `( int $keep )`. Finished reviews kept for the audit trail, newest first. Default 20 |
| `role_right_sizer_review_used_limit` | filter | `( int $limit )`. Used capabilities kept per account in a snapshot, newest first. Default 12 |
| `role_right_sizer_review_note_length` | filter | `( int $length )`. Longest note on an account. Default 500 |
| `role_right_sizer_review_recipients` | filter | `( string[] $to, array $review, string $event )`. Who is emailed. Events: `started`, `due_soon`, `overdue`, `next`. Default whoever started it and the reviewers, or the admin address |
| `role_right_sizer_review_email` | filter | `( array\|false $email, string $event, array $review )`. `to`, `subject` and `message` of the email. Return false to send nothing |
| `role_right_sizer_review_started` | action | `( array $review )`. A review started |
| `role_right_sizer_review_decided` | action | `( array $entry, int $review_id )`. A reviewer decided about an account. The account has not changed yet |
| `role_right_sizer_review_finished` | action | `( array $review )`. A review was finished and its decisions applied. Each entry has its `result` |
| `role_right_sizer_review_discarded` | action | `( array $review )`. An open review was discarded |
| `role_right_sizer_review_reminder_sent` | action | `( array $review, string $event )`. A reminder went out. `$review` is empty for `next`. |
| `role_right_sizer_trial_denial` | filter | `( array\|null $denial, array\|null $trial )`. A refusal before it is recorded: `key`, `kind` (`screen`, `rest`, `action`), `label`, `cap`. Return null to leave it out |
| `role_right_sizer_trial_denial_limit` | filter | `( int $limit )`. Different denials one trial keeps, oldest first out. Default 50, 5 to 500 |
| `role_right_sizer_trial_cap_labels` | filter | `( string[] $labels )`. Capability => words for what the person could not do |
| `role_right_sizer_trial_screen_titles` | filter | `( string[] $titles )`. Admin file or plugin page => name used in "Tried to open ..." |
| `role_right_sizer_trial_message` | filter | `( string $text, array\|null $trial, bool $html )`. The sentence the person sees at a wall. Default "Your access was reduced ... as a trial. Ask for it back." |
| `role_right_sizer_trial_wall` | filter | `( string $html, array $trial )`. The HTML added to the page they see, with the request button |
| `role_right_sizer_trial_request_interval` | filter | `( int $seconds )`. How long the person waits before asking again. Default one day, 0 to 30 days |
| `role_right_sizer_trial_recipients` | filter | `( string[] $emails, array $trial )`. Who is emailed about a trial. Default whoever started it, or the site admin address |
| `role_right_sizer_trial_email` | filter | `( array\|false $email, string $event, array $trial )`. The email (`to`, `subject`, `message`) for `access_requested` or `ended`. Return false to send nothing |
| `role_right_sizer_trial_retention_days` | filter | `( int $days )`. How long a closed trial and its denials are kept. Default 365 |
| `role_right_sizer_capability_used` | action | `( string $cap, int $user_id, string $source )`. The first time in a request that a user uses a capability. `$source` is the hook name, `screen` or `rest` |
| `role_right_sizer_recommendations_built` | action | `( array $report )`. A report build finished. `users` holds the recommendations by user ID, `roles` the unused capabilities |
| `role_right_sizer_before_apply` | action | `( array $change, WP_User\|null $user )`. Right before a role change, or before a capability is removed from a role (`$user` is null then) |
| `role_right_sizer_applied` | action | `( array $change )`. A change was made and logged. `$change['id']` undoes it |
| `role_right_sizer_undone` | action | `( array $change )`. A change was undone |
| `role_right_sizer_usage_forgotten` | action | `( int $user_id )`. A user's usage was deleted, by `wp role-right-sizer forget` or the personal data eraser |
| `role_right_sizer_trial_started` | action | `( array $trial )`. A trial started. The person already has the smaller role |
| `role_right_sizer_trial_denied` | action | `( array $denial, array $trial )`. A person on trial hit a wall |
| `role_right_sizer_trial_access_requested` | action | `( array $trial )`. The person asked for their access back |
| `role_right_sizer_trial_ended` | action | `( array $trial )`. A trial's time is up and it waits for a decision |
| `role_right_sizer_trial_extended` | action | `( array $trial, int $days )`. A trial was extended |
| `role_right_sizer_trial_kept` | action | `( array $trial, bool $auto )`. The smaller role was made permanent. `$auto` is true when Right-Sizer did it because there were no denials |
| `role_right_sizer_trial_restored` | action | `( array $trial )`. The old role was given back and the trial closed |

```php
// WooCommerce: an order edited in wp-admin proves the shop manager capability.
add_filter( 'role_right_sizer_hook_capability_map', function ( $map ) {
	$map['woocommerce_update_order'] = 'edit_shop_orders';
	return $map;
} );

// A quarterly task: count a capability as used for a year, and learn for 90 days first.
add_filter( 'role_right_sizer_window_days', fn() => 365 );
add_filter( 'role_right_sizer_learning_days', fn() => 90 );

// Never recommend a custom role nobody should be moved to.
add_filter( 'role_right_sizer_candidate_roles', fn( $roles ) => array_diff( $roles, array( 'shop_manager' ) ) );

// Tell the security channel about every change.
add_action( 'role_right_sizer_applied', function ( $change ) {
	my_security_alert( sprintf( 'Role Right-Sizer change %d: %s', $change['id'], wp_json_encode( $change ) ) );
} );
```

A trial is an array with `id`, `user_id`, `login`, `by`, `started`, `ends`, `change_id` and `batch` (the change in the log, so Undo works), `before`, `after`, `lost`, `status` (`active`, `ended`, `kept` or `restored`), `closed`, `auto`, `requested` and `denials` (`key => [ kind, label, cap, count, first, last ]`).

A change is an array with `id`, `batch`, `time`, `by` (user ID, 0 for WP-CLI), `kind` (`downgrade`, `dormant`, `never` or `unused_cap`), `lost`, `undone`, and either `user_id`, `login`, `before` and `after` (role lists) or `role` and `cap`. Changes made by an access review have the kind `review`.

A review is an array with `id`, `name`, `status` (`open` or `finished`), `started`, `by`, `due`, `reviewers` (user IDs), `reminded`, `finished`, `finished_by`, `batch` (the change log batch of its changes) and `entries` (`user_id => entry`). An entry has `user_id`, `login`, `name`, `roles`, `last_login`, `last_active`, `used`, `type`, `proposed` and `lost` (the recommendation then), `decision` (`keep`, `reduce`, `remove`), `role`, `note`, `reviewer`, `decided`, `result` (`status`: `kept`, `applied`, `unchanged`, `failed` or `gone`, plus `message`, `change_id`, `before`, `after`, `lost`) and `erased`.

### JavaScript hooks

The recommendations screen has a small script for the review bar and the group checkboxes. Its hooks go through `wp.hooks` and are read on each use, so a script loaded later can add them. Select all on the tables is core's own list table script.

| Hook | Type | Use |
| --- | --- | --- |
| `roleRightSizer.reviewLabel` | filter | `( label, count, form )`. The text of the review button for this many selected changes |
| `roleRightSizer.selectionChanged` | action | `( count, form )`. What is ticked changed |
| `roleRightSizer.announce` | filter | `( message, notice )`. The text read out to screen readers when a result notice shows. An empty string says nothing |
| `roleRightSizer.confirmOpened` | action | `( details )`. An in-place confirmation (Undo, Restore now, Make permanent) opened |
| `roleRightSizer.confirmClosed` | action | `( details )`. It closed |

```js
wp.hooks.addFilter( 'roleRightSizer.reviewLabel', 'my-plugin', ( label, count ) => ( count > 20 ? label + ' (that is a lot)' : label ) );
```

## Abilities

On WordPress 6.9 and later, Role Right-Sizer registers [abilities](https://developer.wordpress.org/apis/abilities/), which AI agents find and run through the [MCP adapter](https://github.com/WordPress/mcp-adapter) and anything else through the REST API under `/wp-abilities/v1/`. Each one is marked public, which the MCP adapter needs before it lists an ability. All of them need the Role Right-Sizer capability, and the same protections apply as on the screen. Abilities that are about one account also check that you may edit (or, to change a role, promote) that account.

| Ability | Does |
| --- | --- |
| `role-right-sizer/get-recommendations` | Read-only. `learning`, `learning_ends`, `built`, the user recommendations (`login`, `type`, `current`, `proposed`, `lost`, `last_active`) and the unused capabilities on roles (`role`, `cap`, `users`, `owner`, `owner_active`) |
| `role-right-sizer/get-user-usage` | Read-only. For `user` (ID, username or email): every capability and ability with first and last use and whether it is in the window, last login and activity, and the recommendation |
| `role-right-sizer/apply-recommendation` | Destructive, so the REST API runs it with `POST`. Applies the recommendation for `user_id`, or removes `capability` from `role`. Returns the logged change. Refused (400) for your own account, the last administrator and the exclude list |
| `role-right-sizer/undo-change` | Destructive. Undoes `change_id`, or its whole batch with `batch: true` |
| `role-right-sizer/get-changes` | Read-only. The change log, newest first, up to `limit`. Changes to accounts you may not edit are left out |
| `role-right-sizer/list-trials` | Read-only. Trials, optionally only `open` (active or over and waiting), `active`, `ended`, `kept` or `restored`: who, days left, the roles, whether they asked for access back, and every denial with its count |
| `role-right-sizer/list-reviews` | Read-only. Access reviews, optionally only `open` or `finished`: name, dates, how many accounts and how many Keep, Reduce and Remove decisions, and the change log batch |
| `role-right-sizer/export-review` | Read-only. The evidence of `review_id` as `csv` (default) or `html`. Accounts you may not edit are left out. Agents cannot start, decide or finish a review |
| `role-right-sizer/check-access` | Read-only. For `user_id` and a `screen` or a `route` (and `method` for routes): `verdict`, `status`, the refusing `capability`, `roles_with`, `failed_checks` and the `fixes`. A REST write is checked and stopped, so nothing is saved |
| `role-right-sizer/give-access` | Not destructive, so the REST API runs it with `POST`. Gives `user_id` one `capability`, or one more `role`. Returns the logged change; `undo-change` takes it away. Refused (400) for your own account, a capability or role you may not give, the exclude list and people on a trial |
| `role-right-sizer/start-trial` | Destructive. Gives `user_id` their recommended smaller role for `days` (default 14) and returns the trial. Refused (400) for your own account, the last administrator, the exclude list and accounts that are not in use |
| `role-right-sizer/restore-trial` | Destructive. Gives the person their old role back and closes the trial |
| `role-right-sizer/extend-trial` | Adds `days` to a trial, counted from now when its time is up |
| `role-right-sizer/keep-trial` | Makes the smaller role permanent. The change stays in the log. Refused (400) for a trial that is over. Agents cannot decide a trial any other way |

When [Axle Agent Approvals](https://github.com/aryanjasala/axle-agent-approvals) holds an agent's call to `apply-recommendation`, `undo-change`, `give-access`, `start-trial` or `restore-trial`, Role Right-Sizer fills in its preview through `axle_agent_approvals_dry_run`: who moves from which role to which, the capabilities lost, or what an undo puts back. Nothing changes while the preview is built.

Version 1.0.0 of that plugin, called Agent Governance, uses `agent_governance_dry_run`, which works the same. A preview already made under one name is passed through by the other.

## WP-CLI

```sh
wp role-right-sizer report [--all-users] [--cached] [--format=table|csv|json|yaml|count]
wp role-right-sizer usage <user> [--format=...]
wp role-right-sizer apply <user>... [--dry-run]
wp role-right-sizer apply --all [--include-plugin-caps] [--dry-run] [--yes]
wp role-right-sizer changes [--format=...]
wp role-right-sizer undo <change-id> [--batch]
wp role-right-sizer forget <user>
wp role-right-sizer settings [--dormant-action=remove|fallback] [--fallback-role=<role>] [--trial-end-action=ask|keep] [--review-interval=<days>]
wp role-right-sizer trial start <user>... [--days=<days>]
wp role-right-sizer trial list [--status=open|active|ended|kept|restored] [--format=...]
wp role-right-sizer trial denials <trial-id> [--format=...]
wp role-right-sizer trial restore <trial-id>
wp role-right-sizer trial extend <trial-id> [--days=<days>]
wp role-right-sizer trial keep <trial-id>
wp role-right-sizer review start [--name=<name>] [--due=<YYYY-MM-DD>] [--reviewers=<users>]
wp role-right-sizer review list [--status=open|finished] [--format=...]
wp role-right-sizer review show <review-id> [--undecided] [--format=...]
wp role-right-sizer review decide <review-id> <user> <keep|reduce|remove> [--role=<role>] [--note=<text>]
wp role-right-sizer review keep-rest <review-id>
wp role-right-sizer review keys <review-id> <user> [--format=...]
wp role-right-sizer review revoke-keys <review-id> <user> [--what=passwords|sessions|all] [--yes]
wp role-right-sizer review finish <review-id> [--yes]
wp role-right-sizer review discard <review-id> [--yes]
wp role-right-sizer review export <review-id> [--format=csv|html] [--file=<path>]
wp role-right-sizer alerts list [--all] [--format=...]
wp role-right-sizer alerts dismiss <alert>
wp role-right-sizer alerts put-back <alert> [--yes]
wp role-right-sizer impact <role> <capability> [--format=table|csv|json|yaml]
wp role-right-sizer access check <user> (--screen=<screen> | --route=<route> [--method=<method>]) [--format=text|json]
wp role-right-sizer access fix <user> (--cap=<capability> | --role=<role>) [--dry-run] [--yes]
```

`report` builds the recommendations first unless `--cached` is given. `--all-users` lists every user in the columns of the CSV download. `report` lists unused capabilities with their `owner` and `owner_active`. `apply --all` applies every user and role recommendation as one batch, except capabilities that belong to an active plugin, post type or taxonomy; it names those and leaves them alone unless you add `--include-plugin-caps`. Users can be IDs, usernames or email addresses. WP-CLI runs without a logged-in user unless you pass `--user`, so the "not your own account" rule only applies with `--user`. The last administrator rule always applies.

`settings` shows the settings, or changes the ones you pass and rebuilds the recommendations. They live in the `role_right_sizer_settings` option. The excluded users and roles are changed on the Settings tab or with `wp option`.

## PHP API

```php
$plugin = AryanX\Axle\RoleRightSizer\Plugin::instance();

$plugin->recorder()->record( 'edit_shop_orders', $user_id, 'my-plugin' ); // count a capability as used now
$plugin->store()->usage( $user_id );            // [ cap => [ first_used, last_used, count ] ]
$plugin->report()->rebuild();                   // build now, the rest in the background
$plugin->report()->users();                     // the user recommendations
$plugin->history()->current();                  // [ role => [ cap => [ first_seen, plugin_folder ] ] ]
$plugin->applier()->apply_many( array( 12 ), array( 'shop_editor|view_reports' ) ); // [ 'batch', 'changes', 'errors' ]
$plugin->applier()->undo_batch( $batch );
```

## Data

| Where | Contents |
| --- | --- |
| `{prefix}role_right_sizer_usage` user option | Capabilities used: `cap => [ first_used, last_used, count ]`. `count` is how many times it was written, at most once an hour |
| `{prefix}role_right_sizer_elevated_usage` user option | Capabilities used only through access lent for a time (Axle Elevate), in the same shape. Never counted towards a recommendation |
| `{prefix}role_right_sizer_abilities` user option | Abilities run, in the same shape |
| `{prefix}role_right_sizer_last_active` user option | The last logged-in request on the site |
| `role_right_sizer_last_login` user meta | The last login, network-wide |
| `role_right_sizer_tracking_started` option | When tracking began on the site (autoloaded, read on every request) |
| `role_right_sizer_settings` option | Dormant action, fallback role, excluded users and roles |
| `role_right_sizer_report` option | The last report and the state of a build in progress |
| `role_right_sizer_changes` option | The change log, newest first, at most 500 changes |
| `role_right_sizer_trials` option | The trials with their denials, newest first. Closed trials go after a year. Not autoloaded |
| `role_right_sizer_reviews` option | Access reviews with every decision, note and result, newest first, at most 20 finished reviews. Not autoloaded |
| `{prefix}role_right_sizer_trial` user option | The ID of the open trial of a person, so only they are watched. Removed when the trial closes |
| `role_right_sizer_steps_dismissed` user meta | Set when someone dismisses the Get started card |
| `role_right_sizer_capability_history` option | When each role gained each capability, and the plugin folder that added it when known: `role => [ cap => [ first_seen, folder ] ]`. Updated when the roles change and on every report build. Not autoloaded |

`{prefix}` is the site's table prefix, such as `wp_` or `wp_2_`. Access reminders run on the daily event. The cron events are `role_right_sizer_daily`, `role_right_sizer_build` and, while a trial is open, `role_right_sizer_trial_check` (hourly). Deactivating stops them. A "Why can't they?" check keeps short-lived transients (`role_right_sizer_probe_*`: a one-use marker for two minutes, what the request saw for two minutes, and the finished result for ten) and creates one session token that is destroyed right after the request. Uninstalling removes all of the above on every site of a network. Roles and capabilities stay as they are: applied changes are not undone.

## Privacy

The usage record, the change log, the trials and the access reviews are personal data: when someone was active, what they did, and what they could not do during a trial. The capabilities someone used through lent access are kept apart and count the same way. They take part in **Tools > Export Personal Data** and **Tools > Erase Personal Data**. Erasing deletes the usage record, the changes to that person's account and their trials, and keeps changes and trials they started without their name. In access reviews the person's entry loses its name, login, roles, activity and note but keeps the decision, so the counts in the evidence still add up, and their name goes from every decision they made. Closed trials are removed after a year (`role_right_sizer_trial_retention_days`). **Settings > Privacy** gets suggested text.

## Multisite

Roles are per site, so usage, recommendations and the change log are too. Super admins get no recommendations, because they can do everything on every site. **Network Admin > Users > Right-Sizer** lists each super admin with their last login and, per site, their last activity and how many capabilities they used.

## Limits

- Hooks only see what WordPress or a plugin does through them. A plugin screen whose saves fire no mapped hook and go through `admin-post.php` or admin-ajax is counted only by the screen visit. Add its hook to the map.
- A capability used less often than the window (a yearly export) looks unused. Widen the window or exclude the account.
- Capability checks in REST callbacks after the permission check are not recorded, on purpose. A route that checks permissions inside its callback instead counts only through the mapped hooks.
- "Why can't they?" can only tell what a screen or route does for one request. A rule that depends on the post, the time or the browser needs the real thing. A route that needs values before it checks permission (such as creating a user) stops at the missing values: check the admin screen that uses it.
- A person lent two roles by Elevate, or access outside Axle Elevate that does not use its stored list, is only recognised when the `role_right_sizer_temporary_access` filter says so.
