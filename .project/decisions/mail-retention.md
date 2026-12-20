# Mail retention (Q13)

Date: 2026-12-20. Clarified with the user in a session of its own.
Affects: MAIL-05, MASS-04, the ARCHITECTURE.md sections "Core: mail" and
"Core module: mass mail", the DECISIONS.md entry "2026-12-20 Sent mails are
deleted after an adjustable period", phase 13.

## Question

What happens to sent mails and sent mass mails: are they deleted after a
period, and do mass mails stay as a record?

## Decision of the user

Option 1 (user: "Variante 1"):

- A sent mass mail stays permanently as a record: subject, text,
  attachments, counts and the recipient list with name, address and
  delivery state.
- Only the single mails under "System > Mail" are deleted automatically
  after the adjustable period of the mail settings, 90 days by default
  (MAIL-05 stays as it is). This includes the single mails a mass mail
  produced; the recipient entry of the mass mail keeps its state when its
  mail has left the outbox.
- Deleting a member works as decided before: every mail to that person is
  deleted at once, and the recipient entries of mass mails lose name and
  address (the mass mail stays and shows "Gelöschtes Mitglied").

Consequence for the documents: MASS-04 no longer ends with the period of
MAIL-05; a mailing that is `done` or `stopped` is not deleted with its
recipients and attachments when the period has passed.

## Reasons

- Storage is no reason to delete: a text mail is a few kilobytes
  (10,000 mails roughly 20 to 50 MB), attachments of a mass mail are
  stored once and not per recipient.
- Privacy is the only reason to delete. The outbox under "System > Mail"
  is a technical log nobody needs after the period, and it also holds
  mails to people who are not members.
- A sent mass mail can be needed as a record, for example to show that the
  invitation to the general meeting went to all members in time. That
  needs the mailing with its recipient list.
- The personal data in the recipient lists is removed when the member is
  deleted, which is the point at which the club stops keeping that
  person's data anyway.
- No legal advice was given. Commonly assumed: a club may keep invitations
  and records of resolutions as long as it may need them as proof; the
  GDPR asks for a justified duration, not a fixed number of days.

## Rejected alternatives

- Option 2, everything leaves after the period, mass mails with recipient
  lists and attachments included (what was planned until now): cleanest
  for privacy, but the record is gone after 90 days unless the board
  raised the one period for all mails beforehand.
- Option 3, nothing is deleted automatically: least to build, but the
  outbox grows without end, mails to non-members stay forever, and the
  user had already said no to keeping sent mails without a period.

## Further points, confirmed by the user

Proposed together with the main question and confirmed by the user as a
list ("Passt so"):

1. The period for single mails can be switched off (empty or 0 means
   "never").
2. Mass mails get a setting of their own for a period, "never" by default,
   for a club that wants to be stricter.
3. Attachments stay with their mass mail and leave only together with it.
4. Failed mails are deleted after the same period as sent ones, counted
   from their creation.
5. A sent mass mail can be deleted by hand, with a confirmation (not
   possible today).
