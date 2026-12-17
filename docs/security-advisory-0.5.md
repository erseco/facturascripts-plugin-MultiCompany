# MultiCompany security advisory 0.5

**Published by:** Ernesto Serrano
**Affected versions:** 0.1, 0.2 and 0.4
**Fixed version:** 0.5
**Severity:** Medium, CVSS 3.1 base score 4.3
(`CVSS:3.1/AV:N/AC:L/PR:L/UI:N/S:U/C:L/I:N/A:N`). First published as "Low";
re-rated in 0.6 (see [Severity](#severity)).
**Weakness:** CWE-863 (incorrect authorization)

## Summary

The customer, supplier, agent and contact pages of FacturaScripts include a
"sent emails" tab. MultiCompany classifies sent emails as administrative
records, but up to 0.4 it only hid unsupported records from restricted users,
not administrative ones. A restricted user who could open those pages saw the
emails sent to that customer, supplier, agent or contact, including emails
about documents of companies that are not assigned to them.

## Impact

Demonstrated on the 0.4 code with a restricted user assigned to one company:

| Data | Exposed before 0.5 |
|---|---|
| Subject, recipient, date, sending user, opened and attachment flags | Yes, in the tab |
| The same columns exported to CSV/XLS/PDF from the tab | Yes |
| Message body and attachments | No (the email page itself was already denied) |
| Write access or access to another company's records | No |

The subject of a document email can contain the document number and the
sending company's name. No amounts, lines or attachments were exposed.

Requirements: an authenticated, non-administrator user whose native role
allows opening customer, supplier, agent or contact pages. Administrators are
not affected: they can see every company by design.

## Severity

The score follows the impact demonstrated above:

- **Attack vector and complexity (AV:N/AC:L):** a normal web request to a
  page the user's role already allows.
- **Privileges and interaction (PR:L/UI:N):** an authenticated user with a
  low-privilege role; no other user has to do anything.
- **Scope (S:U):** the data belongs to the same FacturaScripts installation
  the user signs in to.
- **Confidentiality (C:L):** the subject and recipient of an email can carry
  confidential business or personal information (a document number and a
  company's name, a person's email address). The attacker cannot choose which
  emails exist, and body, attachments and amounts are not exposed, so the
  disclosure is limited, not total.
- **Integrity and availability (I:N/A:N):** none.

0.5 published the issue as "Low" from the narrower reading of "metadata only".
Because subjects and recipients can themselves be confidential, 0.6 re-rates it
with CVSS as Medium. The fix and the affected versions do not change.

## Fix

0.5 hides lists of administrative records (sent emails, logs, settings,
users...) from restricted users in every tab of every page, and rejects
requests to open or export them. The only administrative form a restricted
user can open is their own user profile.

## Recommendation

Upgrade to 0.5. There is no configuration workaround for earlier versions
other than removing the customer, supplier, agent and contact pages from the
roles of restricted users.

## Reporting

Report security issues privately to `info@ernesto.es`. Do not open a public
issue with exploitable details.
