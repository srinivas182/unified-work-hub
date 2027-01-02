# Production: control plane and cell za-1

How production is built, deployed and watched ([ADR-0021](../adr/0021-hq-console-packages-and-production-cell.md)). Region is interim (`fra1`, ADR-0010). **No real personal information until the POPIA safeguards are in place (pilot, Sprint 48).**

## 1. Create the infrastructure (HQ approval required)

```bash
export DIGITALOCEAN_TOKEN=…          # from the password manager; never commit
export AWS_ACCESS_KEY_ID=… AWS_SECRET_ACCESS_KEY=…   # Spaces key for Terraform state
cd infra/terraform/environments/production
cp backend.hcl.example backend.hcl
terraform init -backend-config=backend.hcl
terraform plan -var 'alert_emails=["ops@…"]'   # review with a second person
terraform apply
```

## Deploying the edge first (Sprint 54A, ADR-0150)

Production refuses requests that didn't come through the edge (`UWH_EDGE_REQUIRE_CLIENT`). Deploy the edge worker (`apps/edge`, `wrangler deploy`) **before** the cells and the control plane, so every request already carries the signed visitor address. The control plane needs `UWH_EDGE_KEY` too. Health checks (`/api/v1/health`) and internal calls (`/internal/*`) are always let through.

## 2. Secrets (Kubernetes, created out of band)

`uwh-secrets` in each namespace:

| Key                                                                                                          | What                                                                                                                                                                                                                                                                                                                         |
| ------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `APP_KEY`                                                                                                    | `php artisan key:generate --show`                                                                                                                                                                                                                                                                                            |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` (`uwh_app`), `DB_PASSWORD`                                | App role, no RLS bypass                                                                                                                                                                                                                                                                                                      |
| `DB_OWNER_USERNAME` (`uwh_owner`), `DB_OWNER_PASSWORD`                                                       | Migrations only                                                                                                                                                                                                                                                                                                              |
| `REDIS_HOST`, `REDIS_PASSWORD`, `REDIS_PORT`                                                                 | Valkey                                                                                                                                                                                                                                                                                                                       |
| `AWS_*`, `AWS_BUCKET`, `AWS_ENDPOINT`                                                                        | Private files                                                                                                                                                                                                                                                                                                                |
| `UWH_BRAND_S3_*`, `UWH_BRAND_URL`                                                                            | Public logos and CDN address                                                                                                                                                                                                                                                                                                 |
| `UWH_CONTROL_PLANE_URL`, `UWH_CONTROL_PLANE_KEY`                                                             | Cell ↔ control plane signing (cell)                                                                                                                                                                                                                                                                                          |
| `UWH_EDGE_KEY`                                                                                               | Edge header signing, signed inbound email, and the visitor's signed address (cell **and control plane**, Sprint 54A)                                                                                                                                                                                                         |
| `UWH_DATA_KEK`                                                                                               | Wraps each workspace's own data key (cell, Sprint 54C). 32 random bytes, base64. Kept in the secret store and HQ's offline key safe; see docs/operations/encryption-keys.md                                                                                                                                                  |
| `UWH_MICROSOFT_CLIENT_ID`, `UWH_MICROSOFT_CLIENT_SECRET`, `UWH_GOOGLE_CLIENT_ID`, `UWH_GOOGLE_CLIENT_SECRET` | Connecting Microsoft 365 and Google mailboxes (cell, ADR-0023). Redirect addresses to register: `https://app.<domain>/api/v1/inbox/oauth/relay` and, for calendars (ADR-0025), `https://app.<domain>/api/v1/calendar/oauth/relay`. Scopes: mail read/send and `Calendars.ReadWrite` (Microsoft) / `calendar.events` (Google) |
| `UWH_WHATSAPP_APP_SECRET`, `UWH_WHATSAPP_VERIFY_TOKEN`                                                       | WhatsApp Cloud API webhooks (cell, ADR-0024)                                                                                                                                                                                                                                                                                 |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`                                                       | Live updates (cell); the same values for web pods and the `uwh-reverb` Deployment                                                                                                                                                                                                                                            |
| `UWH_EXPO_ACCESS_TOKEN` (optional)                                                                           | Push notifications through Expo                                                                                                                                                                                                                                                                                              |
| `UWH_ANTHROPIC_API_KEY`, `UWH_AI_MODEL` (optional)                                                           | Drafting workflows from words (cell, ADR-0030). Without a key, drafting answers "not switched on"                                                                                                                                                                                                                            |
| `UWH_TRANSCRIBE_URL`, `UWH_TRANSCRIBE_API_KEY`, `UWH_TRANSCRIBE_MODEL`                                       | Voice notes to text for drafting (any OpenAI-compatible transcription service; no training, no retention)                                                                                                                                                                                                                    |
| `UWH_FINDER_KEY`, `CLOUDFLARE_*`                                                                             | Control plane only                                                                                                                                                                                                                                                                                                           |

A cell and the control plane may share one Valkey: the control plane's keys (queue, cache, locks) carry their own prefix (`…-hq-database-`, from `UWH_ROLE`), so neither worker picks up the other's jobs. Don't set the same `REDIS_PREFIX` on both.

`uwh-backup` holds `BACKUP_DATABASE_URL` (a read-only role), `BACKUP_BUCKET`, `BACKUP_S3_ENDPOINT`, AWS keys for the backups bucket and `BACKUP_AGE_RECIPIENT` (public key only).

Register the cell with the control plane: `php artisan uwh:cell:register za-1 --region=fra1 --origin=https://…` on the control plane (prints the shared key once).

### More cells (Sprint 47A, ADR-0133)

Later cells, including enterprise cells for one customer, are built from **HQ → Cells → New enterprise cell**. HQ starts `.github/workflows/cell-provision.yml`, which runs `infra/terraform/environments/cell`, applies `infra/kubernetes/overlays/cell-template`, runs migrations, points `<key>.cells.<platform domain>` at the cell and checks its health, reporting each step back to HQ. Set once:

- **HQ → Platform keys → Cell building:** the repository and a fine-grained GitHub token with Actions read and write.
- **Repository Actions secrets** (`production` environment): `DIGITALOCEAN_TOKEN`, `SPACES_ACCESS_KEY_ID`, `SPACES_SECRET_ACCESS_KEY`, `CLOUDFLARE_API_TOKEN`, `CLOUDFLARE_ZONE_ID`, `UWH_EDGE_KEY`, `ALERT_EMAILS_JSON`.

## 3. Deploy a release

1. Run the **Release** workflow (Actions → Release, or push a `v*` tag). It builds `infra/docker/app`, pushes `registry.digitalocean.com/unified-work-hub/app:<git sha>`, stops on any critical vulnerability with a fix, signs the image with cosign and attaches its SBOM (Sprint 54D, ADR-0154). It needs the repository secret `DIGITALOCEAN_TOKEN` and the variable `REGISTRY`. Check a signature with:
   `cosign verify registry.digitalocean.com/unified-work-hub/app:<sha> --certificate-identity-regexp 'https://github.com/srinivas182/unified-work-hub/.github/workflows/release.yml@.*' --certificate-oidc-issuer https://token.actions.githubusercontent.com`
2. Set the image in the overlay (`kustomize edit set image uwh-app=…:<sha>`).
3. Delete the previous `uwh-migrate` Job, then apply. Migrations run first; they are backward compatible (expand → migrate → contract), so old pods keep working.
4. `kubectl apply -k infra/kubernetes/overlays/production-cell-za-1` (and `production-control-plane`). Rolling update with no unavailable pods.
5. Watch `/api/v1/health` and `/api/v1/health/background`; roll back with the previous image tag.

## 4. Monitoring

| Signal                   | Where                                       | Alert                                                    |
| ------------------------ | ------------------------------------------- | -------------------------------------------------------- |
| API and dependencies     | Uptime check on `/api/v1/health`            | Down 2 min; slower than 1.5 s for 5 min                  |
| Scheduler and queue      | Uptime check on `/api/v1/health/background` | Down 5 min                                               |
| Node CPU / memory / disk | DigitalOcean monitoring                     | > 85% / 90% / 85%                                        |
| Logs                     | stderr → cluster logging                    | (Sprint 17: central logs and traces)                     |
| Security alerts          | HQ → Security alerts; `security` log lines  | High and critical: email to HQ owners and admins at once |

Security alerts (Sprint 54D) go from each cell to the control plane by a signed call; leave `UWH_SECURITY_ALERTS` unset (`control-plane`) in production. Keep the `security` log lines (JSON on stderr, `"channel":"security"`) for a year in the central log store.

## 5. Targets (pilot)

99.9% monthly availability · p95 < 500 ms for reads · < 1% errors · recovery point ≤ 5 min · recovery time ≤ 4 h per cell.

## 6. First HQ owner

On the control plane: `php artisan hq:create-staff owner@… "Name" --role=owner` (asks for a password of 16+ characters). They set up two-step sign-in on first sign-in at `https://hq.<platform domain>`.
