=== Role Right-Sizer ===
Contributors: aryanjasala
Tags: roles, capabilities, user roles, security, permissions
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Recommends the smallest role each user needs, based on what they actually do. Spots dormant accounts and unused capabilities, with one-click undo.

== Description ==

Sites collect administrators who only ever write posts, old agency accounts nobody uses, and capabilities a plugin added years ago. Role editors let you change roles, but they don't tell you what to change.

Role Right-Sizer records which capabilities each person actually uses, then recommends the smallest role that covers it:

* **Smaller role**: an administrator who only writes, edits and moderates gets "Editor", with the capabilities they would lose and when they last used each one.
* **Dormant accounts**: no activity for 90 days. Take every role away on this site, or move them to a fallback role you pick.
* **Never logged in**: accounts with no login since tracking began, listed on their own.
* **Unused capabilities on roles**: capabilities a role grants that none of its users used, usually left behind by a plugin. They are grouped by role and by the plugin they belong to, and you remove them from the role in one go.

* **Trials**: when you are not sure, give someone the smaller role for 14 days. Role Right-Sizer records what they could not do, such as a screen they could not open or a page by another author they could not edit. They see a message with a button to ask for their access back. You restore the old role, extend the trial or make it permanent.
* **Access reviews**: once a quarter, go through every account and choose Keep, Reduce or Remove access, with a note. Progress is saved, several reviewers can work on one review, and a due date sends reminders. Finishing applies the decisions through the change log, so Undo works, and gives you a CSV and a printable report to hand to your auditor.

* **Why can't they?**: an editor writes "I can't upload images". Choose "Check what Pat can do" on Users or on their profile. Role Right-Sizer tries a screen or a REST route as Pat for a moment, without signing in as them and without saving anything, and tells you which capability stopped it, which roles have it and the smallest fix. You can give that one capability, or one more role, behind a confirmation, and Undo takes it away.

Nothing changes until you apply a recommendation or start a trial. You see every capability a change takes away before you confirm it, and every change goes into a log with an **Undo** button, for one change or a whole batch.

Free and open source under the GPL. No pro version, no upsells, no ads in wp-admin, no tracking. And it stays that way.

= Usage recording =

* Saving, publishing and deleting posts, managing plugins, themes, users, terms, comments, menus and the Customizer, imports, exports and settings screens: each event counts as use of the exact capability WordPress checked for it.
* Opening an admin screen counts as use of the capability its menu entry needs.
* REST API requests that change something count the capabilities their permission check needed. Abilities record their name.
* Only capabilities the person really has are recorded.

It is cheap enough for busy sites: everything is collected in memory and written once at the end of the request, and the same capability is written at most once an hour per person.

= Safe by default =

* Recommendations stay hidden for the first 30 days, while it learns. The screen shows how long is left.
* A recommendation never gives more access: the proposed role only has capabilities the person already has, and keeps `read`.
* The last administrator always keeps the role, and you can never change your own role here.
* Exclude people or whole roles, such as a break-glass admin account.
* It never suggests taking a capability away from the Administrator role, or from any role that can manage options. Plugins put their own screens behind those, and taking one away can lock every administrator out.
* A capability only counts as unused once it has been on the role for the whole window. One a plugin added last week is not "unused" yet.
* Capabilities that belong to an active plugin are marked as such, and `wp role-right-sizer apply --all` leaves them alone unless you add `--include-plugin-caps`.
* An access review shows each person's application passwords and login sessions with when and from where they were last used, and can revoke them. Revoking cannot be undone, the screen says so first, and the change log and the evidence record it.
* Changes go through core's own role functions, so other plugins see them.
* "Reduce to" in an access review lists only roles that give fewer capabilities, all of them ones the person already has.
* A role that Axle Elevate lends for an hour does not count as an administrator, and what the person does with it never makes their normal role look too small.
* An email, a Site Health note and a card on the Changes tab when someone becomes an administrator, an account is given a capability or a role gains one outside Role Right-Sizer, with who did it. A new administrator, or a capability given to one account, can be put back in one click. Plugin activations and updates, Axle Elevate and Role Right-Sizer's own changes are left out.
* Before you remove a capability from a role, the confirmation step lists the people who have the role, when each last used it, and who would really lose it.
* "Why can't they?" only works for people you may edit, only on this site's admin screens and REST routes, never signs in as the person, and stops a REST write after its permission check so nothing is saved. A fix only gives what you could give yourself.

= For developers and AI agents =

* Filters for every default, limit and list, and actions for every change and undo. See the reference on GitHub.
* WP-CLI: `wp role-right-sizer report`, `usage`, `apply`, `undo`, `changes`, `settings`, `forget`, `trial start|list|denials|restore|extend|keep`, `review start|list|show|decide|keep-rest|keys|revoke-keys|finish|discard|export`, `alerts list|dismiss|put-back`, `impact <role> <capability>` and `access check|fix`.
* On WordPress 6.9 and later, read-only abilities let AI agents read the recommendations, usage, the change log, trials and access reviews, export a review's evidence, and check why a person cannot do something. No ability changes a role: that is done on the screen or in WP-CLI.
* A CSV download of every user you may edit, with their role, recommended role, last activity and the capabilities they used. Someone who may open the screen but not edit an account never sees that account's capabilities, in the screen, the CSV, REST or an ability.
* A Site Health check that says when accounts have more access than they use, when a trial is over and waits for a decision, or when it is time for the next access review. Leftover capabilities on roles are mentioned as housekeeping, not as a security issue.

= Privacy =

The activity record is personal data: when someone was last active, which capabilities they used, what they could not do during a trial, and, in an access review, your role at the time and the decision about your account. Trials are kept for a year after they end. It takes part in Tools > Export Personal Data and Erase Personal Data, Settings > Privacy gets suggested text, and uninstalling deletes all of it.

== Frequently Asked Questions ==

= Why does it wait 30 days? =

A role you only need once a month, such as running an export, would look unused after a week. Change the period with the `role_right_sizer_learning_days` filter.

= Why are the Administrator role's capabilities never listed? =

Plugins give their own screens and approvals to administrators through custom capabilities. Nobody may have used one in the last 90 days, and taking it away still locks every administrator out of that plugin. Role Right-Sizer still recommends a smaller role for an administrator who only edits posts. To list unused capabilities on administrator roles too, change the list with the `role_right_sizer_protected_roles` filter.

= A plugin I installed last week is not in the list. Why? =

A capability only counts as unused once it has been on the role for the whole window (90 days, or since tracking began if that is less). Until then nobody had the chance to use it.

= What about capabilities granted straight to a user, not through a role? =

They are left alone. Recommendations only change roles.

= Does it work on multisite? =

Yes. Roles are per site, so usage and recommendations are too. Super admins can do everything everywhere, so they get no recommendations; Network Admin > Users > Right-Sizer shows what each super admin did, per site.

= What happens to someone on a trial? =

They get the smaller role right away and work as usual. Role Right-Sizer watches only that person, and only for real walls: a screen the menu refused, a page or action that answered "not allowed", a REST request that changes something and was refused. Menus that hide entries and background checks do not count. At a wall they see "Your access was reduced as a trial. Ask for it back." and a button that emails whoever started the trial.

= What happens when a trial ends? =

The person keeps the smaller role and the trial waits for you on the Trials tab. You can make it permanent, extend it or give the old role back. In Settings you can choose to make it permanent on its own when nobody was stopped. A trial where someone hit a wall is never closed on its own.

= How does an access review work? =

Open Users > Right-Sizer > Reviews and start a review. It takes a snapshot of every account you may edit and changes nothing. For each person choose Keep, Reduce to a role, or Remove access, and add a note if you like. Your choices are saved as you go, and other reviewers can work on the same review. When every account has a decision, finish the review: Right-Sizer shows what will change, applies it through the change log, and you can download the CSV or open the printable report. Undo puts the roles back, and the report says what was undone.

= How often should I review? =

Quarterly is common. Right-Sizer sends an email and Site Health says so when the last review is older than the interval in Settings, 90 days by default. Set it to 0 for no reminders.

= How can Right-Sizer try something as another person without signing in as them? =

For one request it makes a login cookie for that person, sends the request to your own site, and ends the cookie's session right afterwards. A second signed cookie works once and only for that person. A REST route is answered right after its permission check, so nothing is created, changed or deleted, and you never see the page itself, only whether it was allowed. It needs the right to edit that person, and it will not load files such as admin-ajax.php that act on a plain request. Your server has to be able to reach your own address, and Site Health shows whether it can.

= Can I give someone more access from the check? =

Yes, but only what you could give yourself: a capability you hold, or a role whose capabilities you all hold. Never your own account, never someone on the exclude list or on a role trial. Each fix asks first and goes in the change log, where Undo takes it away.

= Can an AI agent decide an access review? =

No. Agents can list reviews and export their evidence. Starting, deciding and finishing a review are for people, and so is every other change to a role.

= Can I undo a change much later? =

Yes, as long as it is in the log, which keeps the last 500 changes. Undo puts back the exact roles or capability the change took away.

== Screenshots ==

1. Users > Right-Sizer: a smaller role, dormant accounts and unused capabilities on roles, grouped by role.
2. The confirmation step lists every capability each change takes away.
3. The change log, with Undo for one change or the whole batch.
4. The learning period, with how long is left before recommendations show up.
5. The Trials tab: days left, the roles before and during the trial, and every wall the person hit.
6. An access review: Keep, Reduce or Remove access for each person, with notes, and the finish step that lists what will change. Reduce to lists only smaller roles the person already covers.
7. Why can't they? Trying an upload as a subscriber: the capability that refused it, the roles that have it, and the smallest fix behind a confirmation.

== Changelog ==

= 1.2.2 =
* Fix: remove usage kept for deleted sites on uninstall
* Fix: stop writing once uninstall has run

= 1.2.1 =
* Fix: keep the saved message out of csv, json and yaml output
* Fix: exit with 1 when part of a batch is left unchanged

= 1.2.0 =
* New: put back a capability given to an account
* Fix: escape output without phpcs ignores
* Fix: leave abilities that change roles out of the Abilities API
* New: list application passwords and sessions in the printable report
* New: review application passwords and sessions with the accounts
* New: alert when access grows outside the plugin
* New: see who would notice before removing a role capability
* Fix: warn the screen check opens the page for real
* Fix: refuse a trial restore when the role changed meanwhile
* Fix: undo restores an earlier denied capability
* Fix: finish a big access review in resumable chunks
* Fix: check the account and capability before changing roles
* Fix: undo only gives back roles the person may hand out

= 1.1.0 =
* New: wrap long code values on small screens and prefix the UI asset handles

= 1.0.0 =
* First release.
