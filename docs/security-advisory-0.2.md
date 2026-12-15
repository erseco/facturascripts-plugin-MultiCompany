# MultiCompany security advisory 0.2

**Published by:** Ernesto Serrano
**Affected versions:** 0.1
**Fixed version:** 0.2
**Severity:** Medium (exposed signing secret; integrity and defense-in-depth bypass)

## Summary

Version 0.1 stored the signing secret of the company selection token in
`MyFiles/multicompany.secret`, inside the web root. In the Docker deployment,
the web server served that file over HTTP without authentication.

An authenticated attacker who knows the secret can forge the company
selection token for their own account and the server-issued form context used
by the stale-form protection. The 0.1 company context still rechecks the
user's company assignments after validating the token, so the exposed secret
does **not** by itself grant access to a company the user is not assigned to.
This was verified in an isolated 0.1 installation (see "Demonstrated impact").

The secret is bound to the user's nick and to a hash of the authentication
`logkey`, so the secret alone does not allow forging a token for another user's
session. It does not reveal passwords or accounting records.

## Impact

- Forging a valid company selection token for companies **already assigned**
  to the attacker's account (selection integrity is compromised).
- Forging the form context, which defeats the stale-form protection.
- It does **not** grant access to unassigned companies: the assignment check
  still applies.
- It does not grant access to another user's session without that user's
  `logkey`.
- Records can be read or modified only within the permissions of the
  attacker's account.
- There is no evidence in the repository of exploitation, and this advisory
  does not claim that credentials or accounting data were compromised.
  Deployed instances must be reviewed by their administrators.

The exposed secret must be considered compromised even if no suspicious
activity is found.

## Proof of the exposure

In a 0.1 Docker deployment, a request to:

```
GET /MyFiles/multicompany.secret
```

returned the file contents with HTTP 200. Version 0.2 removes the file and the
URL returns 404.

## Immediate mitigation (before upgrading)

- Restrict access to the affected installation (network, VPN or HTTP
  authentication) and block `/MyFiles/multicompany.secret` in the web server.
- Do not disable MultiCompany as the only mitigation: that removes the company
  authorization restrictions entirely.
- Do not rely on deleting the file alone: 0.1 generates it again when needed.
- Review the web server access log for downloads of that URL.

## Demonstrated impact

Tested on an isolated 0.1 installation with a user assigned to company A only
and a second company B:

| Attempt | Result |
|---|---|
| Token signed with the exposed secret selecting unassigned company B | Rejected (`CompanyContext` returns no company) |
| Token signed with the exposed secret selecting assigned company A | Accepted |
| Form context forged with the exposed secret for company A | Accepted by the stale-form check |

The demonstrated impact is therefore a compromise of selection integrity and
of the stale-form protection, not a direct company-authorization bypass.

## Upgrade to 0.2

1. Back up the database and `MyFiles`. Do not restore the old secret later.
2. Install the 0.2 ZIP and let FacturaScripts deploy and update the plugin.
3. Verify that `MyFiles/multicompany.secret` no longer exists. The 0.2
   migration deletes it. If it is still present, delete it manually.
4. If `FS_MULTICOMPANY_SECRET` is configured in `config.php`, make sure it is a
   new random 64-hex value. Never copy the old file contents into it. The
   migration aborts if it detects that the old value was reused.
5. Purge reverse proxy and CDN caches for `/MyFiles/multicompany.secret`.
6. Restart PHP workers so opcache reloads the plugin.
7. Users will be asked to select a company again. Authentication cookies are
   not signed with this secret and are not invalidated by the rotation; ask
   users to log out and in again if you want to invalidate them too.
8. Review company assignments and, if you suspect abuse, rotate user
   passwords/logkeys and review the access logs.

## Secret rotation

0.2 generates a new secret automatically in a private directory outside the
web root. For multi-node installations, configure the same new
`FS_MULTICOMPANY_SECRET` (64 lowercase hexadecimal characters, generated with
`bin2hex(random_bytes(32))`) on every node through private configuration.

Never reuse the 0.1 value. Losing the new secret only invalidates active
company selections; business data is not affected.

## Session invalidation

- Company selection tokens: invalidated by the secret rotation.
- Form contexts: invalidated by the secret rotation.
- Authentication cookies: not affected by this secret. To invalidate them,
  log out users or rotate their `logkey`.

## Verification

- `curl -I https://your-install/MyFiles/multicompany.secret` returns 404.
- After login, the company selection screen is shown.
- Existing company assignments, branding and accounting records are intact.
- A restricted user only sees the companies assigned to them.

## Reporting

Report security issues privately to `info@ernesto.es`. Do not open a public
issue with exploitable details. Please include the MultiCompany version,
FacturaScripts version and reproduction steps.

This document is an advisory draft. No GitHub Security Advisory has been
published without the maintainer's explicit authorization.
