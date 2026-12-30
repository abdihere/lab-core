# Neuroplasticity Lab

WordPress plugin (`lab-core`) for a research lab website: content types, roles,
member CV pages, member admin and styling.

## Set up from scratch
The repo holds code only. To restore an existing site you also need a backup of
the **database** and **wp-content/uploads** (pages, members, menus, synced
patterns, Customizer and plugin settings).

1. Install WordPress and restore the backup, if you have one.
2. Install the Kadence theme.
3. Install plugins: Advanced Custom Fields, Kadence Blocks, Kadence Security,
   LiteSpeed Cache, Magic Login, WP Mail SMTP.
4. Create an FTP account limited to `wp-content/plugins/lab-core`.
5. Clone this repo and create `.env` (never commit it):

       FTP_HOST='server name matching the FTP certificate'
       FTP_USER='user@example.org'
       LFTP_PASSWORD='password'
       SITE_URL='https://example.org'

6. Run `./deploy.sh` (needs `bash`, `php`, `lftp`, `curl`).
7. Activate **Lab Core**, then save Settings > Permalinks.
8. Configure WP Mail SMTP, Magic Login, LiteSpeed and security settings.

## Emails and privacy
- A member's login email is private and lives on their user account.
- The public email is optional and shown on the profile.
- CSV columns: `email` (private login), `public_email`.

## Dates and fonts
- Member start and end: `2024` or `2024-09`.
- `assets/fonts/Vazirmatn.woff2` is self-hosted (SIL OFL).

## Accounts
- `/sign-in/`, `/sign-up/` and `/my-account/` are created automatically.
- Sign-in is by emailed link (Magic Login). Passwords work only for admins.
- Only admins and editors can open wp-admin.
- Invitations: Members > Overview has an Invite button per member with a login email, and a test button that emails only you. Nothing is sent automatically.
- Turn on Settings > General > Anyone can register, default role Subscriber.

## Section navigation
`inc/rail.php` lists a member page's sections when there are three or more: beside the CV on screens from 1500 px, and as a bar under
the site header on phones up to 600 px. The same file keeps the left column and its photo in view while scrolling, and makes
the photo smaller on short screens.

## Member editor
- Signed-in members edit their own member page: an Edit button sits on each section. Admins can edit any member page.
- `/my-account/` sends members to their page. It holds workshop registrations, and edits hidden or draft profiles.
- Members > Changes sets whether member edits publish immediately (default) or wait for an admin, and shows waiting edits before and after.
- Members drag and zoom their photo in Edit profile; the frame has the same 4:5 shape as every member photo on the site. The browser crops it to 4:5, at most 960 px wide, and uploads only the cropped JPG, so the original is not kept.
- Members can edit their role in the lab and the dates they joined and left. Only admins change names, the member group (PI, PhD Student and so on) and alumni status.

## CV entries
- Stored in post meta `member_entries_<section>`.
- A section with entries replaces its old text box on the public page.
- Both editors send entries as one JSON field, so long lists are safe from PHP's `max_input_vars` limit. wp-admin sends only the sections that were edited.
- Member pages show the newest 10 publications, with a button for the rest. Books and book chapters have their own section.
- Admins can import JSON from the member edit screen.

## Certificates
Made with [certqr](https://github.com/abdihere/certificate-qr-generator); this plugin only links to them.
1. Workshops > Registrations: mark who attended, save, then **Download certificate list**.
2. Load it in certqr, make the certificates and upload the `site` folder, for example to `/certificates/ephys2026/`.
3. Put the address of `find.html` in the workshop's **Certificate page** field.
4. Upload the `people.csv` that certqr gives back. Attendees then see their certificate in My account.

QR codes contain the full address, so never move or rename an uploaded certificate folder.

## Database-specific values
- `inc/site.php` uses synced pattern IDs 1263 (header) and 1275 (footer).
- A synced pattern titled `404` is used for missing pages.
- The photo placeholder is a file in `wp-content/uploads`.

## Styling
Where to change what, all in **Appearance > Customize**:
- **Colors, fonts, buttons, page layout, titles and shadows:** Kadence's own sections. Main button colors follow the palette.
- **Lab design:** header sizes, page margins and widths, photo and card sizes, section headings, corners. Defined in `inc/design.php` and used in the CSS as `--lab-*`.
- **Lab name in the header:** Site Identity > Site Title.
- **Anything else:** Additional CSS. It loads after the plugin's CSS, so it wins over a rule with the same selector.

The home page, header, footer and 404 page are edited in the block editor.

The first page load after this version is deployed moves the layout, title and shadow settings that the plugin used to force into Kadence's
settings, once per site. The earlier Kadence settings are kept in the option `lab_design_before`.

Lab design and Kadence settings are both theme settings, so Kadence's **Customize > Import/Export** file holds them all.

## Copying the design to another lab site
Not finished. The settings file above carries colors, fonts and Lab design. Still missing:
- The header, footer, 404 and social patterns, both menus, the home and Members pages and the contact form have to be moved by hand.
- `inc/site.php` finds the header and footer by this site's pattern IDs.
- The photo placeholder is this lab's logo file.
- Workshop fees are always in toman.

## Workshops list
`/workshops/` is drawn by `inc/workshops.php`: upcoming workshops as cards by date, then past ones. A card shows the
featured image, or the date if there is none. Pictures are never cropped, because most are upright posters. On the workshop
page a poster sits beside the text and opens in full size. Registration closes at the last day to register, or when the workshop starts.

## Link previews
`inc/site.php` prints the description and Open Graph tags. The text comes from the page itself and the image is
its featured image, or the site logo.

## Daily work
Commit, `git push`, `./deploy.sh`. Deleted or renamed files must also be
removed from the server by hand.

## Roadmap
1. **Members:** built, invitations work on the live site. Left: try it with a real member, choose the edit rule in Members > Changes, invite everyone.
2. **Workshops:** built. Left: a real registration, cancellation and certificate on the live site. Later: workshops with several sessions.
3. **Publications page:** planned.
4. **News and photo gallery:** planned, along with their menu links.
5. **Site setup for another lab:** planned, see Copying the design to another lab site.
6. **Home page:** partly built. Left: latest workshops, news and publications.
7. **Before launch:** content fixes, privacy page, contact form test.
8. **Move from the subdomain to the main domain:** planned, see below.
9. **After launch:** Telegram bot.

## Moving to the main domain
Not started. The site runs on a subdomain until launch.

Before:
- [ ] Back up the files and database of both sites, and check that the backups open.
- [ ] List what is on the main domain now and what has to stay.
- [ ] **Leave `/certificates/` on the main domain exactly where it is.** Printed QR codes point to it, so moving or overwriting it breaks them.
- [ ] Check that no page on the new site has the address `/certificates/`.

Move:
- [ ] Move WordPress to the main domain and check its HTTPS certificate.
- [ ] Replace the old address in the database with a tool that handles serialized data, such as `wp search-replace`, with a dry run first. Home page images contain the subdomain.
- [ ] Update `SITE_URL` and the FTP details in `.env`, and point the FTP account at the new `lab-core` folder.
- [ ] Redirect every subdomain address to the same page on the main domain (301).
- [ ] Save Settings > Permalinks, then purge LiteSpeed Cache.

After:
- [ ] Scan a printed certificate QR code and open the certificate search page.
- [ ] Test the sign-in email, an invitation, a registration, the contact form and a link preview.
- [ ] Check that Settings > Reading allows search engines.
- [ ] Search the pages for the old subdomain, and keep the old site's backup until all of this passes.
