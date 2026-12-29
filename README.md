# NexForms

Lightweight contact forms for DP's WordPress sites — a WPForms replacement without the weight or the licence.

- **Visual builder** in wp-admin (WordPress' own React, no build step): drag & drop fields, live preview in light/dark, field settings, email and design tabs.
- **Fields:** text, email, phone (country picker), paragraph, dropdown, radio, checkboxes, consent (with links), number, date, website, hidden. Widths full / ½ / ⅓, stacking to full on phones.
- **Validation** in the browser and again on the server: required, length, min/max, regex pattern with custom message, allowed options only. Hidden values come from the saved form, never from the request.
- **Phone:** flag + calling code picker (preferred countries first, names in the site language), number normalised to E.164 (`+306912345678`); typing `+357…` or `00357…` overrides the picker.
- **Spam:** Cloudflare Turnstile (per form, `interaction-only`, server-side Siteverify with action + hostname check), honeypot, minimum fill time, per-IP rate limit. Behind Cloudflare the real visitor IP is read from `CF-Connecting-IP` only when the request comes from a Cloudflare edge address.
- **Email:** sent with `wp_mail()`, so FluentSMTP handles server and From address. HTML table, Reply-To = visitor, subject tokens like `{form_title}`, `{name}`, `{topic}`. Test-email button.
- **Design presets:** Clean, Rounded, Glossy, Outline, Underline, Theme (uses the theme's own input styles). Accent colour (defaults to the theme's primary), corner radius, size, full-width button. Font and text colour always come from the theme; borders/backgrounds are mixed from `currentColor`, so forms fit light and dark sites.
- **No storage of submissions.** Forms live in a private post type (`nexform`, JSON in post meta) and settings in one option. Rate-limit counters are short-lived transients.
- **Greek and Bulgarian translations** for everything visitors see (`languages/nex-forms-el.mo`, `nex-forms-bg_BG.mo`), used automatically when the site language is Greek or Bulgarian. The admin is English.

Front-end weight: ~8 KB JS + ~12 KB CSS (unminified), loaded only on pages with a form. Turnstile's script loads only when the form uses it.

## Download

Latest installable zip (always the newest release):
**https://github.com/nexdev-team/NexForms/releases/latest/download/nex-forms.zip**

Use that file, not GitHub's "Source code" zip (wrong folder name, includes tests).

## Updates

Installed sites update from GitHub Releases like any other plugin: **Plugins → Updates**, the plugin's *View details* popup and WordPress auto-updates all work. The plugin row has a **Check for updates** link to skip the 6-hour cache.

- The header `Update URI: https://github.com/nexdev-team/NexForms` stops WordPress from offering the unrelated wordpress.org plugin that uses the same `nex-forms` slug.
- Before installing, the zip's SHA-256 is checked against the digest GitHub publishes for the release asset.
- If the repository is **private**, every site needs a read-only token in `wp-config.php`:
  `define( 'NEXFORMS_GITHUB_TOKEN', 'github_pat_…' );` (fine-grained, this repo only, *Contents: Read*). The public download link above also only works when the repo is public.

### Publishing a release

Version 0.1.11 was withdrawn in commit `9816fb7`. Leave its draft unpublished.
The public release stayed at 0.1.10. Use a fresh version starting with 0.1.12.
The local release script and the tag workflow reject 0.1.11 even if its changelog entry returns.

```
# first add a "## 0.2.0" section to CHANGELOG.md (English) and commit it
bin/release.sh 0.2.0      # sets the version in nex-forms.php, commits, tags v0.2.0
git push --follow-tags    # GitHub Action builds nex-forms.zip and publishes the release
```

The Action fails if the tag and the plugin version differ or CHANGELOG.md has no section for the version. That section becomes the release notes and the changelog in WordPress' *View details*.

## Usage

1. Upload/activate the plugin.
2. **NexForms → Settings:** paste the Turnstile site & secret keys (Cloudflare → Turnstile → add widget for the hostname). Send a test email.
3. **NexForms → Forms → Add new form**, edit, **Save** (Ctrl/Cmd+S).
4. Put the shortcode in a page: `[nexform id="12"]` (Shortcode block works in Gutenberg and Flatsome UX Builder).

## Hooks

| Hook | Use |
| --- | --- |
| `nexforms_submitted` (action) | `($form, $values, $context)` after a successful send — e.g. forward to Power Automate / a webhook. |
| `nexforms_pre_send` (filter) | Return `true`/`false` to replace the built-in email. |
| `nexforms_mail` (filter) | Change `to`, `subject`, `message`, `headers` before `wp_mail`. |
| `nexforms_turnstile_hostnames` (filter) | Extra hostnames accepted from Turnstile. |
| `nexforms_cloudflare_ranges` (filter) | Override Cloudflare IP ranges. |

Theme overrides: any `--nf-*` CSS variable on `.nf` (e.g. `.nf { --nf-accent: #0a7; --nf-radius: 4px; }`).

## Development

```
bash tests/release-notes.sh                    # check release eligibility and note selection
php tests/integration.php /path/to/wordpress   # 83 checks: REST, sanitising, validation, mail, Turnstile, rate limit, IPs
php tests/updater.php /path/to/throwaway-wp release.zip 0.1.1   # 12 checks: GitHub release → real plugin upgrade
python3 bin/make-translations.py                 # rebuild Greek + Bulgarian .po/.mo
bin/build-zip.sh                                # dist/nex-forms.zip, same as the release asset
```

The integration test needs a mu-plugin that captures `wp_mail` and fakes Turnstile Siteverify (see the header of `tests/integration.php`).

Requires WordPress 6.5+, PHP 8.0+. The `intl` extension is optional (localised country names and sorting).
