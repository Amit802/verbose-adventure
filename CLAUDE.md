# NAB Member Portal

WordPress plugin for NAB Solutions (nabsolutions.ca, member site members.nabsolutions.ca). Client: Matt. All plugin code is in `nab-member-portal/`; read `nab-member-portal/DEVELOPER.md` first (folder map, rules, add-a-tool checklist, roadmap and status).

## Working on a change
1. Make the change following DEVELOPER.md (tool registry in `inc/tools.php`, shared look in `inc/ui.php`, icons only via `nab_portal_icon()`).
2. Bump the version in **both** the plugin header and `NAB_VERSION` (`nab-member-portal.php`), and note it in DEVELOPER.md.
3. Test everything with one command: `bash dev/harness/run-tests.sh` (see `dev/harness/README.md`). Add a flow there for any new tool.
4. Commit, push, then build the zip the client uploads:
   `git archive --format=zip -o <scratchpad>/nab-member-portal-vX.Y.Z.zip HEAD nab-member-portal`
   The client installs it with Plugins > Add Plugin > Upload > "Replace current with uploaded" (no delete needed; member data is in user meta and survives).

## Staff Portal
`nab-staff-portal/` is a second plugin (author Amit) for the Customer Care team at /staff/: tickets, Reply Assistant (AI), Member Lookup, Documents, Team Discussions, People. Read `nab-staff-portal/DEVELOPER.md`. Version in its header and `NAB_STAFF_VERSION`; zip it the same way (`HEAD nab-staff-portal`). Its tests run in the same `run-tests.sh`. Since v2.0.0 / member portal v1.28.0 there is no Freshdesk: member tickets live in the staff portal.

## Main site (nabsolutions.ca)
`main-site/mu-plugins/nab-brevo-integration.php` is the copy of the sign up mu-plugin that runs on the main site: Gravity Forms 3 and 12 → creates the portal account (`nab/v1/create-member`), adds the Brevo contact, emails the login. The real file holds the Brevo API key; this copy has a placeholder, never commit the key. Each sign up sends 3 emails (v1.21.1): GF "Your Next Steps" (signed agreement), this file's "Your Portal Access", GF admin notification.

## House rules
- Member-facing text: plain, human, short. No em dashes, no emoji. Don't change the left sidebar's look.
- The user writes in Hinglish; answer in Hinglish. Messages drafted for Matt or the boss: short, chat style, English, no lists, not AI-sounding.
- Never repeat or use member/test login details that appear in screenshots.

## Business facts (from nabsolutions.ca)
$20.45/week membership, paid by PAD only, no refunds. Main products: Lending Finder Program (20+ lenders) and credit education/coaching. Website policy: cancel with 30 days' written notice, access and billing continue 30 days.

## Open items
- 30-day notice: decided (Dec 2026). Removed from the portal (v1.26.1); remove it from the main site's sign up form (Gravity Forms 3 and 12) too. Membership and PAD agreement text stays as signed. Portal cancel keeps access until the next Friday.
- Known security issues are listed at the end of DEVELOPER.md.
