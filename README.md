# Profile Posts Moderation for XenForo 2.3

**[Türkçe](README.tr.md)** | English

Members can delete or edit their profile posts and comments, but moderators can still see what was there. Every deletion and edit by a regular member is copied to an audit log where moderators can approve it, warn the member, restore the content or leave a note.

It is built for communities where members share contact details, insults or other disallowed content on profiles and then delete it before a moderator notices.

- **Author:** FehmiDogru.js
- **Add-on ID:** `fdjs/ProfilePostsModeration`
- **Version:** 2.0.0
- **Requires:** XenForo 2.3.0+, PHP 7.2+

---

## Features

- **Deletion log.** When a member deletes a profile post or comment, its text, the deletion reason they entered, the author, the profile it was on and the time are stored. Soft and hard deletes are both captured.
- **Edit log with a limited number of edits.** Each edit stores the old and the new text. The number of edits per post or comment is a per-group permission (for example new members 0, members 1, trusted members 3, staff unlimited). Once the limit is reached the *Edit* link disappears, and the server rejects the edit as well.
- **Moderators and administrators are never logged** and are not limited.
- **Audit pages** under *Moderator → Moderator tools → Profile post audit*, with tabs for deleted and edited content, and *Pending* / *Reviewed* sub-tabs. Posts and comments appear in the same list with a label.
- **Actions on every entry:**
  - **Approve:** closes the entry. Bulk approval is available.
  - **Warn:** opens XenForo's own warning form (for the content, or for the member if the content is gone). The entry is marked *Warned* automatically when the warning is saved.
  - **Restore:** undeletes the content (or re-creates it if it was hard-deleted), or reverts an edit.
  - **Add note:** leaves a note for other moderators.
  - **Edit history:** shows every entry for the same content in order, with notes and the current text.
- **Word-level diff** for edits (removed text in red, added text in green), with a side-by-side view.
- **Suspicious content flags**, computed when the entry is written:
  - phone numbers, including numbers split with spaces or spelled out in words
  - email addresses, including obfuscated forms such as `name (at) site (dot) com`
  - social and messaging apps (WhatsApp, Telegram, Instagram, Discord…) and `@handles`
  - links and bare domains
  - your own list of banned words

  Turkish and English patterns can be switched on separately. Short abbreviations like `ig` or `dc` are only flagged in a contact context.
- **Filters:** author, profile owner, reviewing moderator, date range, status, post/comment, suspicious only.
- **Moderator action history** (separate permission): who approved, warned, restored or noted what, filterable by moderator and action.
- **Automatic pruning** after a configurable retention period, in small batches.
- **IP logging is optional**, and existing IP addresses can be purged.

## Built for large boards

- When a member deletes or edits, the add-on writes a single lightweight row (plus one counter row for edits). No entity layer, no extra reads on page views.
- No columns are added to core XenForo tables. Data lives in three add-on tables: `xf_fdjs_ppm_log`, `xf_fdjs_ppm_edit_count` and `xf_fdjs_ppm_action`.
- Lists use **keyset pagination** (no `OFFSET`), so they stay fast as the table grows.
- Every filter is backed by an index. Usernames are resolved to IDs and date ranges are converted to ID ranges before querying.
- The menu badge count is cached in the session for one minute.
- Pruning and IP purging run as a background job in batches of 500 rows, so locks stay short.

## Installation

1. Upload the contents of `upload/` to your XenForo root. The files go to `src/addons/fdjs/ProfilePostsModeration/`.
2. Go to *Admin control panel → Add-ons* and install **Profile Posts Moderation**.
3. *(Turkish boards)* Import the Turkish translation as described below.

### Turkish translation

The add-on's master phrases are English. To show it in Turkish:

1. Go to *Appearance → Languages → Import*.
2. Choose `translations/fdjs-ProfilePostsModeration-tr-TR.xml`.
3. Select **Overwrite language** and pick your existing Turkish language.

Only this add-on's phrases are replaced; the rest of your Turkish language pack is not touched. The language code of your Turkish language must be `tr-TR`.

### Upgrading

Upload the new files over the old ones and choose *Upgrade* in *Add-ons*. All data is kept.

**Upgrading from 1.x to 2.0.0 on a Turkish board:** the master phrases are now English. Import the Turkish translation file after upgrading, otherwise the add-on's pages will appear in English.

## Configuration

**Permissions**

| Permission | Group | Default after install |
|---|---|---|
| Use the profile post audit page | Profile post moderator permissions | Groups / moderators that can hard-delete profile posts |
| View moderator action history in the profile post audit | Profile post moderator permissions | Administrative group |
| Profile post / comment edit allowance | Profile post permissions | `1` for groups that can edit their own profile posts |

Edit allowance: `-1` (Unlimited) = no limit, `0` = cannot edit, `n` = n edits per post or comment. A member in several groups gets the highest value.

**Options** (*Setup → Options → Profile Post Audit*)

- Audit log retention in days (default 90, `0` = keep forever)
- Store IP addresses / purge existing IP addresses
- Suspicious content detection: phone, email, social, link, banned words
- Use Turkish patterns / Use English patterns

## Compatibility

The audit page link is added to XenForo's *Moderator tools* menu by a template modification that looks for the `<!--[XF:mod_tools_menu:bottom]-->` marker in `PAGE_CONTAINER`. If a style removes that marker, the link will not appear, but the page still works at `/pp-moderation/`.

## Uninstalling

Uninstalling drops the three add-on tables and removes the add-on's permission entries.

## Tests

`tests/detector_test.php` runs the suspicious-content detector against Turkish and English sample texts. It does not need XenForo:

```
php tests/detector_test.php
```

## License

Released under the [MIT License](LICENSE). You can use, modify and redistribute it freely, including in commercial projects, as long as the copyright notice is kept.

---

## Changelog

### 2.0.0
- The add-on's master phrases are now English. A Turkish translation is included in `translations/` and can be imported over an existing Turkish language.
- Suspicious content detection is now language-aware, with separate *Turkish patterns* and *English patterns* options:
  - international phone numbers starting with `+` or `00` are always checked
  - Turkish, North American and UK national phone formats
  - digits spelled out in Turkish or English
  - `nokta` / `et` and `dot` / `at` in obfuscated email addresses
  - Turkish and English context for short app abbreviations; `fb` and `tw` are only flagged in an English contact context ("add me on fb")
- Text is checked with both Turkish (`I → ı`) and standard (`I → i`) lower-casing, so words like "IG" or banned words in capitals are matched in either language.
- More top-level domains are recognised in links (`uk`, `us`, `de`).
- English add-on title and description, English code comments.
- Detector test script added (`tests/detector_test.php`).

### 1.4.0
- The deletion reason a member enters when deleting a profile post or comment is stored and shown below the deleted text. The line is hidden if no reason was given.
- The upgrade adds the `delete_reason` column and fills it for older entries whose content is still deleted, from XenForo's deletion log.

### 1.3.0
- The claim system tried in 1.2.x was removed to keep the add-on simple. The upgrade drops the `claim_user_id` and `claim_date` columns if present.

### 1.2.1
- Filter box layout fix: removed stray separators and widened the date range.

### 1.2.0
- Entry claiming added (removed in 1.3.0).

### 1.1.1
- Social media detection refined: ambiguous short abbreviations are only flagged in a contact context; `fb` and `tw` are not searched in Turkish text.
- Suspicious-content label icon adapted to XenForo 2.3's icon system.

### 1.1.0
- Moderator notes on every entry, shown in the list, the edit history and the moderator action history. Optional note when restoring.
- Moderator action history in its own table (`xf_fdjs_ppm_action`), filterable by moderator and action type, behind a separate permission. Earlier reviews are copied into it on upgrade.
- Filters: author, profile owner, reviewing moderator, date range, status, post/comment, suspicious only, all backed by indexes.
- Suspicious content flags: phone, email, social media, link, banned words.
- Word-level coloured diff for edits, with a side-by-side view.
- Edit allowance moved from a global option to a per-group permission (the old value is migrated; the old "0 = unlimited" becomes "-1").
- Options to stop storing IP addresses and to purge existing ones.
- The menu badge count refreshes every minute instead of every five.

### 1.0.5
- Moderator tools menu back to a single row with the total pending count; Deleted / Edited tabs remain on the list pages.

### 1.0.4
- Deleted / Edited tabs with pending counts at the top of the list pages.
- Opening an audit page refreshes the menu counts.

### 1.0.3
- When a moderator undeletes content through XenForo itself, its pending deletion entries are marked *Restored* automatically.

### 1.0.2
- The link moved into XenForo 2.3's *Moderator tools* menu.
- Fixed a template expression that made the link point to the home page.
- The audit index opens the Edited list directly when only edits are pending.

### 1.0.1
- The separate navigation tab was replaced by a staff bar link with a pending count badge.

### 1.0.0
- First release: deletions and edits of profile posts and comments by regular members are logged; moderators and administrators are not.
- One edit per post or comment, enforced in the UI and on the server.
- Deleted and Edited lists with Pending / Reviewed tabs; Approve, Warn (XenForo warning flow, automatic *Warned* status), Restore and Edit history; bulk approval.
- Keyset pagination, no changes to core tables, automatic pruning after 90 days in small batches, separate moderator permission.
