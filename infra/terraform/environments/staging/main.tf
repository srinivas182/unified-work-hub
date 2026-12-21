# Staging: one small cell for testing with synthetic data only (no real
# personal information; see ADR-0010 and docs/security/popia.md).

terraform {
  required_version = ">= 1.6"
  required_providers {
    digitalocean = {
      source  = "digitalocean/digitalocean"
      version = "~> 2.0"
    }
  }

  # State is stored in a private Spaces bucket. Configure at init time:
  #   terraform init -backend-config=backend.hcl
  backend "s3" {}
}

# Token from the DIGITALOCEAN_TOKEN environment variable; never commit it.
provider "digitalocean" {}

resource "digitalocean_container_registry" "this" {
  name                   = var.registry_name
  subscription_tier_slug = "basic"
  region                 = var.region
}

module "cell" {
  source = "../../modules/digitalocean-cell"

  name               = "staging-1"
  region             = var.region
  spaces_bucket_name = var.files_bucket_name
  brand_bucket_name  = "${var.files_bucket_name}-brand"
  backup_bucket_name = "${var.files_bucket_name}-backups"
  alert_emails       = var.alert_emails
  tags               = ["staging"]
}
