# NAB Staff Portal

Private workspace for the NAB Customer Care team, at members.nabsolutions.ca/staff/.
Built by Amit. Runs next to the NAB Member Portal plugin on the same site.

## Status
v2.1.0 (Matthew's asks): files on tickets, and members are told when a ticket is resolved or closed. See Tickets below. v2.0.0: tickets. Freshdesk is gone (client's decision, Dec 2026): the member portal's Support Center and Collection Assistance open tickets here (`inc/tickets.php`), staff answer them, and members read and reply in their Support Center. Titles and text are read raw and decoded (`nab_staff_title()`, `nab_staff_content()`), so apostrophes and & show as typed. v1.4.4: uploading starts as soon as files are picked or dropped (staff were waiting on "Ready" without pressing Upload). A name typed first is used for a single file. The Upload button now opens the file picker, or saves pasted text. v1.4.3: faster uploads. The page no longer waits 1.5 s and reloads after an upload: each new document is added to the top of the table straight from the upload reply (`addRow()` in `staff.js`; the reply now carries `fileUrl`). The upload itself takes milliseconds; what remains is the server loading WordPress for the request (one per file). v1.4.2: uploads show clearly what is happening. Chosen files are listed with their size (a file over the limit is marked "Too big" before upload), the button says "Upload 3 files" and spins while it works, each file gets a progress bar ("Uploading 45%", then "Reading the text", then Uploaded / Saved, no text / Not uploaded with the reason), files can be dropped on the box, and new documents are marked New in the list. Uploads use XMLHttpRequest for the progress (`postWithProgress()` in `staff.js`). v1.4.1: the sidebar logo sits on the sidebar colour with no white box behind it (`.logo-chip` in `staff.css`). Use a logo file with a transparent background that reads on dark blue. v1.4.0: Documents take several files at once (uploaded one by one, so one bad file doesn't stop the rest; each is named after its file). The size limit shown and checked is the lower of 10 MB and the server's own PHP limit (`nab_staff_doc_max_bytes()`, from `wp_max_upload_size()`; many hosts allow only 2 MB), and a file the server refuses now says why instead of "Choose a file". Matthew reported he couldn't upload more documents. Uploading needs the Care Manager role. v1.3.1: the logo is set in wp-admin, Pages > Dashboard > "Staff Portal" box (ACF image field `nab_staff_logo`, registered in code in `inc/store.php`, same page as the OpenAI key). Empty = website logo. The v1.3.0 in-portal logo upload was removed (the client wanted it in the backend). v1.2.0: the sidebar shows the site logo from Appearance > Customize > Site Identity (Logo, else Site Icon, else the "NAB" mark; `nab_staff_logo()` in `inc/store.php`), and the Site Icon is the tab icon. v1.1.0 added the People screen. v1.0.0 connected all screens; v0.5 was the design only. v1.3.1: the logo is set in wp-admin, Pages > Dashboard > "Staff Portal" box (ACF image field `nab_staff_logo`, registered in code in `inc/store.php`, same page as the OpenAI key). Empty = website logo. The v1.3.0 in-portal logo upload was removed (the client wanted it in the backend). v1.2.0: the sidebar shows the site logo from Appearance > Customize > Site Identity (Logo, else Site Icon, else the "NAB" mark; `nab_staff_logo()` in `inc/store.php`), and the Site Icon is the tab icon. v1.1.0 added the People screen. v1.0.0 connected all screens; v0.5 was the design only.

Screens: Home (ticket counts, shortcuts, recent documents, team topics), Tickets (list with Mine, Unassigned, All open, Waiting on member, Resolved, All, search) and one ticket (hidden screen `ticket`, `?t=1001`), Reply Assistant (paste an email, get a reply based on our policies), Member Lookup, Documents, Team Discussions (topics with votes and comments).

## Tickets (v2.0.0)
- **Where they come from**: the member portal's Support Center (`source` portal), Collection Assistance (`collection`, topic Collection Assistance), or staff logging a call or email (`staff`, "New ticket"). Each gets the next number from option `nab_staff_ticket_seq` (starts at 1001, so they never look like the old Freshdesk numbers, which were in the hundreds).
- **Storage**: private post type `nab_staff_ticket`, meta listed at the top of `inc/tickets.php` (`_thread` holds the conversation: member, staff reply, internal note, event).
- **Statuses**: Open, Waiting on member (after a reply, by default), Resolved, Closed. Members see Received, Waiting on you, Resolved, Closed. A member reply opens the ticket again; on a Closed ticket members can't reply. An open ticket whose last message is the member's shows "No reply for Nh" after 24 hours (`nab_staff_ticket_late_hours` filter).
- **Who does what**: everyone with the staff portal can see, take, reply to, note, assign and change any ticket. Only managers can delete one. Replying to an unassigned ticket assigns it to you.
- **Emails** (all from noreply@, with a button to the portal, because replies to noreply@ are never read): member gets "We got your request #N" and each reply; the assignee gets "assigned to you" and "new reply"; a new unassigned ticket from a member goes to all Care Managers (or the site admin email if there are none). Members also get a bell notification for each reply.
- **Files (v2.1.0, `inc/ticket-files.php`)**: members attach proof (charges, redacted bank statements, screenshots) when they open a ticket or reply; staff can attach files to a reply, a note or a ticket they log. Up to 5 files a message, 10 MB each (or the server's lower PHP limit): PDF, JPG, PNG, WEBP, HEIC, Word, Excel, CSV, TXT. The content must match the extension (a renamed script is refused). Stored in `uploads/nab-staff-docs/tickets/` under random names (the folder is closed to the web) and only sent through PHP: `action=nab_staff_ticket_file` for staff, `action=nab_staff_member_file` for the member who owns the ticket, and never a file on an internal note. Photos show as thumbnails, other files as links. Deleting a ticket deletes its files. Emails only name the files; they are opened in the portal.
- **Resolved or closed (v2.1.0)**: setting the status to Resolved (button or list) or Closed emails the member ("Your ticket #N is resolved / closed") and adds a bell notification (`nab_staff_ticket_notify_member_done()`). A reply sent with "After sending: Resolved" says so inside the reply email instead, so the member gets one email, not two.
- **AI**: "Suggest a reply" on a ticket sends the whole conversation (internal notes as background, never quoted) through the same Reply Assistant (`nab_staff_ai_reply()`), so masking, documents, tone buttons and limits are the same.
- **Member side**: `nab-member-portal/inc/support.php` calls `nab_staff_ticket_create()`, `nab_staff_ticket_member_list()`, `nab_staff_ticket_member_get()` and `nab_staff_ticket_member_reply()`. Members only ever see their own tickets (`nab_staff_ticket_owned()`), and never notes or events. If this plugin is off, new requests are emailed to admin@ instead.
- Old Freshdesk tickets are not imported; they stay in the Freshdesk account until it's closed.

## Roles
| Role | Can do |
|---|---|
| NAB Staff | Open the staff portal, work tickets, use the reply assistant and member lookup, read documents |
| NAB Staff Manager | All of the above, plus delete tickets, get new ticket alerts, upload and switch documents on or off, People (add, change role, remove) and the Member Access shortcut |
| Administrator | Everything |

Screens check permissions (`nab_staff_portal`, `nab_staff_manage_docs`), never role names. See `inc/roles.php`.
Staff (not admins) are sent to /staff/ after logging in, and if they open the home page or any member portal page (the member portal sends logged-in people to its dashboard). Members and logged out visitors can't open it.

## Files
| Path | What it does |
|---|---|
| `nab-staff-portal.php` | Plugin header, constants, loads `inc/` |
| `inc/roles.php` | Roles, permissions, `nab_staff_can()`, login redirect |
| `inc/screens.php` | The list of screens (`nab_staff_screens()`), page addresses, icons |
| `inc/router.php` | `/staff/` and `/staff/{slug}/`, access checks, no cache, admin menu link |
| `inc/store.php` | Private post types `nab_staff_doc` and `nab_staff_topic`, the private upload folder, date and name helpers |
| `inc/documents.php` | Upload (PDF, .docx, .txt, several at once, max 10 MB or the server's lower limit, or pasted text), text extraction, edit text, switch on/off, delete, download |
| `inc/discussions.php` | Topics: create, vote, comment, status (author or manager), delete |
| `inc/members.php` | Member search, profile (reads member portal data), Freshdesk tickets, resend login email, short brief for the assistant |
| `inc/assistant.php` | Hides card/SIN/bank numbers, picks document text, calls OpenAI, cleans the reply (no em dashes or emoji), tones |
| `inc/ticket-files.php` | Files on tickets: checks, private storage, download links for staff and members |
| `inc/tickets.php` | Tickets: create (member portal or staff), lists and counts, reply, note, assign, status, priority, topic, delete, AI suggestion, member side functions, emails |
| `inc/team.php` | People: add a person (staff invite email with a set-password link), change role, resend invite, remove (logs out, blocks login). Also stops the member welcome email for staff accounts |
| `inc/ajax.php` | One endpoint `admin-ajax.php?action=nab_staff&do=<task>`: nonce, then permission per task (`nab_staff_ajax_tasks()`), then the handler |
| `templates/layout.php` | Sidebar, top bar, loads the current screen |
| `templates/screens/*.php` | One file per screen |
| `assets/css/staff.css`, `assets/js/staff.js` | Look and behaviour |

## Adding a screen
1. Add an entry to `nab_staff_screens()` in `inc/screens.php`.
2. Create `templates/screens/{file}.php`.
That's it: it shows in the sidebar, gets its own address and the permission check.

## How it works
- **Reply Assistant**: card, SIN and bank numbers are replaced before anything leaves the site; phone numbers are kept. All documents that are switched on are sent if they fit (about 24,000 characters), otherwise the parts that match the email best. OpenAI key and model come from the member portal (`nab_portal_ai_config()`, same as Nabby). Limit: 120 AI requests per person per hour. If no document covers the question, the reply says the team will check and a warning shows.
- **Member Lookup**: only members are found (admins and staff are left out). Reads `nab_access_state()`, score history, dispute letters, Collection Assistance requests and `nab_last_login` from the member portal. "Resend login email" uses the member portal's welcome email, once per 10 minutes per member. Managers also get a link to Member Access.
- **Documents**: files go to `uploads/nab-staff-docs/` with a random name and are blocked from direct access; downloads go through a nonce-checked AJAX link. The extracted text is what the assistant reads, so check PDFs with "Edit text".
- **People**: shown as "Customer Care" (role `nab_staff`) and "Care Manager" (`nab_staff_manager`). A manager can't change their own account or a site admin. An email that already belongs to a member is refused, so a member never loses their member portal. Removed people keep their account with no role and the `nab_staff_removed` flag; they can't log in, and adding the same email again gives access back. Staff added in WordPress (Users > Add New) also skip the member welcome email.
- **Discussions**: the author votes for their own topic. An open topic becomes "Being discussed" when someone else comments.
- Every member portal function is checked with `function_exists`, so the staff portal still loads if the member portal is off (those parts then show empty).

## Testing
`bash dev/harness/run-tests.sh` runs the staff checks too (`dev/harness/staff/`: a stand-in WordPress with several users, fake OpenAI and Freshdesk, and `flow.js` which clicks through every screen as manager, staff, member and guest).

## Ideas for later
- Home: the most common questions of the week (needs saved replies history).
- Saved replies the team can reuse.
- Freshdesk: open a ticket's reply straight from Member Lookup.
