# hgd1-cypht

[Cypht](https://github.com/cypht-org/cypht) webmail at **https://mail.buunk.org**
on the hgd1 k3s cluster, over WARP only. Flux deploys `deploy/` from this
repo; the platform ([hgd1-k8s](https://github.com/jurrebuunk/hgd1-k8s)) points
Flux here (`apps/cypht.yaml`) and owns the internal name
(`infrastructure/coredns/coredns-custom.yaml`).

| Part | What |
| --- | --- |
| `cypht.yaml` | Cypht 2.15.0 (upstream image), one pod, Service and internal Ingress |
| `database.yaml` | Postgres `cypht-db`, 2 servers, backed up to S3 (`components/postgres` from hgd1-k8s) |

## Mail and login

Mail is hosted at Migadu (MX of `buunk.org`); Cypht is only a client. You
sign in with a Migadu mailbox address and its password: Cypht checks them
against `imap.migadu.com:993` and sends through `smtp.migadu.com:465` with
the same login. No accounts here or in Git.

Cypht has no Keycloak login, so it isn't public: who reaches it is decided
by the Cloudflare Gateway rules for the hostname route `mail.buunk.org` on
the tunnel `hgd1-internal` (hgd1-k8s, Internal access). For now that's only
me (rule 1100).

## State

Mail, folders and flags stay at Migadu. Cypht's settings (preferences,
extra accounts, contacts) and sessions are in `cypht-db`; extra account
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
