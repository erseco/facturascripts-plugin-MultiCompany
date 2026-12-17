# MultiCompany security advisory 0.6

**Status:** fixed in 0.6.

**Distributed versions.** The affected versions are the GitHub prereleases
0.1, 0.2, 0.4 and 0.5 (0.3 was never released). They were also uploaded to
the FacturaScripts forja as beta builds; on 2026-12-17 the forja still lists
the plugin as pending review, not as available for download. Development
branches are not counted as releases.

**Published by:** Ernesto Serrano

0.6 walked every native FacturaScripts controller as a restricted user, with
marked records in two companies (`NativeControllerAuditHttpTest`). It found
two disclosures that hidden buttons did not cover.

## 1. Sub-accounts and balances of another company

**Affected versions:** 0.5 (demonstrated) and, by code analysis (same gate and
action rules), 0.4 and 0.1. 0.2 is not affected: its action allowlist denied
the search.
**Severity:** Medium, CVSS 3.1 base score 6.5
(`CVSS:3.1/AV:N/AC:L/PR:L/UI:N/S:U/C:H/I:N/A:N`).
**Weakness:** CWE-639 (authorization bypass through a user-controlled key).

**What happened.** Some shared records (product families, products, taxes and
withholdings) have a sub-account picker. Its search sends the fiscal year to
search in. MultiCompany only checked the requested fiscal year on company
pages, not on shared ones. A restricted user who could open one of those pages
could therefore search the sub-accounts of a fiscal year of any company, also
one not assigned to them. The results include each sub-account's code, name
and **balance**.

**Requirements:**

- an authenticated, non-administrator user;
- a native role that allows a shared page with a sub-account field;
- the code of the other company's fiscal year. These codes are short, and
  issue 2 below listed them.

**Severity.** The balances of every sub-account of another company describe
that company's financial position. That is a serious confidentiality impact
(C:H). There is no write access (I:N/A:N).

**Fix.** Shared pages now check that the fiscal year, print format and other
company records the request names belong to the active company. The picker
only offers and searches the active company's fiscal years, and filters out
the selected sub-account when it belongs to another company.

## 2. Names of other companies' records in option lists

**Affected versions:** 0.1 to 0.5.
**Severity:** Medium, CVSS 3.1 base score 4.3
(`CVSS:3.1/AV:N/AC:L/PR:L/UI:N/S:U/C:L/I:N/A:N`).
**Weakness:** CWE-200 (exposure of sensitive information to an unauthorized
actor).

**What happened.** Some lists in pages a restricted user may open showed every
company's records:

- the list filters (warehouse, payment method, fiscal year, company);
- the fiscal year selector of the sub-account picker, grouped by company name;
- the print format menu.

They are fed by the core's cached data sources, not by the scoped queries. A
restricted user could see, for companies not assigned to them:

- the names of their warehouses, payment methods, fiscal years and print
  formats;
- the companies' own names.

A print format of another company could also be applied when printing a
shared record (its title, footer text and logo).

**Severity.** Names only: no documents, amounts or accounting entries
(C:L, I:N, A:N).

**Fix.**

- **Options:** the list filters, the fiscal year selector and the print format
  menu only offer the active company's records.
- **Printing:** a format of another company is ignored.
- **Administrative pages:** they keep their global lists.

## Recommendation

Upgrade to 0.6. It requires FacturaScripts 2026.7 or later: before 2026.7 the
core does not sign autocomplete and select requests, and any user who can open
a record page can query any table with them, other companies' data included.
Upgrade the core first.

If you cannot upgrade yet, removing the shared pages that have a sub-account
field from the roles of restricted users removes issue 1.

## Reporting

Report security issues privately to `info@ernesto.es`. Do not open a public
issue with exploitable details.
