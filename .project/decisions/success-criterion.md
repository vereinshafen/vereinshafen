# Success criterion of the first version

Decided with the user on 2026-12-19. Result of the clarification named under
"In clarification" in IDEA.md.

## Decision

The first version is done when all of the following succeeds in a local
installation at the user's own machine, with test members and the club's real
account exports:

1. The software is installed with Docker, following the installation guide
   alone.
2. Members are created as test data, each with an e-mail address.
3. The real exports of all accounts are imported: the 3 bank accounts and
   the PayPal accounts (club plus 2 events), for the club's first business
   year, from its founding in April 2026 to 2026-12-31.
4. For every account: opening balance plus income minus expenses equals the
   closing balance of the statement. Transfers between the club's own
   accounts count neither as income nor as expense.
5. The income surplus statement (EÜR) can be produced for the club as a
   whole and for each event. The statement over all areas is the sum of the
   statements per area. A transfer between two areas (for example an event's
   share of the club's overhead) does not count in the statement over both
   areas, but is visible in the evaluation of each single area.
6. Every booking carries a category, and the statement shows the sums per
   category.
7. Receipts (files such as a PDF or a photo) can be attached to bookings. A
   list shows the bookings without a receipt. From a number in the statement
   the checker reaches its bookings, and from a booking its receipt. A
   sample of real or test receipts is enough; not every receipt of 2026 has
   to be uploaded.
8. A person with auditing experience, chosen by the user, checks the numbers
   of the statement and the receipt sample and finds them correct.
9. A mass mail arrives exactly once at every test member. The test
   addresses all end in a mailbox of the user, who counts the mails there.
10. A backup is taken and restored into a fresh installation, and the data
    is the same afterwards.
11. A small example module that lives outside the core is loaded without any
    change to the core. The module interface is declared provisional: it is
    documented in the developer handbook, but not promised to stay stable.
12. The user guide describes the way from the exports to the statement; the
    operation guide describes installation, backup and restore.

Not part of "done":

- The installation on the club's server with the real members. The user does
  this as a separate step after the local test.
- The installation without Docker. The release archive is still published,
  but only the Docker way counts for the criterion.
- Roles and rights in real use. Only the administrator works with the first
  version, so they are proven by automated tests only.

## Reasons

- Real account exports show the quirks of the club's banks and of PayPal
  before "done" is declared, where most surprises are expected.
- Test members and a local installation keep "done" independent of the work
  of entering the real members and of the club's server. The user wants to
  test locally before real data goes onto the club's server.
- The period is the first business year because the club's statutes set the
  business year to the calendar year and the club was founded in April 2026;
  complete exports for it exist from January 2027.
- The club has transfers between its own accounts, and members advance money
  and are reimbursed. Without neutral transfers the statement cannot match
  the balances. A reimbursement is an ordinary expense with the member's
  invoice as receipt.
- The statutes require a settlement of income and expenses per event and
  let each event carry a share of the club's overhead; hence the evaluation
  per area and the visible transfers between areas.
- PayPal accounts are included through the export file PayPal offers,
  because the statement per event would be wrong without them. The PayPal
  connection itself stays out of the first version.
- The example module costs little, since members, finances and mass mail are
  built on the module interface anyway, and it keeps the core from growing
  special paths for its own modules. A stable interface is not promised yet
  because the login module and the inventory will likely change it.
- Backup and restore are included for other clubs. The user's club backs up
  the whole server and does not depend on it.
- All members of the club have an e-mail address, so members without one
  need no special handling in the criterion.

## Rejected alternatives

- Real statement from real data on the club's server (all real members
  entered, mass mail to all real members): rejected because "done" would
  depend on the user's data entry and on the production server; the user
  tests locally first.
- Test data only, in a test installation: rejected because whether the
  software copes with the club's real bank and PayPal exports would only
  show after "done".
- A stable, documented module interface proven by an outside module in the
  first version: rejected in favour of the provisional interface with an
  example module in the repository.
- Both installation ways (Docker and bare metal) counting for "done":
  rejected; the club will use Docker, one way is enough.
- Uploading every receipt of 2026 for the test: rejected; a sample is
  enough.

## Consequences for the scope (for IDEA.md, not yet entered there)

The user named these during the clarification; they extend the scope of the
first version beyond what IDEA.md lists today:

- Receipt management in the finance module: the user called it important
  (invoices, purchases a member paid for).
- Categorisation of bookings: the user called it sensible. Not discussed in
  detail: whether categories are fixed or freely definable, and who defines
  them. Item 6 above is the smallest form and was worded by Claude.
- Marking a booking as a transfer between own accounts, including transfers
  between areas.
- File import of the PayPal export, besides the bank exports.
- Backup and restore.
- An example module in the repository.
