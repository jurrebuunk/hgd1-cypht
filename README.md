# hgd1-cypht

[Cypht](https://github.com/cypht-org/cypht) webmail at **https://mail.buunk.org**
on the hgd1 k3s cluster, over WARP only. Flux deploys `deploy/` from this
repo; the platform ([hgd1-k8s](https://github.com/jurrebuunk/hgd1-k8s)) points
Flux here (`apps/cypht.yaml`) and owns the internal name
(`infrastructure/coredns/coredns-custom.yaml`).

| Part | What |
| --- | --- |
| `cypht.yaml` | Cypht 2.15.0 (upstream image), one pod, Service and internal Ingress |
| `keycloak_login/` | Our Cypht module: Sign in with buunk (mounted from a config map) |
| `flatwork_theme/` | Our Cypht module: the Flatwork theme, the default |
| `runtime/` | nginx, php-fpm and PHP settings over the image's |
| `keycloak.sops.yaml` | Secret of the Keycloak client `cypht`, and the key for stored mailbox passwords |
| `database.yaml` | Postgres `cypht-db`, 2 servers, backed up to S3 (`components/postgres` from hgd1-k8s) |

## Mail and login

Mail is hosted at Migadu (MX of `buunk.org`); Cypht is only a client, and
Migadu only takes the mailbox password (no OAuth). So login has two parts:

1. **Sign in with buunk** (Keycloak, realm `hgd1`, client `cypht`). Who
   gets in: the client role `cypht-user` (group `admins` for now, set in
   hgd1-k8s `platform/keycloak-realm/hgd1.yaml`) and a **verified
   `@buunk.org` email**, which is the mailbox. A Keycloak email can't
   point at someone else's mailbox without that mailbox's password.
2. **The mailbox password, once.** The first time, Cypht asks for it,
   checks it with a real IMAP login at `imap.migadu.com:993` and keeps it in
   the table `keycloak_login`, encrypted with `login-key` and the Keycloak
   user id. Later sign-ins use it without asking. If Migadu stops accepting
   it (changed password), Cypht asks again.

Then Cypht does its normal IMAP login with that password, so everything
after is upstream behaviour: settings encrypted with the mailbox password,
sending through `smtp.migadu.com:465` with the same login.

The module is `deploy/keycloak_login/` (no patch, no own image): it replaces
core's login handler and form, as upstream's `api_login` module does, and
adds the pages `keycloak_login`, `keycloak_callback` and `keycloak_link`.
The mailbox password form stays folded under the button, for when Keycloak
is down.

**Settings save themselves** for sessions started with Sign in with buunk
(handler `keycloak_autosave`): Cypht keeps changes in the session until
they're saved with the login password, and we have that password, so
pending changes are saved at the start of the next request. Only while the
stored password is the one the session logged in with (a keyed hash in the
session); otherwise the Save page works as upstream.

**Who can reach it at all:** it isn't public. The Cloudflare Gateway rules
for the hostname route `mail.buunk.org` on the tunnel `hgd1-internal`
(hgd1-k8s, Internal access) decide that. For now that's only me (rule 1100).

**What the stored passwords risk:** the database plus `login-key` together
give the mailbox passwords of people who signed in with buunk. Changing
`login-key` makes everyone enter their password once more.

## Theme

`flatwork_theme/` is the [flatwork-saas](https://github.com/jurrebuunk/flatwork-ui)
design system laid over Cypht's own markup (no template changes): light,
or dark when the system is dark. `flatwork.css` loads after Cypht's
`site.css`; Bootstrap Icons are drawn as Material Symbols Rounded; the
fonts are self-hosted copies from flatwork-ui (`fonts/`, licences there).
Flatwork is a custom theme (the handler in `modules.php`) and the default
(`DEFAULT_SETTING_THEME`); its theme file `bootstrap.css` only imports
Cypht's default (Bootstrap). The fonts are a config map of their own,
close to the 1 MiB limit: add fonts elsewhere.

## Runtime

`runtime/` replaces the image's defaults: 10 php-fpm workers (~45 MiB
each, memory limit 768Mi), Xdebug off, and timeouts that run short to
long: IMAP/SMTP reads 20s, a PHP request 50s (slowlog from 10s), nginx
55s. Readiness is php-fpm's ping on port 8080 (not in the Service), so
the pod goes unready only when no worker is free.

## State

Mail, folders and flags stay at Migadu. Cypht's settings (preferences,
extra accounts, contacts), sessions and the stored mailbox passwords are in `cypht-db`; extra account
passwords are encrypted with the user's login password. The pod has only
an emptyDir for attachments being written. Cypht creates and migrates its
tables on every start.

## Network

- HTTPS through the internal Traefik with a Let's Encrypt certificate
  (cert-manager, DNS-01).
- Pods reach the cluster and the internet (Migadu), not the rest of the
  site: `components/egress/default` from hgd1-k8s; the database gets its
  own policy from `components/postgres`.

## Upgrading

Bump the tag and digest in `deploy/cypht.yaml`
(`crane digest cypht/cypht:<version>`); Flux rolls it out.
