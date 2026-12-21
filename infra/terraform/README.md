# Infrastructure

Infrastructure as code for Unified Work Hub cells (ADR-0002). Interim provider: **DigitalOcean** (ADR-0010). The layout is provider-neutral so it can move to another cloud later.

```
modules/digitalocean-cell/   One cell: VPC, Kubernetes, PostgreSQL, Valkey, Spaces
environments/staging/        Staging cell + container registry
```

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
