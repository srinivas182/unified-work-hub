# Production: the control plane and the first cell (za-1).
#
# Interim region per ADR-0010: DigitalOcean has no African region, so fra1 is
# used until the long-term provider decision. Nothing here holds real personal
# information until the POPIA safeguards are in place and the pilot starts
# (Sprint 48). Apply with HQ approval only; see docs/operations/production.md.

terraform {
  required_version = ">= 1.6"
  required_providers {
    digitalocean = {
      source  = "digitalocean/digitalocean"
      version = "~> 2.0"
    }
    aws = {
      source  = "hashicorp/aws"
      version = "~> 5.0"
    }
  }

  backend "s3" {}
}

provider "digitalocean" {}

# Sprint 54C (ADR-0153): the locked off-provider copy of our backups lives with
# AWS in Cape Town. Credentials come from the environment (AWS_PROFILE or keys).
provider "aws" {
  region = var.offsite_region
}

module "control_plane" {
  source = "../../modules/digitalocean-cell"

  name                 = "cp-1"
  region               = var.region
  vpc_ip_range         = "10.30.0.0/16"
  kubernetes_node_size = "s-2vcpu-4gb"
  kubernetes_min_nodes = 2
  kubernetes_max_nodes = 3
  postgres_node_count  = 2
  spaces_bucket_name   = "${var.bucket_prefix}-cp-1-files"
  brand_bucket_name    = "${var.bucket_prefix}-cp-1-brand"
  backup_bucket_name   = "${var.bucket_prefix}-cp-1-backups"
  backup_region        = var.backup_region
  alert_emails         = var.alert_emails
  health_url           = var.control_plane_health_url
  tags                 = ["production", "control-plane"]
}

module "cell_za_1" {
  source = "../../modules/digitalocean-cell"

  name                 = "za-1"
  region               = var.region
  vpc_ip_range         = "10.40.0.0/16"
  kubernetes_ha        = true
  kubernetes_node_size = "s-4vcpu-8gb"
  kubernetes_min_nodes = 3
  kubernetes_max_nodes = 10
  postgres_size        = "db-s-2vcpu-4gb"
  postgres_node_count  = 2
  valkey_size          = "db-s-1vcpu-2gb"
  spaces_bucket_name   = "${var.bucket_prefix}-za-1-files"
  brand_bucket_name    = "${var.bucket_prefix}-za-1-brand"
  backup_bucket_name   = "${var.bucket_prefix}-za-1-backups"
  backup_region        = var.backup_region
  alert_emails         = var.alert_emails
  health_url           = var.cell_health_url
  tags                 = ["production", "cell"]
}

# A copy of every cell's nightly backup that can't be deleted or changed for
# 35 days, with a second provider, written with an add-only key
# (docs/operations/backups.md).
module "offsite_backup" {
  source = "../../modules/offsite-backup"

  bucket_name    = "${var.bucket_prefix}-offsite-backups"
  retention_days = 35
  tags           = { environment = "production", purpose = "backups" }
}
