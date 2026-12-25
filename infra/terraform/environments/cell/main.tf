# One cell made on demand (Sprint 47A, ADR-0133): an enterprise cell for one
# customer, or another shared cell. Run by the cell-provision workflow that HQ
# starts from HQ → Cells; state is kept per cell (key cells/<cell_key>.tfstate).
#
# Interim region per ADR-0010. Sizes match config/uwh.php → cells.sizes.

terraform {
  required_version = ">= 1.6"
  required_providers {
    digitalocean = {
      source  = "digitalocean/digitalocean"
      version = "~> 2.0"
    }
  }

  backend "s3" {}
}

provider "digitalocean" {}

locals {
  sizes = {
    small  = { node = "s-2vcpu-4gb", min = 2, max = 4, ha = false, postgres = "db-s-2vcpu-4gb", valkey = "db-s-1vcpu-1gb" }
    medium = { node = "s-4vcpu-8gb", min = 3, max = 8, ha = true, postgres = "db-s-4vcpu-8gb", valkey = "db-s-1vcpu-2gb" }
    large  = { node = "s-8vcpu-16gb", min = 3, max = 15, ha = true, postgres = "db-s-8vcpu-32gb", valkey = "db-s-2vcpu-4gb" }
  }
  size = local.sizes[var.size]
}

module "cell" {
  source = "../../modules/digitalocean-cell"

  name                 = var.cell_key
  region               = var.region
  vpc_ip_range         = var.vpc_ip_range
  kubernetes_ha        = local.size.ha
  kubernetes_node_size = local.size.node
  kubernetes_min_nodes = local.size.min
  kubernetes_max_nodes = local.size.max
  postgres_size        = local.size.postgres
  postgres_node_count  = 2
  valkey_size          = local.size.valkey
  spaces_bucket_name   = "${var.bucket_prefix}-${var.cell_key}-files"
  brand_bucket_name    = "${var.bucket_prefix}-${var.cell_key}-brand"
  backup_bucket_name   = "${var.bucket_prefix}-${var.cell_key}-backups"
  backup_region        = var.backup_region
  alert_emails         = var.alert_emails
  health_url           = "${var.origin_url}/api/v1/health"
  tags                 = ["production", "cell", var.kind]
}
