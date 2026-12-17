# MultiCompany security advisory 0.5

**Published by:** Ernesto Serrano
**Affected versions:** 0.1, 0.2 and 0.4
**Fixed version:** 0.5
**Severity:** Low (limited disclosure of email metadata to authenticated users)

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
