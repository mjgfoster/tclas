=== TCLAS Board Report ===
Version: 1.1.0
Requires: WordPress 6.4+, PHP 7.4+
Reads from: Paid Memberships Pro, The Events Calendar, Event Tickets

One admin page, Dashboard > Board report, with the numbers for board
meetings. Only administrators (manage_options) can see it. It only reads;
it never changes anything on the site.

What it shows
- Members, two ways: memberships (paid accounts: every level except the
  free Household Member level) and members (people). A membership is one
  person; a household also counts the adults the owner has invited who
  have their own login. Children and household adults without a login
  are not counted; a note says how many households have added anyone.
- Membership records whose WordPress user was deleted are skipped and
  reported in a note.
- New since a date (default: 30 days ago). New memberships = people whose
  first-ever paid membership started on or after that date (renewals and
  level changes don't count). New members = those people plus household
  members whose account was created on or after the date, including
  people who joined a household that already existed (listed separately).
- Upcoming events (starting today or later, next 40): for each ticket or
  RSVP, sold/reserved, capacity and remaining, plus an event total.
  Pending orders show as "(+N pending)". Unlimited capacity shows as
  "Unlimited". The event total uses Event Tickets' own event capacity, so
  shared capacity is counted once. Events with no tickets are listed
  together at the end.
- A Print button; the printout drops the admin menu and toolbar.

If Paid Memberships Pro or The Events Calendar/Event Tickets is inactive,
that section shows a notice instead.

Install (local copy first)
1. Plugins > Add New Plugin > Upload Plugin, choose tclas-board-report.zip,
   Install Now, Activate. (Or unzip into wp-content/plugins/.)
2. Open Dashboard > Board report.

Check it against what you already know
1. Members: compare the total with Memberships > Members (filter: all
   active). Per-level counts should match that list filtered by level.
2. New members: set the date to the last board meeting and compare with
   the members list sorted by start date.
3. Tickets: open an upcoming event's Attendees screen and compare the
   going/sold count and capacity with the page.
4. Click Print and check the preview.
