# Infrastructure

Infrastructure as code for Unified Work Hub cells (ADR-0002). Interim provider: **DigitalOcean** (ADR-0010). The layout is provider-neutral so it can move to another cloud later.

```
modules/digitalocean-cell/   One cell: VPC, Kubernetes, PostgreSQL, Valkey, Spaces
                             (files, public brand + CDN, backups in another region),
                             alerts and uptime checks
environments/staging/        Staging cell + container registry
environments/production/     Control plane cp-1 + first cell za-1 (ADR-0021)
environments/cell/           Any later cell, built from HQ → Cells (ADR-0133)
```

Kubernetes manifests are in `infra/kubernetes` and the app image in `infra/docker/app`. See [docs/operations/production.md](../../docs/operations/production.md).

## Usage

```bash
export DIGITALOCEAN_TOKEN=...            # never commit tokens
export AWS_ACCESS_KEY_ID=...             # Spaces key for remote state
export AWS_SECRET_ACCESS_KEY=...
cd environments/staging
cp backend.hcl.example backend.hcl       # fill in
terraform init -backend-config=backend.hcl
terraform plan
```

Staging holds **synthetic data only**. Real personal information is not loaded onto DigitalOcean until the POPIA safeguards in ADR-0010 are in place.

CI checks formatting and validates the staging configuration on every pull request.
